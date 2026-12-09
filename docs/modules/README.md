# Modules

Back to the [README](../../README.md) · [Overview](../overview.md)

One page per module. The six modules in the access matrix are Projects,
Preplist, Quotation, Item Catalog, Purchase Order and Entities; Settings is
Administrator-only and sits outside the matrix.

| Module | Route | Page |
|--------|-------|------|
| Projects | `/projects` | [projects.md](projects.md) |
| Preplist | `/preplist` | [preplist-and-rfq.md](preplist-and-rfq.md) |
| Quotation | `/quotation` | [quotations.md](quotations.md) |
| Purchase Order (+ PO cart) | `/purchase-order`, `/cart` | [purchase-orders.md](purchase-orders.md) |
| Item Catalog | `/item-catalog` | [item-catalog.md](item-catalog.md) |
| Entities | `/entities` | [entities.md](entities.md) |
| Settings | `/settings` | [settings.md](settings.md) |

## Shared rules

- Access is `None / View / Manage` per role and module, enforced by the
  `module:{module}` middleware. See
  [Authentication and access](../authentication-and-access.md).
- Deletions are permanent and guarded by references; see the same page.
- Lists that can grow are paginated. See [Operations](../operations.md).
