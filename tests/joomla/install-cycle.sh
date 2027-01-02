#!/usr/bin/env bash
#
# Installs, updates and uninstalls the package on a new, real Joomla site and checks every step.
# The update starts from an earlier version that was published. upgrade.php makes content in it and compares it afterwards.
# In between, pages.php tests the pages themselves, versions.php their versions, two people on one page and saved sections,
# articles.php Joomla's articles, modules.php modules, parts.php headers and footers, tools.php search and login, search.php what visitors find, fields.php custom fields, design.php styles, media.php images and videos, html.php raw HTML, updates.php updates
# through Joomla, transfer.php export and import between two sites, associations.php pages in several languages, ai.php AI access, addons.php add-ons, and elements.php elements that are made on the website.
#
# Usage:   tests/joomla/install-cycle.sh <joomla-version> [browser ...]
# Example: tests/joomla/install-cycle.sh 6.2.2 chromium firefox webkit
#
# With browsers, it also runs the tests in tests/e2e. Install them first: npx playwright install chromium firefox webkit
#
# Compile the editor first: npm ci && npm run build
#
# Needs: the whole Git history, PHP with mysqli and curl, git, npm, curl, unzip, the mysql client, and an EMPTY database.
# Database settings: DB_HOST (127.0.0.1), DB_USER (root), DB_PASS (root), DB_NAME (bootcraft_test).
# Set JOOMLA_ZIP to use a package that is already downloaded, and PORT to change the web port.

set -euo pipefail

JOOMLA_VERSION="${1:?Usage: $0 <joomla-version> [browser ...]}"
shift
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-root}"
DB_NAME="${DB_NAME:-bootcraft_test}"
PORT="${PORT:-8090}"

# The version that the update starts from: the last one that was published. With ONLY_UPDATE=1, everything after the
# update is left out, to test the update from an older version: OLD_COMMIT=v1.0.0-beta1 ONLY_UPDATE=1
OLD_COMMIT="${OLD_COMMIT:-v1.1.0}"

REPO="$(cd "$(dirname "$0")/../.." && pwd)"
WORK="$(mktemp -d)"
SITE="$WORK/site"
ADMIN="http://127.0.0.1:$PORT/administrator/index.php"
ADMIN_PASSWORD='Local-test-12345'
APPS_PORT=$((PORT + 2))
SERVER_PID=''
APPS_PID=''
OTHER_PID=''

stop_server() { # process id, or nothing
    if [ -n "$1" ]; then
        # Its workers do not stop on their own.
        pkill -P "$1" 2>/dev/null || true
        kill "$1" 2>/dev/null || true
        # It may still be writing, and the folder could then not be deleted.
        wait "$1" 2>/dev/null || true
    fi
}

