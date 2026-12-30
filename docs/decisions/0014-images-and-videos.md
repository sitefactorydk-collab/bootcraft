# 14. Images, videos and background images

- **Date:** 30 December 2026
- **Status:** accepted

Milestone 2.3 is split. 2.3a adds images, galleries, videos, background images and the media manager. 2.3b adds the other elements, which mostly need only definitions.

## What a page stores

```json
"image": { "src": "images/photo.jpg", "width": 1200, "height": 800 }
```

- **The address below the website**, not a full one, so a page survives a move to another domain or folder. `MediaResolver` makes the address for visitors. It is one more interface to the CMS, like `LinkResolver`.
- **Without Joomla's own addition** (`#joomlaImage://…`), because WordPress could not read it.
- **The size**, so that nothing jumps while the page loads. The editor measures it. AI apps leave it out if they do not know it.
- **The alternative text is a setting of its own.** It depends on the element: a background has none, and a linked image says where it leads. A template with an `img` but without `alt` is refused.

## Nothing from other companies before the visitor agrees

- YouTube and Vimeo are stored as `youtube:<id>` or `vimeo:<id>`, never as an address or as HTML. `video.ts` makes the address of the player from it. So a page, an add-on or an AI app cannot load any other address in a frame.
- The page holds only a notice, a button and a link. The frame is made after the click. The answer counts for one video and is not stored, so nothing has to be explained or withdrawn.
- Video files, captions and preview images must be on the website itself, because browsers contact their server at once.
- **Images can be on other websites.** Cloud storage for Joomla's media manager and content networks need that. The setting for AI apps says what it means for visitors.
- Nothing plays by itself. Templates have no `autoplay`, and `controls` is required.

## Elements

- **They have small style sheets and scripts of their own**, in `packages/elements/assets/`. Bootstrap has no classes for shapes of images or for an enlarged view. Pages without these elements do not load them.
- The enlarged view of the gallery is a `dialog` of the browser. That keeps the focus inside, closes with Escape and gives the focus back. Without JavaScript, the link opens the file.
- Conditions can say `any`, because the video element needs a file or an address.

## Background images are styles

They are in `styles.json`, so every element can have one, with values for each screen size. The page format stays version 2. Characters that could end the CSS around an address are encoded.

## The media manager

The editor opens Joomla's own media manager in a dialog and listens for the event with which it reports a click. Joomla's media field works the same way, but its script needs the field around it. Only users with "Access Administration Interface" for Media get the button, because Joomla refuses all others.

## The preview resolves addresses itself

Elements are made in the window of the editor, where `images/photo.jpg` would be a file of the administration. The browser asks for it even before the element is on the page. So the preview uses complete addresses.

## Not included

See "Later ideas" in `PLAN.md`: choosing several images at once, a colour over background images, smaller files for small screens, and the media manager for AI apps.
