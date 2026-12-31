# 18. Update server

- **Date:** 31 December 2026
- **Status:** accepted for the technique. **Open:** the address, which the project owner chooses.

## Decision

- The update server is one XML file, `updates.xml`. No program runs there.
- `build/build.php` writes it together with the ZIP. It holds the SHA-512 checksum of exactly this ZIP. Joomla refuses any other file. A new build of the same version has another checksum, so publish both files of one build.
- The address is `updateServer` in `project.json`. While it is empty, the package has no update server and no `updates.xml` is made.
- `downloads` in `project.json` is where the ZIP is published: the releases on GitHub.
- Only https is accepted. The one exception is `127.0.0.1`, for tests.

## Betas are not marked as betas

Joomla has a mark for betas (`<tag>beta</tag>`). By default, it then hides the update. Every tester would have to change **System > Global Configuration > Installer > Minimum Stability**, and would then also get betas of all other extensions. So we leave the mark out, and the version number says that it is a beta.

**When 1.0 is published, look at this again:** betas after it must not reach everybody. They need the mark or a file of their own.

## The address

Every installed copy remembers it. So it should be on a domain that the project owner controls, even if GitHub Pages holds the file. The place can then change without changing the address.

## Tests

`tests/Build/UpdateFeedTest.php` compares the file with the ZIP and the manifest. `tests/joomla/updates.php` uses Joomla's own screen on a real site: it finds the version, refuses a changed ZIP, and installs the right one.

## Not included

Signatures. The checksum protects against a changed ZIP, but not against somebody who can change `updates.xml`. Joomla supports signed updates only for itself.
