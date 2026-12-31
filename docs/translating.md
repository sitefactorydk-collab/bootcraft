# Translate Bootcraft

Bootcraft is in English. All of its texts are in Joomla's language files, each with a constant, so you can translate it into any language without changing code.

## The files

| File | Texts |
|---|---|
| `administrator/components/com_bootcraft/language/en-GB/com_bootcraft.ini` | Nearly everything: the administration, the editor, and the names and descriptions of all elements, styles and icons |
| `administrator/components/com_bootcraft/language/en-GB/com_bootcraft.sys.ini` | The menu, the menu item type and the list of extensions |
| `components/com_bootcraft/language/en-GB/com_bootcraft.ini` | Two messages for visitors |
| `plugins/webservices/bootcraft/language/en-GB/plg_webservices_bootcraft.sys.ini` | The plugin for AI apps in the list of plugins |

In the repository, they are in `joomla/component/administrator/language`, `joomla/component/site/language` and `joomla/plugins/webservices/bootcraft/language`. Take them from an installed website or from the ZIP, because `{{DISPLAY_NAME}}` in the repository is a placeholder that only the build replaces.

## Change a few texts

Open **System > Manage > Language Overrides**, choose the language and **Administrator**, and press **New**. You can search for a text or its constant. This is enough for a word that you do not like, and it stays when Bootcraft is updated.

## Make a whole translation

This example is Danish. Its tag is `da-DK`; use that of your language. The language must be installed in Joomla first, under **System > Install > Languages**.

1. Make a folder `da-DK`, and copy `com_bootcraft.ini` and `com_bootcraft.sys.ini` of the administration into it.
2. Translate what is between the quotation marks:

   ```ini
   COM_BOOTCRAFT_EDITOR_ADD_ELEMENT="Tilføj %s"
   COM_BOOTCRAFT_ELEMENT_HEADING_TITLE="Overskrift"
   ```

   - Never change the constant in front.
   - Keep `%s`, `%d`, `%1$s` and `%2$s`. Bootcraft puts names and numbers there. `%1$s` and `%2$s` may change places, `%s` may not.
   - Write `\"` for a quotation mark inside a text, or use other ones, such as „ “ or ” ”.
   - Save the files as UTF-8.
   - Texts with `_ELEMENT_ICONS_…_WORDS` are words for the search. Write what people in your language would look for.
3. Next to the folder, put a file `bootcraft_da-DK.xml`:

   ```xml
   <?xml version="1.0" encoding="UTF-8"?>
   <extension type="file" method="upgrade">
       <name>Bootcraft: Danish</name>
       <version>1.0.0</version>
       <description>Danish translation of Bootcraft</description>
       <fileset>
           <files folder="da-DK" target="administrator/language/da-DK">
               <file>com_bootcraft.ini</file>
               <file>com_bootcraft.sys.ini</file>
           </files>
       </fileset>
   </extension>
   ```

   For the messages to visitors, add a second `<files>` with another folder and `target="language/da-DK"`.
4. Make a ZIP of the XML file and the folder, and install it under **System > Install > Extensions**.
5. Log in with the new language.

An update of Bootcraft leaves your files alone, because they are in Joomla's own language folder.

**If a text is missing** in your translation, for example a new one after an update, the page list and the editor show it in English. Only the screen **Options** shows the constant instead, because Joomla loads the texts there itself. So copy the whole file, and leave in English what you have not translated yet.

## What is not in these files

- **Words that elements bring for visitors,** such as "Load video", and the example texts of page templates. They become part of the page, and you change them there.
- **Add-ons** have language files of their own, see [How to make an add-on](add-ons.md).
- **Custom elements** can be translated with an override. The constants are described under [Translations](element-definitions.md#translations).

## For developers

- No text for people may stand in the code. Add it to `com_bootcraft.ini` with a constant that starts with `COM_BOOTCRAFT_`.
- The texts of elements are defined in `packages/elements`, because WordPress will use them, too. After a change there, run `composer texts`. It writes them into the language file, and a test fails if you forget it.
- If the meaning of a text changes, give it a new constant. Otherwise, translations keep the old meaning.
