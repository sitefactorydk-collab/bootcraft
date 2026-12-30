# 15. Raw HTML, icons and the other content elements

- **Date:** 30 December 2026
- **Status:** accepted

## Raw HTML

A script on a page can do everything that the person who looks at it can do. If that is an administrator, it can take over the website. So whoever can write raw HTML has this power.

### Who may use it

- **A permission of its own**, "Use Raw HTML" (`html.edit`). At first, only Super Users have it. It is not part of "Use Custom Code": to put a widget on a page is another task than to approve elements.
- With it, the HTML is stored as it was written. Joomla's text filters do not apply, because the permission would then have no use.
- **`PageReader::read()` refuses it unless the CMS says that the user may use it.** A CMS that forgets to ask is safe.
- Only our own elements can have a setting of the type `html`. Definitions of add-ons and of elements made on the website are refused.

### Pages that hold it already

Somebody without the permission can edit the rest of the page, and move, style or delete the raw HTML. The element passes if the saved version of **this page** holds one with **the same id and exactly the same settings**. So these are refused: another code, another answer to "Ask visitors first", another text of the notice, a copy, and a copy on another page.

- If they delete it and save, they cannot bring it back.
- If the permission is taken away from somebody, what they have written stays on the pages.
- They can publish a page with raw HTML if they have the permission to publish.

### AI apps

- An app needs the permission of its user **and** the box "Also use raw HTML" (`pages:html`) when it is connected. The box is off, and only users with the permission see it. Both are checked on every request. Apps that were connected before do not have it.
- Without it, the rules for pages that hold raw HTML already apply, and the tools tell the app about them. It cannot copy such a page.

### The preview

- The HTML is only shown in a frame with `sandbox="allow-same-origin"`. Without `allow-scripts`, no script runs, whether in a tag, an attribute or an address. `allow-same-origin` only lets the editor measure the height. **Never allow both together.**
- A Content Security Policy blocks everything from other websites. `meta`, `base` and `link` are taken out, except style sheets, because the policy does not cover all they can do. The frame gets the HTML only after it is loaded: Firefox reads ahead, and sometimes loaded an image before the policy of the same page applied. A test found it.
- So the preview differs from the page if the HTML has scripts or loads something. This is the only exception from the rule that both must be the same.

### Visitors

"Ask visitors first" is **on by default**. The HTML then waits as text in an attribute, where browsers load nothing of it, until the visitor presses a button. The answer counts for this one element and is not stored. `html.ts` then runs the scripts in their order. Scripts that need `document.write` or wait for the page to load do not work this way.

### Security review

Checked in the code, with unit tests, with `tests/joomla/html.php` on real sites, and with `tests/e2e/html.spec.ts` in browsers.

| Question | Answer |
|---|---|
| Can somebody without the permission get raw HTML onto a page? | Not with the editor, a made up request, a copy, an exchange of two elements, or an AI app. |
| Can raw HTML attack the person who edits the page? | Not in the editor. A test opens a page with about 20 kinds of attacks. No script runs, and a second server gets no connection. |
| Can another setting be shown as raw HTML? | No. The template can only name a setting of the type `html`. |
| Does it start before the visitor agrees? | No. It is escaped text until then. |

**Remaining risks, all known:**

- On the public page, raw HTML can do everything, also to administrators who look at it while logged in.
- An app that may use raw HTML could follow a harmful instruction in a page and write a script. Drafts are not visible to visitors, but a person can publish one without having looked at it.
- A script can depend on other elements of the page, which others may change.
- This was a review by the developer (Claude), not by an independent person. That belongs before the public beta (2.6).

## Icons

- **[Bootstrap Icons](https://icons.getbootstrap.com) (MIT).** Font Awesome Free, which Joomla brings, has icons under CC BY 4.0. That is not compatible with version 2 of the GPL, and WordPress does not bring it.
- **A choice of 243**, in `build/icons.txt`, with titles and words for the search. `npm run icons` makes `icons.json`. All 2000 would be too much for the editor and for AI apps. Names must never be removed.
- **Pages store the name**, and the picture is drawn into the HTML. So visitors load nothing for it.
- Logos of companies are trademarks. Whoever uses them on a page is responsible for that.

## The other elements

- They only need definitions and small style sheets. The template language got `{"icon": …}`, tags for tables, and conditions for the first entry of a list (`{"position": "first"}`).
- **Tables** are lists in lists, which nobody wants to fill in one by one. So the setting has a control of its own, a grid that also takes cells from a spreadsheet. Cells hold plain text.
- **Alerts** cannot be closed, because that needs JavaScript (2.4).
