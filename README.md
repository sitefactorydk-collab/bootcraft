# SF Page Builder

SF Page Builder (Sitefactory Page Builder) is an open source visual page builder for Joomla, built on [GrapesJS](https://github.com/GrapesJS/grapesjs) and [Bootstrap 5](https://getbootstrap.com). A WordPress version is planned.

> **Status: early development.** There is no release yet. The features below are goals unless marked as done.

## Why SF Page Builder?

- **Fully open source.** No paid version is needed to unlock features.
- **Standard Bootstrap 5.3.** Pages use markup that developers already know.
- **Structured content.** Pages are stored as versioned JSON, not as finished HTML, so elements can improve without breaking existing pages.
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
- [ ] Installable Joomla component
- [ ] Page list and full-screen editor
- [ ] Section, row/column, heading, text and button elements
- [ ] Save pages as JSON and render them with PHP
- [ ] Menu item type for the public page

### 2. Usable builder
- [ ] About 25 elements
- [ ] Responsive controls
- [ ] Global colours and fonts
- [ ] Joomla media manager
- [ ] Undo/redo and revisions
- [ ] Saved sections

### 3. Joomla integration
- [ ] Use the builder in articles
- [ ] Module for template positions
- [ ] Custom fields
- [ ] Multilingual sites
- [ ] Template import and export

### 4. Advanced features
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
  "schemaVersion": 1,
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
          "children": []
        }
      ]
    }
  ]
}
```

## Planned repository layout

```text
packages/
  editor/          GrapesJS editor (TypeScript)
  elements/        Element definitions shared by editor and renderer
  renderer/        PHP renderer with no CMS code
joomla/
  component/       com_sfpagebuilder
  plugins/         Article and editor integration
  module/          Builder content in template positions
  package/         Installable Joomla package
wordpress/         Added in the WordPress phase
tests/
  fixtures/        Sample pages used to compare preview and output
docs/
  decisions/       Records of major technical decisions
  handovers/       Summary of each finished milestone
PLAN.md            Milestones and current status
```

## Installation

There is nothing to install yet. Once the first release is available, you will install its ZIP file in Joomla under **System > Install > Extensions**.

## Development

You will need Git, Node.js, Composer, and a local Joomla 5.4 or 6 site. Setup, build and test commands will be added here with the first working code.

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

It builds on GrapesJS (BSD-3-Clause) and Bootstrap (MIT).

SF Page Builder is an independent project. It is not affiliated with or endorsed by the Joomla! Project, Open Source Matters, WordPress, JoomShaper or Elementor.
