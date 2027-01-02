# How to make an element

An element is data: settings that the user fills in, a template that turns them into HTML, and CSS. There is no PHP and no free HTML.

1. Look at `list_elements` first. Often, an existing element or a few of them in a row are enough. Make a new one if the user needs something that repeats, has its own settings, or needs its own look.
2. Try it with `preview_custom_element`. It checks everything, saves nothing, and tells you what is wrong. Correct one mistake after the other.
3. Save it with `create_custom_element`. It is a draft now, and cannot be used on pages.
4. Give the user the `reviewUrl` and ask them to approve it. After that, it is in `list_elements`, and you can use it like every other element.

## A complete example

These are the arguments for `create_custom_element`. The type becomes `custom/price-list`.

```json
{
  "name": "price-list",
  "title": "Price list",
  "description": "Names with prices, for menus or services. One entry can be highlighted.",
  "groups": [
    { "name": "design", "title": "Design" }
  ],
  "settings": [
    {
      "name": "heading",
      "type": "text",
      "title": "Heading",
      "description": "Shown above the list. Leave it empty for none.",
      "maxLength": 200,
      "default": "",
      "example": "Our prices"
    },
    {
      "name": "items",
      "type": "list",
      "title": "Entries",
      "description": "What is offered, from top to bottom.",
      "maxItems": 50,
      "item": {
        "title": "Entry",
        "settings": [
          {
            "name": "name",
            "type": "text",
            "title": "Name",
            "description": "What is offered.",
            "maxLength": 200,
            "default": ""
          },
          {
            "name": "price",
            "type": "text",
            "title": "Price",
            "description": "With the currency, for example € 12.",
            "maxLength": 40,
            "default": ""
          },
          {
            "name": "details",
            "type": "richText",
            "title": "Details",
            "description": "More about it. Can be empty.",
            "maxLength": 2000,
            "default": ""
          },
          {
            "name": "highlight",
            "type": "boolean",
            "title": "Highlight",
            "description": "Shows this entry in the accent colour.",
            "default": false
          }
        ]
      },
      "default": [],
      "example": [
        { "name": "Haircut", "price": "€ 45", "details": "<p>With washing.</p>", "highlight": true },
        { "name": "Beard", "price": "€ 20" }
      ]
    },
    {
      "name": "accent",
      "type": "color",
      "title": "Accent colour",
      "description": "For highlighted entries. Leave it empty for the colour of the text.",
      "group": "design",
      "default": "",
      "example": "#0b6b61"
    },
    {
      "name": "columns",
      "type": "integer",
      "title": "Columns",
      "description": "How many entries are next to each other.",
      "group": "design",
      "min": 1,
      "max": 3,
      "responsive": true,
      "default": { "base": 1 },
      "example": { "base": 1, "md": 2 }
    }
  ],
  "template": {
    "tag": "div",
    "if": { "setting": "items" },
    "classes": ["custom-price-list"],
    "variables": {
      "--custom-price-list-accent": { "setting": "accent" },
      "--custom-price-list-columns": { "setting": "columns" }
    },
    "content": [
      {
        "tag": "h2",
        "if": { "setting": "heading" },
        "classes": ["h3"],
        "content": [
          { "text": "heading" }
        ]
      },
      {
        "tag": "ul",
        "classes": ["custom-price-list-items", "list-unstyled"],
        "content": [
          {
            "each": "items",
            "content": [
              {
                "tag": "li",
                "classes": [
                  "custom-price-list-item",
                  { "setting": "highlight", "map": { "true": "is-highlighted", "false": "" } }
                ],
                "content": [
                  { "tag": "strong", "content": [
  { "text": "name" }
] },
                  { "tag": "span", "if": { "setting": "price" }, "content": [
  { "text": "price" }
] },
                  { "tag": "div", "if": { "setting": "details" }, "content": [
  { "richText": "details" }
] }
                ]
              }
            ]
          }
        ]
      }
    ]
  },
  "css": ".custom-price-list-items {\n  display: grid;\n  gap: 1rem;\n  grid-template-columns: repeat(var(--custom-price-list-columns), 1fr);\n}\n.custom-price-list-item {\n  display: flex;\n  flex-wrap: wrap;\n  gap: 0 1rem;\n  justify-content: space-between;\n}\n.custom-price-list-item > div {\n  flex-basis: 100%;\n}\n.custom-price-list-item.is-highlighted {\n  border-left: 4px solid var(--custom-price-list-accent, currentcolor);\n  padding-left: 0.75rem;\n}\n@media (min-width: 768px) {\n  .custom-price-list-items {\n    grid-template-columns: repeat(var(--custom-price-list-columns-md), 1fr);\n  }\n}"
}
```

