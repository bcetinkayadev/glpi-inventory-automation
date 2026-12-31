# Inventory Automation for GLPI

**English** · [Türkçe](README.tr.md)

Schedule per-asset inventory profiles and submit due SNMP jobs to GLPI Inventory.

[Download ZIP](https://github.com/bcetinkayadev/glpi-inventory-automation/releases/download/v0.1.1/glpi-inventory-automation-0.1.1.zip) · [SHA-256](https://github.com/bcetinkayadev/glpi-inventory-automation/releases/download/v0.1.1/glpi-inventory-automation-0.1.1.zip.sha256) · [Release history](CHANGELOG.md)

| Release | Plugin directory | Integration environment |
| --- | --- | --- |
| `0.1.1` · Preview | `fusinvopsautomation` | GLPI 12.0.2 · PHP 8.4 · MariaDB 11.8 |

## In GLPI

![Inventory profiles and schedules](docs/images/profiles.png)

Compare the method, assigned agent and next run for each example profile. Task states are simulated. The optional Disk Display plugin adds the drive column.

*GLPI 12.0.2 · Turkish interface · Demo data*

## First run

Open the automation tab on one authorized network asset. Select a GLPI credential, a capable agent and an interval. Run one job and verify the Inventory task history. Activate `dispatchDue` for scheduled jobs only after the manual test. Computer records continue to report through their normal Agent cycle.

## Installation

GLPI Inventory 1.7.0 enabled first, a managed agent with Network Inventory and a configured GLPI scheduler.

1. Back up the GLPI database and files. Start with a staging instance.
2. Download `glpi-inventory-automation-0.1.1.zip` from the release assets and check its SHA-256 digest against the accompanying file.
3. Extract into GLPI’s `plugins/` directory. Check for `plugins/fusinvopsautomation/setup.php` with a single enclosing folder.
4. Install and activate the plugin in GLPI. The current interface is in Turkish.

## Operational notes

Use approved inventory scope and read-only SNMP credentials. Disable scheduled profiles before maintenance. Uninstall removes the automatic action and the profiles table. Back up profiles first.

## Upgrade and rollback

Disable the plugin and keep a copy of its directory. Extract a clean package under the same key. Run the GLPI update action when prompted and reactivate. To roll back, restore the matching database snapshot and files together.

A previous installation under a different plugin key requires a separate migration. Check table names and configuration on a copy before removing the original plugin. The `archive/` tags are historical comparisons.

## Verification

Installation and activation were checked in an isolated GLPI environment with empty inventory. Check any device, directory, session or mail integration in a controlled deployment. To run the focused checks and build the installable ZIP from this checkout, use the following commands.

```sh
php tests/run.php
python3 scripts/build.py
```

[Change history](CHANGELOG.md) · [Security](SECURITY.md) · [Contributing](https://github.com/bcetinkayadev/glpi-inventory-automation/blob/main/CONTRIBUTING.md) · [GPL-3.0-or-later](LICENSE)
