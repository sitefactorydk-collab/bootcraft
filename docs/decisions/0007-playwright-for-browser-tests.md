# 7. Playwright for the automatic browser tests

- **Date:** 29 December 2026
- **Status:** accepted by the project owner, to be added in milestone 1.5

## Context

The end-to-end test needs a real browser. Playwright uses the Apache-2.0 licence, which is not allowed for software that we ship.

## Decision

Playwright is allowed as a development tool, like TypeScript. It must never be part of the ZIP, and no code from it may be copied into ours. When it is added, it goes under "Used for development only" in `THIRD_PARTY.md`.

The alternative was to control Chrome directly through its DevTools protocol. That needs no dependency, but more code of our own, and it covers only Chrome. Playwright can also test Firefox and WebKit.
