# 1. Joomla classes set their component name themselves

- **Date:** 29 December 2026
- **Status:** accepted

## Context

The project's PHP namespace is `Sitefactory\SFPageBuilder`. Joomla's usual pattern is `Vendor\Component\Name`, and `ComponentHelper::getComponentName()` works out `com_name` by looking for `\Component` in the namespace. With our namespace it returns the wrong name (checked in Joomla 5.4.12 and 6.2.2).

Joomla only guesses when a class has not set `$option`.

## Decision

Keep the agreed namespace. Every controller and model in `joomla/component` sets:

```php
protected $option = 'com_sfpagebuilder';
```

A site router based on `RouterView` must set `$name = 'sfpagebuilder'` for the same reason.

## Consequences

- `tests/Component/ExplicitOptionTest.php` fails if a controller or model leaves it out. It does not check routers, but `tests/joomla/pages.php` tests the addresses.
- The alternative was `Sitefactory\Component\SFPageBuilder` for the Joomla component only. It would remove this rule, but differs from the agreed name. Changing it is cheap until milestone 1.3 adds more classes.
