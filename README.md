# Advanced File Log — Nextcloud App

A Nextcloud app that logs every file download and preview event per file and user, with client-type detection and a full-featured admin panel.

## Features

- **Comprehensive logging** — records every download, direct-link access and file preview
- **Client detection** — automatically identifies Web browser, iOS app, Android app and Desktop sync client
- **Admin panel** — browse the full access log with real-time filters and pagination
- **Server-side filters** — filter by user, file path, action type, client type and date range; all filters apply across the entire dataset, not just the current page
- **Sortable columns** — click any column header to sort ascending/descending server-side
- **File path tooltips** — hover over a filename to see the full path
- **File action integration** — "…" context menu in the Nextcloud file manager includes a direct link to the filtered log for that file (admin only)
- **Deduplication** — range-request bursts (e.g. video streaming) are deduplicated per 5-minute bucket so each real access counts once
- **Translations** — UI available in 17 languages: de, fr, es, it, nl, pt_BR, ru, pl, ja, zh_CN, cs, sv, nb, sk, hu, tr, ko

## Requirements

| Component | Version |
|---|---|
| Nextcloud | 27 – 33 |
| PHP | 8.0+ |
| Database | MySQL / MariaDB / PostgreSQL / SQLite |

## Installation

### Via Nextcloud App Store _(coming soon)_

1. Open your Nextcloud instance → **Apps** → search for *Advanced File Log*
2. Click **Install**

### Manual installation

1. Download the latest release archive from the [Releases](https://github.com/MarcusStockhaus/nextcloud-advanced-file-log/releases) page
2. Extract into your Nextcloud `apps/` directory so the path is `apps/advanced_file_log/`
3. Enable the app: **Settings → Apps → Advanced File Log → Enable**

### From source

```bash
cd /path/to/nextcloud/apps
git clone https://github.com/MarcusStockhaus/nextcloud-advanced-file-log.git advanced_file_log
cd advanced_file_log
npm install
npm run build
```

Then enable the app in Nextcloud.

## Admin Panel

Navigate to **Settings → Administration → Advanced File Log**.

### Filters (sidebar)

| Filter | Description |
|---|---|
| **User** | Filter by a specific user or "—" for anonymous/share-link access |
| **File** | Filter by file path — hover over an option to see the full path |
| **Date range** | From / To date picker |
| **Action** | Download / Preview / Direct Link (multi-select) |
| **Client** | Web / iOS / Android / Desktop (multi-select) |

### File action

In the Nextcloud file manager, click **…** on any file → **File Access Log** to open the admin panel pre-filtered to that exact file.

## Building from source

```bash
npm install
npm run build   # production build
npm run dev     # development build
npm run watch   # watch mode
```

## Database

The app creates a single table `oc_advanced_file_log` via Nextcloud migrations. No manual database setup required.

## License

[GNU Affero General Public License v3.0](LICENSE)

## Author

Marcus Stockhaus — [marcus@stockha.us](mailto:marcus@stockha.us)

## Contributing

Issues and pull requests are welcome at [github.com/MarcusStockhaus/nextcloud-advanced-file-log](https://github.com/MarcusStockhaus/nextcloud-advanced-file-log).
