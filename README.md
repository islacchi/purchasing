# Purchasing — Procurement Management System

A Laravel 12 application that runs the procurement cycle end to end:
**Projects → Prep Lists → Request for Quotation → Quotations → Purchase Orders →
Receiving**, plus the supplier / procuring-entity directory, an item price
catalog, role-based access control, activity logging, and database backup and
restore.

Built for Philippine government-style procurement, but not tied to one
institution.

> **Status:** actively developed and in small-team deployment. The
> procurement chain is functional and database-backed, with a role × module
> access matrix enforced server-side and reflected in the UI, activity logging
> across modules, and Administrator-only settings. See
> [Overview](docs/overview.md) and [Known limitations](docs/known-limitations.md)
> for an honest breakdown.

## At a glance

| | |
|---|---|
| Stack | PHP 8.2+ · Laravel 12 · MySQL/MariaDB · Blade |
| UI | Server-rendered Blade, precompiled Tailwind (`public/css/tailwind.css`), vanilla JS |
| Modules | Projects · Preplist · Quotation · Item Catalog · Purchase Order · Entities |
| Admin area | Settings: privileges, activity logs, backup/restore |
| Tests | `php artisan test` (PHP) · `npm run test:js` (inline JS) |
| Docs | This file is the index; every section lives in [`docs/`](docs/overview.md) |

## Quick start

```bash
composer install
cp .env.example .env    # set DB_* for your database
php artisan app:install # key, database, migrations, default accounts
php artisan serve
```

`app:install` is idempotent and can also create the database, seed demo data
(`--demo`), skip seeding (`--no-seed`) or run unattended (`--force`). Open
`http://127.0.0.1:8000` and log in as `admin` / `admin` (change the password
immediately). Details and requirements: [Installation](docs/installation.md).

Node is not needed to run the app; install it only for the JS test suite.

## Documentation

Everything is split by section. Start with the overview or jump straight in:

| Section | File | What it covers |
|---------|------|----------------|
| **Complete documentation set** | [docs/PROJECT-DOCUMENTATION.docx](docs/PROJECT-DOCUMENTATION.docx) ([source .md](docs/PROJECT-DOCUMENTATION.md)) | All document types in one file: charter, BRD/PRD, scope & change log, SDD, wireframes & flows, interface specs, setup, test plan, runbook, user guide, release notes |
| **Overview** | [docs/overview.md](docs/overview.md) | What the system does, modules, current state |
| **Architecture** | [docs/architecture.md](docs/architecture.md) | Stack, request flow, support classes, repository layout |
| **Workflow** | [docs/workflow.md](docs/workflow.md) | The procurement chain step by step |
| **Database** | [docs/database.md](docs/database.md) | ER diagram and every domain table |
| **Access control** | [docs/authentication-and-access.md](docs/authentication-and-access.md) | Login, sessions, roles, the module matrix |
| **Modules** | [docs/modules/](docs/modules/) | One page per module |
| · Projects | [docs/modules/projects.md](docs/modules/projects.md) | Projects, fulfilment, locks, print/Excel |
| · Prep lists & RFQ | [docs/modules/preplist-and-rfq.md](docs/modules/preplist-and-rfq.md) | Compiling prep lists, generating RFQs, local purchase |
| · Quotations | [docs/modules/quotations.md](docs/modules/quotations.md) | Tracker, workbook upload, sourcing board, cart staging |
| · Purchase orders | [docs/modules/purchase-orders.md](docs/modules/purchase-orders.md) | PO cart, checkout, receiving, cancelling |
| · Entities | [docs/modules/entities.md](docs/modules/entities.md) | Procuring entities and suppliers |
| · Item Catalog | [docs/modules/item-catalog.md](docs/modules/item-catalog.md) | Purchased-item history and price trends |
| · Settings | [docs/modules/settings.md](docs/modules/settings.md) | Privileges, logs, backup/restore, toast setup |
| **Operations** | [docs/operations.md](docs/operations.md) | Pagination, concurrency, schedules, printing |
| **Installation** | [docs/installation.md](docs/installation.md) | Requirements, setup, accounts, LAN serving |
| **Testing** | [docs/testing.md](docs/testing.md) | PHP and JS suites |
| **Limitations** | [docs/known-limitations.md](docs/known-limitations.md) | Accepted trade-offs |

## License

The Laravel framework is open-sourced under the [MIT license](https://opensource.org/licenses/MIT).