cleanup() {
    # If PHP's web server gives no answer, the logs help to find out why.
    if [ "$1" -ne 0 ]; then
        mkdir -p "$REPO/dist/logs"
        cp "$WORK"/*.log "$SITE/administrator/logs/"*.php "$REPO/dist/logs/" 2>/dev/null || true
    fi
    stop_server "$SERVER_PID"
    stop_server "$OTHER_PID"
    stop_server "$APPS_PID"
    rm -rf "$WORK"
}
trap 'cleanup $?' EXIT

pass() { echo "  ok    $1"; }
fail() { echo "  FAIL  $1" >&2; exit 1; }
sql() { MYSQL_PWD="$DB_PASS" mysql -h "$DB_HOST" -u "$DB_USER" -N -B "$DB_NAME" -e "$1"; }
joomla() { php "$SITE/cli/joomla.php" "$@" --no-interaction; }

expect() { # description, expected, actual
    if [ "$2" = "$3" ]; then pass "$1"; else fail "$1 (expected '$2', got '$3')"; fi
}

# Counts our records in every table where Joomla registers an extension.
count_records() {
    sql "SELECT (SELECT COUNT(*) FROM t_extensions WHERE element LIKE '%bootcraft%')
              + (SELECT COUNT(*) FROM t_assets WHERE name LIKE '%bootcraft%')
              + (SELECT COUNT(*) FROM t_menu WHERE link LIKE '%bootcraft%')
              + (SELECT COUNT(*) FROM t_modules WHERE module LIKE '%bootcraft%')
              + (SELECT COUNT(*) FROM t_schemas s LEFT JOIN t_extensions e USING (extension_id)
                 WHERE e.extension_id IS NULL)
              + (SELECT COUNT(*) FROM t_history WHERE item_id LIKE '%bootcraft%')
              + (SELECT COUNT(*) FROM t_finder_links WHERE url LIKE '%bootcraft%')
              + (SELECT COUNT(*) FROM t_associations WHERE context LIKE '%bootcraft%')"
}

# The plugin for AI apps, for articles, or for Smart Search.
plugin_enabled() { sql "SELECT enabled FROM t_extensions WHERE type = 'plugin' AND element = 'bootcraft' AND folder = '$1'"; }

# The newest file with changes of the database, which is the version that Joomla remembers.
database_version() { # folder of the code
    basename "$(find "$1/joomla/component/administrator/sql/updates/mysql" -name '*.sql' | sort -V | tail -1)" .sql
}

installed_version() {
    sql "SELECT JSON_UNQUOTE(JSON_EXTRACT(manifest_cache, '\$.version')) FROM t_extensions WHERE element = '$1'"
}

# Opens an administration address as the logged-in administrator. Fails on any HTTP error.
fetch() { curl -fsS -L -b "$WORK/cookies" -c "$WORK/cookies" "$@"; }

log_in() {
    local form token field
    rm -f "$WORK/cookies"
    form="$(fetch "$ADMIN")"
    token="$(grep -oE 'name="[0-9a-f]{32}" value="1"' <<<"$form" | head -1 | cut -d'"' -f2)"
    field="$(grep -oE 'name="return" value="[^"]*"' <<<"$form" | head -1 | cut -d'"' -f4)"
    fetch -o /dev/null --data-urlencode 'username=admin' --data-urlencode "passwd=$ADMIN_PASSWORD" \
        --data-urlencode "return=$field" -d "option=com_login&task=login&$token=1" "$ADMIN"
}

table_structure() {
    local table
    for table in $(sql "SHOW TABLES LIKE '%bootcraft%'"); do
        sql "SHOW CREATE TABLE $table" | sed 's/ AUTO_INCREMENT=[0-9]*//'
    done
}

check_screen() { # text that the empty page list shows
    local page
    page="$(fetch "$ADMIN?option=com_bootcraft")"
    if ! grep -q "$1" <<<"$page"; then
        # What Joomla shows instead, without the markup.
        php -r 'echo preg_replace("/\s+/", " ", strip_tags(preg_replace("#<(script|style).*?</\\1>#s", "", stream_get_contents(STDIN)))), "\n";' <<<"$page" >&2
        grep -oE '"joomla.messages":.{0,600}' <<<"$page" >&2 || true
        tail -20 "$WORK/server.log" >&2
        fail 'administration screen shows the empty page list'
    fi
    grep -q 'Bootcraft: Pages' <<<"$page" || fail 'administration screen shows its title'
    if grep -qE 'COM_BOOTCRAFT|<b>(Warning|Notice|Deprecated|Fatal error)' <<<"$page"; then
        fail 'administration screen has no untranslated text or PHP messages'
    fi
    pass 'administration screen works'

    page="$(fetch "$ADMIN?option=com_config&view=component&component=com_bootcraft")"
    grep -q 'Bootcraft: Options' <<<"$page" || fail 'options screen works'
    pass 'options screen works'
}

echo "Joomla $JOOMLA_VERSION on PHP $(php -r 'echo PHP_VERSION;')"
# PHP's compiler for machine code is off by default, but the PHP of GitHub's checks has it on. It has crashed there while
# files were replaced by an update. The web servers below run without it, as those of most websites.
WITHOUT_JIT=(-d opcache.jit=disable -d opcache.jit_buffer_size=0)
echo "JIT of this PHP: $(php -r 'echo ini_get("opcache.jit") ?: "-", ", ", ini_get("opcache.jit_buffer_size") ?: "-";')"

[ -z "$(sql 'SHOW TABLES')" ] || fail "database $DB_NAME must be empty"

# Both without the real update server, so that tests do not call it.
OLD="$WORK/old"
mkdir "$OLD"
git -C "$REPO" archive "$OLD_COMMIT" | tar -x -C "$OLD" || fail "commit $OLD_COMMIT is in the Git history"
(cd "$OLD" && npm ci && npm run build && php build/build.php --output="$WORK/zips" --update-server=none) \
    >"$WORK/old.log" 2>&1 || { tail -30 "$WORK/old.log" >&2; fail "$OLD_COMMIT can be built"; }
