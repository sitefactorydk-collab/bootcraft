# Shared packages

Code here is used by every CMS. It must not contain Joomla or WordPress classes, functions, constants or globals. It reaches the CMS only through interfaces. `tests/Architecture/SharedCodeTest.php` checks this: it accepts only PHP itself and these packages.

| Package | Contents | May use |
|---|---|---|
| `elements/` | Element definitions, page format, validation, migrations, JSON Schema | PHP only |
| `renderer/` | Turns a page into Bootstrap 5.3 HTML | `elements/` |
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

`$links` is optional and implements `LinkResolver`, so the CMS can turn stored addresses into readable ones.

## Editor

```ts
import { createEditor } from './editor/src/index';

await createEditor(container, { page, schema, host });
```

- `page` comes from `$reader->readStored($json)->toJson()`.
- `schema` comes from `(new EditorSchema($registry, $translate))->toArray()`. The editor knows no element by itself.
- `host` is what the CMS provides: texts, saving, the style sheets of the website, and closing. See `editor/src/host.ts`. For Joomla, it is in `joomla/editor/`.

What the editor sends to `host.save()` must go through `$reader->read()`, like any other input.

See [docs/element-definitions.md](../docs/element-definitions.md) for how to write an element.
