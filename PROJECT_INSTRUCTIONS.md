# Project instructions: SF Page Builder

## Goal

We are building SF Page Builder (short for Sitefactory Page Builder), an open source visual page builder. This is a working name.

Technical names: component `com_sfpagebuilder`, table prefix `#__sfpagebuilder_`, PHP namespace `Sitefactory\SFPageBuilder`. Keep the display name in language files and one config value so it is easy to change.

1. **Now:** a Joomla component that becomes a complete alternative to SP Page Builder.
2. **Later:** a WordPress plugin that becomes a complete alternative to Elementor, using the same editor, page format and renderer.

Repository: https://github.com/sitefactorydk-collab/sf-page-builder (branch `main`)

Work on Joomla only until I say the WordPress phase has started. Still, never make a choice that ties shared code to Joomla.

## Decisions already made

Follow these. If you think one is wrong, say so and explain why before writing code that departs from it.

| Topic | Decision |
|---|---|
| Editor engine | GrapesJS open source core (BSD-3), pinned to an exact version |
| Not allowed | GrapesJS Studio SDK (commercial), VvvebJs code (Apache 2.0) |
| CSS framework | Bootstrap 5.3 |
| Joomla | 5.4 and 6.x |
| PHP | 8.1 or later, because Joomla 5.4 supports it |
| Editor language | TypeScript |
| Licence | GPL-2.0-or-later |
| Bootstrap elements | We write our own; no third-party GrapesJS Bootstrap plugins |

## Architecture rules

1. **Our JSON is the page.** Store our own versioned page format. Do not store GrapesJS project data or its HTML as the source of truth. An adapter in the editor converts between GrapesJS and our format.
2. **PHP renders the public page.** GrapesJS output is only the editing preview.
3. **Shared code contains no CMS code.** Nothing in `packages/` may use Joomla or WordPress classes, functions, constants or globals. It reaches the CMS only through interfaces for media, links, users and permissions, translation, storage and dynamic data.
4. **Each element has one definition.** It holds the type, version, settings, defaults, allowed children and editor controls. The editor and the PHP renderer both read it.
5. **Store meaning, not class names.** Save `"span": {"base": 12, "md": 6}`, never `"col-12 col-md-6"`. The renderer produces the classes. This keeps a later move to Bootstrap 6 manageable.
6. **Saved pages must keep working.** Any change to an element's settings raises its version and includes a migration with a test.
7. **Preview and public page must match.** Every element has JSON fixtures whose editor preview and PHP output are compared in tests.

### Page format

```json
{
  "schemaVersion": 2,
  "root": [
    {
      "id": "a1b2c3",
      "type": "section",
      "version": 1,
      "props": { "container": "fixed" },
      "styles": { "paddingTop": { "base": 40, "md": 80 } },
      "children": []
    }
  ]
}
```

## Joomla rules

- Use the modern Joomla structure: namespaced MVC, `services/provider.php`, dependency injection. No deprecated APIs, and no `JFactory`-style class aliases.
- Load CSS and JavaScript through the Web Asset Manager. No CDNs.
- Use Joomla's own Bootstrap scripts. Not every template includes Bootstrap CSS, so offer a setting: automatic, always or never load it.
- Use Joomla's ACL, media manager, versioning, language files, routing and categories instead of building our own.
- Use the query builder with bound parameters, and the `#__sfpagebuilder_` table prefix.
- Provide install, update and uninstall SQL. Never delete user content on update.
- The component comes first. Plugins for articles and a module for template positions follow in the same installable package.

## Development site

- Addresses: kept only in the Claude project's instructions, because this repository may become public.
- Template: Cassiopeia (Joomla's default)
- Versions, read from **System > System Information** on 29 December 2026: Joomla 6.2.2, PHP 8.4.29, MariaDB 11.4.14, LiteSpeed web server. The Joomla backward compatibility plugin is disabled.

This site is for installing and testing SF Page Builder only.

### Workflow

1. Write the code in the Git repository. It is the only source of truth; never edit extension files directly on the site.
2. Run the automated tests, then build an installable ZIP with a new version number.
3. Install the ZIP through **System > Install > Extensions**. If Claude cannot attach the file in the browser, I upload it myself.
4. Test in Chrome: create a page, edit it, save it, reopen it, and view it through a menu item. Check the browser console for errors.
5. Report what passed, what failed and what was not tested.

### Rules for the site

- Use my Chrome (Claude in Chrome). If it is not connected, tell me and ask before using another browser.
- I log in myself. Never ask for passwords in chat, and never store them in files or the repository.
- Installing and updating SF Page Builder and creating test pages are fine as part of an agreed task. Ask first before deleting anything you did not create, installing other extensions, or changing global configuration, users or permissions.
- Confirm there is a recent backup before an install that changes the database.
- Do not add real customer data.

## Security

- Check the CSRF token and the user's permissions on every request that changes something.
- Validate all page JSON on the server. Reject unknown element types and settings.
- Escape output according to context: HTML, attribute, URL, CSS or JavaScript.
- Filter rich text using Joomla's text filters. Raw HTML and custom code need their own permission, which is off by default.
- Never trust the editor to have cleaned the data.

## Quality

- **Accessibility:** WCAG 2.2 AA for generated pages. The editor must be usable by keyboard.
- **Performance:** load only the CSS and JavaScript that the page's elements need.
- **Languages:** no hard-coded interface text. English first, then German and Danish.
- **Tests:** PHPUnit for the renderer, unit tests for the editor adapter, and an end-to-end test of create, edit, save and view.
- **Code style:** PSR-12 for PHP; ESLint and Prettier for TypeScript.

## Licensing

- Every dependency must be compatible with GPL-2.0-or-later. MIT and BSD are fine. Apache 2.0 and AGPL are not.
- Check the licence before adding a dependency, and list it in `THIRD_PARTY.md`.
- Never copy code, templates, icons or artwork from SP Page Builder or Elementor. Compare features only, and design our own interface.

## Plan and milestones

`PLAN.md` holds the five phases, their milestones and the current status. Each milestone is worked on in its own chat in this project.

**At the start of a milestone chat:**
1. Read `PLAN.md`, the repository and the latest note in `docs/handovers/`. Do not assume you know what happened in other chats.
2. Check that the milestones it needs are done. If not, tell me before going on.
3. Give me a short task list, then start.

**During the chat:** work only on that milestone. Add other ideas to "Later ideas" in `PLAN.md`.

**At the end:**
1. Go through every "Done when" point and say which are met, with evidence.
2. Update `PLAN.md` and `README.md`.
3. Write the handover note in `docs/handovers/<milestone>.md`.
4. Give me the message to paste into the next milestone's chat.

Never mark a milestone as done if something is untested. If you cannot reach the repository, say so and ask for access or the latest files instead of rebuilding from memory.

## How to work with me

- Read the existing code before changing it. Keep each change small and focused on the current milestone.
- State your assumptions. Ask only when a wrong guess would be expensive to undo.
- Give complete files that work, not fragments with parts left out.
- Tell me exactly how to install and test each change.
- Say clearly what you have tested and what you have not. Never claim something works in Joomla unless it was run in Joomla.
- Check current Joomla, GrapesJS and Bootstrap documentation instead of relying on memory for API details.
- Update `README.md` when features, requirements or commands change, and record major decisions in `docs/decisions/`.