OLD_VERSION="$(php -r 'echo json_decode(file_get_contents($argv[1]))->version;' "$OLD/project.json")"
php "$REPO/build/build.php" --output="$WORK/zips" --update-server=none >/dev/null
NEW_VERSION="$(php -r 'echo json_decode(file_get_contents($argv[1]))->version;' "$REPO/project.json")"
OLD_ZIP="$WORK/zips/pkg_bootcraft-$OLD_VERSION.zip"
NEW_ZIP="$WORK/zips/pkg_bootcraft-$NEW_VERSION.zip"
php -r 'exit((int) !version_compare($argv[1], $argv[2], "<"));' "$OLD_VERSION" "$NEW_VERSION" \
    || fail "$OLD_VERSION is older than $NEW_VERSION"
FAQ_ZIP="$(echo "$WORK"/zips/plg_bootcraft_examplefaq-*.zip)"

if [ -z "${JOOMLA_ZIP:-}" ]; then
    JOOMLA_ZIP="$WORK/joomla.zip"
    curl -fsSL --retry 3 -o "$JOOMLA_ZIP" "https://github.com/joomla/joomla-cms/releases/download/$JOOMLA_VERSION/Joomla_$JOOMLA_VERSION-Stable-Full_Package.zip"
fi

new_site() { # folder, prefix of its tables, port
    unzip -q "$JOOMLA_ZIP" -d "$1"
    (cd "$1" && php installation/joomla.php install --no-interaction --site-name='BOOTCRAFT test' \
        --admin-user=Admin --admin-username=admin --admin-password="$ADMIN_PASSWORD" \
        --admin-email=admin@example.test --db-type=mysqli --db-host="$DB_HOST" --db-user="$DB_USER" \
        --db-pass="$DB_PASS" --db-name="$DB_NAME" --db-prefix="$2" --db-encryption=0) >"$WORK/install.log" 2>&1 \
        || { cat "$WORK/install.log" >&2; fail 'Joomla installation'; }
    # PHP's own web server does not tell Joomla its address correctly, so it is set here.
    php "$1/cli/joomla.php" config:set error_reporting=maximum "live_site=http://127.0.0.1:$3" --no-interaction >/dev/null
}

new_site "$SITE" t_ "$PORT"
joomla --version | grep -q "$JOOMLA_VERSION" || fail "site runs Joomla $JOOMLA_VERSION"

# The websites of AI apps, with a certificate that only the test site trusts. See app-site.php.
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj '/CN=Test' -keyout "$WORK/apps.key" -out "$WORK/apps.crt" \
    -addext 'subjectAltName=DNS:vscode.dev,DNS:evil.example' 2>/dev/null
cat "$WORK/apps.crt" "$WORK/apps.key" >"$WORK/apps.pem"
php "$REPO/tests/joomla/app-site.php" "$APPS_PORT" "$WORK/apps.pem" "$WORK/apps.log" &
APPS_PID=$!

# Browsers ask for many files at once.
PHP_CLI_SERVER_WORKERS=4 php "${WITHOUT_JIT[@]}" -d "openssl.cafile=$WORK/apps.crt" -S "127.0.0.1:$PORT" -t "$SITE" >"$WORK/server.log" 2>&1 &
SERVER_PID=$!
for _ in $(seq 20); do curl -s -o /dev/null "http://127.0.0.1:$PORT/" && break; sleep 0.5; done

echo 'Install'
joomla extension:install --path="$OLD_ZIP" >"$WORK/out" || { cat "$WORK/out" >&2; fail 'installs'; }
# The web server runs already, and PHP keeps Joomla's old list of namespaces for up to two seconds.
sleep 3
expect 'package is registered' "$OLD_VERSION" "$(installed_version pkg_bootcraft)"
expect 'component is registered' "$OLD_VERSION" "$(installed_version com_bootcraft)"
expect 'database version is recorded' "$(database_version "$OLD")" "$(sql "SELECT version_id FROM t_schemas JOIN t_extensions USING (extension_id) WHERE element = 'com_bootcraft'")"
expect 'administration menu item exists' 1 "$(sql "SELECT COUNT(*) FROM t_menu WHERE client_id = 1 AND link LIKE '%option=com_bootcraft%'")"
log_in
check_screen 'No pages have been created yet'

php "$REPO/tests/joomla/upgrade.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" before "$WORK/before.json" \
    "$OLD/tests/fixtures/pages" || fail 'content from the earlier version'

echo 'Permissions'
expect 'a visitor who is not logged in does not see the screen' 0 \
    "$(curl -s -L "$ADMIN?option=com_bootcraft" | grep -c 'Bootcraft: Pages' || true)"

