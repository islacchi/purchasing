# Quotations

Back to the [README](../../README.md) · [Modules](README.md) · [Workflow](../workflow.md)

Module key: `quotation`

Quotations are the supplier responses to an RFQ. Each quotation belongs to a
prep list and a supplier, and carries the supplier's returned workbook and one
priced line per item.

## Screens and routes

| Route | Name | Purpose |
|-------|------|---------|
| `GET /quotation` | `quotation` | Tracker grouped by prep list. |
| `GET /quotation/preplist/{preplist}` | `quotation.show-preplist` | Sourcing board for one prep list. |
| `GET /quotation/{quotation}` | `quotation.show` | One quotation and its item breakdown. |
| `POST /quotation/{quotation}/document` | `quotation.store-document` | Upload or replace the supplier workbook. |
| `GET /quotation/{quotation}/download` | `quotation.download` | Download the stored workbook. |
| `DELETE /quotation/{quotation}/document` | `quotation.destroy-document` | Remove the file and its priced lines. |
| `DELETE /quotation/{quotation}` | `quotation.destroy` | Delete the quotation. |

## Tracker (`/quotation`)

- Grouped by prep list; each row shows the supplier, RFQ number, per-item
  response status and upload status.
- Server-side search over supplier, prep-list name, reference and RFQ number.
- Display filters: supplier, created by, quotation status
  (`Quoted` / `Awaiting quote`), plus the per-page selector.
- Pagination: 5 / 10 / 25 / 50 / 100 per page (default 5).

## Uploading a supplier workbook

The upload is validated before anything is saved:

- The file must match the RFQ template layout (header and column mapping);
  random `.xlsx` files are rejected with a clear message.
- The **supplier name in the file must match the quotation's supplier**.
- Rows are matched to prep-list lines by normalized description. A
  same-description / different-unit row is resolved by the RFQ scope first,
  then by the file's Unit column; if still ambiguous, the upload is rejected
  instead of guessing.
- Zero or negative unit prices are rejected.
- Expiry text (`MM/YYYY`, month names, ISO dates, …) is normalized by
  `App\Support\ExpiryParser` and stored as a `DATE`.
- The parser (`App\Support\QuotationWorkbookParser`) stores price, brand,
  expiry, supplier box size, supplier unit and available quantity.
- Re-uploading **replaces** the previous file. A document fingerprint guard
  refuses a stale re-upload if another user already replaced it.
- Once a purchase order references these quoted lines, the document can no
  longer be replaced or removed.

## Per-quotation view (`/quotation/{quotation}`)

- Item breakdown with the supplier's price, brand and expiry.
- Short-dated lines (expired or expiring within 30 days) are flagged, and
  expiry is compared against each project's delivery date plus minimum shelf
  life.
- Actions: upload/replace, download, remove document, delete quotation,
  proceed to PO.

## Sourcing board (`/quotation/preplist/{preplist}`)

The comparison page for one prep list, redesigned as one table:

- **Rows** are items, **columns** are suppliers (one per quotation).
- Each supplier column shows its RFQ number, quote status, and priced-line
  progress.
- Each offer cell shows the normalized per-piece price, the supplier's box
  price, brand, expiry, pack adjustment, line total and premium against the
  best offer, plus its action: Add, In cart (+ remove), Swap, On PO, Covered,
  No price, or Not in this RFQ.
- The item column shows the requested quantity, the suggested supplier (the
  cheapest normalized price) and the saving against the next best offer.
- Header KPIs: items, suppliers, priced lines, best-price basket.
- A suggested-basket strip offers a **Show gaps only** toggle and an
  **Add suggested basket** action.
- Follow-up panels list expiry trade-offs and suppliers still missing prices.
- Supplier total row with an **Add all** action per supplier.
- The existing remove/swap modals and the print sheet are unchanged.

The controller (`QuotationController::showPreplist`) computes the normalized
prices, totals, suggestions, highlights and aggregates server-side.

## Staging lines in the PO cart

- Adding a line stages it in `po_cart_items` for the current user. A prep-list
  item can have only one staged supplier: adding another supplier's line for
  the same item replaces the first.
- `Add all` stages every cartable line from one quotation.
- `Add suggested basket` posts the prep list to the bulk endpoint, which picks
  the cheapest line per item by normalized per-piece price, skipping what is
  already in the cart, on a PO, or covered by stock.
- Lines already on a PO cannot be added again.

## Printing

The prep list's print-only sheet (`#preplistPrintSheet`) prints the comparison
in officio landscape:

- Item, Brand, Project ref., Unit cost, Quoted price, Unit, Qty and Total
  quantity come from the compiled projects, followed by one column per
  supplier (named after the supplier) and the Suggested supplier.
- Brand shows only the project's brand. Project-derived cells separate each
  compiled project with a dashed divider, and Unit cost / Quoted price add a
  weighted total when an item spans several projects.
- Best price and best expiry marks are kept per supplier.

See [Operations](../operations.md).

## Related

- [Prep lists and RFQ generation](preplist-and-rfq.md)
- [Purchase orders](purchase-orders.md)
