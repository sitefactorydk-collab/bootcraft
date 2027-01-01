# 24. Languages, export and import

- **Date:** 2 January 2027
- **Status:** accepted

## Export and import: one ZIP with JSON and media

| Way | For | Against |
|---|---|---|
| **A ZIP with one list, the pages as JSON, and the media (chosen)** | One file with everything. Files of any size. WordPress can read it (5.2) | Has to be checked strictly. Needs PHP's extension `zip` |
| One JSON file with the media inside | No ZIP | A third larger, and everything must fit into the memory at once |
| JSON with the addresses of the media | Small | Images are missing, or load from the old website |
| A Joomla package | Joomla can install it | Packages can run PHP, so files from others could never be accepted. Useless for WordPress |
| Directly between two websites | No file | Both must reach each other and need keys. Nothing to keep or share |

The format is in [export-format.md](../export-format.md).

**Decided by the project owner on 1 January 2027:**

- Only pages and saved sections are exported. The six page templates are on every website already, and an exported page serves as a template.
- What happens to global colours and fonts is chosen at each import. The original look is preselected.

## How an import works

- **It only adds.** Nothing is replaced, and pages arrive unpublished.
- **Everything is checked before the first thing is written.** If something goes wrong after that, pages, sections and files are removed again.
- **The same ways as always:** `PageModel`, `LibraryModel`, `DesignModel`, `ElementRepository` and Joomla's media manager. So every check and permission applies, also Joomla's text filters and rules for files. There is no new permission.
- **Nothing of the ZIP is unpacked by its name.** Names from the ZIP never become paths. The address decides the place, and `MediaFiles` only knows the folders of the media manager.
- **One refused file stops the import.** A page without its images would not look the same, and nobody might notice.
- **Custom elements become drafts**, and no page is imported before somebody has approved them. A page with an unknown element would hold content that nobody has checked.

## How an export works

- `References` goes through the settings by their types. So it finds files, links, colours and fonts in every element, also in those of add-ons and in raw HTML.
- Only files in the folders of the media manager are exported, and only with its file types. Otherwise, somebody who may edit a page could enter `configuration.php` as an image and download it.
- It needs the permission to edit the page, and access to the media manager for the files.
- Links to other places on the website are listed on both screens, because nobody can know where they should lead on the other one.

## Languages: Joomla's own associations

- Pages use Joomla's table `#__associations`, its tab in the form, its language switcher, its links for search engines and its screen "Multilingual Associations". There is nothing of our own.
- The form has a simple list for each language instead of Joomla's window for choosing. It works by keyboard, and Joomla's screen supports it.
- **"Save as Copy" copies the content, too.** Without it, nobody could start a translation. It is also what Joomla's button "Copy Reference to Target" uses.
- A visitor only gets addresses of translations that are published and that he or she may see.

## Worth knowing

- `Associations::getAssociations()` accepts several ids only in Joomla 6. In 5.4, it silently uses the number 1. So the list has a query of its own.
- Joomla's screen always sorts by a column `ordering`, and fails without it.
- Joomla's script for associations expects its own window for choosing, and breaks with a simple list when the language changes. So the form hides the fields with `showon` instead.

## Not included

- Layouts of articles and modules. Their sections can go through the library.
- Menu items, access levels and dates. They belong to one website.
- Export and import for AI apps, and on the command line.
- Own page templates in the library.
