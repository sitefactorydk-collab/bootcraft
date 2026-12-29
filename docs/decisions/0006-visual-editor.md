# 6. How the visual editor works

- **Date:** 29 December 2026
- **Status:** accepted

## GrapesJS is only the canvas

GrapesJS shows the elements, selects them and moves them. Everything else is our own: element list, settings, top bar, saving. Its panels, storage, shortcuts and style manager are off.

- Every element is the same GrapesJS component type. Its data is one property, in our format. `adapter.ts` is the only place that converts, in both directions.
- What an element looks like comes from its template. GrapesJS never produces HTML that is stored or shown to visitors.
- **Two defaults of GrapesJS are switched off on purpose:** it reports its use to `app.grapesjs.com` and loads icons from a CDN.

## The preview

- The TypeScript renderer does the same as `TemplateRenderer.php`. A test compares both for all sample pages and for every option of every element at every screen size.
- The style sheets come from the website: a small public view (`view=canvas`) shows an empty page in the site's template, and the editor takes the styles from there. So the preview has the colours and fonts of the template, and the setting "Load Bootstrap CSS" applies as well. If the website is offline, the preview uses Joomla's own Bootstrap.
- The preview always has a fixed width (1280, 768 or 375 px) and is made smaller to fit, so that the right screen size applies.
- An element that visitors would not see, such as a heading without text, has a placeholder.

## Saving

- The settings form and the editor are two screens. The form no longer holds the content, so an old form cannot overwrite newer content.
- `page.saveContent` saves only the content, through `PageModel::save()`. It checks the form token, that the user has opened the page, and the permission. Its answer holds the stored page. If Joomla's text filter has removed something, the editor shows the result.
- If the user was logged out, nothing is lost: after logging in again in another tab, the editor gets a new form token and saves.
- The editor does not correct what the user typed. An address that is not allowed is marked at once, and the server refuses it.

## Not included

Undo, copy and paste, shortcuts, a layer tree and typing directly on the page. They belong to milestone 2.1. GrapesJS's own versions are off, because they do not know our rules, for example that ids are unique.
