# Bootcraft: development plan

The plan has five phases, split into milestones. **Each milestone is worked on in its own chat.** The Git repository and this file carry the work from one chat to the next.

- **Repository:** https://github.com/sitefactorydk-collab/bootcraft
- **Current milestone:** 4.0b

## Status

Use: `Not started`, `In progress`, `Blocked` or `Done`.

| Milestone | Status | Version | Finished |
|---|---|---|---|
| **Phase 1: Proof of concept** | | | |
| 1.1 Repository and empty component | Done | 0.1.0 | 29 December 2026 |
| 1.2 Page format and renderer | Done | 0.2.0 | 29 December 2026 |
| 1.3 Joomla pages and public view | Done | 0.3.0 | 29 December 2026 |
| 1.4 Visual editor | Done | 0.4.2 | 29 December 2026 |
| 1.5 Proof of concept review | Done | 0.5.0 | 29 December 2026 |
| **Phase 2: Usable builder** | | | |
| 2.0a AI access: pages (MCP server) | Done | 0.6.0 | 30 December 2026 |
| 2.0b AI access: new elements | Done | 0.8.1 | 30 December 2026 |
| 2.0c Add-ons as Joomla plugins | Done | 0.7.1 | 30 December 2026 |
| 2.1 Editor interface | Done | 0.9.6 | 30 December 2026 |
| 2.2 Styling and responsive design | Done | 0.10.0 | 30 December 2026 |
| 2.3a Images, videos and media manager | Done | 0.11.1 | 30 December 2026 |
| 2.3b Other content elements | Done | 0.12.0 | 30 December 2026 |
| 2.4 Interactive elements | Done | 0.13.1 | 31 December 2026 |
| 2.5 Revisions, saved sections and templates | Done | 0.14.1 | 31 December 2026 |
| 2.6a Beta: name, updates and security | Done | 0.15.1 | 31 December 2026 |
| 2.6b Beta: guide and accessibility | Done | 0.16.2 | 1 January 2027 |
| 2.6c Beta: release and test | Done | 1.0.0-beta1 | 1 January 2027 |
| **Phase 3: Joomla integration** | | | |
| 3.1 Articles | Done | 1.0.0-beta2 | 1 January 2027 |
| 3.2 Module and custom fields | Done | 1.0.0-beta3 | 1 January 2027 |
| 3.3 Multilingual sites, import and export | Done | 1.0.0-beta4 | 2 January 2027 |
| 3.4 Stable release 1.0 | Done | 1.0.0 | 2 January 2027 |
| **Phase 4: Advanced features** | | | |
| 4.0a Header and footer: screen, positions and menu | Done | 1.1.0 | 2 January 2027 |
| 4.0b Header and footer: more elements and sticky header | In progress | 1.2.0 | |
| 4.1 Dynamic content | Not started | | |
| 4.2 Loops and detail pages | Not started | | |
| 4.3 Form builder | Not started | | |
| 4.4 Popups | Not started | | |
| 4.5 Reusable global components | Not started | | |
| 4.6 SP Page Builder comparison | Not started | | |
| **Phase 5: WordPress** | | | |
| 5.1 WordPress adapter and plugin | Not started | | |
| 5.2 Same features as Joomla | Not started | | |
| 5.3 Theme builder | Not started | | |
| 5.4 WooCommerce and ACF | Not started | | |
| 5.5 Elementor comparison and release | Not started | | |

## How each milestone chat works

### Start

Open a new chat in the project, name it after the milestone, and send:

```text
Work on milestone 1.1 from PLAN.md.
Read the project instructions, PLAN.md, the repository and the latest handover note first.
Then give me a short task list and start.
```

### During

- Stay inside the milestone. Put other ideas under "Later ideas" at the end of this file.
- Commit working code often.
- If the milestone turns out too big, split it here (for example 2.3a and 2.3b) and continue in a new chat.

### Finish

A milestone is done when:

- [ ] Every "Done when" point for it is met.
- [ ] Automated tests pass.
- [ ] The ZIP has been installed and tested on the development site (from milestone 1.1 onwards; for Phase 5, on a WordPress test site).
- [ ] All code is committed and pushed.
- [ ] `README.md` and the status table above are up to date.
- [ ] A handover note is saved as `docs/handovers/<milestone>.md`.

The handover note is one page at most: what was built, what was tested and where, known problems, decisions made, and what the next chat needs to know.

