# Element definitions

An element is one JSON file. It needs no PHP. To bring your own elements to a Joomla site, start with [add-ons.md](add-ons.md). The page reader, the renderer, the JSON Schema, the editor and the MCP server for AI apps all read this file.

- Our own elements: `packages/elements/definitions/`
- Elements from outside: `tests/fixtures/addon/notice.json` with migrations, `tests/fixtures/addon/steps.json` with lists, and the FAQ in `examples/joomla/plg_bootcraft_examplefaq/elements/faq.json`

- Elements that are made on the website, for example by an AI app: they follow stricter rules, see [decision 0011](decisions/0011-custom-elements.md). What AI apps read about them is in `packages/mcp/resources/element-guide.md`. A change to this page often needs one there, too.

A mistake in a definition is refused with a message that says where it is.

## The file

| Key | Meaning |
|---|---|
| `type` | `heading` for our own elements. Everyone else uses a vendor name: `vendor/faq`. The name `custom` is reserved for elements that are made on the website. |
| `version` | Starts at 1. Raise it when the settings or their defaults change, and add a migration. |
| `title`, `description` | English text for people and AI assistants. Both are required. |
| `group` | `content` for elements that go in a section or column. `layout` for sections, rows and columns. |
| `children` | Types it may contain. `"@content"` allows the whole content group. `[]` allows none. |
| `settings` | See below. |
| `template` | See below. |
| `migrations` | Needed from version 2. |
| `groups` | Optional: groups in the settings panel, in order: `{"design": {"title": "Design"}}`. |
| `styles` | Optional: which [styles](#styles) the element can have, for example `["@spacing", "shadow"]`. By default, all of them. |
| `assets` | Optional: CSS and JavaScript files that the element needs: `{"styles": ["faq.css"], "scripts": ["faq.js"]}`. Only names. In Joomla, they are in the folders `css` and `js` of the add-on's media folder, and are loaded only on pages with the element. `"bootstrap": ["collapse"]` asks for scripts of Bootstrap: `alert`, `button`, `carousel`, `collapse`, `dropdown`, `modal`, `offcanvas`, `popover`, `scrollspy`, `tab` or `toast`. In Joomla, they are Joomla's own. |
| `label` | Optional: what the element around it shows of this one, see [Labels](#labels). |

AI apps choose elements and settings by their `description` and learn from `example`. Say what something is for, not only what it is.

## Settings

Names are camelCase. Every setting has `type`, `title`, `description` and `default`. It may have `responsive`, `control`, `example`, `group` and `if`.

| `type` | Extra keys | Value |
|---|---|---|
| `text` | `maxLength` | One line of plain text |
| `richText` | `maxLength` | Simple HTML. The allowed tags are in `RichText::ALLOWED`. It is saved with one fixed structure: no block inside another block or inside formatting. |
| `integer` | `min`, `max` | Whole number |
| `boolean` | | `true` or `false` |
| `choice` | `options` with `value` and `title` | One of the values |
| `link` | | `{"url": "/contact", "newTab": false}` |
| `color` | | `"#0b6b61"`, a global colour of the website such as `"global:brand"`, or `""` for the colour of the site |
| `image` | `sameSite` (optional) | `{"src": "images/photo.jpg", "width": 1200, "height": 800}`. A size of `0` is not known. With `"sameSite": true`, images of other websites are refused. |
| `file` | `accept`: `video` or `captions` | `{"src": "images/film.mp4"}`, always a file of the website itself |
| `embed` | | A video on YouTube or Vimeo, such as `"youtube:M7lc1UVf-VE"` |
| `icon` | | The name of an icon, such as `"telephone"`, or `""`. The names are in `build/icons.txt`. |
| `html` | `maxLength` | Raw HTML. Only our own elements can have it, and users need a permission, see [decision 0015](decisions/0015-raw-html-and-other-content-elements.md). |
| `field` | | The name of a custom field of the CMS, such as `"opening-hours"`, or `""`. Only our own elements can have it, see [decision 0023](decisions/0023-modules-and-custom-fields.md). |
| `menu` | | The name of a menu of the CMS, such as `"mainmenu"`, or `""`. Only our own elements can have it, see [decision 0026](decisions/0026-header-and-footer.md). |
| `list` | `item`, `maxItems` | A list of objects, see below |

With `"responsive": true` the value is an object: `{"base": 12, "md": 6}`. `base` is required. The other sizes are `sm`, `md`, `lg`, `xl` and `xxl`, and a value applies from its size upwards.

`group` puts the setting into one of the `groups` of the element. Settings without a group come first.

`if` hides a setting in the editor while it has no effect: `"if": {"setting": "showSearch"}`. It works like the `if` of templates. The value is kept, and visitors get the same with or without it. It can only ask for settings of the same list.

### Lists

```json
"questions": {
    "type": "list",
    "title": "Questions",
    "description": "The questions, from top to bottom.",
    "maxItems": 100,
    "item": {
        "title": "Question",
        "settings": {
            "question": { "type": "text", "title": "Question", "description": "…", "maxLength": 200, "default": "" }
        }
    },
    "default": []
}
```

`item.title` is what one entry is called: the button says "Add Question". The editor shows the first text setting as the name of each entry. An entry can hold lists, too, up to three inside each other. `maxItems` is 500 at most.

With `"control": "table"`, the editor shows a grid to type in. The entries are then rows with exactly one setting, a list of cells, and each cell has exactly one setting, a text.

## Template

A template is one tag that contains everything else.

| Part | Meaning |
|---|---|
| `{"tag": "div", "classes": [], "attributes": {}, "content": []}` | A tag from the fixed list in `TemplateChecker::TAGS` |
| `{"tag": {"setting": "level", "map": {"1": "h1", "2": "h2"}}}` | The tag depends on a setting |
| `{"tag": "a", "link": "link"}` | A link. It fills in the address, target and rel from a `link` setting. With an `image` setting, it leads to the file, and with an `embed` setting to the page of the video. |
| `{"tag": "img", "source": "photo", "attributes": {"alt": {"setting": "alt"}}}` | An image, with address and size from an `image` setting. `alt` is required, and `""` is only for decoration. |
| `{"tag": "video", "source": "film", "poster": "photo"}` | A video from a `file` setting. `"controls": true` is required, and nothing can play by itself. Inside, only `{"tag": "track", "source": "captions"}` is possible. |
| `{"text": "title"}` | A text or integer setting, escaped. An `embed` setting gives the name of the provider. |
| `{"richText": "content"}` | A rich text setting, cleaned |
| `{"icon": "symbol"}` | An icon, in the size and colour of the text around it. Screen readers skip it, so add a text if it says something. |
| `{"html": "code"}` | An `html` setting, not escaped |
| `{"tag": "div", "field": "price", "fieldLabel": "showLabel"}` | A tag with the value of a custom field, as the CMS makes it. `fieldLabel` is a `boolean` setting. Without a value, the tag is left out. |
| `{"tag": "nav", "menu": "menu"}` | A tag that is left out if the menu has no entries for this visitor |
| `{"menuList": "menu", "submenus": "submenus"}` | The entries of a menu as a list, with buttons for what is below them. `submenus` is a `boolean` setting. |
| `{"tag": "a", "home": true}` | A link to the home page. Only for our own elements. |
| `{"tag": "form", "form": "search"}`, `{"tag": "input", "input": "query"}`, `{"tag": "button", "submit": true}` | A form of the CMS, one of its fields, and the button that sends it. Only for our own elements, like the next three rows, see [decision 0027](decisions/0027-search-languages-login-and-sticky-header.md). |
| `{"tag": "a", "page": "reset"}`, `{"tag": "li", "needs": "reset"}` | A link to a page of the CMS, and a tag that is left out if the website does not have it |
| `{"siteText": "password"}`, `{"siteText": "search", "text": "label"}` | A word from the language files of the CMS. The second one is only used if the setting is empty. |
| `{"languageList": "button", "short": "short"}`, `{"userName": true}` | The languages of the website, and the name of the visitor |
| `{"slot": "children"}` | The elements inside this one |
| `{"slot": "labels"}` | Their labels, see [Labels](#labels). Directly inside `div`, `nav`, `ul` or `ol`. |
| `{"each": "questions", "content": []}` | Repeats the content for every entry of a list. Inside, the settings of the entry can be used, and those around it. If both have the same name, the entry comes first. |
| `"if": {"setting": "title"}` | Only if the setting is not empty or is on. `"empty": true` is the opposite: only if it is empty or off. Also `"is": value` and `"isNot": value`, which cannot stand next to `empty`. In a list of conditions, all must apply. In `{"any": [a, b]}`, one of them is enough. In a loop, `{"position": "first"}` is true for the first entry, and `{"position": "later"}` for all others. |

One tag can have `"styles": true`, see [Styles](#styles).

A template cannot hold fixed text, because nobody could translate or change it. Use a setting with a default.

Classes:

| Entry | Result |
|---|---|
| `"btn"` | Always `btn` |
| `{"setting": "color", "class": "btn-{value}"}` | `btn-primary` |
| `{"setting": "span", "class": "col{infix}-{value}"}` | For a responsive setting: `col-12 col-md-6` |
| `{"setting": "size", "map": {"small": "btn-sm", "*": ""}}` | One class for each value. `*` is every other value, and an empty text is no class. |
| `"omitBase": "start"` | Leaves out the class if the value for `base` is this one, because Bootstrap already does that |

### Attributes

| Attribute | Value |
|---|---|
| `title`, `lang`, `dir`, `role`, `aria-*`, `data-*` | A fixed text, `{"setting": "tone"}`, or a setting with a `map` like that of classes |
| `hidden`, `disabled`, `checked`, `open`, on `video` also `controls`, `loop`, `muted`, `playsinline`, and on `track` `default` | `true`, or `{"setting": "isOpen"}` with a setting that is on or off |
| `id` | `{"id": "answer"}` makes an id that is unique on the page, also in a loop. `{"setting": "anchor"}` takes it from a text, if the text is a valid id. |
| `for`, `aria-controls`, `aria-labelledby`, `aria-describedby` and others that point to an id | `{"id": "answer"}`, with the name of an id in the same loop. Also possible for `data-*`. |
| On `input`: `type`, `placeholder`, `autocomplete`, `inputmode`, `min`, `max`, `step`, `value` | `type` is required: `search`, `text`, `number`, `range` or `checkbox`. `autocomplete` can only be `off`. |

On `img`, `loading` is possible, on `video` `preload`, on `th` `scope` with `col` or `row`, and on `track` `kind`, `srclang` and `label`.

Images, videos and captions without an address are left out, together with their tag.

`tabindex` can be `"0"` or `"-1"`. An id can have a condition: `{"id": "title", "if": {"setting": "title"}}`.

For the scripts of Bootstrap, `data-*` can also be `{"target": "panel"}`, which is the id with `#` in front. `{"target": "group", "of": "parent"}` is an id of the element around this one. Whether it exists there is not checked.

An empty attribute is left out, except `alt`. `button` always gets `type="button"`. Names starting with `data-gjs-` and `data-bootcraft-` belong to the editor.

### Labels

Some elements show a part of themselves in another place: the tab stands above all panels, and not in its own. For that, an element has a second template, `label`. It uses the same settings and ids:

```json
"label": {
    "tag": "button",
    "classes": ["nav-link", { "class": "active", "if": { "current": true } }],
    "attributes": { "data-bs-toggle": "tab", "data-bs-target": { "target": "panel" } },
    "content": [{ "text": "title" }]
}
```

The element around it says where the labels go, with `{"slot": "labels"}`. In an element with a label, these are also possible, in both templates:

| Entry | Meaning |
|---|---|
| `"if": {"current": true}` | Only for the one that is shown first. `false` is for all others. In the editor, it is the one that somebody works on. |
| `{"current": {"true": "true", "false": "false"}}` | The same for the value of an attribute, such as `aria-selected` |
| `{"place": true}` | Its place among the elements next to it, from 0, for `data-*` |

See `tabs.json` and `tab.json`.

### Settings in CSS

`variables` hands settings to the style sheet as CSS variables:

```json
"variables": {
    "--faq-accent": { "setting": "accent" },
    "--faq-gap": { "setting": "gap", "unit": "px" },
    "--faq-columns": { "setting": "columns" }
}
```

It works with colours, numbers and choices. An empty colour gives no variable, and a global one that was deleted has no value, so write `var(--faq-accent, currentcolor)`. A global colour becomes `var(--bootcraft-color-brand)`, so do not expect six digits, neither in CSS nor in JavaScript.

A responsive setting gives one variable for every screen size: `--faq-columns` for the smallest, then `--faq-columns-sm`, `-md`, `-lg`, `-xl` and `-xxl`. Sizes without a value get the one of the next smaller size, so all of them can be used:

```css
.faq { --count: var(--faq-columns); }
@media (min-width: 768px) { .faq { --count: var(--faq-columns-md); } }
```

## Styles

Spacing, text, background, border, shadow and visibility are the same for all elements. You do not need settings for them. They are listed in `packages/elements/resources/styles.json`, and a page stores them apart from the settings:

```json
"styles": { "paddingTop": { "base": 40, "md": 80 }, "textColor": { "base": "global:brand" } }
```

- Every value applies from its screen size upwards. `base` is not required.
- They go to the outermost tag of the template. If another one is better, give it `"styles": true`. Visibility always belongs to the outermost tag.
- The groups are `@spacing`, `@typography`, `@background`, `@border`, `@shadow` and `@visibility`. If a later version of an element allows fewer, pages stay usable, and the others are left out.
- They need no migration. Their rules belong to the version of the page format.

See [decision 0013](decisions/0013-styles.md).

## Migrations

One entry for each older version. Steps run in order:

| Step | Effect |
|---|---|
| `{"op": "rename", "setting": "a", "to": "b"}` | Renames a setting |
| `{"op": "remove", "setting": "a"}` | Removes it |
| `{"op": "map", "setting": "a", "values": {"red": "danger"}}` | Replaces values |
| `{"op": "responsive", "setting": "a"}` | `5` becomes `{"base": 5}` |
| `{"op": "set", "setting": "a", "value": 1}` | Fills it in if it is missing. Use this when a default changes. |
| `{"op": "each", "setting": "questions", "steps": []}` | Runs steps on every entry of a list |

## Translations

The texts in a definition are English. In Joomla, a language file can translate them. For our own elements, `composer texts` writes all keys into the English language file, see [Translate Bootcraft](translating.md). The key consists of the type, the place and the name: `COM_BOOTCRAFT_ELEMENT_HEADING_TITLE`, `COM_BOOTCRAFT_ELEMENT_HEADING_SETTINGS_LEVEL_DESCRIPTION`, `COM_BOOTCRAFT_ELEMENT_HEADING_SETTINGS_LEVEL_OPTIONS_1`. For `vendor/faq`, it starts with `COM_BOOTCRAFT_ELEMENT_VENDOR_FAQ_`. Groups and lists follow the same pattern: `…_GROUPS_DESIGN_TITLE`, `…_SETTINGS_QUESTIONS_ITEM_TITLE`, `…_SETTINGS_QUESTIONS_ITEM_SETTINGS_ANSWER_TITLE`.

## Rules for anything that reads templates

The editor preview (`packages/editor/src/template.ts`) must give the same HTML as `TemplateRenderer.php`:

- Elements next to each other are separated by one line break. An element that renders nothing is left out completely.
- The classes of the styles come after those of the template: `bootcraft-style-<id>` on the tag that gets them, and `bootcraft-outer-<id>` on the outermost one.
- `class` comes first, then `type="button"`, then `attributes` in their order, then `style`, `href`, `target` and `rel`.
- Nothing separates what a loop repeats, or labels.
- Ids are `bootcraft-<id of the element>-<name>`, followed by the position in every loop around it: `bootcraft-a1b2c3-answer-0-2`.
- `src`, `width`, `height` and `poster` come last.
- The address of a file goes through `MediaResolver` in PHP and `MediaLibrary.url()` in the editor.
- A class is not repeated.
- Raw HTML is the exception: the preview shows it in a frame that runs no scripts.
