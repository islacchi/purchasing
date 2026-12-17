# Architecture

Back to the [README](../README.md) · [Overview](overview.md).

## Stack

| Layer | Choice |
|-------|--------|
| Language / framework | PHP **8.2+**, Laravel **12** |
| Database | **MySQL / MariaDB** (the tests use in-memory SQLite) |
| Views | Blade, server-rendered |
| Styling | Tailwind, **precompiled** to `public/css/tailwind.css` |
| Interactivity | Vanilla JavaScript inline in Blade, plus the shared animation partial |
| PDF | `barryvdh/laravel-dompdf` (purchase-order PDF download) |
| Excel | Hand-built OOXML through `ZipArchive` / `PhpZip`-free template filling |
| Tests | PHPUnit 11 (`php artisan test`), Node's test runner + jsdom for inline JS |

There is no SPA and no API layer. Every screen is a Laravel route that renders a
Blade view. The running application needs neither npm nor a Vite dev server: it
loads a precompiled Tailwind stylesheet (`public/css/tailwind.css`) built from
`resources/css/app.css`. Rebuild it with `npm run build:css` after adding new
utility classes to a view. npm dependencies exist for that build and for the JS
test harness (jsdom).

## Request lifecycle

1. `public/index.php` boots Laravel.
2. `routes/web.php` matches the route.
3. The `web` middleware group runs. On top of Laravel's defaults the app
   appends `RejectTruncatedFormPost` (rejects a post truncated at
   `max_input_vars` instead of saving half a form).
4. Authenticated routes run `auth` and the custom `session.active`
   middleware (`EnsureSessionIsActive`), which enforces the absolute session
   lifetime.
5. Module routes additionally run `module:{module}`
   (`EnsureModuleAccess`): `GET`/`HEAD`/`OPTIONS` need **View**, writes need
   **Manage**, and Administrators bypass the check.
6. The controller reads or writes through Eloquent models and returns a view
   or redirect. Writes call `ActivityLogger` where an audit row is required.
7. Settings routes are gated by the `access-settings` gate (Administrator
   only) instead of a module.

## Modules and route groups

The six matrix modules are declared in `App\Support\ModuleAccess::MODULES`:

```
projects · preplist · quotation · item-catalog · purchase-order · entities
```

Settings (`/settings`, `/settings/logs`, `/settings/privileges`,
`/settings/backup`) is outside the matrix and Administrator-only.

`/cart` is part of the purchase-order module. `/quotation/preplist/{preplist}`
is the sourcing board described in
[modules/quotations.md](modules/quotations.md).

## Key support classes

All live in `app/Support/`:

| Class | Responsibility |
|-------|----------------|
| `ModuleAccess` | Per-request cache of the role × module matrix and its rank check. |
| `ActivityLogger` | Writes the `activity_logs` audit rows. |
| `BackupStorage` | Lists, names, keeps the 15 newest backups, resolves paths. |
| `DatabaseDumper` | Streams a full schema + data SQL dump through the app connection. |
| `DatabaseRestorer` | Validates a dump and replays it, leaving sessions alone. |
| `BoxQuantity` | Converts between pieces and boxes for a given pack size. |
| `PackagingAdjuster` | Matches our packaging to the supplier's when quantities differ. |
| `Pagination` | Whitelisted `per_page` values (5 / 10 / 25 / 50 / 100). |
| `QuotationWorkbookParser` | Validates and reads the supplier's returned RFQ workbook. |
| `RfqQuotationWorkbook` | Fills the RFQ template for one supplier. |
| `PurchaseOrderWorkbook` | Builds the PO Excel workbook. |
| `PurchaseOrderCreator` | Creates draft POs from cart lines, with proportional allocations. |
| `PurchaseReceipts` | Receiving, partial receipts, status transitions. |
| `ProjectSummaryWorkbook` | Project summary Excel export. |
| `DeliveryNotifications` | Derives the header bell feed from due dates and fulfilment. |
| `ExpiryParser` | Normalizes supplier expiry text (`09/2026`, `Sep 2026`, ISO…) to a date. |
| `SchedulerInstaller` | Installs the scheduled-task entry for the toast reminder. |

## Models

`app/Models/` holds one Eloquent model per table (22 models), including
`Project`, `ProjectItem`, `Preplist`, `PreplistItem`, `PreplistItemSource`,
`Quotation`, `QuotationItem`, `PurchaseOrder`, `PurchaseOrderItem`,
`PurchaseOrderReceipt`, `PurchaseOrderReceiptAllocation`,
`PurchaseOrderItemAllocation`, `PoCartItem`, `Item`, `ItemCategory`,
`Supplier`, `ProcuringEntity`, `Role`, `RoleModuleAccess`, `NumberSequence`,
`User`, and `ActivityLog`.

## Frontend conventions

- Views mirror the sidebar: `Projects/`, `Preplist/`, `Quotation/`,
  `Purchaseorder/`, `Entities/`, `ItemCatalog/`, `Settings/`, `Cart/`,
  `auth/`, `layouts/`, `partials/`, `components/`, `errors/`.
- `layouts/app.blade.php` is the application shell: 80 px fixed sidebar,
  dark header, scrollable `main`, header cart and notification popovers, and
  the shared modals.
- `partials/animations.blade.php` is the single motion layer. It provides
  `window.AppAnims` (`openModal`, `closeModal`, `openDrop`, `closeDrop`,
  `reveal`, `count`, `pop`) and plain CSS keyframes. Modals are plain
  `[data-anim-modal]` roots marked `hidden`; the helper only toggles classes.
- Utilities come from the precompiled stylesheet; rebuild it
  (`npm run build:css`) after adding new classes. Custom CSS in Blade must stay
  plain CSS (there is no `@theme` route).

## Repository layout

```
purchasing/
├── app/
│   ├── Console/Commands/    app:install, app:reset-procurement, activity:prune, db:dump, notify:deadlines
│   ├── Http/Controllers/    one controller per area (see below)
│   ├── Http/Middleware/     EnsureModuleAccess, EnsureSessionIsActive, RejectTruncatedFormPost
│   ├── Models/              Eloquent models
│   ├── Providers/           access-settings gate, bell view composer
│   └── Support/             domain helpers (workbooks, parsers, backups, access)
├── bootstrap/app.php        middleware aliases and the scheduler
├── config/                  Laravel configuration
├── database/
│   ├── migrations/          47 migrations
│   ├── seeders/             AdminUserSeeder (roles, grants, 3 accounts), RichSampleDataSeeder
│   └── purchasing_db.sql    committed dev snapshot
├── docs/                    this documentation set, RUNBOOK, Teaching Guide, specs
├── public/
│   └── css/tailwind.css      precompiled Tailwind (rebuild with npm run build:css)
├── resources/
│   ├── templates/           RFQ and PO letterhead templates
│   └── views/               Blade screens
├── routes/web.php           every route
├── storage/app/private/     uploaded quotation files and backups
└── tests/                   Feature suites + tests/js
```

Controllers: `Auth`, `Entity`, `ItemCatalog`, `Page`, `PoCart`, `Preplist`,
`Project`, `PurchaseOrder`, `Quotation`, `Settings`.

## Related

- [Database](database.md)
- [Authentication and access](authentication-and-access.md)
- [Operations](operations.md)
