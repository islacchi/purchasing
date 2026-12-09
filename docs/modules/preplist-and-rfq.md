# Prep lists and RFQ generation

Back to the [README](../../README.md) · [Modules](README.md) · [Workflow](../workflow.md)

Route: `/preplist` · Module key: `preplist`

A prep list consolidates items from one or more projects into a single
procurement batch. Suppliers are invited against it, and quotations are
tracked per prep list.

## Screens and routes

| Route | Name | Purpose |
|-------|------|---------|
| `GET /preplist` | `preplist` | Paginated list. |
| `GET /preplist/create` | `preplist.create` | Compile a new prep list. |
| `POST /preplist` | `preplist.store` | Save it. |
| `GET /preplist/{preplist}` | `preplist.show` | Detail page. |
| `GET /preplist/{preplist}/edit` | `preplist.edit` | Edit it. |
| `PUT /preplist/{preplist}` | `preplist.update` | Save edits. |
| `PATCH /preplist/{preplist}/notes` | `preplist.notes` | Update notes only. |
| `DELETE /preplist/{preplist}` | `preplist.destroy` | Permanent delete. |
| `GET /preplist/{preplist}/generate-rfq` | `preplist.generate-rfq` | Supplier / item selection. |
| `POST /preplist/{preplist}/generate-rfq` | `preplist.generate-rfq.excel` | Build and download the workbook(s). |
| `GET /preplist/{preplist}/local-purchase` | `preplist.local-purchase` | Record a local purchase. |
| `POST /preplist/{preplist}/local-purchase` | `preplist.local-purchase.store` | Save it. |

## Compiling a prep list

- Select project items across projects. Each line carries a per-project
  **minimum remaining shelf life** in months, set at compile time and clamped
  against the item's `default_min_shelf_life_months`.
- Source quantities per project line are stored in `preplist_item_sources`,
  so the provenance project → prep list is preserved.
- An item appears at most once per prep list (`preplist_items` unique on
  `preplist_id` + `item_id`).
- The list page has a display-filter dropdown (created by, item category,
  quotation status) that auto-submits and keeps a badge count of active
  filters.

## Box sizes and mixed packs

- A line's pack size comes from its source project items. If all sources
  agree, the line has one box size; if they disagree, the line is **mixed**
  and is shown in pieces (`650 pcs · Mixed packs (100 / 50)`).
- Supplier quotes are normalized per smallest unit before being compared, so
  different supplier packs are ranked fairly.

## Generating the RFQ

`/preplist/{preplist}/generate-rfq`:

- Choose the suppliers to invite and mark which items each is asked to quote.
- The per-supplier scope is stored on the quotation as
  `requested_preplist_item_ids`. Regenerating replaces that scope; it never
  accumulates items from an earlier generation.
- One `.xlsx` per supplier is produced from
  `resources/templates/RFQ-Template.xlsx`:
  - single supplier → direct download,
  - multiple suppliers → a ZIP with one workbook each.
- The supplier sheet shows item number, description, unit, minimum shelf
  life, and empty Brand / Unit Price / Expiry / Remarks columns to fill in.
  Available quantity is deliberately not requested.
- Files are named `RFQ-YYYY-NNNN-<SUPPLIER>.xlsx` and stored in
  `storage/app/private/quotations/`.
- Workbook generation is pure OOXML through `ZipArchive`
  (`App\Support\RfqQuotationWorkbook`); no PhpSpreadsheet dependency.

## Deleting a prep list

- Permanent.
- Refused while any linked quotation is progressed (priced lines, uploaded
  file or PO), with per-supplier reasons.
- Unprogressed quotations are deleted together with the prep list.

## Local purchase

The local-purchase form records items bought from a local supplier without an
RFQ, still tied to the prep list. Mixed-pack lines stay in pieces.

## Related

- [Quotations](quotations.md) - the sourcing board per prep list.
- [Projects](projects.md) - where the sourced items come from.
