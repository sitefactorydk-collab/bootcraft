# Third-party software

Every dependency must be compatible with GPL-2.0-or-later. Check the licence and add it here before using it.

## Included in the installable ZIP

None yet.

## Used for development only

These are not part of the ZIP. Composer and npm also install the packages they depend on. Run `composer licenses` for PHP; `package-lock.json` lists the licences for npm.

| Software | Version | Licence | Used for |
|---|---|---|---|
| [PHPUnit](https://github.com/sebastianbergmann/phpunit) | 10.5 | BSD-3-Clause | Unit tests |
| [PHP_CodeSniffer](https://github.com/PHPCSStandards/PHP_CodeSniffer) | 3.13 | BSD-3-Clause | Code style |
| [Ajv](https://github.com/ajv-validator/ajv) | 8.21.0 | MIT | Checking the exported JSON Schema |

`tests/fixtures/bootstrap-5.3-classes.txt` is a list of the class names in [Bootstrap](https://github.com/twbs/bootstrap) 5.3.9 (MIT). A test uses it to check that the renderer only outputs classes that exist.