If the project holds copies of `PLAN.md` or `README.md`, replace them with the new versions before starting the next chat.

---

## Phase 1: Proof of concept

**Purpose:** prove that one JSON page format works from the editor all the way to the public page.

### 1.1 Repository and empty component

**Build:** repository structure, licence files, test and build setup, automatic checks on GitHub, and a component with an empty administration screen.

**Done when:**
- One command builds an installable ZIP.
- The ZIP installs, updates and uninstalls cleanly on Joomla 5.4 and 6.
- The Joomla, PHP and database versions of the development site are recorded in the project instructions.

### 1.2 Page format and renderer

**Build:** the JSON format and its validation, element definitions, version migrations, and the PHP renderer for section, row/column, heading, text and button.

**Done when:**
- Sample pages render to correct Bootstrap 5.3 HTML outside Joomla.
- Invalid or unknown content is rejected, and output is escaped, with tests for both.
- One example migration is tested.
- The packages contain no Joomla code, and an automatic check enforces it.
- Every element and setting has a short description, and the definitions can be exported as JSON Schema. The MCP server (2.0a) depends on this.
- An element can be defined by data alone (a definition and a template), without its own PHP class. Elements made by AI (2.0b) depend on this.

### 1.3 Joomla pages and public view

**Needs:** 1.1, 1.2

**Build:** database tables, page list, page settings, permissions, saving and loading, menu item type, and readable URLs.

**Done when:**
- A page can be created, published, unpublished and deleted in the administration.
- A page with test JSON displays correctly through a menu item.
- Permissions and request checks are tested.
- The Bootstrap CSS setting works: automatic, always, never.

### 1.4 Visual editor

**Needs:** 1.2, 1.3

**Build:** full-screen GrapesJS editor, the adapter between GrapesJS and our format, drag and drop, and settings for the five elements.

**Done when:**
- A page can be built, saved, reopened and edited without losing anything.
- The editor preview and the public page match for all sample pages.
- Only our own JSON is stored as the page.

### 1.5 Proof of concept review

**Needs:** 1.1 to 1.4

**Build:** an end-to-end test, a security review, fixes, and a written decision on whether the architecture holds.

**Done when:**
- Create, edit, save and view works on Joomla 5.4 and 6.
- The review in `docs/decisions/` answers three questions: Is GrapesJS still the right choice? Does the page format need changes? Is the shared code really free of Joomla?
- Changes to the page format are made now, before real pages depend on it.

---

## Phase 2: Usable builder

**Purpose:** a builder that a person can use for a real website.

### 2.0a AI access: pages (MCP server)

**Needs:** 1.5

**Why:** AI assistants must be able to use the page builder and all of its elements and add-ons easily, without extra software. This is a core requirement, not an add-on.

**Build:** an MCP server inside the component, so an AI assistant can connect to the site and work with pages. It can list the elements and their settings, and list, read, create, change and preview pages. The tools are generated from the element definitions, so new elements and add-ons work with AI automatically. The shared part contains no Joomla code, so WordPress can use it in Phase 5.

**Done when:**
- An AI assistant can connect to the site and build, change and save a page that then opens correctly in the visual editor.
- A newly added element is available to AI without extra code, and a test proves it.
- AI has exactly the permissions of the user it acts for. Its page JSON goes through the same validation as the editor's.
- AI changes are saved as unpublished drafts unless the user allows publishing. Access is off by default and can be withdrawn.
- A security review covers sign-in, permissions and harmful instructions hidden in page content.

### 2.0b AI access: new elements

**Needs:** 2.0a

**Why:** AI must also be able to create new elements (add-ons) for the page builder easily.

**Build:** MCP tools to create, check, preview, change and remove custom elements. A custom element is data: a definition with settings and controls, a template in a safe template language, and optional CSS. It is not PHP, because uploading PHP would let anyone who misuses the AI connection run code on the server. The tools give the AI the rules, examples and clear error messages it needs. Custom elements can be exported and imported.

**Done when:**
- An AI assistant can create a new element from a description, preview it and use it on a page.
- The new element appears in the visual editor with its settings, and its preview matches the public page.
- Changing an element's settings raises its version, and saved pages keep working.
- Creating elements needs its own permission, which is off by default. A new element is a draft until a user approves it.
- Templates cannot run PHP, read files or output unescaped content. JavaScript needs the custom code permission. Tests and a security review cover this.

### 2.0c Add-ons as Joomla plugins

**Needs:** 1.5. It can be done before 2.0b.

