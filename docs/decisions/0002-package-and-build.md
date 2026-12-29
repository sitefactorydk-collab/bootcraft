# 2. One Joomla package, built by a PHP script

- **Date:** 29 December 2026
- **Status:** accepted

## Decision

- The ZIP is a Joomla **package** (`pkg_sfpagebuilder`) that contains the component. Later plugins and the module join the same package, so sites never have to switch from one extension to another. Joomla does not let the component be uninstalled on its own.
- `composer build` runs `build/build.php`, which needs only PHP with the zip extension.
- `project.json` holds the display name and version. The build puts them in place of `{{DISPLAY_NAME}}` and `{{VERSION}}` in XML and INI files.
- The package stops on PHP below 8.1 or Joomla below 5.4, and refuses to install an older version over a newer one.
- The component records a database version from 0.1.0 on, although it has no tables yet. Each version that changes the database adds `sql/updates/mysql/<version>.sql`.

## Consequences

- Files in `joomla/` cannot be installed directly, because the markers are only filled in by the build.
- Node.js is not needed until the editor is added in milestone 1.4. The build script will then include the compiled editor.
