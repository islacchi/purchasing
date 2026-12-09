# Item Catalog

Back to the [README](../../README.md) · [Modules](README.md) · [Workflow](../workflow.md)

Route: `/item-catalog` · Module key: `item-catalog`

The catalog is the "what did we actually buy and what did it cost" view. It is
derived from the purchase-order chain, not from the items table alone.

## Screens and routes

| Route | Name | Purpose |
|-------|------|---------|
| `GET /item-catalog` | `item-catalog` | Aggregated list of purchased items. |
| `GET /item-catalog/{item}` | `item-catalog.show` | One item's history and supplier comparison. |

## What counts as purchased

A row exists for an item once it appears on a **fully received** purchase
order line (the received quantity covers the line quantity). Partially
received lines are not counted yet.

## List page

Each row aggregates from the PO chain server-side:

- number of orders,
- total quantity purchased,
- total spend and weighted average price,
- best and latest price,
- last supplier and last purchase date.

KPIs at the top (items tracked, total spend, suppliers used, lines bought) use
the same filtered set.

Filters:

- search by item or unit,
- category,
- supplier,
- from / to date range on the PO issue date.

The list is paginated through a `LengthAwarePaginator`, and the paging links
keep the filter state.

## Item detail

`/item-catalog/{item}` shows:

- full purchase history, every completed line linked to its PO,
- a per-supplier comparison table (orders, average, best, latest, spend,
  share),
- weighted average / best price / last purchase tiles,
- an inline SVG price-over-time chart.

Supplier colors are assigned by sorted supplier order and are not persisted,
so adding or removing a supplier can reassign chart colors.

## Supplier profile

The supplier profile at `/entities/supplier/{id}` includes the same
**purchase history** aggregates for that supplier. See
[Entities](entities.md).

## Related

- [Purchase orders](purchase-orders.md)
