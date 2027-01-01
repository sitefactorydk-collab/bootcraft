# 22. The editor in Joomla articles

- **Date:** 1 January 2027
- **Status:** accepted

## The layout in our own table, and a readable copy in the article

`#__bootcraft_articles` holds the layout as JSON, in the same format as pages. The article itself gets a readable copy of it as its normal text: headings, paragraphs, lists, tables, images and links, without any layout.

| Alternative | Why not |
|---|---|
| JSON hidden inside the text of the article | Whoever may edit the source of the text could change the layout without our checks, also raw HTML. Every list and feed would carry it |
| A placeholder such as `{bootcraft 12}` | Lists, feeds and search would show the placeholder, and nothing is left without Bootcraft |
| Only the finished HTML | Our JSON is the page (project rule 1). Older articles could not be migrated. Closed accordions and modals could not be read without scripts |
| A custom field | The text of the article would be empty |

**Decided by the project owner on 1 January 2027:** what lists show before "Read more" is the beginning of the layout, up to and including the first paragraph. Nobody has to write an intro. A paragraph of fewer than four words does not count, unless there is no longer one.

## Who does what

- **`ReadableCopy`** (shared, no CMS code) makes the copy from the HTML that visitors would get, so it works with every element, also those of add-ons. It writes the result from scratch with a list of allowed tags. What is closed at first is open in it. Addresses stay as they are stored, and Joomla resolves them as in any article.
- **Joomla's own article model saves the article**, with the copy as its text. So search, workflows, versions and everything that listens to it work. `ArticleModel` must hand over the tags and what plugins have stored: **Joomla deletes the tags and the schema.org data of an article if they are missing when it is saved.**
- **The plugin `plg_system_bootcraft`** replaces the text on the page of the article only. Lists, feeds, search, modules and web services read the copy. It also puts the buttons into the form. It is a system plugin, because Joomla does not load content plugins for pages from its cache, and Bootstrap's CSS is decided for each page.
- **The editor is the same.** `EditableContent` is what it needs from a page or an article, and `EditorTasks` are the tasks that it calls.

## The text and the layout belong together

The layout remembers a fingerprint of the text: words, headings, formatting, and addresses of links and images, but not spaces, line breaks and paragraphs, which text editors change by themselves.

- **If the text says something else, visitors see the text.** This happens after a change by a web service, an import, or while Bootcraft was switched off. The layout is kept, and the editor asks what to start with.
- **If Joomla brings back an older version of an article**, its text has the fingerprint of an older layout, which is among our own versions. Visitors get that one. In Joomla 5.4, this happens without any event, so nothing else would work.
- The revision that the editor sends back contains the fingerprint, so a changed text is a conflict like a changed layout.
- **"Use the normal text editor"** switches the layout off and keeps it.

## Permissions

- Whoever may edit the article and may open Bootcraft (`core.manage`) can use the editor. There is no new permission.
- Raw HTML needs its permission, as on pages. A copy of an article gets the layout only if the user could save everything in it. Otherwise, it gets the text, and the user is told.
- Somebody who may only read the intro of an article gets the copy of the intro and nothing of the layout.

## Starting with an existing text

`HtmlImport` (shared) turns it into text, image, table and divider elements. If something has no element, such as a frame or a form, the editor lists it first. Nothing changes for visitors before somebody saves, and Joomla's versions keep the old text.

## Updates

The new plugin is switched on once, when it is installed for the first time. During an update, PHP can keep Joomla's old list of namespaces for some seconds. Every page of the website would show an error, so the plugin registers its namespace itself. `install-cycle.sh` tests it.

## Not included

- The editor on the website itself. The form there locks the text of articles with a layout.
- AI access to articles. An AI app sees pages only.
- Different intros for lists and the page.
- With Joomla's cache on, a newly approved version of a custom element can take until the cache expires to appear in articles. Global colours and fonts, and saved layouts, appear at once.
