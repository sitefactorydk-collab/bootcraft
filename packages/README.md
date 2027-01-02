# Shared packages

Code here is used by every CMS. It must not contain Joomla or WordPress classes, functions, constants or globals. It reaches the CMS only through interfaces. `tests/Architecture/SharedCodeTest.php` checks this: it accepts only PHP itself and these packages.

| Package | Contents | May use |
|---|---|---|
| `elements/` | Element definitions, page format, validation, migrations, JSON Schema | PHP only |
| `renderer/` | Turns a page into Bootstrap 5.3 HTML | `elements/` |
| `mcp/` | Lets AI apps work with pages: protocol, tools, sign-in and the guide for making elements | `elements/`, `renderer/` |
| `transfer/` | Export and import: the ZIP file, and what pages refer to | `elements/` |
| `editor/` | Visual editor in TypeScript | GrapesJS, and `EditorSchema` from `elements/` as JSON |

```php
$registry = Registry::builtIn();
$registry->addDirectory('/path/to/an/add-on/elements');   // optional

$reader = new PageReader($registry);
$page   = $reader->read($json);          // when saving: throws InvalidPage with all problems
$json   = $page->toJson();               // this is what must be stored

// Optional: the saved version of the page, so that elements of missing add-ons can stay on it,
// and the site's own filter for formatted text.
$page   = $reader->read($json, $before, $filter);

$page   = $reader->readStored($json);    // when showing: tolerates missing add-ons
$html   = (new PageRenderer($registry, $links))->render($page);
```

The CSS for the styles of the elements goes into a style tag in the head. If it or the HTML uses global colours or fonts, those have to come first:

```php
$css    = (new PageRenderer($registry))->css($page);
$design = Design::fromJson($storedColoursAndFonts);   // global colours and fonts of the website
$head   = (str_contains($css . $html, 'var(--bootcraft-') ? $design->css() : '') . $css;
```

`$links` is optional and implements `LinkResolver`, so the CMS can turn stored addresses into readable ones.

Addresses of images and other files are stored without the part of the website, such as `images/photo.jpg`. A `MediaResolver` makes the address for visitors:

```php
$renderer = new PageRenderer($registry, $links, media: $media);
```

The CSS and JavaScript of our own elements are in `elements/assets/`. A definition names them as `gallery.css` and `gallery.js`, and the CMS loads them on pages with the element.

If content has custom fields in the CMS, an implementation of `FieldValues` gives their HTML to the element `field`. The CMS must escape it and check the permissions. Without it, the element shows nothing:

```php
$renderer = new PageRenderer($registry, $links, fields: $fields);
```

The menus of the CMS and the address of the home page come through `Navigation`. It decides what this visitor may see, and in which language. Without it, the element `menu` shows nothing:

```php
$renderer = new PageRenderer($registry, $links, navigation: $navigation);
```

Search, login and the languages of the website come through `VisitorTools`. It says where the forms of the CMS are sent, what their fields are called, and gives words such as "Password" in the language of the visitor. Without it, the elements `search`, `languages` and `login` show nothing:

```php
$renderer = new PageRenderer($registry, $links, tools: $tools);
```

To keep a header at the top, put it into two elements, and load `sticky.css` and `sticky.js` from `elements/assets/`. The second value is `large` for screens from 992 pixels only:

```html
<div class="bootcraft-sticky" data-bootcraft-sticky="always"><div class="bootcraft-sticky-content">…</div></div>
```

`Starters::page('header', $siteName, $menuName)` is what a new header begins with, and the same for `footer`.

If several layouts stand on one page of the website, for example in widgets, give each one a prefix for its ids. Otherwise, two copies would have the same ids, and styles, tabs and windows would reach the wrong one:

```php
$page = $page->withIdPrefix('m12-');   // before render() and css(), never before storing
```

Where a CMS has texts of its own, such as articles, it can store a readable copy of the page as the normal text. Use the addresses as they are stored, without resolvers:

```php
['intro' => $intro, 'rest' => $rest] = ReadableCopy::of((new PageRenderer($registry))->render($page));
$isSame = ReadableCopy::fingerprint($storedText) === $fingerprintFromBefore;   // whether somebody has changed it

['page' => $json, 'lost' => $tags] = HtmlImport::from($oldText);               // the other way round
```

For add-ons, the CMS can also give an `OutputProvider`, which finds their PHP, and a function that is told if it fails:

```php
$html = (new PageRenderer($registry, $links, $outputs, $onError))->render($page);
```

`$page->types()` lists the elements that visitors see. The `styles` and `scripts` of their definitions are the names of the files that the CMS has to load. `bootstrap` holds the names of Bootstrap's scripts, such as `collapse`. The CMS brings those itself: Joomla has them already, and WordPress does not.

## AI access

```php
// Sign-in. $connections implements OAuth\Connections, and $secret is a long random text of the website.
$sign       = new AuthorizationServer(new Addresses($baseAddress), $connections, $secret, time());
$connection = $sign->authenticate($request);             // null: answer with $sign->challenge($request)

// $pages implements PageStore for the user of the connection.
$tools    = new Tools($registry, $pages, $connection->access, $renderer);
$response = (new Server($tools, $name, $version))->handle($request);
```

To let assistants make elements, give an `ElementStore` for the user as the last argument of `Tools`. It keeps an approved version and a draft of each `CustomElement`. The CMS adds the approved ones to the registry, loads their `style` and `script` on pages that use them, and offers people a way to approve drafts.

`PageStore` must check the permissions of the user, and save through `$reader->read()`. The CMS also has to check on every request that AI access is on, that the address uses https, and that the user may still use it. For Joomla, see `joomla/component/administrator/src/Ai/` and [decision 0009](../docs/decisions/0009-ai-access.md).

## Editor

```ts
import { createEditor } from './editor/src/index';

await createEditor(container, { page, schema, host });
```

- `page` comes from `$reader->readStored($json)->toJson()`.
- `schema` comes from `(new EditorSchema($registry, $translate))->toArray()`. The editor knows no element by itself.
- `isUnsaved` says that the page is not stored yet, for example because it comes from `HtmlImport`.
- `design` is optional: `{ design: $design->toArray(), css: $design->css() }`. If the user may change it, `host.saveDesign()` must exist. What it gets must go through `Design::fromJson()`.
- `unavailable` is optional: the ids of `$page->unavailable()`, which the editor must not change.
- `host` is what the CMS provides: texts, saving, choosing files (`media`), custom fields (`fields`), menus (`navigation`), search, login and languages (`tools`), the style sheets of the website, and closing. For a part of a page, such as a header, the style sheets can come with a real page around it (`around`). See `editor/src/host.ts`. For Joomla, it is in `joomla/editor/`.

What the editor sends to `host.save()` must go through `$reader->read()`, like any other input.

See [docs/element-definitions.md](../docs/element-definitions.md) for how to write an element.
