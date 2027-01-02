# User guide

This guide is for everybody who uses Bootcraft: from installing it to reporting a problem.

- [Before you begin](#before-you-begin)
- [Install, update and uninstall](#install-update-and-uninstall)
- [Your first page](#your-first-page)
- [Articles](#articles)
- [Modules](#modules)
- [Header and footer](#header-and-footer)
- [The editor](#the-editor)
- [Elements](#elements)
- [Styles, colours and fonts](#styles-colours-and-fonts)
- [Images and videos](#images-and-videos)
- [Accordion, tabs, carousel and modal](#accordion-tabs-carousel-and-modal)
- [Raw HTML](#raw-html)
- [Saved sections and page templates](#saved-sections-and-page-templates)
- [Export and import](#export-and-import)
- [Websites in several languages](#websites-in-several-languages)
- [Versions](#versions)
- [Several people](#several-people)
- [Pages that everybody can use](#pages-that-everybody-can-use)
- [Options and permissions](#options-and-permissions)
- [AI apps, custom elements and add-ons](#ai-apps-custom-elements-and-add-ons)
- [What Bootcraft cannot do yet](#what-bootcraft-cannot-do-yet)
- [If something does not work](#if-something-does-not-work)
- [Report a problem](#report-a-problem)

## Before you begin

**What you should know before you use it on a live website:**

- **Nobody independent has checked its security.** Claude, the AI that has also written the code, did the reviews. What was checked and found is in [decision 0025](decisions/0025-stable-release.md).
- **Nobody has tested it with a screen reader, in Safari itself, or outside the project.** Automatic tests run in Chromium, Firefox and WebKit, the engine of Safari.
- Try it on a copy of your website first, and make a backup before every update.

You need:

- Joomla 5.4 or 6, with PHP 8.1 or later. Joomla 6 itself needs PHP 8.3.
- The user rights of a Super User, to install it.
- A recent backup of the website.
- A computer with a current version of Chrome, Edge, Firefox or Safari. Pages work on every device, but the editor is made for a large screen.

## Install, update and uninstall

**Install:**

1. Download the ZIP of the newest version. Its address is in the [release notes on GitHub](https://github.com/sitefactorydk-collab/bootcraft/releases). Do not unpack it.
2. Open **System > Install > Extensions > Upload Package File**, and drop the ZIP there.
3. Open **Components > Bootcraft**. An empty list of pages means that everything is ready.

**Update:** Joomla finds new versions itself and shows them under **System > Update > Extensions**. If a new version is not there yet, press **Check For Updates**. Make a backup first. Your pages, articles, modules, headers and footers stay as they are.

Joomla only offers finished versions. If you want to try betas, set **System > Global Configuration > Installer > Minimum Stability** to **Beta**. This counts for all extensions.

An older version cannot be installed over a newer one. To go back, restore the backup.

**Uninstall:** Open **System > Manage > Extensions**, search for Bootcraft, and uninstall the entry of the type **Package**. **This also deletes all pages with their versions, headers and footers, saved sections and custom elements.** Articles keep their text, but lose their layout. Menu items that show these pages stay, and must be deleted by hand.

## Your first page

1. Open **Components > Bootcraft** and press **New**. Enter a title, then choose **Edit page content**. This saves the page and opens the editor.
2. Choose **Start with a template**, or drag elements from the left onto the page. You can also just press an element.
3. Select something on the page. Its settings are on the right. Double-click a text to write directly on the page.
4. Press **Save**. **View page** at the top shows the page as visitors see it.
5. Press **Close**. To make the page part of your website, open **Menus > Main Menu > New**. As **Menu Item Type**, choose **Bootcraft > Page**, and then select your page.

A new page is published at once, but nobody finds it before there is a link or a menu item. To work on it in peace, set its **Status** to **Unpublished**.

In the list of pages, the title opens the settings: address (alias), status, access level, language, dates for publishing, and the description for search engines. **Edit content** below the title opens the editor directly.

To copy a page, open its settings, and choose **Save as Copy** in the menu next to **Save & Close**. The copy is not published.

To delete a page, move it to the trash first. Then open **Filter Options**, set the status to **Trashed**, select the page and choose **Delete**. This cannot be undone.

## Articles

You can also use the editor in Joomla's own articles.

1. Open an article under **Content > Articles**, or make a new one, and press **Edit with Bootcraft** at the top. This saves the article and opens the editor.
2. If the article has a text, the editor starts with it. If something in it has no element here, such as a form, the editor tells you first. **Nothing changes for visitors until you press Save.**
3. **Article settings** at the top goes back to Joomla's form, with the title, category, images and everything else.

**What visitors see:** on the page of the article, the layout. Everywhere else, Joomla shows the text: in blogs, lists, feeds, modules and search. Bootcraft writes this text by itself whenever you save, with all headings, texts, images and links of the layout.

**Before "Read more"**, lists show the beginning of the layout, up to and including the first paragraph. So begin with a short paragraph that says what the article is about. A paragraph of fewer than four words does not count.

**Headings:** the title of the article is on the page already. Begin with heading 2 in the layout.

**If you do not want the layout any more,** press **Use the normal text editor** in the form of the article. Visitors then see the text. The layout is kept, and **Edit with Bootcraft** brings it back.

**If the text is changed in another way,** for example by another program or while Bootcraft was disabled, visitors see the new text. The next time you open the editor, it asks whether you want to start with the text or with the last layout.

**If you disable or uninstall Bootcraft,** the articles and their texts stay, only without the layout.

To use the editor in articles, somebody must be allowed to edit the article and to open Bootcraft, see [Options and permissions](#options-and-permissions). In the form for articles on the website itself, the text of an article with a layout is locked.

### Custom fields of Joomla

With the element **Custom field**, you put a custom field of the article anywhere into the layout, for example a price or opening hours.

1. Make the field under **Content > Fields**, and fill it in for the article, in the tab **Fields** of its form.
2. In the editor, add the element **Custom field**, and choose the field on the right.

- Visitors always get the current value. If you change it in the form of the article, you do not have to save the layout again.
- Somebody who may not see a field does not see it here either. A field without a value leaves no empty space.
- Joomla also shows fields above or below the article by itself. If a field appears twice, set **Automatic Display** to **Do not automatically display** in the options of the field.
- Blogs, lists, feeds and search do not get the element, because its value can change. Joomla can show and search fields there itself.
- On pages and in modules, the element is not offered, because those have no custom fields.

You can also write Joomla's code, such as `{field 4}`, into a text of the layout. Visitors then see the value there, but the editor shows the code.

## Modules

A module puts a layout into a position of your template, such as a sidebar or the footer, on all or only on certain pages.

1. Open **Content > Site Modules**, press **New**, and choose **Bootcraft**.
2. Enter a title, choose a position, and press **Edit with Bootcraft**. This saves the module and opens the editor.
3. Build the content, and press **Save**. Visitors see the module as soon as it has content, a position, and the status **Published**.

Title, position, menu assignment, access and dates are in Joomla's form, as with every module. **Module settings** in the editor goes back to it. If you do not want to show the title, set **Title** to **Hide** there.

- **Narrow positions:** columns follow the size of the screen, not that of the position. In a sidebar, two columns next to each other are very narrow on a computer. Use one column there.
- **Dark positions:** in Cassiopeia, the positions `menu` and `search` are dark, but their text stays dark, too. Choose a light **Text colour** under **Style** for the section. In `topbar`, `below-top` and `footer`, the template does this itself.
- **A copy of a module** gets a copy of the content. Later, you can change both separately.
- **Versions** are kept as for pages. Whoever may edit the module and open Bootcraft can change its content.
- After the installation, the list has one module "Bootcraft" that is not published. Joomla makes it. Use it, or delete it.

If you disable Bootcraft, its modules disappear from the website until you enable it again. If you uninstall it, they are deleted.

## Header and footer

Design the header and the footer of the website in the same editor as your pages. You need neither code nor a module for them.

1. Open **Components > Bootcraft > Header and Footer**, and press **New Header** or **New Footer**.
2. Enter a title for yourself, and check the **Position**. It says where your template shows the header or footer. The usual one for your template is chosen already.
3. Press **Edit content**. The editor opens with the name of your website and its main menu. Choose your logo, change the rest as you like, and press **Save**.
4. Press **Header and footer settings**, and set the **Status** to **Published**. Visitors now see it on all pages.

**The editor shows a real page of your website around it,** so that you see the header or footer where visitors see it. It is the home page, or the first page where this header or footer appears. Only the part in the dashed frame can be changed.

**Shown On** decides on which pages it appears: on all, only on those of certain menu items, or on all except those. On a website in several languages, it can also have a **Language**. A page shows one header and one footer at most. If several fit, one for chosen menu items comes before one for a language, and that before one for all pages.

**To hide the header on some pages,** for example on a landing page, make another one for these menu items, and delete everything in it. An empty header shows nothing, also not the other one.

**Stay at the Top,** in the settings of a header, keeps it visible while visitors scroll. **Only on screens from 992 pixels** leaves more space on phones and tablets. Links to a place on the page stop below the header, and it never covers what somebody reaches with the keyboard. If it is higher than a third of the window, it scrolls away as usual, for example on a phone that is held sideways. So keep it low.

### The menu

The element **Menu** shows a menu of Joomla. You change its entries under **Menus**, as always. Visitors see only the entries that they may open, in their language.

- **Menu button** decides on which screens a button opens the menu. At first, it does on phones and tablets.
- **Submenus** open with a click on the arrow, not when the mouse moves over them. So they also work by touch and by keyboard. Escape closes them.
- Give every menu its own **Name of the menu**, such as "Main menu" and "Legal". Screen readers say it.
- Icons, pictures and CSS classes of menu items are not shown.

### Search, languages and login

These elements work on pages, in articles and in modules, too. Words such as "Search" or "Password" come from Joomla, in the language of the visitor. You can replace some of them with your own.

- **Search** uses Joomla's **Smart Search**. It finds articles and the pages of Bootcraft. Pages from before version 1.2.0 are found after you open **Components > Smart Search > Index** and press **Index** once. Afterwards, every change is found at once. To keep a page out, set its **Robots** to one of the values with **noindex**. Only those pages are found that the visitor may see.
- **Language switcher** shows the other languages of the website, and leads to the translation of the page. Without a translation, it leads to the home page of that language. It appears only on a [website in several languages](#websites-in-several-languages), and uses the **Native Title** of each content language.
- **Login** shows fields for logging in, a button that opens them, or a link to the login page. People who are logged in see their name and a button to log out instead. The editor always shows what guests see. The link for a new account appears only if **Users > Manage > Options** allows it. For passkeys, use the link to the login page.

### In Cassiopeia

- The position `topbar` is at the top of the coloured header, and `footer` is the coloured footer. Texts there are white by themselves. If you choose a light background for your section, choose a dark **Text colour**, too.
- Cassiopeia also shows its own logo. To hide it, open **System > Site Template Styles > Cassiopeia > Advanced**, and set **Brand** to **No**.
- If there is a module with the same menu, unpublish it under **Content > Site Modules**.
- Cassiopeia's error pages do not have the position `topbar`, so they show the footer, but not the header.

### In another template

Choose a position at the top or bottom of your template. If it has none, whoever takes care of the template can add two lines to its `index.php`, and the names of both positions to `templateDetails.xml`:

```html
<jdoc:include type="modules" name="bootcraft-header" style="none" />
<jdoc:include type="modules" name="bootcraft-footer" style="none" />
```

Good to know:

- If the editor shows only the header on a white background, it says so: the page does not have the **Position** that you chose, or the website is offline.
- In the editor, the page around the header does nothing. Banners and buttons that float above the page are left out.
- Changing headers and footers needs the permission **Edit Headers and Footers**. At first, only Super Users have it.
- If you disable Bootcraft, the website works without them, until you enable it again.

## The editor

| Area | What it does |
|---|---|
| Top | Undo and redo, preview size, versions, colours and fonts, view page, page settings, close and save |
| Left, **Elements** | Everything that you can add, with a search |
| Left, **Layers** | Everything on the page as a tree. Drag to move something, or find what is hidden |
| Middle | The page. What you see is what visitors get, except that scripts do not run |
| Right, **Settings** and **Style** | Whatever belongs to the selected element |

**How a page is built:** a page is a list of sections. A section goes across the whole page and has a background of its own. Inside are elements, or a row with columns to put things next to each other. If you drop an element on an empty page, it gets its section by itself.

**Columns:** the grid is 12 units wide. Two columns with 6 units each stand next to each other. Each column has its own **Width** for larger screens, so the same columns can be below each other on a phone and next to each other on a computer.

**Preview size** at the top shows the page as on a phone, a tablet or a computer. It changes only what you see.

### Copying, closing and the keyboard

Copied elements can also be pasted into other pages of the same website. If you close the editor with changes that are not saved, it asks what to do with them.

Everything also works with the keyboard. **Keyboard shortcuts** at the top lists the keys. The most important ones:

| Keys | |
|---|---|
| Ctrl+Z, Ctrl+Shift+Z | Undo, redo |
| Ctrl+C, Ctrl+X, Ctrl+V, Ctrl+D | Copy, cut, paste, duplicate the selected element |
| Alt+Up, Alt+Down | Move it |
| Esc | Select the element around it |
| F2 | Write in it |
| F6 | Go to the next area of the editor |
| Ctrl+S | Save |

On a Mac, use ⌘ instead of Ctrl.

If you use a large zoom, the areas of the editor stand below each other instead of next to each other.

## Elements

| Element | For |
|---|---|
| Section, Row, Column | The layout of the page |
| Heading, Text, Quote | Texts. Double-click to write on the page |
| List | Short points with an icon, a bullet or a number. Write them on the right |
| Button, Button group | Links that should stand out |
| Image, Gallery, Video, Icon | Pictures and films, see [Images and videos](#images-and-videos) |
| Card | A box with an image, a title, a text and a button |
| Alert, Badge | Something that visitors should notice |
| Table | Prices, opening hours and other data. You can paste cells from a spreadsheet |
| Menu, Logo | The way through the website, see [Header and footer](#header-and-footer). They also work on pages |
| Search, Language switcher, Login | What visitors often look for in a header, see [Search, languages and login](#search-languages-and-login) |
| Divider, Spacer | A line or some space between two parts |
| Accordion, Tabs, Carousel, Modal | Content that opens or changes, see [below](#accordion-tabs-carousel-and-modal) |
| Progress bar, Counter | Numbers |
| Raw HTML | Your own code, see [Raw HTML](#raw-html) |

Every setting explains itself in a short text below it. An element without content says so in the preview, and visitors do not see it.

Some elements bring their own words for visitors, for example "Load video", "Next slide" or "Main menu". They are always English at first. **If your page is in another language, change them in the settings of the element.** Only the search, the language switcher and the login take theirs from Joomla.

## Styles, colours and fonts

Select an element and open **Style** on the right: spacing, text, background, border, shadow and visibility. Values for **All screens** apply everywhere. For larger screens, choose a **Screen size** first. The preview then changes to that size.

**Colours and fonts** at the top holds the global colours and fonts of the website. Add for example a colour "Brand", and choose it for texts and backgrounds. If you change it later, it changes on every page at once, also on published ones. This needs the permission **Edit Colours and Fonts**. At first, only Super Users have it.

If you hide an element on some screens, it is also hidden in the preview. You find it under **Layers**.

## Images and videos

**Image**, **Gallery** and **Video** are in the list of elements. **Choose image** opens Joomla's media manager. Users who may not open it can type the address of a file instead. Always fill in the **Alternative text**, unless the image is only decoration.

Every element can also have a background image, under **Style > Background**.

Videos can be files of the website, or on YouTube or Vimeo. Paste the address of the video, and visitors see a notice first. **Nothing is loaded from YouTube or Vimeo until they press the button**, and the answer is not stored. Mention these providers in your privacy policy.

Joomla does not accept captions (`.vtt`) by itself. To upload them, open **Content > Media > Options**, and add `vtt` to **Allowed Extensions** and **Legal Document Extensions**, and `text/vtt` to **Legal MIME Types**. If your website sends a Content Security Policy, it must allow frames from `www.youtube-nocookie.com` and `player.vimeo.com`.

## Accordion, tabs, carousel and modal

Add **Accordion**, **Tabs** or **Carousel**, and you get two items to begin with. Select one of them to put other elements inside. **Accordion item**, **Tab** and **Slide** in the list of elements add more.

In the preview, press a tab, a dot of the carousel, a title of the accordion or the button of a modal to see and change what is inside. **Layers** shows everything at once. What you open there is not saved: visitors always begin with the first tab and the first slide, and an accordion item is only open if you switch on **Open at the beginning**.

Slides only move by themselves if you switch it on, and visitors can stop them. These elements use the Bootstrap scripts that come with Joomla. If your template loads its own copy of Bootstrap's scripts as well, accordions may not close any more. Ask its maker to use Joomla's copy.

## Raw HTML

**Raw HTML** puts your own code on a page, for example a map or a form of another provider. It can hold scripts, which can do everything that the person looking at the page can do. So it needs the permission **Use Raw HTML**, and at first only Super Users have it. Users without it can edit the rest of such a page, and move or delete the raw HTML, but not change or copy it.

**Ask visitors first** is on by default: visitors see a notice, and nothing of the code is used until they agree. Switch it off if the code loads nothing from other websites. In the editor, scripts never run, and nothing is loaded from other websites, so look at the page itself to see the result. More: [decision 0015](decisions/0015-raw-html-and-other-content-elements.md).

## Saved sections and page templates

**Saved sections and templates** above the list of elements opens the library. On an empty page, there is also **Start with a template**. Six templates come with the page builder: home page, about us, services, contact, event, and questions and answers.

To save a section of your own, select it and choose **Save to library**. Everybody who works on pages can then add it. What you add is a copy: later changes do not reach other pages. Saving a section needs the permission **Create**. You can delete your own sections, and with the permission **Delete** also those of others.

The example texts of the templates are only in English so far.

## Export and import

Use this to move pages and saved sections to another website, to keep them as a file, or to use a page as a template.

**Export:** select pages in the list, and press **Export**. The next screen shows what the file will hold, and lets you add saved sections. **Download file** gives you one ZIP. It holds the pages with their images, videos and documents, the global colours and fonts that they use, and your custom elements.

**Import:** press **Export and import** above the list of pages, and choose the file. **Nothing on the website is replaced.** You get new pages that are not published. Pages that were exported together stay linked to each other.

| Choose | If |
|---|---|
| **Keep the original look** | The pages should look as before. Missing or different colours and fonts are added to the global ones |
| **Use the look of this website** | The pages should fit this website. Colours and fonts with the same name are taken from here |

Good to know:

- **Files** go to the same folder of the media manager. If there is a different file with the same name, the new one gets another name. Joomla's options for **Media** decide which types and sizes are allowed. If one file is refused, nothing is imported, and the message names the file.
- **Links** to articles, menu items and other pages that are not in the file cannot move with it. Both screens list them.
- **Custom elements** that the website does not have arrive as drafts. Approve them under **Custom elements**, and import the file again.
- **Elements of add-ons** are not in the file. Install the add-on first.
- **Large videos** need as much memory on the server as they are large, because Joomla stores a file in one piece. If it is not enough, nothing is imported, and the message says what you can do.
- **Images outside of the media manager**, for example those of a template, are not in the file. The screen for the export lists them.
- **Raw HTML:** images in `src`, `poster` and `url()` move with the page, but not those in `srcset` or in scripts.
- Menu items, access levels and dates for publishing are not part of the file.
- The template of a website decides fonts, colours of buttons and more. With another template, the same page looks different.

You may export pages that you may edit, and their files if you have access to the media manager. To import, you need the permission **Create**, and for new files also **Create** for Media. The other permissions below apply, too, for example for raw HTML. Your server must accept the size of the file, and needs the extension `zip` of PHP.

Only import files from people you trust. Bootcraft checks everything in the file, but it cannot judge texts, links and images.

## Websites in several languages

First set up the languages in Joomla: install them, add content languages, switch on the plugin **System - Language Filter**, and make a home page for each language.

1. Give every page its **Language** in its settings.
2. To translate a page, open its settings, choose the other language, and press **Save as Copy**. The original does not change. Translate the texts of the copy in the editor.
3. Open the tab **Associations**, and choose the translation for each language. It is enough to do this on one of the pages.

Visitors then get to the translation with the element **Language switcher** or Joomla's own one, and search engines find it, too. Translations that are not published are left out. The list of pages shows which translations there are.

**Components > Multilingual Associations** works with pages, too. It shows the settings of two pages side by side. **Copy Reference to Target** makes the copy for the other language and connects it at once.

Articles are connected in Joomla's own form, as always. Modules, headers and footers have a language in their form. The element **Menu** shows the entries in the language of the page, and **Logo** leads to its home page.

## Versions

Every time you save the content of a page, it is kept as a version. **Versions** at the top of the editor lists them with a preview. **Restore this version** puts one into the editor. Visitors see it when you save, and **Undo** takes it back. A version holds the content of the page, not its title, address or status.

For articles, there are two lists. The one in the editor holds the layouts. The one in Joomla's form holds the whole article, and if you restore one there, its layout comes back, too.

Under **Options > Versions**, you can switch versions off and choose how many are kept. By default, it is 50 for each page. If you delete a page, its versions are deleted, too.

## Several people

While somebody works on a page, nobody else can open it. The list of pages shows a lock and the name. If somebody has left a page open by mistake, a user who may check in items of others can press the lock.

If the page has been saved in another window or by somebody else in the meantime, the editor does not save over it. It tells you who it was, and you decide: keep editing, look at the other version, or replace it. The settings of a page do the same.

## Pages that everybody can use

Bootcraft is made for use with the keyboard and with screen readers. Automatic checks find no mistakes, but nobody has tested it with a real screen reader yet. Some things only you can do:

- **Headings:** one heading 1 for the title of the page, heading 2 for its parts, heading 3 for parts within those. Do not skip a level because you like the size. The size is under **Style > Text**.
- **Images:** write in the **Alternative text** what the image shows. Leave it empty only if the image is decoration.
- **Links and buttons:** say where they go. "See the menu" is better than "Click here".
- **Colours:** texts need enough contrast to what is behind them, at least 4.5 to 1. The editor does not warn you yet. Be careful with texts on images.
- **Videos:** add captions if somebody speaks.
- **Carousels:** put nothing important on the later slides, and do not let them move by themselves without a reason.

## Options and permissions

**Components > Bootcraft > Options** has these settings:

| Tab | Setting | At first |
|---|---|---|
| Display | **Load Bootstrap CSS.** Pages need the CSS of Bootstrap 5. **Automatic** loads it only if your template does not have it. Choose **Never** if it is loaded twice, and **Always** if pages have no design | Automatic |
| Versions | Whether versions are kept, and how many for each page | On, 50 |
| AI access | **Allow AI Apps to Connect** | Off |
| AI access | **Load Descriptions of Apps,** and the domains of these apps. See [below](#connect-an-ai-app) | On, for known apps |
| Permissions | What every group of users may do | See below |

Joomla's usual permissions apply: Create, Delete, Edit, Edit State and Edit Own. To open Bootcraft at all, a group needs **Access Administration Interface**. These are its own ones:

| Permission | Allows |
|---|---|
| Edit Colours and Fonts | Changing the global colours and fonts of the website |
| Edit Headers and Footers | Making, changing, publishing and deleting them |
| Use Raw HTML | Adding and changing raw HTML, which can hold scripts |
| Connect AI Apps | Connecting an AI app that acts for the user |
| Create Elements | Making and importing custom elements as drafts |
| Approve Elements | Approving and deleting custom elements |
| Use Custom Code | Saving and approving elements with JavaScript |

At first, only Super Users have these seven. **Use Raw HTML**, **Approve Elements** and **Use Custom Code** are for people whom you trust completely.

## AI apps, custom elements and add-ons

You need none of this to build pages.

### Connect an AI app

AI access is off by default. It needs https.

1. Under **Components > Bootcraft > Options > AI access**, switch on **Allow AI Apps to Connect**. Other users than Super Users also need the permission **Connect AI Apps**.
2. Open **Components > Bootcraft > AI access** and copy the address.
3. In your AI app, add a connector (also called MCP server) with this address. In Claude, this is a custom connector.
4. The app opens your site. Log in if asked, check who is asking, and choose what the app may do: only read, create and change unpublished pages, or also publish.

The app has your permissions and never more. It cannot delete pages. If you tick **Also make new elements**, it can make elements as well, see below. **Also use raw HTML** lets it put scripts on pages, so leave it off unless you need it. You can withdraw its access on the same screen at any time. How it works, and what the risks are: [decision 0009](decisions/0009-ai-access.md).

**Before you allow it,** look where the access goes. Apps such as Claude, ChatGPT and Visual Studio Code describe themselves on their own website, and the screen then shows from which domain the name comes. Other apps can give themselves any name.

**If your website could not load the description of the app,** it may not open connections to others. Ask whoever runs the server, or switch off **Load Descriptions of Apps** in the options. Then connect the app again. **If your website does not accept apps from a domain,** and you trust its owner, add the domain there.

If an app cannot connect, check that the plugin **Web Services - Bootcraft** is enabled, and that nothing in front of the site blocks `/api/index.php/v1/bootcraft/`.

### Custom elements

If no element does what you need, an AI app can make one. Tell it what you want, for example "a price list with highlighted entries".

1. Connect the app with **Also make new elements** ticked. An app that is connected already must be connected again.
2. The app makes a draft and gives you its address. You also find it under **Components > Bootcraft > Custom elements**.
3. Look at the preview, and choose **Approve**. The element is now in the editor, and the app can use it on pages.

If the app changes the element later, pages keep the approved version until you approve the change.

On the same screen, you can export an element as a file, and import it on another website. If you delete an element, pages keep its content but do not show it.

Three permissions belong to this: **Create Elements**, **Approve Elements**, and **Use Custom Code** for elements with JavaScript. At first, only Super Users have them. What elements can contain, and what the risks are: [decision 0011](decisions/0011-custom-elements.md).

### Add-ons

An add-on brings more elements. Install its ZIP under **System > Install > Extensions**, and enable it under **System > Manage > Plugins** if it does not do that itself. If an add-on has a mistake, the page list says so.

If you disable or uninstall an add-on, pages keep its content. Visitors see it again when the add-on is back.

The [FAQ](../examples/joomla/plg_bootcraft_examplefaq) is an example. `composer build` makes its ZIP, too. To make your own, see [docs/add-ons.md](add-ons.md).

## What Bootcraft cannot do yet

- Forms, popups and dynamic content come later.
- In articles and modules, the editor only opens in the administration. AI apps work with pages only.
- The value of a custom field cannot be used inside another element, for example as the address of a button.
- Only pages and saved sections can be exported, not the layouts of articles, modules, headers and footers. To move such a layout, save its sections to the library.
- The administration and the editor are only in English. Your pages can be in any language. If you want to translate Bootcraft, see [Translate Bootcraft](translating.md).
- Saved sections and modules are not connected with their translations.
- The search finds neither what stands in modules, headers and footers, nor raw HTML and custom fields.
- The login has no button for passkeys. The login page of Joomla has one.
- Content plugins, such as `{loadposition}`, work in articles, but not on pages, in modules, headers or footers.
- Pictures for a gallery must be chosen one by one.
- Texts in lists, tabs and accordion titles can only be written on the right, not on the page.
- In the preview, links can have another colour than on the page.
- A carousel inside a carousel, and a modal inside a modal, do not work.
- The editor is not made for phones.

The plan is in [PLAN.md](../PLAN.md).

## If something does not work

| What you see | What to do |
|---|---|
| The page has no design, and columns are below each other everywhere | Set **Options > Display > Load Bootstrap CSS** to **Always** |
| The whole website looks different while a Bootcraft page is open | Your template has its own Bootstrap. Set the same option to **Never** |
| A change is not visible to visitors | Did you press **Save**? Is the page published? Then clear the cache under **System > Clear Cache**, and reload the page with Ctrl+F5 |
| "Not saved" in the editor | Do not close the window. If you were logged out, log in again in another tab, and save again |
| A page has a lock in the list | Somebody has it open, see [Several people](#several-people) |
| An accordion or modal does not open | Another copy of Bootstrap's scripts is loaded, see [above](#accordion-tabs-carousel-and-modal) |
| A video or map shows only a notice | That is intended. Visitors must agree first |
| **View page** is missing at the top | The page is not published |
| A page made worse by mistake | **Undo**, or restore an earlier one under **Versions** |
| An article shows only its text, without the layout | The text was changed without Bootcraft. Open the article with **Edit with Bootcraft**, and choose **Use the last layout**. If this is so for all articles, check that the plugin **System - Bootcraft** is enabled |
| "This did not work" after an import, or AI access does not work | The reason is in the log `com_bootcraft.php`, in the folder for logs of your Joomla, at first `administrator/logs` |
| The header or footer does not appear | Is it published, and not empty? Does your template have the **Position** that you chose? Is there another one for the same menu item? If all of this is right, check that the plugin **System - Bootcraft** is enabled |
| The header does not stay at the top | It is higher than a third of the window, or your template moves or blurs the area around it. Try another **Position** |
| The search does not find a page | Is the page published, and without **noindex**? Press **Index** under **Components > Smart Search > Index**. Check that the plugins **Smart Search - Bootcraft** and **Content - Smart Search** are enabled |
| The editor stays empty | Reload it. If it stays empty, please report it with the messages of the browser, as described below |

## Report a problem

**Security problems** belong in an email to **security@sitefactory.dk** and never in public. See [SECURITY.md](../SECURITY.md).

**Everything else** belongs into the [list of issues on GitHub](https://github.com/sitefactorydk-collab/bootcraft/issues/new/choose). Look first whether somebody has reported it already. You need a free account there. Issues are public, so leave out passwords, names and anything private, also in pictures.

Please write:

1. **What you did,** step by step, so that somebody else can do the same.
2. **What you expected, and what happened instead.** A picture often helps.
3. **Versions:** Bootcraft, Joomla and PHP. Joomla shows the last two under **System > System Information**, and the first one under **System > Manage > Extensions**.
4. **Browser and device,** for example Firefox on Windows. If you use a screen reader or another aid, name it, too.
5. **Your template,** and other extensions that change pages.
6. **Messages of the browser,** if the editor does not work: press F12, open **Console**, repeat what you did, and copy the red lines.

Ideas and unclear texts are welcome, too. If you had to search for something, that is worth a report.
