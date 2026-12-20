# AzyreAC

A lightweight anticheat plugin for **PocketMine (API 2.0.0)** servers.

AzyreAC detects common cheating behaviors without spamming false positives on
legitimate play: normal falls, swimming, knockback and high ping are all
accounted for.

## Features

| Check | Detects | Message suffix |
| --- | --- | --- |
| **Speed** | horizontal movement above the expected sprint speed (ping-compensated) | `speed` |
| **Motion** | vertical movement: jumping higher than allowed or falling beyond terminal velocity | `motion` |
| **Glide** | falling slower than gravity would allow (slow-fall) | `glide` |
| **Reach** | melee attacks from beyond the legitimate attack distance | `reach` |
| **AutoClicker (cps)** | attack swing rate above what a human can reach (> 15 CPS) | `cps: 16.2` |
| **AutoClicker (pattern)** | a macro clicking at a fixed frequency (near-identical click intervals, > 15 CPS) | `pattern: 16.4 cps (cv: 0.012)` |

All movement checks ignore players inside water/lava and apply a short grace
period after knockback. Players are also exempted while `/fly`-style creative
flight, riding an entity, or teleporting (see `Check.php` for the full
exemption list). Players can also be exempted from all checks via
`/ac exempt <player>`.

## Requirements

- PocketMine-MP **API 2.0.0**
- PHP 7.x

## Installation

1. Download the latest build from the [releases page](../../releases).
2. Place the `AzyreAC.phar` (or the source folder) inside your server's
   `plugins/` directory.
3. Restart the server.
4. Defaults are applied automatically; tweak `plugins/AzyreAC/config.yml` and
   restart (or edit) to your liking.

## Commands

| Command | Description | Permission |
| --- | --- | --- |
| `/showalerts <on\|off>` (alias `/alerts`) | Toggle anticheat alerts for yourself | `azyreac.command.showalerts` |
| `/punishments <enable\|disable>` (alias `/puns`) | Toggle automatic punishments globally | `azyreac.command.punishments` |
| `/flags <on\|off>` | Toggle active enforcement (cancel/deny flagged actions) | `azyreac.command.flags` |
| `/add-exclusion <world name>` (alias `/exworld`) | Exclude a world from all checks, flags and punishments (stored in `Azyre.json`) | `azyreac.command.addexclusion` |
| `/remove-exclusion <world name>` (alias `/unexworld`) | Remove a world from the exclusion list | `azyreac.command.removeexclusion` |
| `/ac help [page]` | View paged help of all anticheat commands (`[command] \| [description]`) | `azyreac.command.ac` |
| `/ac listworlds [page]` | View paged list of all exempt worlds | `azyreac.command.ac` |
| `/ac wcheck <disable\|enable> <check> <world>` | Enable or disable a check specifically in a given world (persisted in `checks.yml`) | `azyreac.command.ac` |
| `/ac ccheck <check> <config> <value>` | Modify a check configuration at runtime and persist it in `config.yml` | `azyreac.command.ac` |
| `/ac cconfig <check> [page]` | View registered configurations, descriptions and values for a check | `azyreac.command.ac` |
| `/ac exempt <player>` | Exclude a player from all checks (persisted in `Azyre.json`) | `azyreac.command.ac` |
| `/ac unexempt <player>` | Remove a player from the exemption list | `azyreac.command.ac` |
| `/ac exemptlist` | List all currently exempted players (names and UUIDs) | `azyreac.command.ac` |
| `/chistory <player> [page]` (alias `/checkhistory`) | Show stored check logs of a player | `azyreac.command.chistory` |
| `/disable-check <name>` (alias `/checkoff`) | Disable a specific check globally (persisted in `checks.yml`) | `azyreac.command.disablecheck` |
| `/enable-check <name>` (alias `/checkon`) | Re-enable a disabled check globally (persisted in `checks.yml`) | `azyreac.command.enablecheck` |
| `/checklist` (alias `/checks`) | List all checks, their global state and world exclusions | `azyreac.command.checklist` |

All commands are **op-only** by default.

## Persistence

