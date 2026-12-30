# 10. How add-ons work

- **Date:** 30 December 2026
- **Status:** accepted. It carries out [decision 0004](0004-add-ons-are-joomla-plugins.md).

## Decision

- **A plugin needs no PHP.** We read the folder `elements` of every enabled plugin in the group `sfpagebuilder`. The plugin itself is not started for that. This is the simplest way for authors, and a plugin with faulty PHP cannot stop anything.
- **The template always makes the HTML.** PHP can change the settings before (`prepare`) and add to the result after (`finish`). So the preview in the editor still shows what visitors get, except for what the PHP adds. The FAQ uses this for readable anchors and for data for search engines.
- **PHP runs only when its element is shown.** The shared code asks an `OutputProvider` for it. In Joomla, that is `AddOns`, which starts the plugin.
- **Definitions name files, not places.** `"styles": ["faq.css"]` works in every CMS. In Joomla, the files are in `media/plg_sfpagebuilder_<name>`, so templates can replace them.
- **If two add-ons bring the same type, the one that was installed first keeps it.** A new add-on cannot take over an element that pages already use.

## New in definitions

Lists inside lists, colours, groups, settings that depend on others, loops, unique ids, CSS variables, `button`, `input`, `label` and `details`, and files. See [element-definitions.md](../element-definitions.md).

`schemaVersion` stays 1, and no built-in element has changed. Entries of lists have no id of their own. Ids in the HTML use the position instead.

## When something is wrong

| Case | Result |
|---|---|
| Mistake in a definition | Only this element is missing |
| The PHP throws | The template is shown without it |
| The element no longer fits what is saved, for example without a migration | Only this element is set aside. It is kept and returns with a correct version. |

The last case was not planned. Before, the whole page would have counted as damaged. It applies only to add-ons: a built-in element that does not fit is still an error.

Administrators who can manage plugins see mistakes in the page list. For this, the PHP of every add-on is tried out with example settings. Mistakes that depend on the content appear in the settings of the page.

## Security

- Add-ons with PHP can do everything, like every Joomla extension. Only administrators can install them.
- Templates still cannot output anything unescaped, run code or ask for passwords. Values in CSS variables are checked again when they are written.
- Formatted text in lists goes through the site's text filter, as elsewhere.

## For 2.0b

Elements made by AI use the same definitions, but must not get everything. To be decided there: `assets`, `data-bs-*` attributes (they start Bootstrap's scripts), and `input`.
