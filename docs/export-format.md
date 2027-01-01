# The file for export and import

A ZIP file that holds pages and saved sections with everything they need. It contains no code of a CMS, so that WordPress can read it later. `packages/transfer` writes and reads it. [Decision 0024](decisions/0024-languages-export-and-import.md) says why it is like this.

```text
bootcraft.json         The list of everything else
pages/1.json           A page, in the normal page format
sections/1.json        A saved section: a page with one section
elements/1.json        A custom element, as exported under "Custom elements"
media/1-photo.jpg      A file. The number comes from us, the rest is only for people
```

`bootcraft.json`:

```json
{
  "format": "bootcraft-export",
  "formatVersion": 1,
  "pages": [
    {
      "file": "pages/1.json",
      "title": "About us",
      "alias": "about-us",
      "language": "en-GB",
      "description": "For search engines",
      "robots": "",
      "address": "index.php?option=com_bootcraft&view=page&id=5",
      "translation": null
    }
  ],
  "sections": [{ "file": "sections/1.json", "title": "Hero" }],
  "elements": [{ "file": "elements/1.json" }],
  "media": [{ "file": "media/1-photo.jpg", "address": "images/photo.jpg" }],
  "design": { "colors": [{ "id": "brand", "title": "Brand", "value": "#0b6b61" }], "fonts": [] }
}
```

- **`address` of a page:** links to this page in the same file are written exactly like this, with nothing but an anchor behind. Whoever imports the file replaces them.
- **`address` of a file:** the same for images and other files on the pages.
- **`translation`:** pages with the same number are translations of each other.
- **`design`:** only the global colours and fonts that the pages use.

## Rules for reading

Whoever reads the file must not trust it. `ArchiveReader` refuses the whole file if one of these is not met:

- All keys above are there, and no others.
- Everything in the ZIP is listed, everything that is listed is in it, and nothing twice.
- Names in the ZIP are like those above. So no name can lead to another folder, and nothing is unpacked by its name.
- Addresses of files are on the website itself.
- At most 5000 files, 5 MB for each page, 50 MB for all pages, sections and elements, and 2 GB for everything. Sizes are checked while reading, not only in the list of the ZIP.

After that, `PageReader` checks the pages like those that somebody saves, and the CMS checks the files like those that somebody uploads.

## Changes

A change that older versions cannot read needs a new `formatVersion`. Older files must stay readable.
