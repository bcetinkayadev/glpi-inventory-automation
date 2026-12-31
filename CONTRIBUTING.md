# Contributing to Inventory Automation

Use a separate branch and an isolated GLPI environment with synthetic inventory. Include the GLPI version, PHP version and a short description of the behavior you changed. Keep the interface text in Turkish and update both installation guides when configuration changes.

Run `php tests/run.php` and `python3 scripts/build.py`. Check the archive root is `fusinvopsautomation/`. When adding a runtime file, include it explicitly in the build list. Keep local database exports and generated archives out of Git.

Contributions follow GPL-3.0-or-later. Describe any schema change and how someone can recover the previous data.
