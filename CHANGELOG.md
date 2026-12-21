# Change Log

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [Unreleased]

### Fixed

- Enforce credit voucher validity period, entity visibility and remaining quantity on every consumption path

## [1.16.2] - 2026-12-07

<<<<<<< HEAD
### Added

- Credit vouchers can be restricted to incidents and/or requests (both enabled by default)
=======
### Fixed

- Improve performance of the consumed details, the ticket Credit tab and the entity Credit tab, which no longer run SQL queries for each displayed row
- Remove 2 SQL queries from every GLPI page by dropping the plugin's own activation check
- Delete the default voucher options of a ticket when it is purged
>>>>>>> 924d8dc (Fix(Perf): remove per-row SQL queries from voucher views and the init activation check (#280))

### Changed

- Make the plugin compatible with the Content Security Policy

### Fixed

- Fix missing "Add" button on the credit vouchers list

## [1.16.1] - 2026-10-27

### Fixed

- Fix access denied error when consuming a credit voucher from the ticket Credit tab

## [1.16.0] - 2026-10-05

### Fixed

- CI: fix Psalm cache directory, drop the stray `glpi-project/tools` composer dependency, declare a unique composer autoloader suffix

### Added

- GLPI 12 compatibility

## [1.15.7] - 2026-08-31

### Fixed

-  Validate entity access in consumeVoucher before recording

## [1.15.6] - 2026-07-28

### Fixed

- Improve entity and ticket validation across credit voucher forms

## [1.15.5] - 2026-06-24

### Fixed

- Improve credit voucher workflow consistency

## [1.15.4] - 2026-06-10

### Fixed

- Add the missing pages/tab for credit configuration : (`Credit voucher tab`, `Modify a credit`, `Credits list`)
- Fixed the minimum consumable quantity at 1
- Fixed `credit.css` returning 404 by moving it to the `public/` directory
- Fix duplicate "low credits" alert generation in the cron job.
- Fix plugin uninstall to correctly remove plugin permissions

## [1.15.3] - 2026-04-29

### Fixed

- Improve consumed credits modal readability and open related tickets in a new tab
- Show credit vouchers list in entity tab for read-only users while keeping add/config forms restricted to editable contexts.

## [1.15.2] - 2025-12-22

### Fixed

- Fix SQL error for `lowcredits` task

## [1.15.1] - 2025-11-18

### Fixed

- Fix the maximum consumable quantity value displayed in the tooltip

## [1.15.0] - 2025-09-29

### Added

- GLPI 11 compatibility

## [1.14.1] - 2025-06-25

### Fixed

- Fix `Entity` tab

## [1.14.0] - 2024-06-25

### Added

- Add low credit notification (#131)

## [1.13.2] - 2024-02-20

### Fixed

- Restores values when ticket is reloaded during creation (e.g. category update)
