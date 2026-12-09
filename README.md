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
| UI | Server-rendered Blade, Tailwind served locally (`public/js/tailwind-play-cdn.js`), vanilla JS |
| Modules | Projects · Preplist · Quotation · Item Catalog · Purchase Order · Entities |
| Admin area | Settings: privileges, activity logs, backup/restore |
| Tests | `php artisan test` (PHP) · `npm run test:js` (inline JS) |
| Docs | This file is the index; every section lives in [`docs/`](docs/overview.md) |

## Quick start

```bash
composer install
cp .env.example .env
php artisan key:generate
# set DB_* in .env, then:
php artisan migrate
php artisan db:seed
php artisan serve
```

Open `http://127.0.0.1:8000` and log in as `admin` / `admin` (change the
password immediately). The seeded accounts and full requirements are in
[Installation](docs/installation.md).

Node is not needed to run the app; install it only for the JS test suite.

## Documentation

Everything is split by section. Start with the overview or jump straight in:

| Section | File | What it covers |
|---------|------|----------------|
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

### Standalone documents

- [docs/RUNBOOK.md](docs/RUNBOOK.md) - running, rescuing and replacing the
  server; backup drills. Start here in an incident.
- [docs/Teaching-Guide-Purchasing-System.md](docs/Teaching-Guide-Purchasing-System.md) -
  plain-language training for office staff.
- [docs/superpowers/](docs/superpowers/) - design specs and implementation
  plans for larger UI changes.
- [docs/mockups/](docs/mockups/) - static visual mockups.

## License

The Laravel framework is open-sourced under the [MIT license](https://opensource.org/licenses/MIT).
