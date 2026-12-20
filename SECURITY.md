# Security Policy

## Supported versions

| Version | Supported |
| --- | --- |
| latest (`main`) | :white_check_mark: |
| older tags | :x: |

Only the latest commit on `main` is actively maintained. Old releases do not
receive security updates.

## Reporting a vulnerability

If you find a security issue in AzyreAC, **do not open a public issue**.
Report it privately:

- Open a GitHub Security Advisory at
  https://github.com/iVyz3r/AzyreAC/security/advisories/new
- or send an email to the maintainers with the subject
  `[AzyreAC security]`.

Please include:

- The version / commit you found the issue in.
- A description of the vulnerability and its impact.
- Steps to reproduce it (if possible).
- Any mitigation you have already applied.

## What to expect

You will receive an acknowledgement within a reasonable time. We will work
with you to confirm the issue, fix it, and agree on a disclosure date before
publicizing it.

## Scope

This policy covers the plugin source under `src/` and the shipped
`plugin.yml`. Server configuration, PocketMine itself, and third-party
plugins are out of scope.
