# SF Page Builder

SF Page Builder (Sitefactory Page Builder) is an open source visual page builder for Joomla, built on [GrapesJS](https://github.com/GrapesJS/grapesjs) and [Bootstrap 5](https://getbootstrap.com). A WordPress version is planned.

> **Status: early development.** There is no release yet. The features below are goals unless marked as done.

## Why SF Page Builder?

- **Fully open source.** No paid version is needed to unlock features.
- **Standard Bootstrap 5.3.** Pages use markup that developers already know.
- **Structured content.** Pages are stored as versioned JSON, not as finished HTML, so elements can improve without breaking existing pages.
- **Made for AI too.** AI apps such as Claude can connect to your site and build pages with every element. They can also make new elements, which you approve before pages use them.
- **Open to add-ons.** Add-ons with new elements are normal Joomla plugins. A simple one needs no PHP.
- **Made for more than one CMS.** The editor and renderer do not depend on Joomla.

## Requirements

| | Version |
|---|---|
| Joomla | 5.4 or 6.x |
| PHP | 8.1 or later (Joomla 6 itself needs 8.3) |
| Database | Any MySQL or MariaDB version your Joomla release supports |

## Roadmap

This is the overview. See [PLAN.md](PLAN.md) for the detailed milestones and current status.

### 1. Proof of concept
- [x] Installable Joomla component
- [x] Page list, page settings and permissions
- [x] Full-screen editor
- [x] Section, row/column, heading, text and button elements
- [x] Save pages as JSON and show them in Joomla
- [x] Menu item type for the public page
- [x] Tests in real browsers, security review, and a [review of the architecture](docs/decisions/0008-proof-of-concept-review.md)

### 2. Usable builder
- [x] Built-in MCP server for AI assistants
- [x] New elements made by AI, with approval, import and export
- [x] Add-ons as Joomla plugins
- [x] Icon, list, divider, spacer, quote, card, alert, badge, table, button group and raw HTML
- [x] Accordion, tabs, carousel, modal, progress bar and counter
- [x] Spacing, text, background, border, shadow and visibility for every element, with values per screen size
- [x] Global colours and fonts
- [x] Images, galleries, videos and background images, with the Joomla media manager
- [x] Search for elements, layers, copy and paste, writing on the page, and keyboard shortcuts
- [x] Undo and redo
- [x] Versions of every page, and a warning before somebody overwrites the work of somebody else
- [x] Saved sections and page templates

### 3. Joomla integration
- [ ] Use the builder in articles
- [ ] Module for template positions
- [ ] Custom fields
- [ ] Multilingual sites
- [ ] Template import and export

### 4. Advanced features
- [ ] Header and footer made in the editor
- [ ] Dynamic content and loops
- [ ] Form builder
- [ ] Popups
- [ ] Reusable global components

### 5. WordPress
- [ ] WordPress plugin using the same editor and renderer

## How it works

```text
Editor (GrapesJS)  ->  Page JSON  ->  PHP renderer  ->  Bootstrap HTML
                           |
                    stored by the CMS
```

The editor saves a page as JSON. When a visitor opens it, the PHP renderer turns that JSON into HTML. Each CMS has a thin adapter for storage, media, permissions, links and translations.

A small page looks like this:

```json
{
  "schemaVersion": 2,
  "root": [
    {
      "id": "a1b2c3",
      "type": "section",
      "version": 1,
      "props": { "container": "fixed" },
      "children": [
        {
          "id": "d4e5f6",
          "type": "heading",
          "version": 1,
          "props": { "text": "Hello Joomla", "level": 1 },
          "styles": { "fontSize": { "base": 32, "md": 48 }, "textColor": { "base": "global:brand" } },
          "children": []
        }
      ]
    }
  ]
}
```

## Repository layout

```text
packages/          Code shared by every CMS
  elements/        Element definitions with their CSS and JavaScript, page templates, page format, validation and
                   JSON Schema
  renderer/        PHP renderer with no CMS code
  editor/          Visual editor in TypeScript, with GrapesJS as its canvas
  mcp/             MCP server for AI apps: protocol, tools, sign-in, and the guide for making elements
joomla/
  component/       com_sfpagebuilder
  editor/          Connects the editor to Joomla
  package/         Installable Joomla package
  plugins/         The address for AI apps. Article and editor integration are planned
  module/          Builder content in template positions (planned)
examples/          Example add-on: a FAQ with search
wordpress/         Added in the WordPress phase (planned)
build/             Scripts for the editor, the installable ZIP and the JSON Schema
tests/             Tests for PHP and the editor, the install test on a real Joomla site, and tests in real browsers
docs/
  add-ons.md       How to make an add-on for Joomla
  element-definitions.md  Everything that an element can contain
  decisions/       Records of major technical decisions
  handovers/       Summary of each finished milestone
  user-tests/      Tasks for people who try the editor
project.json       Display name and version
PLAN.md            Milestones and current status
THIRD_PARTY.md     Dependencies and their licences
```

## Installation

There is no release yet. To try the current development version on a test site, build the ZIP as described below and install it in Joomla under **System > Install > Extensions**.

1. Create a page under **Components > SF Page Builder**, enter a title and choose **Edit page content**.
2. Drag elements onto the page, or press them. Change the selected element on the right, then save. Double-click a text to write directly on the page.
3. Create a menu item of the type **SF Page Builder > Page** and select the page.

**Layers** on the left shows everything on the page as a tree. Drag elements there to move them.

### Styles, colours and fonts

Select an element and open **Style** on the right: spacing, text, background, border, shadow and visibility. Values for **All screens** apply everywhere. For larger screens, choose a **Screen size** first. The preview then changes to that size.

**Colours and fonts** at the top holds the global colours and fonts of the website. Add for example a colour "Brand", and choose it for texts and backgrounds. If you change it later, it changes on every page at once, also on published ones. This needs the permission **Edit Colours and Fonts**. At first, only Super Users have it.

If you hide an element on some screens, it is also hidden in the preview. You find it under **Layers**.

### Images and videos

**Image**, **Gallery** and **Video** are in the list of elements. **Choose image** opens Joomla's media manager. Users who may not open it can type the address of a file instead. Always fill in the **Alternative text**, unless the image is only decoration.

Every element can also have a background image, under **Style > Background**.

Videos can be files of the website, or on YouTube or Vimeo. Paste the address of the video, and visitors see a notice first. **Nothing is loaded from YouTube or Vimeo until they press the button**, and the answer is not stored. Mention these providers in your privacy policy.

Joomla does not accept captions (`.vtt`) by itself. To upload them, open **Content > Media > Options**, and add `vtt` to **Allowed Extensions** and **Legal Document Extensions**, and `text/vtt` to **Legal MIME Types**. If your website sends a Content Security Policy, it must allow frames from `www.youtube-nocookie.com` and `player.vimeo.com`.

### Accordion, tabs, carousel and modal

Add **Accordion**, **Tabs** or **Carousel**, and you get two items to begin with. Select one of them to put other elements inside. **Accordion item**, **Tab** and **Slide** in the list of elements add more.

In the preview, press a tab, a dot of the carousel, a title of the accordion or the button of a modal to see and change what is inside. **Layers** shows everything at once. What you open there is not saved: visitors always begin with the first tab and the first slide, and an accordion item is only open if you switch on **Open at the beginning**.

Slides only move by themselves if you switch it on, and visitors can stop them. These elements use the Bootstrap scripts that come with Joomla. If your template loads its own copy of Bootstrap's scripts as well, accordions may not close any more. Ask its maker to use Joomla's copy.

### Versions

Every time you save the content of a page, it is kept as a version. **Versions** at the top of the editor lists them with a preview. **Restore this version** puts one into the editor. Visitors see it when you save, and **Undo** takes it back. A version holds the content of the page, not its title, address or status.

Under **Options > Versions**, you can switch versions off and choose how many are kept. By default, it is 50 for each page. If you delete a page, its versions are deleted, too.

### Several people

While somebody works on a page, nobody else can open it. The list of pages shows a lock and the name. If somebody has left a page open by mistake, a user who may check in items of others can press the lock.

If the page has been saved in another window or by somebody else in the meantime, the editor does not save over it. It tells you who it was, and you decide: keep editing, look at the other version, or replace it. The settings of a page do the same.

### Saved sections and page templates

**Saved sections and templates** above the list of elements opens the library. On an empty page, there is also **Start with a template**. Six templates come with the page builder: home page, about us, services, contact, event, and questions and answers.

To save a section of your own, select it and choose **Save to library**. Everybody who works on pages can then add it. What you add is a copy: later changes do not reach other pages. Saving a section needs the permission **Create**. You can delete your own sections, and with the permission **Delete** also those of others.

### Raw HTML

**Raw HTML** puts your own code on a page, for example a map or a form of another provider. It can hold scripts, which can do everything that the person looking at the page can do. So it needs the permission **Use Raw HTML**, and at first only Super Users have it. Users without it can edit the rest of such a page, and move or delete the raw HTML, but not change or copy it.

**Ask visitors first** is on by default: visitors see a notice, and nothing of the code is used until they agree. Switch it off if the code loads nothing from other websites. In the editor, scripts never run, and nothing is loaded from other websites, so look at the page itself to see the result. More: [decision 0015](docs/decisions/0015-raw-html-and-other-content-elements.md).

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

Pages need the CSS of Bootstrap 5. By default, it is only loaded if your template does not include it. You can change this under **Options**.

### Connect an AI app

AI access is off by default. It needs https.

1. Under **Components > SF Page Builder > Options > AI access**, switch on **Allow AI Apps to Connect**. Other users than Super Users also need the permission **Connect AI Apps**.
2. Open **Components > SF Page Builder > AI access** and copy the address.
3. In your AI app, add a connector (also called MCP server) with this address. In Claude, this is a custom connector.
4. The app opens your site. Log in if asked, check who is asking, and choose what the app may do: only read, create and change unpublished pages, or also publish.

The app has your permissions and never more. It cannot delete pages. If you tick **Also make new elements**, it can make elements as well, see below. **Also use raw HTML** lets it put scripts on pages, so leave it off unless you need it. You can withdraw its access on the same screen at any time. How it works, and what the risks are: [decision 0009](docs/decisions/0009-ai-access.md).

If an app cannot connect, check that the plugin **Web Services - SF Page Builder** is enabled, and that nothing in front of the site blocks `/api/index.php/v1/sfpagebuilder/`.

### Custom elements

If no element does what you need, an AI app can make one. Tell it what you want, for example "a price list with highlighted entries".

1. Connect the app with **Also make new elements** ticked. An app that is connected already must be connected again.
2. The app makes a draft and gives you its address. You also find it under **Components > SF Page Builder > Custom elements**.
3. Look at the preview, and choose **Approve**. The element is now in the editor, and the app can use it on pages.

If the app changes the element later, pages keep the approved version until you approve the change.

On the same screen, you can export an element as a file, and import it on another website. If you delete an element, pages keep its content but do not show it.

Three permissions belong to this: **Create Elements**, **Approve Elements**, and **Use Custom Code** for elements with JavaScript. At first, only Super Users have them. What elements can contain, and what the risks are: [decision 0011](docs/decisions/0011-custom-elements.md).

### Add-ons

An add-on brings more elements. Install its ZIP under **System > Install > Extensions**, and enable it under **System > Manage > Plugins** if it does not do that itself. If an add-on has a mistake, the page list says so.

If you disable or uninstall an add-on, pages keep its content. Visitors see it again when the add-on is back.

The [FAQ](examples/joomla/plg_sfpagebuilder_examplefaq) is an example. `composer build` makes its ZIP, too. To make your own, see [docs/add-ons.md](docs/add-ons.md).

**Uninstalling SF Page Builder also deletes all pages with their versions, saved sections and custom elements.** To remove it, uninstall the **SF Page Builder** package under **System > Manage > Extensions**.

## Development

You need Git, PHP 8.1 or later with the dom and zip extensions, Composer, and Node.js 22.13 or later.

```bash
composer install   # Install the development tools for PHP
npm ci             # Install GrapesJS and the development tools for the editor

composer build     # Compile the editor and build dist/pkg_sfpagebuilder-<version>.zip and the example add-on
composer check     # Check code style and run the unit tests for PHP (compile the editor first)
npm run check      # Check types and code style, and run the tests for the editor
npm run format     # Format the TypeScript code
npm run icons      # Make the icons again after a change of build/icons.txt

composer schema && npm run test:schema   # Export the page format as JSON Schema and check it
```

To use the renderer or write an element, see [packages/README.md](packages/README.md) and [docs/element-definitions.md](docs/element-definitions.md).

The editor tests also run PHP, because they compare the preview with the public page.

The version and display name are set in `project.json`. If `updateServer` holds an address there, `composer build` also writes `dist/updates.xml`. Publish it at that address, together with the ZIP of the same build. See [decision 0018](docs/decisions/0018-update-server.md).

To test everything on a new Joomla site, from the update to the pages, their versions and permissions, raw HTML, AI access, add-ons and custom elements, compile the editor with `npm run build`, create an empty MySQL or MariaDB database and run this on Linux, macOS or WSL:

```bash
DB_USER=root DB_PASS=root DB_NAME=sfpb_test tests/joomla/install-cycle.sh 6.2.2
```

Add browsers to also test the editor as a person uses it: dragging, writing, saving, reopening and viewing a page. [Playwright](https://playwright.dev) controls them.

```bash
npx playwright install chromium firefox
tests/joomla/install-cycle.sh 6.2.2 chromium firefox
```

`npm run test:e2e` runs only the browser tests, on a test site that already exists. `tests/e2e/playwright.config.ts` explains the settings.

GitHub runs all of these checks on every push, on Joomla 5.4 and 6 with several PHP and database versions, in Chromium and Firefox.

The workflow for each change:

1. Write the code in this repository. Do not edit extension files directly on a Joomla site.
2. Run the automated tests.
3. Build an installable ZIP with a new version number.
4. Install it on a Joomla test site under **System > Install > Extensions**.
5. Create a page, edit it, save it, reopen it, and view it through a menu item. Check the browser console for errors.

Use a separate test site with a recent backup. Do not install development versions on a live website.

## Contributing

Ideas, bug reports and pull requests are welcome. Before you start:

1. Open an issue first for anything larger than a small fix.
2. Keep Joomla and WordPress code out of `packages/`.
3. Add tests, and add a migration if you change an element's settings.
4. Use only dependencies compatible with GPL-2.0-or-later.
5. Do not copy code, templates or artwork from other page builders.

## Security

Please do not report security problems in a public issue. A private contact address will be added here before the first release.

## Licence

SF Page Builder is licensed under the GNU General Public License, version 2 or later.

It builds on GrapesJS (BSD-3-Clause), Bootstrap (MIT) and Bootstrap Icons (MIT).

SF Page Builder is an independent project. It is not affiliated with or endorsed by the Joomla! Project, Open Source Matters, WordPress, JoomShaper or Elementor.
