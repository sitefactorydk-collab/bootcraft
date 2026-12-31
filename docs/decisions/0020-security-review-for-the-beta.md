# 20. Security review for the beta

- **Date:** 31 December 2026
- **Status:** done for version 0.15.0

**Who:** Claude, which has also written the code. The project owner has decided that this is enough for the beta. It is **not an independent review**, and the release notes must say so. The beta is for test websites only.

## What was read

- Every task in the administration: form token, permission, and what is saved.
- Sign-in for AI apps, their keys and tools, and the address in Joomla's API.
- Checking of page JSON, templates, CSS, links, formatted text and raw HTML, and the output for visitors.
- The previews in the editor and on the approval screen, and every place where JavaScript writes HTML.
- Loading of add-ons and custom elements.
- `npm audit`: no known problem in any package.

This was reading, together with the existing tests on Joomla 5.4 and 6. There was no scan from outside and no attack on the development site.

## Found and fixed

| Problem | Weight | Now |
|---|---|---|
| Changing the password did not end the connections of AI apps. Somebody who had connected an app with a stolen password kept access. | Medium | A connection belongs to the password it was made with. With a new one it ends at once, also for renewal. `tests/joomla/ai.php` tests it. |

If Joomla itself stores the same password in a new way, for example after a change of its algorithm, apps must be connected again, too.

## Nothing found

- Every change needs a form token and the permission, and the models check it again.
- Raw HTML can only be saved with its permission. Moving, copying, restoring versions, the library and AI apps do not get around it.
- No way was found to run a script through texts, links, images, colours, CSS or element templates.
- Previews run no scripts.
- All database queries use bound values or fixed names.

## Known and accepted

- Raw HTML and approved JavaScript can do everything in the browser. That is their purpose, and at first only Super Users may use them.
- An old renewal key still works for one minute, because an app can lose an answer.
- The list of pages shows titles of pages that the user may see but not edit, as Joomla does for articles.
- `extension.xml` is not signed. Whoever can change files on www.sitefactory.dk could offer a harmful update. Protect that access well.
- The checks on GitHub use other people's actions by version number and not by fixed content. They can only read the repository, and the ZIP of a release is not made there.
- The remaining risks in decisions [0009](0009-ai-access.md), [0011](0011-custom-elements.md) and [0015](0015-raw-html-and-other-content-elements.md).
