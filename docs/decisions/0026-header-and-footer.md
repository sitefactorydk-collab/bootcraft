# 26. Header and footer

- **Date:** 2 January 2027
- **Status:** accepted

## First step: can a plugin fill a position without a module?

**Yes.** Tested with a throwaway plugin on Joomla 5.4.12 and 6.2.2, without any record of ours in the table of modules. Both behaved the same.

The event `onAfterCleanModuleList` gives plugins the list of modules of the page, after Joomla has applied its own rules. A plugin can add objects to it. `countModules()`, `jdoc:include` and the styles in the head then work as with any module.

| What the test found | What we do |
|---|---|
| The menu item and the language are known at this moment | The rules are applied there |
| Administrators get Joomla's button "Edit" for module 0 | The HTML begins with a comment, and Joomla then finds no place for the button |
| If only the component is off, an empty bar is left | The plugin adds nothing then, and also nothing if the header has no content |
| Positions such as `sidebar-right` put a card around it | The parameter `style` of the added module is `System-none`, which Joomla prefers to that of the template |
| Error pages of Cassiopeia have only `menu`, `search`, `footer`, `debug` and one for each error | The guide says so |

## How it works

- **A table of its own,** `#__bootcraft_parts`, for headers and footers: title, kind, position, content, status, language, and the rule for menu items. The word "part" is only used in the code.
- **Rendered by `mod_bootcraft`,** when the template asks for it. So everything that modules can do applies, and nothing is rendered too early if another extension asks for modules before the page is made.
- **`<header>` and `<footer>` only in our own positions.** In others, such as those of Cassiopeia, the template already has such a tag around them, and one must not be inside another.
- **A mistake never stops the website.** The plugin catches everything, also a missing table during an update, and writes it to the log.

### Which one is shown

One header and one footer at most. Chosen menu items come before a language, and a language before everywhere. If two are equal, the older one wins. `PartRules` decides it, without Joomla, and `PartRulesTest` has all cases.

An empty header that wins shows nothing. This is how to hide the header on a landing page, without another setting.

| Alternative | Why not |
|---|---|
| Show all that fit | The header for a landing page would stand below the normal one |
| Decide for each position | Two headers in different positions would both appear |
| A number for the order | One more thing to understand, and the precise rule is nearly always the one that is meant |

### Permission

**Edit Headers and Footers** (`part.edit`) is needed for everything about them, and is off at first. They are on every page, so "Edit" for pages would reach too far. Raw HTML needs its own permission, as everywhere.

### Not new types of `jdoc:include`

Joomla has no official way to add them, and stops with an error if a type is missing. It also makes the styles and scripts before such a tag, but after modules.

## Menus come through an interface

Shared code knows only `Navigation`: a name goes in, and a tree of `MenuEntry` comes out, without HTML. `SiteNavigation` is Joomla's part. It leaves out what the visitor may not open, other languages, hidden items, and everything below those. WordPress can give its own menus in the same way in 5.3.

- **The HTML is made by shared code,** not by Joomla's menu module. So it is the same everywhere, in the preview, too, and templates cannot break it. The price: icons, pictures and CSS classes of menu items are not shown.
- **Only the name of the menu is stored,** not its number, like custom fields.
- Only our own elements can have a setting of the type `menu`, or a link with `home`. This can be opened later.
- **New in the template language for everybody:** `{"setting": "title", "empty": true}`. Nothing that exists changes, so no element needs a new version.

## The menu for keyboards and screen readers

- **Links and buttons, not `role="menu"`.** That role is for the menus of programs. Screen readers would then expect arrow keys, and the Tab key would skip everything.
- **An entry with a link and a submenu has both:** the link, and next to it a button. The button has the name of the entry, and screen readers say in their own language whether it is open. So there is no English word that nobody translates.
- **Submenus open with a click, not under the mouse.** Otherwise, they open by accident, and touch screens need a second way. It can be added later.
- Escape closes the innermost one and brings the focus back. Leaving a submenu with the Tab key closes it, so it never covers what has the focus.
- Without JavaScript, all entries are visible.
- **Our own class names** instead of Bootstrap's `navbar`: templates such as Cassiopeia change `navbar` in their header, and Bootstrap's menus have only one level.
- Nobody has tried it with a screen reader yet. [The steps](../user-tests/4.0a-menu-with-screen-reader.md) are ready. The tests use axe-core for WCAG 2.2 AA and the keyboard.

## Security review

**Who:** Claude, which has also written the code. It is **not an independent review**. It was reading, together with the tests in `parts.php`.

- Every change, every version and the editor itself need the permission, and every change a form token. The settings cannot change the content, and a header cannot be made into a footer.
- The content goes through the same checks as that of a page.
- Titles and addresses from menus are escaped. An entry with an unsafe address, such as `javascript:`, is shown as text.
- The editor shows menus only as far as the user may see their entries.
- **Found and fixed while testing:** nothing that matters for security.
- **Known and accepted:** who may check in items of others can also release a header that somebody has open, as with pages.

## Decided by the project owner on 2 January 2027

- 4.0 is split into 4.0a and 4.0b.
- No template of our own for now. The tests have a very simple one.
- The version is 1.1.0, not a beta. So Joomla offers it to every website with Bootcraft.