echo 'Update'
# Joomla 6 caches language files by their time in whole seconds. Two versions within one second would show old texts.
sleep 2
ID_BEFORE="$(sql "SELECT extension_id FROM t_extensions WHERE element = 'com_bootcraft'")"
joomla extension:install --path="$NEW_ZIP" >"$WORK/out" || { cat "$WORK/out" >&2; fail 'updates'; }
expect 'package has the new version' "$NEW_VERSION" "$(installed_version pkg_bootcraft)"
expect 'component has the new version' "$NEW_VERSION" "$(installed_version com_bootcraft)"
expect 'component keeps its record' "$ID_BEFORE" "$(sql "SELECT extension_id FROM t_extensions WHERE element = 'com_bootcraft'")"
expect 'there is still one menu item' 1 "$(sql "SELECT COUNT(*) FROM t_menu WHERE client_id = 1 AND link LIKE '%option=com_bootcraft%'")"
expect 'database is up to date' "$(database_version "$REPO")" \
    "$(sql "SELECT version_id FROM t_schemas JOIN t_extensions USING (extension_id) WHERE element = 'com_bootcraft'")"
expect 'the plugin for AI apps is installed and switched on' 1 "$(plugin_enabled webservices)"
expect 'the plugin for articles is installed and switched on' 1 "$(plugin_enabled system)"
expect 'the plugin for Smart Search is installed and switched on' 1 "$(plugin_enabled finder)"
expect 'the module is installed and switched on' 1 \
    "$(sql "SELECT enabled FROM t_extensions WHERE type = 'module' AND element = 'mod_bootcraft'")"
# PHP can keep Joomla's old list of namespaces for some seconds after an update. The website must not break. Somebody
# may already have published a module by then.
sql "INSERT INTO t_modules (title, module, position, published, access, showtitle, params, client_id, language)
     VALUES ('New', 'mod_bootcraft', 'top-a', 1, 1, 0, '{}', 0, '*')"
MODULE="$(sql 'SELECT MAX(id) FROM t_modules')"
sql "INSERT INTO t_modules_menu (moduleid, menuid) VALUES ($MODULE, 0)"
sql "INSERT INTO t_bootcraft_modules (module_id, content, modified) VALUES ($MODULE, '{\"schemaVersion\":2,\"root\":[
     {\"id\":\"s1\",\"type\":\"section\",\"version\":1,\"props\":{},\"children\":[{\"id\":\"h1\",\"type\":\"heading\",
     \"version\":1,\"props\":{\"text\":\"In a module\"},\"children\":[]}]}]}', NOW())"
NAMESPACES="$SITE/administrator/cache/autoload_psr4.php"
curl -s -o /dev/null "http://127.0.0.1:$PORT/"
grep -q 'Bootcraft\\\\Plugin\\\\System' "$NAMESPACES" || fail 'Joomla knows the namespace of the plugin'
grep -q 'Bootcraft\\\\Module\\\\Layout' "$NAMESPACES" || fail 'Joomla knows the namespace of the module'
sed -i.bak -e '/Bootcraft\\\\Plugin\\\\System/d' -e '/Bootcraft\\\\Module\\\\Layout/d' "$NAMESPACES"
sleep 3
expect 'the website works before Joomla knows the new plugin' 200 \
    "$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT/")"
expect 'and shows a module' 1 "$(curl -s "http://127.0.0.1:$PORT/" | grep -c 'In a module' || true)"
sql "DELETE FROM t_modules WHERE id = $MODULE"
sql "DELETE FROM t_modules_menu WHERE moduleid = $MODULE"
sql "DELETE FROM t_bootcraft_modules WHERE module_id = $MODULE"
rm "$NAMESPACES" "$NAMESPACES.bak"
sleep 3
STRUCTURE_AFTER_UPDATE="$(table_structure)"
php "$REPO/tests/joomla/upgrade.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" after "$WORK/before.json" \
    || fail 'the update keeps all content'
check_screen 'No pages have been created yet'

no_php_messages() {
    if grep -qE 'PHP (Warning|Notice|Deprecated|Fatal)' "$WORK/server.log"; then
        grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' "$WORK/server.log" >&2
        fail 'no PHP messages in the server log'
    fi
    pass 'no PHP messages in the server log'
}

if [ -n "${ONLY_UPDATE:-}" ]; then
    no_php_messages
    echo "Passed the update from $OLD_COMMIT on Joomla $JOOMLA_VERSION"
    exit 0
