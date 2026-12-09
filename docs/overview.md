# Overview

The Purchasing system is a Laravel 12 web application that runs the whole
procurement cycle for a small institution:

**Projects → Prep Lists → Request for Quotation → Quotations → Purchase Orders →
Receiving**, plus the supplier / procuring-entity directory, an item price
catalog, role-based access control, activity logging, and database backup and
restore.

It was built for Philippine government-style procurement, but nothing in the
domain model is tied to one institution: a procuring entity is just a record
with contact details.

Back to the [README](../README.md).

## Who uses it

| Role | What they can do |
|------|------------------|
| **Administrator** | Everything, including Settings (users, role matrix, activity logs, backup/restore) and deleting purchase orders. |
| **Procurement Officer** | Manage all six modules by default (seeded), unless the Administrator changes the matrix. |
| **Viewer** | View all six modules by default (seeded), with write actions inert and blocked server-side. |

Access is a role × module matrix (`None / View / Manage`), not a fixed list of
permissions. See [Authentication and access](authentication-and-access.md).

## Modules

There are six modules in the access matrix, plus the Administrator-only
Settings area.

| Module | Route | What it does | Documentation |
|--------|-------|--------------|---------------|
| **Projects** | `/projects` | Procurement jobs, per-item fulfilment, delivery tracking, Excel and print output. | [modules/projects.md](modules/projects.md) |
| **Preplist** | `/preplist` | Compile project items into prep lists and generate supplier RFQs. | [modules/preplist-and-rfq.md](modules/preplist-and-rfq.md) |
| **Quotation** | `/quotation` | Track RFQs, upload supplier workbooks, compare offers, stage cart lines. | [modules/quotations.md](modules/quotations.md) |
| **Item Catalog** | `/item-catalog` | Purchased-item history, supplier comparison and price trend. | [modules/item-catalog.md](modules/item-catalog.md) |
| **Purchase Order** | `/purchase-order` | PO cart, checkout, purchase orders, receiving, cancellation. | [modules/purchase-orders.md](modules/purchase-orders.md) |
| **Entities** | `/entities` | Procuring entities and suppliers with contact details. | [modules/entities.md](modules/entities.md) |
| **Settings** | `/settings` | Administrator-only: users and privileges, activity logs, backup/restore. | [modules/settings.md](modules/settings.md) |

## What is in the current build

- Full authentication with active-account gating, throttled login, and an
  absolute session lifetime.
- Server-enforced role × module access with a matching UI (hidden modules,
  inert buttons, shared access-restricted dialog, friendly 403 page).
- The complete procurement chain, database-backed.
- Per-user PO cart, bulk "add best prices", and draft PO generation.
- Activity logging for module writes and settings changes, with a filterable
  viewer and retention pruning.
- Full-database backup, in-app restore with a pre-restore safety copy, and
  downloadable backup files.
- Excel RFQ and PO workbooks generated without PhpSpreadsheet, plus PO PDF
  export through dompdf.
- Delivery-deadline notifications in the header bell and a Windows-toast
  command for scheduled runs.
- Server-side pagination and optimistic guards on the three hottest shared
  writes.

## What is not there

See [Known limitations](known-limitations.md) for the honest list: upper-bound
requested quantities, estimate-only savings, no per-user password reset, and a
few similar trade-offs.

## Documentation set

- [Architecture](architecture.md) - stack, request flow, support classes, layout.
- [Workflow](workflow.md) - how a purchase moves through the system.
- [Database](database.md) - tables, relationships, ER diagram.
- [Authentication and access](authentication-and-access.md) - roles and the matrix.
- [Modules](modules/) - one page per module.
- [Operations](operations.md) - pagination, concurrency, backup, schedules.
- [Installation](installation.md) - requirements, setup, accounts.
- [Testing](testing.md) - how to run the suites.
- [Known limitations](known-limitations.md) - accepted trade-offs.

Existing documents outside this set:

- [RUNBOOK.md](RUNBOOK.md) - running, rescuing and replacing the server.
- [Teaching-Guide-Purchasing-System.md](Teaching-Guide-Purchasing-System.md) -
  plain-language staff training.
