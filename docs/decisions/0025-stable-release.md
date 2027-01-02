# 25. Stable release 1.0

- **Date:** 2 January 2027
- **Status:** accepted by the project owner

## Decided by the project owner

The plan asked for four things before 1.0. The project owner has decided on 2 January 2027 to release 1.0.0 without them:

| Left out | Consequence |
|---|---|
| A security review by somebody independent | The release notes, the README, the guide and SECURITY.md say so |
| The [test with a screen reader](../user-tests/2.6b-screen-reader.md) | The same |
| A test with people outside the project | The same |
| A release candidate | 1.0.0 follows directly after 1.0.0-beta4 |

All of them can still be done, and stay under "Later ideas" in `PLAN.md`.

## Security review for 1.0

**Who:** Claude, which has also written the code. It is **not an independent review**.

**What was read:** everything that has changed since the [review for the beta](0020-security-review-for-the-beta.md): the editor in articles and modules, copies of both, custom fields, the readable copy of a layout, export and import, translations, and the new sign-in for AI apps. This was reading, together with tests on Joomla 5.4 and 6. There was no scan from outside and no attack on the development site.

### Found and fixed

| Problem | Since | Weight | Now |
|---|---|---|---|
| With a forged "Save as Copy", somebody who may create articles could get the text and the layout of any article with a layout, also of one that is not published or not for them. The same worked for modules | 1.0.0-beta2, modules beta3 | Medium | The copy gets them only if the user may edit the original. `articles.php` and `modules.php` test it |
| A file that did not fit into the memory of PHP ended the import on an empty page, and left files behind | beta4 | Low | It is refused before anything is written |
| The message after an unexpected mistake during an import showed details of the server | beta4 | Low | They are in the log |
| Mistakes in the administration were not written to any log | beta1 | Low | They are in `com_bootcraft.php`, in Joomla's folder for logs |
| The screen of a custom element did not count modules that use it. So somebody could delete it without knowing | beta3 | Not security | It counts them |

### Nothing found

- Import: nothing is unpacked, all sizes are counted while reading, names cannot lead out of the media manager, and everything goes through the same checks as in the editor.
- Every change needs a form token and the permission for this article, module or page.
- Custom fields and raw HTML run no scripts in the editor.
- The readable copy of a layout holds no scripts and no unsafe links.

### Known and accepted

- What [decision 0020](0020-security-review-for-the-beta.md) lists, and the limits of the new sign-in in [decision 0009](0009-ai-access.md).
- If a list of apps holds a domain that somebody untrustworthy controls, this person can choose the name that the question shows. The question still says where the access goes.

## What 1.0 promises

- **Pages, articles and modules keep working after updates.** `install-cycle.sh` updates from the last published version, and GitHub from every one, with pages, articles, modules, versions, saved sections, global colours, a custom element and a connected AI app. What visitors see must be the same afterwards.
- A change of the page format needs a migration with a test, as before.
- Add-ons for 1.0 work in every 1.x. What [the guide for add-ons](../add-ons.md) describes only changes in 2.0.

## Joomla's directory of extensions

- Its [checklists](https://extensions.joomla.org/support/knowledgebase/submission-requirements/jed-entries-checklists) ask for a line in every PHP file that stops it from being opened directly. The shared code must not know Joomla, so `build.php` adds the line to the ZIP.
- **JED Checker 3.4.0**, the directory's own program, finds no errors in the package. It names 37 places with `$this->input` as outdated. That is a mistake of the program: it means the input of the application, and these are controllers, where the property is not outdated in Joomla 5.4 or 6. It also lists four uses of Base64 and twelve patterns to look at. They are the sign-in for AI apps and the checks of addresses and texts.
- The directory does not accept versions that are only for testing. So 1.0.0 is the first that can be submitted. [The texts are ready](../releases/joomla-directory.md).

## Tested with

- The new sign-in for AI apps with the real descriptions of Claude Code, Visual Studio Code and ChatGPT, on the development site. Only the question was opened. No app was connected.
- PHP 8.5, in addition to 8.1, 8.3 and 8.4.
- Files of 90 to 140 MB at the import, with 128 MB of memory for PHP.
- Another template than Cassiopeia: Astroid Template One 3.1.0 with Astroid Framework 4.0.3, by hand on a local website. Bootstrap's CSS was loaded once, and accordion, tabs and carousel worked. The template did not work completely there, also on Joomla's own pages, so this says little about it. A template without Bootstrap is part of the automatic tests.