fi

php "$REPO/tests/joomla/pages.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'pages'
php "$REPO/tests/joomla/versions.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'versions and the library'
php "$REPO/tests/joomla/articles.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'articles'
php "$REPO/tests/joomla/modules.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'modules'
php "$REPO/tests/joomla/parts.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'headers and footers'
php "$REPO/tests/joomla/tools.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'search and login'
php "$REPO/tests/joomla/search.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'what visitors find'
php "$REPO/tests/joomla/fields.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'custom fields'
php "$REPO/tests/joomla/design.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'styles'
php "$REPO/tests/joomla/media.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'media'
php "$REPO/tests/joomla/html.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'raw HTML'
php "$REPO/tests/joomla/ai.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" "$APPS_PORT" "$WORK/apps.log" || fail 'AI access'
php "$REPO/tests/joomla/addons.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" "$FAQ_ZIP" || fail 'add-ons'
php "$REPO/tests/joomla/elements.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'custom elements'

echo 'A second website'
OTHER="$WORK/other"
OTHER_PORT=$((PORT + 1))
new_site "$OTHER" o_ "$OTHER_PORT"
php "$OTHER/cli/joomla.php" extension:install --path="$NEW_ZIP" --no-interaction >"$WORK/out" \
    || { cat "$WORK/out" >&2; fail 'installs on a second website'; }
# Little memory, but large uploads, to test what happens with large files.
PHP_CLI_SERVER_WORKERS=4 php "${WITHOUT_JIT[@]}" -d memory_limit=64M -d upload_max_filesize=100M -d post_max_size=100M \
    -S "127.0.0.1:$OTHER_PORT" -t "$OTHER" >"$WORK/other.log" 2>&1 &
OTHER_PID=$!
for _ in $(seq 20); do curl -s -o /dev/null "http://127.0.0.1:$OTHER_PORT/" && break; sleep 0.5; done
php "$REPO/tests/joomla/transfer.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" \
    "$OTHER" "http://127.0.0.1:$OTHER_PORT" || fail 'export and import'
stop_server "$OTHER_PID"
OTHER_PID=''
cat "$WORK/other.log" >>"$WORK/server.log"
for table in $(sql "SHOW TABLES LIKE 'o\\_%'"); do sql "SET FOREIGN_KEY_CHECKS = 0; DROP TABLE $table"; done

# Danish is also there for the browser tests.
php "$REPO/tests/joomla/languages.php" "$SITE"
php "$REPO/tests/joomla/associations.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" || fail 'pages in several languages'

echo 'Reinstall and downgrade'
PAGES="$(sql 'SELECT COUNT(*), MD5(GROUP_CONCAT(MD5(content) ORDER BY id)) FROM t_bootcraft_pages')"
sql "UPDATE t_extensions SET enabled = 0 WHERE type = 'plugin' AND element = 'bootcraft'"
joomla extension:install --path="$NEW_ZIP" >"$WORK/out" || { cat "$WORK/out" >&2; fail 'installs over itself'; }
expect 'a plugin that was switched off stays off' 000 \
    "$(plugin_enabled webservices)$(plugin_enabled system)$(plugin_enabled finder)"
expect 'pages are kept' "$PAGES" "$(sql 'SELECT COUNT(*), MD5(GROUP_CONCAT(MD5(content) ORDER BY id)) FROM t_bootcraft_pages')"
joomla extension:install --path="$OLD_ZIP" >"$WORK/out" 2>&1 || true
expect 'an older version is refused' "$NEW_VERSION" "$(installed_version pkg_bootcraft)"

echo 'Uninstall'
# As if a page were still in Smart Search.
sql "INSERT INTO t_finder_links (url, route, title, indexdate, md5sum, state, access, language, type_id, object)
     VALUES ('index.php?option=com_bootcraft&view=page&id=1', 'index.php', 'Left', NOW(), '', 1, 1, '*', 1, '')"
[ "$(sql "SELECT COUNT(*) FROM t_history WHERE item_id LIKE '%bootcraft%'")" -gt 0 ] || fail 'there are versions to delete'
joomla extension:remove "$(sql "SELECT extension_id FROM t_extensions WHERE element = 'pkg_bootcraft'")" >"$WORK/out" \
    || { cat "$WORK/out" >&2; fail 'uninstalls'; }
