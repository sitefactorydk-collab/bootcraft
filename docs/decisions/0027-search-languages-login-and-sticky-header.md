# 27. Search, languages, login, and a header that stays at the top

- **Date:** 2 January 2027
- **Status:** accepted

## The CMS makes the forms, shared code makes the HTML

Shared code knows only `VisitorTools`: where a form is sent, what the CMS calls its fields, the languages, a few pages, and words. `SiteVisitorTools` is Joomla's part. WordPress can give its own in 5.3.

| Question | Decision |
|---|---|
| Why not Joomla's modules? | Templates change their HTML, and the preview could not show it. The same reason as for the menu in [0026](0026-header-and-footer.md) |
| Where do words such as "Password" come from? | From Joomla's language files. So they are translated wherever Joomla is, and one header is enough for several languages |
| Who finds the translation of a page? | The helper of Joomla's own language switcher. It knows pages, articles and the components of others |
| No flags | A flag stands for a country, not a language. The name of the language, written in itself, is clear to everybody |
| Who can use forms in a template? | Only our own elements. An add-on or an element made by AI could otherwise ask for passwords |
| What does the editor show? | What a guest sees. It gets no form token and no name |

**The language switcher and the login reuse the menu:** the same class names, style sheet and script. So they open, close and react to Escape in the same way, and there is only one script to test. Our own elements can share a file now, and a page loads it once.

**The form token** is written exactly as Joomla writes it. Joomla finds it that way in pages from its cache, and replaces it by that of the visitor. `tools.php` logs in from such a page.

## Smart Search finds pages

Decided by the project owner on 2 January 2027, because a search that does not find the pages of the website would be of little use. A plugin of the group `finder` gives Joomla the readable copy of a page, as articles have it.

- Joomla checks the status, the access level, the language and the dates.
- A page with **noindex** is left out. Joomla does not do this for articles. But a page that should not be found, such as a page of thanks after an order, needs a way to say so.
- Uninstalling takes the pages out of the index.

## The header that stays at the top

**With a script, not with CSS alone.** `position: sticky` ends where the element around it ends. In Cassiopeia, that is the header of the template, which scrolls away. So `sticky.ts` makes the header `fixed` when it reaches the top, and keeps its place free.

| What could go wrong | What the script does |
|---|---|
| The header covers the target of a link | `scroll-padding-top` is as high as the header |
| It covers what has the focus (WCAG 2.4.11) | The page is moved, but not after a click, or the page would move away under the mouse |
| It takes too much of a small or enlarged screen | It scrolls away if it is higher than a third of the window |
| White text above a white page | It takes the background of the template with it |
| A long menu does not fit below it | The menu scrolls inside itself |
| The template moves or blurs the area around it, which makes `fixed` impossible | It notices, and scrolls away as usual |

It is a setting of the header, not of a section. So no element gets a new version, and there can be only one. The table has the new column `sticky`. If it is missing after an update that went wrong, the header is shown without staying at the top.

## A real page in the editor

The editor asks the website for a real page with an empty place in the position of the header, and puts the preview there. So it has the same style sheets and the same space as for visitors. The tests compare place and size with the public page.

- **Which page:** the home page if the header is there, or else the first one where it is.
- **The address has a key,** made from the secret of the website. Nobody else can ask for such a page. It holds nothing that visitors may not see.
- **Nothing in the page around it works:** scripts, frames and everything that reacts to events is taken out, and the rest is `inert`. What floats above the page is hidden, or a cookie banner would cover the header.
- **If the page does not come,** the editor shows the header alone, as before, and says so. This also tells people that they have chosen a position which the page does not have.

## Security review

**Who:** Claude, which has also written the code. It is **not an independent review**.

- Logging in and out goes to Joomla's own tasks, with its form token. Nothing of it is ours. The address to return to is checked by Joomla.
- The name of the user, words and addresses are escaped. An address of a language that is not safe is left out.
- Passwords never reach our code.
- The place for the editor cannot be asked for without the key, and shows no content.
- HTML from the website gets into the administration only after everything active is taken out. The tests try scripts, handlers, frames and dangerous addresses.
- **Known and accepted:** the address with the key works until the secret of the website changes. It shows a public page with an empty place, and nothing else.

## Found and fixed while testing

- **Menu:** if a submenu made an open menu wider, a part of it could be outside of the window.
- **Passwords in the preview:** Chrome filled the saved login of the person who edits the page into the login form of the page around the header. It went nowhere, but a preview must not have it. In every preview, a field for a password is an ordinary one now.
- **URL rewriting:** in the administration, Joomla then gives an empty address for the home page. So the editor did not find the page around a header. Only the development site showed this, because the test sites had no rewriting. `SiteAddress` takes care of it now, and `parts.php` tests it.