## Settings

`settings` and `groups` are lists, and the user sees them in this order. Put what matters most first.

The `name` is camelCase. Every setting needs `name`, `type`, `title`, `description` and `default`. The user reads `title` and `description` in the editor, so write them in plain language.

| `type` | Also needed | Value |
|---|---|---|
| `text` | `maxLength` | One line of plain text |
| `richText` | `maxLength` | Paragraphs, headings, lists, links, bold and italic as HTML |
| `integer` | `min`, `max` | Whole number |
| `boolean` | | `true` or `false` |
| `choice` | `options`: a list of `{"value": "left", "title": "Left"}` | One of the values. Letters, digits, `-` and `_` |
| `link` | | `{"url": "/contact", "newTab": false}` |
| `color` | | `"#0b6b61"`, a global colour such as `"global:brand"`, or `""` for the colour of the website |
| `image` | | `{"src": "images/photo.jpg", "width": 1200, "height": 800}`. Without the size if you do not know it, and `{"src": ""}` for none |
| `file` | `accept`: `video` or `captions` | `{"src": "images/film.mp4"}`, only from the website itself |
| `icon` | | The name of an icon, such as `"telephone"`, or `""` for none. `list_elements` for `icon` tells you all names |
| `list` | `item` with `title` and `settings` (a list again), and `maxItems` | A list of objects. Up to three lists inside each other |

Optional for every setting:

- `example`: a good value. Previews use it, and other assistants learn from it.
- `group`: the name of one of the `groups` of the element.
- `if`: shows the setting in the editor only if another one is on: `{"setting": "showButton"}`.
- `responsive`: `true` for a value per screen size: `{"base": 1, "md": 3}`. The sizes are `base`, `sm`, `md`, `lg`, `xl` and `xxl`. Not for lists.
- `control`: `buttons` for a choice, or `slider` for a number.

Do not make settings for spacing around the element, its background, border, shadow or visibility. Every element has these already, as "styles".

An image also needs a `text` setting for its alternative text. Do not invent addresses of files in `default` or `example`: leave them empty.

## Template

One tag holds everything else. Each part of `content` is one of these:

| Part | Meaning |
|---|---|
| `{"tag": "div", "classes": [], "attributes": {}, "variables": {}, "content": []}` | A tag |
| `{"tag": {"setting": "level", "map": {"2": "h2", "3": "h3"}}}` | A tag that depends on a choice |
| `{"tag": "a", "link": "button", "content": []}` | A link. `link` is the name of a `link` setting. |
| `{"tag": "img", "source": "photo", "attributes": {"alt": {"setting": "photoAlt"}}}` | An image. `source` is the name of an `image` setting. It is left out if there is no image. `alt` is required, and `""` only for decoration. |
| `{"tag": "video", "source": "film", "poster": "photo", "attributes": {"controls": true}}` | A video. `source` is the name of a `file` setting, and `controls` is required. It can only contain `track`, which has the captions as its `source`. |
| `{"text": "title"}` | A text or number, escaped |
| `{"richText": "content"}` | Formatted text. Only directly inside a tag for blocks, such as `div`, `li` or `blockquote` |
| `{"icon": "symbol"}` | An icon from an `icon` setting, in the size and colour of the text around it. Screen readers skip it, so add a text if it says something. |
| `{"slot": "children"}` | The elements inside this one, exactly once, if `children` is not empty |
| `{"each": "items", "content": []}` | Repeats the content for every entry of a list. Inside, use the settings of the entry. |