expect 'no database records are left' 0 "$(count_records)"
expect 'no tables are left' '' "$(sql "SHOW TABLES LIKE '%bootcraft%'")"
# Joomla 6 keeps compiled language files of every extension in its own cache, so that is left out.
# Logs stay, too: people may need them afterwards. It also keeps the empty folder of a plugin group.
expect 'no files are left' '' "$(find "$SITE" -iname '*bootcraft*' -not -path "$SITE/administrator/cache/*" \
    -not -path "$SITE/administrator/logs/*" -not \( -path "$SITE/plugins/bootcraft" -empty \))"

echo 'New installation'
joomla extension:install --path="$NEW_ZIP" >"$WORK/out" || { cat "$WORK/out" >&2; fail 'installs'; }
expect 'the tables are the same as after an update' "$STRUCTURE_AFTER_UPDATE" "$(table_structure)"
check_screen 'No pages have been created yet'

# Its own versions, because the real address must not be used here. A beta must only reach people who ask for betas.
mkdir "$SITE/updates"
UPDATES=(--update-server="http://127.0.0.1:$PORT/updates/updates.xml" --downloads="http://127.0.0.1:$PORT/updates")
php "$REPO/build/build.php" --output="$WORK/feed" --version=99.0.0 "${UPDATES[@]}" >/dev/null
php "$REPO/build/build.php" --output="$WORK/beta" --version=99.1.0-beta1 "${UPDATES[@]}" \
    --stable="99.0.0:$(sha512sum "$WORK/feed/pkg_bootcraft-99.0.0.zip" | cut -d' ' -f1)" >/dev/null
php "$REPO/build/build.php" --output="$SITE/updates" --version=99.0.1 "${UPDATES[@]}" >/dev/null
sleep 2
joomla extension:install --path="$WORK/feed/pkg_bootcraft-99.0.0.zip" >"$WORK/out" \
    || { cat "$WORK/out" >&2; fail 'installs with an update server'; }
php "$REPO/tests/joomla/updates.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD" 99.0.1 \
    "$WORK/beta/updates.xml" || fail 'update server'

if [ $# -gt 0 ]; then
    echo "Browsers: $*"
    joomla extension:install --path="$FAQ_ZIP" >"$WORK/out" || { cat "$WORK/out" >&2; fail 'the FAQ installs'; }
    cp "$REPO"/tests/fixtures/media/* "$SITE/images/"
    # A translation, made as docs/translating.md says.
    (cd "$REPO/tests/fixtures/translation" && php -r '$zip = new ZipArchive(); $zip->open($argv[1], ZipArchive::CREATE);
        foreach (["bootcraft_da-DK.xml", "da-DK/com_bootcraft.ini"] as $file) { $zip->addFile($file); }
        $zip->close();' "$WORK/translation.zip")
    joomla extension:install --path="$WORK/translation.zip" >"$WORK/out" \
        || { cat "$WORK/out" >&2; fail 'a translation installs'; }
    # A second template, which brings nothing but our positions.
    php -r '$zip = new ZipArchive(); $zip->open($argv[1], ZipArchive::CREATE);
        foreach (glob("$argv[2]/*") as $file) { $zip->addFile($file, basename($file)); }
        $zip->close();' "$WORK/template.zip" "$REPO/tests/fixtures/template"
    joomla extension:install --path="$WORK/template.zip" >"$WORK/out" \
        || { cat "$WORK/out" >&2; fail 'a template installs'; }
    # On the first login, Joomla's welcome tour leaves the page that was opened.
    sql 'UPDATE t_guidedtours SET autostart = 0'
    # This plugin contacts Joomla's servers, and reports an error if the browser moves on before the answer.
    sql "UPDATE t_extensions SET enabled = 0 WHERE type = 'plugin' AND folder = 'system' AND element = 'stats'"
    (cd "$REPO" && BOOTCRAFT_SITE="http://127.0.0.1:$PORT" BOOTCRAFT_PASSWORD="$ADMIN_PASSWORD" \
        npm run test:e2e -- --grep-invert @multilingual "${@/#/--project=}") || fail 'browser tests'
    php "$REPO/tests/joomla/multilingual.php" "$SITE" "http://127.0.0.1:$PORT" "$ADMIN_PASSWORD"
    (cd "$REPO" && BOOTCRAFT_SITE="http://127.0.0.1:$PORT" BOOTCRAFT_PASSWORD="$ADMIN_PASSWORD" \
        npm run test:e2e -- --grep @multilingual "${@/#/--project=}") || fail 'browser tests in two languages'
fi

no_php_messages

echo "Passed on Joomla $JOOMLA_VERSION"
