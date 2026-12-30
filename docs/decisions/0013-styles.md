# 13. Styles, and global colours and fonts

- **Date:** 30 December 2026
- **Status:** accepted. It answers what [decision 0008](0008-proof-of-concept-review.md) left open for 2.2.

## Styles have their own key, and the page format is version 2

```json
"props": { "container": "fixed" },
"styles": { "paddingTop": { "base": 40, "md": 80 }, "backgroundColor": { "base": "global:brand" } }
```

The other way was shared settings in `props`. That would have been worse:

- **Names would clash.** The button has `color` and `style` already, and add-ons choose their own names.
- **Versions would get mixed up.** Every new style would raise the version of every element, also of those that belong to others.

`styles` is optional and left out if it is empty. So a page of version 1 is correct in version 2, too, and only its number changes with the next save. This is also true for elements of missing add-ons, which nobody can look into. Version 0.9 cannot open pages that were saved with 0.10.

- **There is one list of styles**, in `packages/elements/resources/styles.json`, with limits, texts and CSS. The page reader, both renderers, the editor, the JSON Schema and AI access read it.
- **Every style can have a value for every screen size**, from that size upwards. None is required, not even `base`.
- An element definition can allow only some styles (`"styles": ["marginBottom", "@visibility"]`), and mark the tag that gets them.
- A change that old pages would not survive needs `schemaVersion` 3.

## Pages get a small style sheet of their own

`StyleRenderer.php` writes the CSS for exactly the styles on the page, and Joomla puts it into the head. The editor makes the same text in `styles.ts`, and tests compare both for every value of every style at every screen size.

- **Not Bootstrap's utility classes.** They have five steps for spacing, no free colours, and mostly no screen sizes.
- **Every rule has its class twice** (`.sfpb-style-a1.sfpb-style-a1`), so that it counts more than what Bootstrap and templates say, for example about a button under the mouse.
- **Sizes of texts are in `rem`**, so that they grow with the setting of the visitor's browser.
- **Visibility** is a rule for one range of sizes each. To show something again, no rule has to know whether it was a block or a flex box.

## Columns have a box inside

Bootstrap makes the gap between columns with their own padding, so two coloured columns would touch. A column therefore has a `div` inside, which gets its styles. **This changes the HTML of existing pages, but not their look.** Rows have no spacing, background or border, because their margins belong to the gap. Sections and columns have them.

## Global colours and fonts

- Pages store `global:` and an id, never the colour. The website defines the CSS variables `--sfpb-color-<id>` and `--sfpb-font-<id>`, only on pages that use them. So a change reaches every page at once, also from Joomla's page cache.
- Colour settings of elements can use them, too, including those of add-ons.
- If one is deleted, CSS ignores the reference, and the element gets the colour or font of the template. The editor says "Deleted colour".
- They are in a table of their own, not in the options of the component, because Joomla's options form deletes what it does not know.
- **Changing them has its own permission**, "Edit Colours and Fonts", because it changes published pages. At first, only Super Users have it. AI apps can use them, but not change them.
- If somebody else has changed them in the meantime, saving is refused.
- **No fonts are loaded.** A global font is a kind of font that visitors have, and optionally the name of one that the template loads.

## In the editor

- The styles are in a second tab, for one screen size at a time. Choosing a size also shows the preview in that size. An empty field shows what applies from smaller sizes.
- The preview has a size for each of Bootstrap's six, instead of three.
- Hidden elements are hidden in the preview, as on the page. The layers show them, and say so.
- The colours and fonts have a dialog of their own. They are not part of the page, so undo does not reach them.

## Not included

- Background images: they need the media manager (2.3).
- Colour gradients, a style for the state under the mouse, and a warning about low contrast. See "Later ideas" in `PLAN.md`.
- Several builder parts on one page (3.1, 3.2) could use the same ids, for example after copying a page. Their classes then need something that tells them apart.
