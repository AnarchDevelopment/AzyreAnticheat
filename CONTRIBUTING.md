# Contributing to AzyreAC

Thanks for taking the time to contribute! The goal of this project is a
reliable, low-false-positive anticheat, and every contribution moves it
forward.

## Code of Conduct

This project and everyone participating in it is governed by the
[Code of Conduct](CODEOFCONDUCT.md). By participating, you are expected to
uphold this code.

## Getting started

1. Fork the repository.
2. Clone your fork:
   ```
   git clone https://github.com/<your-username>/AzyreAC.git
   ```
3. Create a feature branch:
   ```
   git checkout -b feature/your-feature-name
   ```

## Development

- This plugin targets **PocketMine API 2.0.0**. Code must stay compatible with
  that API (avoid methods that only exist in newer PocketMine versions — see
  `Ping.php` for an example of defensive API usage).
- The reference runtime source lives under `PocketMine-Source/` (do not commit
  it; it is gitignored).
- Before submitting, run `php -l` on every file you touched:
  ```
  php -l src/AzyreAC/AzyreAC.php
  ```

## Code style

- Tabs for indentation, matching the surrounding file.
- PSR-style docblocks on methods, using the inline `@param`/`@return` form
  already present in the codebase.
- No stray comments; if a comment is needed, explain *why*, not *what*.
- Keep checks self-contained: a new detection belongs in its own method (or
  file) and must not assume it knows every PocketMine API.

## Licensing

By contributing to this project, you agree that your contributions will be
licensed under the project's **GNU General Public License v3.0 (GPL-3.0)**.

## Reporting bugs and suggesting checks

- Open an issue describing the bug, the exact steps to reproduce, and the
  expected vs actual behavior.
- For a new check, describe the cheat, how it manifests server-side, and how a
  legitimate player could produce the same signal (false positives are the
  main concern).

## Pull requests

- Keep the PR focused on a single change.
- Run `php -l` over `src/` before opening the PR.
- Reference the issue your PR fixes, if any.
- Commits should be atomic and use a clear message; prefix with `feat:`,
  `fix:`, `refactor:`, `docs:`, `chore:`.

Thank you for contributing!