**Why:** anyone must be able to make an add-on and install it as a normal Joomla plugin, as with SP Page Builder. A FAQ is the example. See [decision 0004](docs/decisions/0004-add-ons-are-joomla-plugins.md).

**Build:**
- The plugin group `bootcraft`: each plugin brings one or more elements.
- What such elements need: lists inside lists, colour settings, CSS variables, unique ids, groups of settings, and settings that show only if another one is on.
- CSS and JavaScript files for each element, loaded only on pages that use it.
- Optional PHP for the output, for what a template cannot do.
- An example plugin and a guide for add-on developers.

**Done when:**
- A FAQ with categories, questions, search and FAQPage data works as an add-on plugin, with the same features as the example.
- Its element appears in the editor and in the MCP server without changes to Bootcraft.
- Disabling or uninstalling the plugin does not break pages. The content returns when it is enabled again.
- A faulty add-on is reported to the administrator and does not break other elements or pages.
- The guide is tested by making a new add-on from it.

### 2.1 Editor interface

**Build:** our own layout, element panel with search, layer tree, settings panel, undo/redo, copy and paste, writing directly on the page, keyboard shortcuts, and a warning about unsaved changes.

**Done when:** a new user can build a simple page without help, and all main actions work by keyboard.

### 2.2 Styling and responsive design

**Build:** spacing, colour, typography, background, border and shadow settings, values per screen size, visibility per device, and global colours and fonts.

**Done when:** changing a global colour updates every page that uses it, and styles match in the preview and on the public page at every breakpoint.

### 2.3a Images, videos and media manager

**Why it is split from 2.3b:** these elements need new parts of the page format, the template language and the editor. The others mostly need only definitions. See [decision 0014](docs/decisions/0014-images-and-videos.md).

**Build:** image, gallery, video and background images, with the Joomla media manager.

**Done when:** every element has settings, sample pages and tests. Images can be chosen from the media manager. Videos load nothing from other companies until the visitor agrees.

### 2.3b Other content elements

**Needs:** 2.3a

**Build:** icon, list, divider, spacer, quote, card, alert, badge, table, button group and raw HTML.

**Done when:** every element has settings, sample pages and tests. Raw HTML needs its own permission, which is off by default.

### 2.4 Interactive elements

**Build:** accordion, tabs, carousel, modal, progress bar and counter.

**Done when:** all work by keyboard and with a screen reader, respect reduced motion, and load scripts only on pages that use them. The builder now has 25 elements.

### 2.5 Revisions, saved sections and templates

**Build:** page revisions with restore, page locking, a library of saved sections, and a starter set of our own page templates.

**Done when:** an earlier version can be restored, two people cannot overwrite each other unnoticed, and a saved section can be used on another page.

### 2.6a Beta: name, updates and security

**Why 2.6 is split:** the name appears in the update file, the guide and every translation, so it comes first. The release comes last.

**Build:** the final name "Bootcraft" ([decision 0019](docs/decisions/0019-name.md)), also in the technical names, Joomla update server ([decision 0018](docs/decisions/0018-update-server.md)), security contact, the decision about AI access ([decision 0009](docs/decisions/0009-ai-access.md)), and speed and security checks.

**Done when:**
- The final name is chosen, checked for conflicts and used everywhere.
- A security contact is published: security@sitefactory.dk, in [SECURITY.md](SECURITY.md).
- An update through Joomla works on the development site, from the real address.
- The decision about Client ID Metadata Documents is made.

### 2.6b Beta: guide and accessibility

**Needs:** 2.6a

**Build:** [user guide](docs/guide.md), language files that others can translate, and an automatic accessibility check, also in WebKit, the engine of Safari ([decision 0021](docs/decisions/0021-accessibility-and-english-only.md)).

**Decided by the project owner on 31 December 2026:** the component is only in English, and all texts are in Joomla's language files so that others can [translate it](docs/translating.md). Tests in WebKit replace the test in Safari, because nobody has a Mac. The release notes must say so.

**Decided by the project owner on 1 January 2027:** the [test with a screen reader](docs/user-tests/2.6b-screen-reader.md) is postponed, because nobody has time for it. It was not done. The release notes of the beta must say so, and it is under "Later ideas" for the time before 1.0.

**Done when:**
- The guide covers everything that a tester needs, from installing to reporting a problem.
- Every text has a constant in the English language file, a test proves it, and a translation can be installed.
- The automatic accessibility check has no open serious problems.

