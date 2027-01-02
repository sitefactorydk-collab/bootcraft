# 18. Update server

- **Date:** 31 December 2026
- **Status:** accepted

## Decision

- The update server is one XML file, `extension.xml`. No program runs there.
- It is at `https://www.sitefactory.dk/cms-extensions/joomla/pkg_bootcraft/extension.xml`, next to those of the other extensions of Sitefactory. The ZIP is in the same folder, with its version in the name.
- `build/build.php` writes it together with the ZIP. It holds the SHA-512 checksum of exactly this ZIP. Joomla refuses any other file. A new build of the same version has another checksum, so publish both files of one build.
- The address is `updateServer` in `project.json`. If it is empty, the package has no update server and no file is made.
- `downloads` in `project.json` is the folder of the ZIP. **Upload the ZIP first and then `extension.xml`**, so that Joomla never finds a version that is not there yet.
- Only https is accepted. The one exception is `127.0.0.1`, for tests.

## Betas are not marked as betas (only until 1.0)

Joomla has a mark for betas (`<tag>beta</tag>`). By default, it then hides the update. Every tester would have to change **System > Global Configuration > Installer > Minimum Stability**, and would then also get betas of all other extensions. So we leave the mark out, and the version number says that it is a beta.

The first beta is `1.0.0-beta1`, then `1.0.0-beta2`, and so on. The project owner has decided this on 1 January 2027. Joomla and PHP sort them correctly, also before `1.0.0`. `install-cycle.sh` proves that Joomla offers and installs a beta.

**When 1.0 is published, look at this again:** betas after it must not reach everybody. They need the mark or a file of their own.

## After 1.0: betas are marked

- **Date:** 2 January 2027

Everybody who has installed Bootcraft uses the same address. So from now on, `build.php` marks every version:

- `1.1.0` has the mark `stable`. Everybody gets it.
- `1.1.0-beta1`, `-alpha1` or `-rc1` has its own mark. Joomla only offers it to people who have set **Minimum Stability** to it.
- The file for a beta **also names the last stable version**. Otherwise, people with an older version would find nothing. Its number and checksum must be in `project.json` as `stable`, or the build stops. Keep the ZIP of that version on the server.

`tests/joomla/updates.php` shows with Joomla's own screen that a beta is not offered at first, and is offered after the change of the option.

A file of its own for betas would need another address in the package. People would then have to install something to get back to stable versions.

## The address

Every installed copy remembers it, so it must stay. The domain belongs to the project owner.

## Tests

`tests/Build/UpdateFeedTest.php` compares the file with the ZIP and the manifest. `tests/joomla/updates.php` uses Joomla's own screen on a real site: it finds the version, refuses a changed ZIP, and installs the right one.

## Not included

Signatures. The checksum protects against a changed ZIP, but not against somebody who can change `extension.xml`. Joomla supports signed updates only for itself.
