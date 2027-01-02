# Bootcraft

Bootcraft is an open source visual page builder for Joomla, built on [GrapesJS](https://github.com/GrapesJS/grapesjs) and [Bootstrap 5](https://getbootstrap.com). A WordPress version is planned.

> **Status: version 1.2.0 for Joomla.** It is in the [list of releases](https://github.com/sitefactorydk-collab/bootcraft/releases). Nobody independent has checked its security yet, and it was not tested with a screen reader. Please read the [release notes](docs/releases/1.2.0.md) before you use it on a live website. The features below are goals unless marked as done.

## Why Bootcraft?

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
- [x] All texts in Joomla's language files, ready for translations
- [x] Automatic accessibility checks (WCAG 2.2 AA) for pages and the editor
- [x] First beta, with updates through Joomla

### 3. Joomla integration
- [x] Use the builder in articles. Lists, search, feeds and workflows go on working, and the text can be read without Bootcraft
- [x] Module that shows a layout in any template position
- [x] Element that shows Joomla's custom fields anywhere in an article
- [x] Translations of pages, with Joomla's language switcher and links for search engines
- [x] Export and import of pages and saved sections, with their images, colours and custom elements
- [x] Stable version 1.0, with tested updates from every beta

### 4. Advanced features
- [x] Header and footer made in the editor, for the whole website or for certain menu items and languages
- [x] Menu with submenus and a version for small screens, and logo
- [x] Search, language switcher and login, and a header that stays at the top
- [x] Smart Search finds pages
- [x] The editor shows headers and footers on a real page of the website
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
  elements/        Element definitions with their CSS and JavaScript, page templates, what a new header begins with,
                   page format, validation and JSON Schema
  renderer/        PHP renderer with no CMS code
  editor/          Visual editor in TypeScript, with GrapesJS as its canvas
  mcp/             MCP server for AI apps: protocol, tools, sign-in, and the guide for making elements
  transfer/        Export and import: the ZIP file, and what pages refer to
joomla/
  component/       com_bootcraft
  editor/          Connects the editor to Joomla
  package/         Installable Joomla package
  modules/         A layout in any position of the template
  plugins/         The layout of articles, copies of modules, headers and footers, Smart Search, and the address for AI apps
examples/          Example add-on: a FAQ with search
wordpress/         Added in the WordPress phase (planned)
build/             Scripts for the editor, the installable ZIP and the JSON Schema
tests/             Tests for PHP and the editor, the install test on a real Joomla site, and tests in real browsers
docs/
  guide.md         User guide, from installing to reporting a problem
  translating.md   How to translate Bootcraft into another language
  add-ons.md       How to make an add-on for Joomla
  element-definitions.md  Everything that an element can contain
  export-format.md The file for export and import
  decisions/       Records of major technical decisions
  handovers/       Summary of each finished milestone
  releases/        Release notes of each published version
  user-tests/      Tasks for people who try the editor, also with a screen reader, and results
project.json       Display name and version
PLAN.md            Milestones and current status
THIRD_PARTY.md     Dependencies and their licences
```

## Installation and use

**[Releases](https://github.com/sitefactorydk-collab/bootcraft/releases)** has the address of the ZIP and the notes of every version. Install the ZIP under **System > Install > Extensions**. Joomla finds later versions itself.

To try the code as it is now, build the ZIP as described below.

**[The user guide](docs/guide.md)** explains everything from the first page to permissions, AI apps and reporting a problem.

## Development

You need Git, PHP 8.1 or later with the dom, mbstring and zip extensions, Composer, and Node.js 22.13 or later.

```bash
composer install   # Install the development tools for PHP
npm ci             # Install GrapesJS and the development tools for the editor

composer build     # Compile the editor and build dist/pkg_bootcraft-<version>.zip and the example add-on
composer check     # Check code style and run the unit tests for PHP (compile the editor first)
npm run check      # Check types and code style, and run the tests for the editor
npm run format     # Format the TypeScript code
npm run icons      # Make the icons again after a change of build/icons.txt

composer texts     # After a change to texts in packages/elements: write them into the English language file

composer schema && npm run test:schema   # Export the page format as JSON Schema and check it
```

To use the renderer or write an element, see [packages/README.md](packages/README.md) and [docs/element-definitions.md](docs/element-definitions.md).

The editor tests also run PHP, because they compare the preview with the public page.

The version and display name are set in `project.json`. If `updateServer` holds an address there, `composer build` also writes the update file, now `dist/extension.xml`. Publish it at that address, together with the ZIP of the same build. Upload the ZIP first. See [decision 0018](docs/decisions/0018-update-server.md).

A version such as `1.2.0-beta1` is only offered to people who ask for betas. Before you build one, enter the last stable version in `project.json`, with the checksum of its published ZIP: `"stable": { "version": "1.0.0", "sha512": "..." }`.

To test everything on a new Joomla site, from the update from the last published version to pages, articles, modules, headers and footers, search and login, custom fields, versions and permissions, raw HTML, AI access, add-ons and custom elements, compile the editor with `npm run build`, create an empty MySQL or MariaDB database and run this on Linux, macOS or WSL:

```bash
DB_USER=root DB_PASS=root DB_NAME=bootcraft_test tests/joomla/install-cycle.sh 6.2.2
```

Add browsers to also test the editor as a person uses it: dragging, writing, saving, reopening and viewing a page. [Playwright](https://playwright.dev) controls them.

```bash
npx playwright install chromium firefox webkit
tests/joomla/install-cycle.sh 6.2.2 chromium firefox webkit
```

To test only the update from an older version:

```bash
OLD_COMMIT=v1.0.0-beta1 ONLY_UPDATE=1 tests/joomla/install-cycle.sh 6.2.2
```

`npm run test:e2e` runs only the browser tests, on a test site that already exists. `tests/e2e/playwright.config.ts` explains the settings.

GitHub runs all of these checks on every push, on Joomla 5.4 and 6 with several PHP and database versions, in Chromium, Firefox and WebKit, the engine of Safari. It also tests the update from every version that was published.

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

Please do not report security problems in a public issue. Write to **security@sitefactory.dk**. See [SECURITY.md](SECURITY.md).

## Licence

Bootcraft is licensed under the GNU General Public License, version 2 or later.

It builds on GrapesJS (BSD-3-Clause), Bootstrap (MIT) and Bootstrap Icons (MIT).

Bootcraft is an independent project. It is not affiliated with or endorsed by the Joomla! Project, Open Source Matters, Bootstrap, WordPress, JoomShaper or Elementor.
