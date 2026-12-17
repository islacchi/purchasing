# Purchase orders

Back to the [README](../../README.md) · [Modules](README.md) · [Workflow](../workflow.md)

Module key: `purchase-order`

Purchase orders are always created **from** quotations (or from a local
purchase), never from nothing. Lines are allocated back onto the project
sources they fulfil.

## Screens and routes

| Route | Name | Purpose |
|-------|------|---------|
| `GET /purchase-order` | `purchase-order` | Paginated PO list. |
| `GET /cart` | `po-cart` | Per-user PO cart. |
| `POST /cart/items` | `po-cart.add` | Add one line, or every cartable line of a quotation. |
| `POST /cart/bulk-add-best` | `po-cart.bulk-add` | Add the best-priced line per item (optionally scoped to a prep list). |
| `DELETE /cart/items/{cartItem}` | `po-cart.remove` | Remove a staged line. |
| `DELETE /cart` | `po-cart.clear` | Clear the cart. |
| `POST /cart/checkout` | `po-cart.checkout` | Create draft POs and stream the workbook. |
| `GET /purchase-order/create/{rfq}` | `purchase-order.create` | Prepare a PO from a quotation. |
| `POST /purchase-order` | `purchase-order.store` | Save the draft PO(s). |
| `GET /purchase-order/{purchaseOrder}` | `purchase-order.show` | PO detail and receiving. |
| `GET /purchase-order/{purchaseOrder}/workbook` | `purchase-order.workbook` | Download the PO `.xlsx`. |
| `GET /purchase-order/{purchaseOrder}/pdf` | `purchase-order.pdf` | Download the PO PDF (dompdf). |
| `POST /purchase-order/{purchaseOrder}/send` | `purchase-order.send` | Mark as sent. |
| `POST /purchase-order/{purchaseOrder}/bought` | `purchase-order.bought` | Settle a local-purchase PO with actual prices/quantities. |
| `POST /purchase-order/{purchaseOrder}/cancel` | `purchase-order.cancel` | Cancel the unreceived remainder. |
| `DELETE /purchase-order/{purchaseOrder}` | `purchase-order.destroy` | Delete a draft/cancelled PO (Administrator). |
| `POST /purchase-order/{purchaseOrder}/items/{item}/toggle-receipt` | `purchase-order.receive` | Record a receipt for one line. |

## The PO cart

- One staged line per prep-list item per user. Adding another supplier's line
  for the same item replaces the first.
- Quantities can be overridden on the cart page before checkout.
- **Add all** on a quotation stages every cartable line; **Add suggested
  basket** on the sourcing board stages the cheapest line per item and skips
  lines already in the cart, on a PO, or covered by stock.
- Checkout creates one draft PO per supplier and returns the generated Excel
  workbook.

## Purchase order lifecycle

```
draft → sent → partially_received → completed
   └──────────────┴──────────────→ cancelled
```

- PO numbers come from `number_sequences` as `PO-YYYY-NNNN`.
- Creating a PO splits each line proportionally onto the project lines it
  fulfils (`purchase_order_item_allocations`).
- **Send** marks the order as sent to the supplier and records the issue date.
- **Receiving** happens per line: tick the line, confirm the quantity that
  arrived (defaults to the full outstanding amount, accepts a partial), and
  the PO moves to `partially_received` or `completed`. A fully received line
  is locked; un-marking is refused server-side. `expected_received` guards
  against stale pages.
- **Cancel** is allowed while the order is neither completed nor already
  cancelled (the action is not rendered for those). If part of the order
  arrived, only the unreceived remainder is cancelled; received stock and its
  project allocations stay untouched. A reason can be recorded.
- **Delete** is Administrator-only and limited to `draft` / `cancelled`.

## Units and prices

- Units and prices on the PO follow the supplier's quote.
- When the supplier quoted a box but our item has no box size, checkout
  converts the cart quantity to the supplier's boxes (`ceil(qty / box)`) and
  keeps the supplier's unit price.
- If the supplier packs differently from us, the supplier's pack is
  snapshotted in `purchase_order_items.box_size`.
- On the PO detail page, box-quoted lines show the per-piece price, the quoted
  price per box, and the line total.

## Local purchases

A local purchase creates a PO marked as local. The **Record purchase** modal
captures the actual price, quantity, boxes and box sizes per line (posted as
one JSON payload), then completes the order in one trip. Leftover quantities
stay outstanding on the project items and can be sourced again.

## Access

- View access: browse POs, cart and details.
- Manage access: cart actions, creating/sending/receiving, cancelling.
- Administrator: deleting draft/cancelled POs.
- View-only roles get disabled receiving checkboxes and the
  access-restricted dialog; unauthorized writes are still blocked
  server-side.

## Related

- [Quotations](quotations.md)
- [Operations](../operations.md) - concurrency guards and backups.