- **`Azyre.json`**: Stores world exemptions and player exemptions (with stable UUID tracking). Automatically migrates legacy `exclusions.json`.
- **`checks.yml`**: Stores global check activation states and per-world disabled checks (`disabled_worlds`).
- **`config.yml`**: Check thresholds and general plugin options (editable in-game via `/ac ccheck`).

## Alerts

Staff with alerts enabled see messages like:

```
[Azyre] Stever failed Speed | Horizontal (8.4 bps) | Ping: 45ms | VL: 3
```

When a player connects, staff are also notified with the player's device
(client) id:

```
[Azyre] Stever connected using device 8463481132
```

> Note: on this protocol generation (v0.14/0.15) clients do not send a device
> name, so the ClientRandomId is shown instead.

Alerts go to the console too.

## Configuration

Everything lives in `config.yml`. The shipped template is
`resources/config.yml`. Key sections:

### Global toggles

- `ac-flags` — whether checks may actively cancel/deny the flagged action
  (initial state, toggleable in-game with `/flags`).
- `ac-punishments` — whether automatic punishments run (toggleable with
  `/punishments`).

### Movement

- `speed` — `multiplier`, `slack`, `ping-multiplier`, `min-flags`.
- `motion` — `up-multiplier`, `up-tolerance`, `max-down`, `min-flags`.
- `glide` — `min-air-time`, `max-glide` (max average fall speed in bps),
  `min-flags`.

### Combat

- `reach` — `max-distance` (legit attack distance), `sprint-max-distance`
  (extra allowed while sprinting).
- `autoclicker` — `max-cps`, `window`, `min-flags`, `count-blocks`, and the
  pattern detection: `consistency-min-samples`, `consistency-min-cps`,
  `consistency-max-cv`, `consistency-min-flags`.

### Alerts

- `alerts.cooldown` — ms between violations of the same player+check.
- `alerts.exempt-permission` — permission node that exempts players (e.g.
  `essentials.fly`).


### Punishments

Actions fire in ascending order of VL, once per threshold per player+check.

```yaml
punishments:
  ban:
    use-command: false   # false = plugin system, true = console command
    command: ""          # e.g. "tempban %player% 7d Cheating"
  kick:
    use-command: false
    command: ""
  ip-ban:
    use-command: false
    command: ""
  message: "&c[Azyre] &fBehavior not allowed: &6%check% &f(VL: &c%vl%&f)."
  message-warn: "..."
  message-kick: "..."
  message-ban: "..."
  message-ip-ban: "..."
  ban-duration: 0          # seconds, 0 = permanent
  actions:
    - { vl: 10, action: "warn" }
    - { vl: 25, action: "kick" }
    - { vl: 50, action: "ban" }
```

Placeholders for commands and messages: `%player%`, `%ip%`, `%uuid%`,
`%check%`, `%type%`, `%vl%`, `%reason%`, `%action%`.

When `use-command` is `true`, the configured command is executed from the
console (without the leading `/`) and the plugin's own system is skipped.

## Exemptions

Players can be exempted from all checks in three ways:

1. **Gamemode** — Creative and spectator modes are always exempt.
2. **Permission** — Set `alerts.exempt-permission` to a permission node
   (e.g. `essentials.fly`) so players with that permission are never checked.
3. **Manual** — Use `/ac exempt <player>` to exempt a specific player
   (non-persistent, resets on server restart).

Players riding an entity (boats, minecarts, mounts, etc.) are also exempt
from all movement checks while mounted.

## Building

There is no build step — copy `src/` into `plugins/AzyreAC/` or package it as
a phar. Lint before shipping:

```
php -l src/AzyreAC/AzyreAC.php
```

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md).

## Security

See [SECURITY.md](SECURITY.md).

## License

This project is licensed under the **GNU General Public License v3.0 (GPL-3.0)**.
See the [LICENSE](LICENSE) file for the full license text.

Copyright (C) AzyreAC contributors. This program comes with ABSOLUTELY NO WARRANTY.
This is free software, and you are welcome to redistribute it under certain
conditions; see the GPL-3.0 for details.
