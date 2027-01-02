# Texts for Joomla's directory of extensions

For the form at [extensions.joomla.org](https://extensions.joomla.org). The project owner submits it with his account. The names of fields can be different there.

**Before you submit:** 1.2.0 is on the update server, its address for downloads works without a login, and the release on GitHub is published. Joomla's trademark must not be part of the name, so it is "Bootcraft" alone.

| Field | Text |
|---|---|
| Name | Bootcraft |
| Version | 1.2.0 |
| Category | The one for page builders or for authoring and content. Choose it in the list |
| Type | Free |
| Licence | GPLv2 or later |
| Joomla | 5 and 6. It needs 5.4 or later |
| Includes | Component, module, plugins |
| Uses Joomla's update system | Yes |
| Download | https://www.sitefactory.dk/cms-extensions/joomla/pkg_bootcraft/pkg_bootcraft-1.2.0.zip |
| Website, support | https://github.com/sitefactorydk-collab/bootcraft |
| Documentation | https://github.com/sitefactorydk-collab/bootcraft/blob/main/docs/guide.md |
| Demo | Leave it empty. A link must work, and the development site is not a demo |

## Short text

> Free, open source page builder for pages, articles and modules. Visual editor, standard Bootstrap 5, no paid version.

## Long text

> Bootcraft is a visual page builder for Joomla 5.4 and 6. Build pages, articles and modules by dragging, and write directly on the page. What you see is what visitors get.
>
> **Everything is included.** There is no paid version, no account and no licence key.
>
> **What you can build with**
>
> - 35 elements: sections, rows and columns, headings, texts, images, galleries, videos, buttons, cards, tables, accordions, tabs, carousels, modals, counters and more
> - Spacing, text, backgrounds, borders and shadows for every screen size
> - Global colours and fonts: change them once, and every page follows
> - Saved sections and six page templates
>
> **Part of Joomla**
>
> - Use it in normal Joomla articles. Lists, search, feeds and workflows go on working, and the text stays readable if you remove Bootcraft
> - Headers and footers for the whole website, with a menu for every screen, search, language switcher and login. If you want, the header stays at the top
> - A module for any template position
> - Joomla's media manager, permissions, custom fields and language associations
> - Every change is kept as a version, and two people cannot overwrite each other unnoticed
> - Export and import pages with their images
>
> **Clean and light.** Pages are standard Bootstrap 5.3 and load only what their elements need. Nothing comes from other servers, and videos ask visitors first.
>
> **For AI apps, if you want.** AI apps such as Claude can build drafts on your website with your permissions. This is experimental, and switched off until you allow it.
>
> **Good to know:** the administration is in English, and can be translated. Forms and dynamic content are planned. The release notes say what has not been tested yet.

## Pictures

The form asks for a logo or picture. Take them from a page with your own images: the editor with a page, the same page on a phone, and the styles on the right. Do not use Joomla's logo.

## If somebody from the directory asks

- **Where is the licence of the editor?** GrapesJS (BSD-3-Clause) and Bootstrap Icons (MIT) are in `media/com_bootcraft/licenses.txt`, and `THIRD_PARTY.md` lists them.
- **Does it contact other servers?** Only Joomla's update check, and the website of an AI app at the moment when somebody connects this app. The second one is off at first.
- **`$this->input` in controllers:** the program means the input of the application. In controllers, the property is not outdated.
- **Base64:** the sign-in for AI apps (PKCE in OAuth) and the addresses of Joomla's own forms need it.