### 2.6c Beta: release and test

**Needs:** 2.6b

**Build:** fixes, the release, and a test by the project owner.

**Decided by the project owner on 1 January 2027:** the version is 1.0.0-beta1. He uploads it to the update server himself. The [release notes](docs/releases/1.0.0-beta1.md) are also a release on GitHub.

**Decided by the project owner on 31 December 2026:** he tests the beta himself, and Claude does the security review ([decision 0020](docs/decisions/0020-security-review-for-the-beta.md)). Before, the plan asked for people outside the project.

**Done when:**
- The security review has no open serious problems. The release notes say that it was not independent, and that the beta is for test websites only.
- The beta can be installed and updated through Joomla.
- The project owner has built a page with it, and [the result is written down](docs/user-tests/2.6c-beta.md).

---

## Phase 3: Joomla integration

**Purpose:** a stable builder that works throughout Joomla.

### 3.1 Articles

**Build:** use the builder in normal Joomla articles. See [decision 0022](docs/decisions/0022-articles.md).

**Decided by the project owner on 1 January 2027:** lists show the beginning of the layout, up to and including the first paragraph.

**Done when:** articles still work in lists, search, feeds and workflows, and their text stays readable if the extension is disabled.

### 3.2 Module and custom fields

**Build:** a module that shows builder content in any template position, and support for Joomla custom fields. See [decision 0023](docs/decisions/0023-modules-and-custom-fields.md).

**Decided by the project owner on 1 January 2027:** custom fields are an element in the layouts of articles that shows one field.

**Done when:** the module works in every Cassiopeia position without breaking its layout.

### 3.3 Multilingual sites, import and export

**Build:** language associations, and export and import of pages and sections including their media. See [decision 0024](docs/decisions/0024-languages-export-and-import.md).

**Decided by the project owner on 1 January 2027:** only pages and saved sections are exported. Before, the plan also said templates. What happens to global colours and fonts is chosen at each import.

**Done when:** a page exported from one site displays the same on another, and unsafe import files are rejected.

### 3.4 Stable release 1.0

**Build:** bug fixes, upgrade tests from every beta, complete documentation, and submission to the Joomla extension directory. See [decision 0025](docs/decisions/0025-stable-release.md).

**Decided by the project owner on 2 January 2027:** 1.0.0 follows directly after beta4, without a release candidate, an independent security review, a test with a screen reader, and a test with people outside the project. The release notes say so. He submits Bootcraft to Joomla's directory of extensions later.

**Done when:** no known serious bugs remain, and version 1.0 is published.

---

## Phase 4: Advanced features

**Purpose:** match what people pay for in SP Page Builder Pro.

### 4.0a Header and footer: screen, positions and menu

**Needs:** 3.2

**Why:** with a header and footer from the same editor, the page builder can make a whole website, as Elementor Pro does.

**Why 4.0 is split:** it was too big for one chat. Decided by the project owner on 2 January 2027.

**Build:** see [decision 0026](docs/decisions/0026-header-and-footer.md).
- A screen "Header and footer": design them in the editor, and choose where each one appears: everywhere, or on certain menu items or in certain languages.
- The module positions `bootcraft-header` and `bootcraft-footer`, which a template includes with `<jdoc:include type="modules" name="bootcraft-header" style="none" />`. Existing positions of other templates can be used, too. A plugin fills the position, so nobody has to create a module.
- New elements: menu with a version for small screens, and logo. Menus come through an interface, so that WordPress can use the element in 5.3.

**Decided by the project owner on 2 January 2027:** no template of our own for now. The version is 1.1.0, not a beta.

**Not** new types of `jdoc:include`: Joomla has no official way to add them, and stops with an error if a type is missing. It also makes the style sheets and scripts before such a tag, but after modules.

**First step, done on 2 January 2027:** in Joomla 5.4.12 and 6.2.2, a plugin can fill a position without a module in the database.

**Decided by the project owner on 2 January 2027:** the [test of the menu with a screen reader](docs/user-tests/4.0a-menu-with-screen-reader.md) is postponed. It was not done. The release notes say so.

**Done when:**
- A header with a menu and a footer can be designed without code, and appear on the chosen pages in Cassiopeia and in a simple template.
- The menu works by keyboard, with a screen reader and on small screens.
- If the page builder is switched off, the website still works, only without this header and footer.
- Pages, articles, modules and add-ons of 1.0.0 and every beta keep working after the update.