`"if": {"setting": "title"}` on any part leaves it out if the setting is empty or off. `{"setting": "title", "empty": true}` is the opposite. `"is": "left"` and `"isNot": "left"` compare. In a list of conditions, all must apply. `{"any": [{"setting": "a"}, {"setting": "b"}]}` applies if one of them does. Inside `each`, `{"position": "first"}` applies to the first entry, and `{"position": "later"}` to all others.

Fixed text is not possible, because nobody could change or translate it. Use a setting with a default.

**Tags:** div, section, article, aside, header, footer, nav, blockquote, figure, figcaption, li, dd, details, p, h1, h2, h3, h4, h5, h6, span, strong, em, small, cite, ul, ol, dl, dt, a, button, label, input, summary, hr, br, img, video, track, table, caption, thead, tbody, tr, th, td.

**Classes:** a text, or `{"setting": "size", "map": {"small": "btn-sm", "*": ""}}`, or `{"setting": "color", "class": "text-{value}"}`. For a responsive setting, write `{infix}` where the screen size belongs: `"col{infix}-{value}"`. The classes of Bootstrap 5.3 are available, but not its JavaScript. Your own classes start with `custom-` and the name of the element.

**Attributes:** `title`, `lang`, `dir`, `role`, `aria-…`, and `data-…` if the name starts with `data-custom-` and the name of the element. The value is a fixed text, `{"setting": "tone"}`, or a setting with a `map`. `hidden`, `disabled`, `checked`, `open`, `loop` and `muted` take `true` or a boolean setting. An `img` can have `"loading": "lazy"`, and a `th` `"scope": "col"` or `"row"`. `"id": {"id": "panel"}` makes an id that is unique on the page, and `"aria-controls": {"id": "panel"}` points to it.

**Variables** hand colours, numbers and choices to the CSS: `"--custom-price-list-gap": {"setting": "gap", "unit": "px"}`. A responsive setting gives one more variable for each larger size: `…-sm`, `-md`, `-lg`, `-xl` and `-xxl`. An empty colour gives none, so write `var(--name, currentcolor)`. A global colour arrives as another variable, which works the same.

**Elements inside:** `"children": ["@content"]` allows all content elements in the slot. `"children": ["custom/tab"]` allows only that one. An element that only makes sense inside another gets `"group": "layout"`.

## CSS

- Every selector starts with a class of the element: `.custom-price-list` or `.custom-price-list-item`. After `+` or `~`, there must be one again.
- `@media`, `@supports`, `@container` and `@keyframes` are allowed. The name of an animation starts like the classes.
- Nothing can be loaded: no `url()`, no `@import`, no `@font-face`. Nested rules, backslashes and `<` are refused.
- Let the website decide about fonts and text colours. Use `rem`, `currentcolor` and the variables of Bootstrap, such as `var(--bs-border-color)`.
- Respect `prefers-reduced-motion` if something moves.

## Accessibility

Aim for WCAG 2.2 AA: real headings and lists, enough contrast, and nothing that only colour tells. To open and close something without JavaScript, use `details` and `summary`. Everything must make sense without CSS.

## JavaScript

Only use `script` if there is no other way, and tell the user why. It needs a permission of its own, and the person who approves the element has to read it. It runs as a module on every page with the element, once, when the page is complete. There can be several of the element: `document.querySelectorAll('.custom-price-list')`. It does not run in the editor. `input` is only possible with a script.

## Changing an element

`change_custom_element` only needs what changes. If the element is approved, visitors keep the approved version until the user approves the change.

Do not think about versions. The website raises them. But if you rename or remove a setting, or allow less than before, tell it in `migration` what happens to the values on existing pages:

| Step | Effect |
|---|---|
| `{"op": "rename", "setting": "a", "to": "b"}` | Renames a setting |
| `{"op": "remove", "setting": "a"}` | Removes it, and what users have written in it |
| `{"op": "map", "setting": "a", "values": {"red": "danger"}}` | Replaces values |
| `{"op": "responsive", "setting": "a"}` | `5` becomes `{"base": 5}` |
| `{"op": "set", "setting": "a", "value": 1}` | Fills it in if it is missing |
| `{"op": "each", "setting": "items", "steps": []}` | Runs steps on every entry of a list |

`migration` always describes the whole way from the approved version. The website tries it out and refuses a change that would lose something. A new setting needs no step, because pages get its default.
