# 11. Elements that are made on the website

- **Date:** 30 December 2026
- **Status:** accepted. It answers the open points of [decision 0010](0010-how-add-ons-work.md).

## Decision

- An AI app, or a person with a file, can make **custom elements**. They use the same definitions as add-ons, plus CSS and, with a permission, JavaScript. Never PHP.
- **Nothing takes effect before a person approves it.** That is true for new elements and for every change. Meanwhile, pages use the approved version, and a new element cannot be put on a page at all.
- **Their type is always `custom/…`.** Add-ons cannot use this vendor name, so nobody can take over an element of somebody else.
- **The website takes care of versions.** The maker sends the whole element. If the settings have changed, the version is raised. The website then tries out the change with every kind of value that pages can hold, and refuses it if something would be lost. The maker has to add migration steps.
- **Making elements is not a level of AI access, but an addition to it** (`elements:draft`). As a fourth level, it would have included publishing.

- **Assistants send settings as a list**, not as an object as in definition files. Claude's connector sorts the keys of objects, so the user saw the settings in alphabetical order. This only came up with a real AI app.

## What custom elements may not have

| Part | Rule | Why |
|---|---|---|
| `assets` | Not possible. CSS and JavaScript are part of the element. | There is no folder with files. |
| `data-*` | Only names that start with `data-custom-<name>` | `data-bs-*` starts scripts of Bootstrap, and Joomla and templates have others, such as `data-joomla-dialog`. |
| `input` | Only together with JavaScript | It does nothing without. So it needs the same permission. |
| Loops | Inside a loop, only lists of the entry | A few short lists could otherwise be multiplied until the memory is full. |
| CSS | Every selector starts at the element. Nothing can be loaded. | See `StyleSheet.php`. It accepts only what is known to be harmless, and changes nothing. |
| Invisible characters | Not possible anywhere | Whoever approves an element must see what it really contains. |

## Permissions

| Permission | For |
|---|---|
| Create Elements | Making, changing and importing drafts, also with an AI app |
| Approve Elements | Approving and deleting |
| Use Custom Code | Needed in addition for JavaScript that nobody has approved yet: to save it, and to approve it |

At first, only Super Users have them, as always in Joomla. An AI app also needs the box "Also make new elements" when it is connected. It is off by default.

## Security review

Checked in the code, with unit tests, with `tests/joomla/elements.php` on real sites, and in a browser.

| Question | Answer |
|---|---|
| Can a template run PHP or read files? | No. It is data, and there is nothing in it that could name either. |
| Can it output something unescaped? | No. It is the same renderer as for all elements. Tags, attributes and classes come from fixed lists. |
| Can CSS reach the rest of the page, or load something? | Not with a selector or an address. The first version of the check let `"</style>"` pass inside a text. A test found it. |
| Can an AI app approve? | No. There is no tool for it. It needs the administration, a form token and the permission. |
| Can an element change between looking and approving? | No. The button sends a fingerprint of what was shown, and the database is only changed if it still matches. |
| Can a draft attack the person who looks at it? | It is shown in a frame that runs no JavaScript. Everything else is escaped. No other website can show the screen. |
| Can an app delete elements? | Only drafts. |
| Can an imported file do more? | No. It goes through the same checks and is a draft, too. |
| What if the permission is taken away? | The app loses the tools at once. |

**Remaining risks, all known:**

- CSS can make an element cover the rest of the page, for example with `position: fixed`. The person who approves it sees this in the preview.
- Approved JavaScript can do everything in the browser of visitors and logged-in users, and can load more from elsewhere. The screen says so.
- Titles and descriptions are read by every AI app that is connected later. They could hold instructions. They are marked as descriptions, and a person has approved them.
- Everyone who may create elements can change each other's drafts.
- This was a review by the developer (Claude), not by an independent person. That belongs before the public beta (2.6).

## Not included

- An editor for elements in the administration. A person can only make one with an AI app or a file.
- Earlier versions of an element. Exporting it first is the way to keep one.
- Images in elements, which need the media manager (2.3).
