# 3. Elements and their templates are data

- **Date:** 29 December 2026
- **Status:** accepted

## Context

Milestone 2.0b lets AI assistants create elements. Their templates must not run code, read files or output anything unescaped. The editor (TypeScript) and the public page (PHP) must also produce the same HTML.

## Decision

- An element is one JSON file. Its template is a small JSON structure of tags, classes and settings. See [element-definitions.md](../element-definitions.md).
- The six built-in elements use the same system. None of them has its own PHP class.
- Migrations are data too, made of five kinds of steps.

| Alternative | Why not |
|---|---|
| Twig (BSD-3) | Needs a sandbox to be safe and a second implementation for the editor. It escapes by file type, not by place, and can clash with another Twig version on the same site. |
| Mustache | The template is text, so an address or class name can end up unescaped in the wrong place. |
| PHP templates | Whoever can create an element can run code on the server. |

## How pages are checked

- `PageReader::read()` is for saving. It refuses anything unknown or invalid and lists all problems at once.
- `PageReader::readStored()` is for showing and opening saved pages. If an element's add-on is missing or older, the element is kept unchanged but not shown, and the rest of the page works.
- Defaults are written into the saved page, so a later change of a default does not change existing pages.
- The top level of a page holds only sections.
- Rich text with tags or attributes that are not allowed is refused on saving. It is also cleaned every time it is shown.

## Consequences

- The template language has no loops yet. Milestone 2.0c adds lists.
- The editor needs its own small renderer for templates in 1.4. The sample pages in `tests/fixtures/pages/` test both.
- Titles and descriptions in definitions are English. The editor must look up a translation first, for example with a key made from type and setting name, and use the English text otherwise.
