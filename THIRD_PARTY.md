# Third-party software

Every dependency must be compatible with GPL-2.0-or-later. Check the licence and add it here before using it.

## Included in the installable ZIP

The editor is compiled into one JavaScript file. Logos among the icons are trademarks of their owners. The full licence texts are in `media/com_bootcraft/licenses.txt`.

| Software | Version | Licence | Used for |
|---|---|---|---|
| [GrapesJS](https://github.com/GrapesJS/grapesjs) | 0.23.9 | BSD-3-Clause | Canvas of the editor |
| [Bootstrap Icons](https://github.com/twbs/icons) | 1.13.2 | MIT | Icons on pages. A part of them is in `packages/elements/resources/icons.json` |

GrapesJS brings copies of these: Backbone 1.4.1, Underscore 1.13.8, CodeMirror 5.63.0, codemirror-formatting 1.0.0, Cash, Spectrum 1.8.0, TinyColor 1.1.2, Backbone.Undo.js 0.2.6 and keymaster. All use the MIT licence. After an update of GrapesJS, check this list and `build/licenses-other.txt`.

## Used for development only

These are not part of the ZIP. Composer and npm also install the packages they depend on. Run `composer licenses` for PHP; `package-lock.json` lists the licences for npm.

| Software | Version | Licence | Used for |
|---|---|---|---|
| [PHPUnit](https://github.com/sebastianbergmann/phpunit) | 10.5 | BSD-3-Clause | Unit tests |
| [PHP_CodeSniffer](https://github.com/PHPCSStandards/PHP_CodeSniffer) | 3.13 | BSD-3-Clause | Code style |
| [Ajv](https://github.com/ajv-validator/ajv) | 8.21.0 | MIT | Checking the exported JSON Schema |
| [esbuild](https://github.com/evanw/esbuild) | 0.28.2 | MIT | Compiling the editor |
| [axe-core](https://github.com/dequelabs/axe-core) | 4.14.1 | MPL-2.0 | Accessibility checks in the browser tests |
| [Vitest](https://github.com/vitest-dev/vitest) | 5.1.2 | MIT | Editor tests |
| [jsdom](https://github.com/jsdom/jsdom) | 31.3.0 | MIT | A browser without a window, for the editor tests |
| [Prettier](https://github.com/prettier/prettier) | 3.10.3 | MIT | Code format |
| [ESLint](https://github.com/eslint/eslint) and [typescript-eslint](https://github.com/typescript-eslint/typescript-eslint) | 10.17.0, 8.79.0 | MIT, with parts under Apache-2.0 | Code checks |
| [Playwright](https://github.com/microsoft/playwright) | 1.66.1 | Apache-2.0 | Tests in real browsers |
| [TypeScript](https://github.com/microsoft/TypeScript) | 6.0.3 | Apache-2.0 | Type checks |

**Exception:** TypeScript, Playwright and some parts of ESLint and Vitest use Apache-2.0, which is not allowed for software that we ship. They are only tools: they check our code, and nothing of them ends up in the ZIP. esbuild does the compiling. The project instructions ask for TypeScript and ESLint, and [decision 0007](docs/decisions/0007-playwright-for-browser-tests.md) allows Playwright.

`tests/fixtures/bootstrap-5.3-classes.txt` is a list of the class names in [Bootstrap](https://github.com/twbs/bootstrap) 5.3.9 (MIT). A test uses it to check that the renderer only outputs classes that exist.
