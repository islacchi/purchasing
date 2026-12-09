# End-to-end workflow

Back to the [README](../README.md) · [Overview](overview.md).

## The chain

```
Projects (items + quantities)
        │
        ▼
Prep Lists (compile items across projects, set min. shelf life)
        │
        ▼
Generate RFQ (per supplier; .xlsx letterhead template)
        │
        ▼
Supplier returns the file → Quotation tracker → prices parsed in
        │
        ▼
PO cart (stage the winning lines) → draft Purchase Orders
        │
        ▼
Send to supplier → receive per line → Completed
```

A purchase order can only be created **from** a quotation. Evidence that the
supplier won the business lives on the quotation's priced lines, never on the
PO alone.

## Step by step

1. **Create a project** (`/projects`). Pick a procuring entity and add item
   lines with quantity, stock on hand, unit cost and awarded price. There is
   no project-level status enum: progress is the per-line
   `project_items.fulfillment_status`.
2. **Compile a prep list** (`/preplist`). Select project items across projects
   and set a **minimum shelf life** per line (clamped to the item's default).
   Source quantities are kept in `preplist_item_sources`.
3. **Generate the RFQ** (`/preplist/{preplist}/generate-rfq`). Choose the
   suppliers to invite and which items each one is asked to quote. Single
   supplier → one `.xlsx`; several → a ZIP. The per-supplier item scope is
   stored on the quotation (`requested_preplist_item_ids`).
4. **Upload the supplier's returned file** (`/quotation/{quotation}`). The
   workbook is validated against the RFQ template, the supplier name and unit
   are matched, and prices, brand and expiry are stored per item.
5. **Compare offers** (`/quotation/preplist/{preplist}`). The sourcing board
   shows one row per item and one column per supplier, with the suggested
   supplier and per-piece savings. Stage lines in the PO cart.
6. **Check out the cart** (`/cart`). Draft POs are created per supplier and the
   Excel workbook is generated. Allocations split each line back onto the
   project sources it fulfils.
7. **Send the PO** (`/purchase-order/{po}`). `draft → sent`.
8. **Receive lines**. Each line has a receive action with a quantity (full or
   partial). The PO moves to `partially_received` or `completed`.
9. **Cancel / delete**. Cancelling keeps received stock and cancels only the
   unreceived remainder. Deleting is Administrator-only and only for `draft`
   or `cancelled` orders.

## Side paths

- **Local purchase** (`/preplist/{preplist}/local-purchase`) records items
  bought from a local supplier instead of going through an RFQ.
- **Item Catalog** (`/item-catalog`) is fed by fully received PO lines, so it
  only reflects what was actually bought and received.
- **Delivery notifications** derive from `projects.delivery_due_date` and
  fulfilment progress; nothing is stored.

## Related

- [Modules](modules/)
- [Database](database.md)
- [Operations](operations.md)
