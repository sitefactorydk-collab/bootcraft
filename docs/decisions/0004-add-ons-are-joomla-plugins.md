# 4. Add-ons are installed as Joomla plugins

- **Date:** 29 December 2026
- **Status:** accepted, built in milestone 2.0c

## Context

The project owner wants add-ons to be installable as plugins, as with SP Page Builder. His own plugin "Example FAQ" serves as the example of what an add-on must be able to do.

## Decision

- An add-on is a normal Joomla plugin in the group `sfpagebuilder`. It is installed, updated, enabled and disabled in Joomla.
- It brings one or more element definitions, the same JSON files that our own elements use. The shared code only receives folders with definitions, so WordPress plugins can do the same later.
- Types from add-ons need a vendor name (`example/faq`). An add-on can therefore never replace a built-in element or clash with a future one.
- An add-on may also bring PHP for its output, for things a template cannot do. This is safe to allow, because only administrators can install plugins. Elements made through the MCP server (2.0b) can never contain PHP.

## Already in place since 1.2

- Vendor names, and `Registry::addDirectory()` for definitions from any folder.
- Pages keep working, and keep their content, when an add-on is missing.
- Elements from add-ons appear in the JSON Schema by themselves.

## What the FAQ example needs that does not exist yet

| Need | Used for |
|---|---|
| Lists in settings, also inside each other, and loops in templates | Categories with questions |
| Colour setting, and settings as CSS variables | Accent colour, number of columns |
| Unique ids in the HTML | Buttons that open answers |
| CSS and JavaScript files, loaded only on pages that use the element | Search and open/close |
| Groups of settings, and settings shown only if another one is on | A clear settings panel |
| PHP for the output | FAQPage data for search engines, readable anchors |

These add to the page format and do not change it, so pages saved before 2.0c keep working.
