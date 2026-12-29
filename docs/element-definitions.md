# Element definitions

An element is one JSON file. It needs no PHP. The page reader, the renderer, the JSON Schema, the editor and the MCP server for AI apps all read this file.

- Our own elements: `packages/elements/definitions/`
- A complete example of an element from outside, with migrations: `tests/fixtures/addon/notice.json`

A mistake in a definition is refused with a message that says where it is.

## The file

| Key | Meaning |
|---|---|
| `type` | `heading` for our own elements. Everyone else uses a vendor name: `vendor/faq`. |
| `version` | Starts at 1. Raise it when the settings or their defaults change, and add a migration. |
| `title`, `description` | English text for people and AI assistants. Both are required. |
| `group` | `content` for elements that go in a section or column. `layout` for sections, rows and columns. |
| `children` | Types it may contain. `"@content"` allows the whole content group. `[]` allows none. |
| `settings` | See below. |
| `template` | See below. |
| `migrations` | Needed from version 2. |

AI apps choose elements and settings by their `description` and learn from `example`. Say what something is for, not only what it is.

## Settings

Names are camelCase. Every setting has `type`, `title`, `description` and `default`. It may have `responsive`, `control` and `example`.

| `type` | Extra keys | Value |
|---|---|---|
| `text` | `maxLength` | One line of plain text |
| `richText` | `maxLength` | Simple HTML. The allowed tags are in `RichText::ALLOWED`. It is saved with one fixed structure: no block inside another block or inside formatting. |
| `integer` | `min`, `max` | Whole number |
| `boolean` | | `true` or `false` |
| `choice` | `options` with `value` and `title` | One of the values |
| `link` | | `{"url": "/contact", "newTab": false}` |

With `"responsive": true` the value is an object: `{"base": 12, "md": 6}`. `base` is required. The other sizes are `sm`, `md`, `lg`, `xl` and `xxl`, and a value applies from its size upwards.

## Template

A template is one tag that contains everything else.

| Part | Meaning |
|---|---|
| `{"tag": "div", "classes": [], "attributes": {}, "content": []}` | A tag from the fixed list in `TemplateChecker::TAGS` |
| `{"tag": {"setting": "level", "map": {"1": "h1", "2": "h2"}}}` | The tag depends on a setting |
| `{"tag": "a", "link": "link"}` | A link. It fills in the address, target and rel from a `link` setting. |
| `{"text": "title"}` | A text or integer setting, escaped |
| `{"richText": "content"}` | A rich text setting, cleaned |
| `{"slot": "children"}` | The elements inside this one |
| `"if": {"setting": "title"}` | Only if the setting is not empty or is on. Also `"is": value` and `"isNot": value`. |

Classes:

| Entry | Result |
|---|---|
| `"btn"` | Always `btn` |
| `{"setting": "color", "class": "btn-{value}"}` | `btn-primary` |
| `{"setting": "span", "class": "col{infix}-{value}"}` | For a responsive setting: `col-12 col-md-6` |
| `{"setting": "size", "map": {"small": "btn-sm", "*": ""}}` | One class for each value. `*` is every other value, and an empty text is no class. |
| `"omitBase": "start"` | Leaves out the class if the value for `base` is this one, because Bootstrap already does that |

Attributes may be `title`, `lang`, `dir`, `role` and `aria-*`. An empty attribute is left out.

## Migrations

One entry for each older version. Steps run in order:

| Step | Effect |
|---|---|
| `{"op": "rename", "setting": "a", "to": "b"}` | Renames a setting |
| `{"op": "remove", "setting": "a"}` | Removes it |
| `{"op": "map", "setting": "a", "values": {"red": "danger"}}` | Replaces values |
| `{"op": "responsive", "setting": "a"}` | `5` becomes `{"base": 5}` |
| `{"op": "set", "setting": "a", "value": 1}` | Fills it in if it is missing. Use this when a default changes. |

## Translations

The texts in a definition are English. In Joomla, a language file can translate them. The key consists of the type, the place and the name: `COM_SFPAGEBUILDER_ELEMENT_HEADING_TITLE`, `COM_SFPAGEBUILDER_ELEMENT_HEADING_SETTINGS_LEVEL_DESCRIPTION`, `COM_SFPAGEBUILDER_ELEMENT_HEADING_SETTINGS_LEVEL_OPTIONS_1`. For `vendor/faq`, it starts with `COM_SFPAGEBUILDER_ELEMENT_VENDOR_FAQ_`.

## Rules for anything that reads templates

The editor preview (`packages/editor/src/template.ts`) must give the same HTML as `TemplateRenderer.php`:

- Elements next to each other are separated by one line break. An element that renders nothing is left out completely.
- `class` comes first, then `attributes` in their order, then `href`, `target` and `rel`.
- A class is not repeated.
