# Changelog

All notable changes to Advanced File Log are documented here.

## [1.0.4] - 2026-06-10

### Added
- File path shown as tooltip on filename in the log table
- File filter dropdown now shows path as tooltip for disambiguation
- File action in Nextcloud file manager ("…" menu) for admins: jump directly to filtered log view
- Sortable table columns (server-side, all pages)
- Translations for 17 languages: de, fr, es, it, nl, pt_BR, ru, pl, ja, zh_CN, cs, sv, nb, sk, hu, tr, ko

### Changed
- All filters (action, client, file, user) now run fully server-side — no longer limited to the current page of 50 results
- File filter uses exact `file_path` match instead of filename substring
- Duplicate file entries in filter dropdown are deduplicated by normalised path
- Anonymous users (null/empty user_id) appear as "—" in the user filter and are filterable
- Action and client filters support multi-select via SQL `IN` clause

### Fixed
- Layout overflow in Nextcloud admin panel (width calculation for fixed-position content area)
- Translations not loading in Nextcloud 28+ (migrated from `OC.L10n` to `@nextcloud/l10n` v3 `loadTranslations()`)
- `logViewFromBrowser()` now resolves the canonical NC internal path via `getById()` to prevent duplicate file entries from different path formats

## [1.0.3] - 2026-06-08

### Added
- Initial public release
- Filesystem hook listeners for download and direct-download events
- Preview logging via JS intercept of `OCA.Viewer.open()`
- Client-type detection: Web, iOS, Android, Desktop
- Admin panel with user, file, action, client and date-range filters
- Pagination (50 entries per page)
- Deduplication of range-request bursts (5-minute bucket GROUP BY)
