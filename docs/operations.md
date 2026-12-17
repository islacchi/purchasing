# Operations

Back to the [README](../README.md) · [Architecture](architecture.md).

Running the app day to day: pagination, shared writes, backups, scheduled
jobs, printing.

## Pagination

Every row-based list that can grow is paginated server-side. `per_page` is
whitelisted to **5 / 10 / 25 / 50 / 100** (`App\Support\Pagination::ALLOWED`).

| Screen | Default page size |
|--------|-------------------|
| Projects | 10 |
| Prep Lists | 10 |
| Quotation tracker | 5 |
| Purchase Orders | 10 |
| Item Catalog | 10 |
| Settings → Logs | 50 |

The selection is kept in the query string together with the active filters
(`?page=` preserves `q`, filters and `per_page`).

## Concurrency: several users on one box

This is a single-box, multi-user deployment (a LAN server accessed by several
staff). There is deliberately no real-time sync: every page reads fresh from
MySQL on load.

Handled:

- **Optimistic checkpoints** on the three hottest shared writes:
  - receiving a PO line posts `expected_received`; a stale submit is refused,
  - editing a project posts `expected_project_fingerprint`,
  - replacing a quotation document posts `expected_document_fingerprint`.
- Receiving and tracking run inside `DB::transaction()`.
- `number_sequences` rows use `lockForUpdate()`, so `RFQ-`, `PL-` and `PO-`
  numbers cannot collide.
- Composite unique indexes prevent duplicate junction rows; duplicate key
  violations surface as validation errors.
- View-only roles are blocked at both the middleware and controller layers.

Watch:

- **Last writer wins** on edit forms without a checkpoint (prep lists,
  entities, RFQ regeneration).
- Sessions are per-user and stored in the database; logout clears the session.
- Prints and exports are regenerated from live data at request time.

## Sessions

Configured in `config/session.php`, enforced partly by
`EnsureSessionIsActive`:

- database driver,
- `lifetime` default 480 minutes,
- `expire_on_close` default true,
- `absolute_lifetime` default 480 minutes (hard logout).

See [Authentication and access](authentication-and-access.md).

## Backups and restore

- Full database dumps (schema + data) are created in-app under
  `storage/app/private/backups/`; the 15 newest are kept.
- Restore is in-app with a confirmation phrase and an automatic safety
  snapshot. Details: [Settings](modules/settings.md#backup-settingsbackup).
- The database backup does **not** include uploaded supplier quotation files
  (`storage/app/private/quotations/`) or the `.env`. The weekly USB routine in
  [RUNBOOK.md](RUNBOOK.md) covers all three.

## Scheduled jobs

The schedule is declared in `bootstrap/app.php`:

| Command | Frequency | What it does |
|---------|-----------|--------------|
| `activity:prune --days=365` | weekly | Deletes old activity-log rows. |
| `notify:deadlines` | every 4 hours | Fires a Windows toast for approaching/overdue deliveries (same rules as the bell). |

Both require a cron/Task Scheduler entry running:

```
php artisan schedule:run
```

every minute (Windows Task Scheduler or cron). Without it, run the commands
manually. `notify:deadlines` supports `--days=N` and `--dry-run`;
`activity:prune` supports `--days=N` and `--dry-run`.

## Resetting procurement data

`php artisan app:reset-procurement` clears the procurement chain and restarts
its numbering:

- Clears purchase-order receipts/allocations/lines/orders, the PO cart,
  quotation items/quotations, prep-list items/sources/prep lists, and
  `number_sequences` - so PO/PL/RFQ numbering starts again at 0001.
- Keeps projects, items, suppliers, procuring entities, users, roles and the
  activity trail.
- Takes an automatic MySQL backup first (skip with `--no-backup`).
- `--dry-run` only prints row counts; `--force` skips the confirmation.

## Printing

| Surface | Output |
|---------|--------|
| Prep-list comparison | Hidden `#preplistPrintSheet`, officio landscape, project brand/reference/cost columns, best-price / best-expiry marks. |
| Project summary | Folio (8.5 × 13 in) landscape sheet in a print preview modal. |
| Purchase order | Excel workbook and a PDF (dompdf). |
| Activity logs | The table itself, with the print stylesheet releasing the app shell's fixed-height scroll containers so every row prints. |

Print styles generally hide the app chrome, sidebar, filters and buttons, and
force white backgrounds and table borders. Custom print CSS belongs in the
view that owns the sheet.

## Scroll position after form submissions

Module actions POST and redirect back, which reloads the page at the top. The
layout remembers `main.scrollTop` in `sessionStorage` on POST submits (keyed by
path + query string, 60-second freshness) and restores it synchronously before
the first paint, then re-applies it on `DOMContentLoaded`/`load`. Flash
messages are fixed-position, so they stay visible wherever the page was.

## Activity-log retention

Default 365 days. Pruned rows are deleted, not archived; pass a larger
`--days` or export first if a longer audit trail is required.

## Deployment notes

- The app runs entirely on one machine on the office LAN; there is no cloud
  component.
- It needs no internet: Tailwind is precompiled into
  `public/css/tailwind.css`.
- `APP_ENV=production` and `APP_DEBUG=false` in shared use.
- `APP_URL` should be the LAN address other PCs use.
- Sessions, cache and queues use the database driver in this build.