### 4.0b Header and footer: more elements and sticky header

**Needs:** 4.0a

**Build:** see [decision 0027](docs/decisions/0027-search-languages-login-and-sticky-header.md).
- New elements: search, language switcher and login.
- A header that stays at the top while scrolling.
- A real page as the background in the editor.
- A plugin for Smart Search, so that visitors find pages, too.

**Decided by the project owner on 2 January 2027:**
- The plugin for Smart Search joins this milestone. Before, it was under "Later ideas".
- The version is 1.2.0, not a beta.
- The [test with a screen reader](docs/user-tests/4.0b-header-with-screen-reader.md) is postponed. It was not done. The release notes say so.

**Open on 2 January 2027:** the release. Everything else is met, see the [handover](docs/handovers/4.0b.md).

**Done when:**
- All three elements work by keyboard, with a screen reader and on small screens, in Cassiopeia and in a simple template.
- A header that stays at the top covers neither the focus nor the target of a link.
- The editor shows a header or footer where visitors see it.

### 4.1 Dynamic content

**Build:** connect element settings to articles, custom fields, users and site data, plus custom content collections.

**Done when:** visitors only ever see data they are allowed to see.

### 4.2 Loops and detail pages

**Needs:** 4.1

**Build:** repeating lists with filters, sorting and pagination, and detail page templates.

**Done when:** a blog overview and article page can be built without code, and long lists stay fast.

### 4.3 Form builder

**Build:** form elements, validation, email, stored entries, spam protection, and export and deletion of personal data.

**Done when:** a contact form works safely, and entries can be deleted automatically after a chosen time.

### 4.4 Popups

**Build:** popups with triggers, page rules, device rules and display limits.

**Done when:** popups can always be closed by keyboard and never trap the visitor.

### 4.5 Reusable global components

**Build:** components that are edited once and update everywhere, with settings that can differ in each place.

**Done when:** an edit reaches every use, and local settings are kept.

### 4.6 SP Page Builder comparison

**Build:** a feature-by-feature comparison with the current SP Page Builder Pro, and new milestones for important gaps.

**Done when:** every gap is either planned or deliberately left out, with a reason.

---

## Phase 5: WordPress

**Purpose:** the same builder on WordPress. Review the details of this phase before starting it.

### 5.1 WordPress adapter and plugin

**Build:** a plugin with storage, permissions, media, links and translations, using the shared editor and renderer.

**Done when:** the Phase 1 sample pages produce the same HTML on Joomla and WordPress, with no changes to shared code that are specific to WordPress.

### 5.2 Same features as Joomla

**Build:** bring the Phase 2 to 4 features to WordPress, including posts, custom post types and revisions.

**Done when:** a page exported from Joomla can be imported into WordPress, and Bootstrap does not disturb common themes.

### 5.3 Theme builder

**Needs:** 4.0b

**Build:** headers and footers with the elements of 4.0a and 4.0b, single and archive templates, with rules for where they apply.

**Done when:** it works with both block themes and classic themes.

### 5.4 WooCommerce and ACF

**Build:** product elements and templates, and ACF fields as dynamic content.

**Done when:** a shop page and a product page can be built, and checkout still works.

### 5.5 Elementor comparison and release

**Build:** a feature comparison with the current Elementor Pro, documentation, a check against the WordPress.org plugin rules, and submission.

**Done when:** every gap is planned or deliberately left out, and the plugin is published.

---

## Later ideas

Add ideas here instead of extending the current milestone.

- Defaults of texts in the language of the site, for example "Load video" or the heading of a new FAQ. The guide tells people to change them.
- Drag entries of lists with the mouse.
- Articles: the editor in the form on the website, and AI access to articles.
- Articles: an intro of their own for lists, different from the beginning of the layout.
- Articles: show in Joomla's list which ones have a layout.
- Custom fields: a type of field that holds a layout, for contacts, users and others.
- Custom fields: our own pages can have them. Useful with 4.1 and 4.2.
- Custom fields: show those of the article in a module next to it, and groups of fields.
- Header and footer: "Save as Copy", export and import, AI access, and a button for administrators on the website that opens the editor.
- Header and footer: rules for access levels, such as another header for members, and dates.
- Header that stays at the top: get smaller while scrolling, or only its lower row stays.
- Header and footer: choose which page the editor shows around them.
- Search: a field that opens behind an icon, and suggestions while typing.
- Login: a button for passkeys, and a link to the profile.
- Smart Search: index a page again when a custom element changes.
- Menu: open submenus with the mouse without a click, icons and pictures of menu items, and wide submenus with columns.
- Menu: let add-ons and custom elements use menus. Tell AI apps which menus there are.
- Modules: AI access, and the editor on the website itself.
- Modules: a preview as wide as the position, and columns that follow the width of the position instead of the screen.
- Editor: the title of the browser tab says "Page editor" also for articles and modules.
- Articles: empty Joomla's cache when a custom element is approved.
- Categories for pages.
- Changing several pages at once in the page list.
- Joomla's action log for changes to pages.
- Content plugins such as `{loadposition}` on pages and in modules.
- A `composer.lock` file, so everyone tests with identical tool versions.
- Separate help texts for people and for AI assistants in element definitions.
- Export and import: the layouts of articles and modules, AI access, and the command line.
- Export and import: images in `srcset` of raw HTML.
- Translations: warn if somebody else has changed the associations of a page in the meantime.
- A test in Safari itself, on a Mac and an iPhone. GitHub also offers computers with macOS.
- Keep bold and italic when pasting from Google Docs, which marks them with styles instead of tags.
- Clean up what Firefox leaves behind in the text editor: spaces that do not break the line, and empty lines after pasting.
- AI access: accept the old way to register only if an administrator wants it. MCP may remove it from July 2027.
- AI access: apps with addresses such as `cursor://`. They cannot register now.
- Not done before 1.0: the [test with a screen reader](docs/user-tests/2.6b-screen-reader.md), postponed from 2.6b. The tasks and a test page are ready. The same for [the menu](docs/user-tests/4.0a-menu-with-screen-reader.md), postponed from 4.0a, and for [search, languages and login](docs/user-tests/4.0b-header-with-screen-reader.md), postponed from 4.0b.
- Not done before 1.0: a security review by an independent person, and a test with people outside the project.
- Submit Bootcraft to Joomla's directory of extensions. Only the project owner can do this. The [texts](docs/releases/joomla-directory.md) are ready, pictures are missing. Update the version in them first.
- A demo website.
- Custom elements: an editor for them in the administration, and earlier versions.
- Definitions: say which setting names an entry of a list. Now it is always the first text, such as the year in a timeline.
- Custom elements: show line by line what a change changes.
- AI access: let an AI choose images from the media manager, and let it see a picture of a page.
- Accordion: one heading level for all items, and data for search engines (FAQPage).
- Tabs: tabs beside the panels, an accordion instead on small screens, and links that open a certain tab.
- Carousel: several slides next to each other.
- Modal: other buttons and links that open it.
- Alert: a button to close it.
- Editor: write the titles of tabs and accordion items directly on the page.
- Preview: Cassiopeia loses its link colour in `component.php`, which the preview uses. So links are black there and blue on the page.
- Raw HTML: a warning before a page with new raw HTML from an AI app is published.
- Raw HTML: colours for the code, and a check for tags that are not closed.
- Icons: all of Bootstrap Icons, own SVG files, and icons in buttons.
- Table: links and formatted text in cells, and alignment for each column.
- Gallery: choose several images at once in the media manager.
- Styles: a colour over a background image, so that texts stay readable, and no background image from a screen size on.
- Images: smaller files for small screens (`srcset`).
- Video: work together with consent extensions, so that visitors do not have to agree twice.
- Pages: warn before saving if an image has no alternative text.
- Editor: select several elements at once, hide the panels for more space, and icons for elements.
- Editor: write texts of lists directly on the page, for example the questions of the FAQ.
- Styles: colour gradients, and how an element looks under the mouse.
- Styles: a warning if the contrast between text and background is too low (WCAG).
- Styles: copy the look of one element to another.
- Global sizes for spacing and texts, next to the global colours and fonts.
- Fonts that the website stores itself and loads for global fonts.
- Versions: show what is different between two of them, give one a name, and keep one for good.
- Versions of the settings of a page, and of the global colours and fonts.
- Pages: tell somebody in the editor at once when an administrator has released the page, not only when saving.
- Library: rename a saved section, replace it with a new version, categories, and save whole pages as templates.
- Library: let AI apps use saved sections and templates.
- German and Danish. The translations are ready but not read by anybody, see decision 0021. The texts of page templates would still be missing.
- Links to other pages that do not depend on Joomla's addresses, for WordPress (5.2). Export and import already replaces those between pages in the same file.
