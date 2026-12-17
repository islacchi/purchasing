# Projects

Back to the [README](../../README.md) · [Modules](README.md) · [Workflow](../workflow.md)

Route: `/projects` · Module key: `projects`

A project is one procurement job: a title, reference number, procuring
entity, procurement mode, awarded amount, delivery terms, and a list of item
lines.

## Screens and routes

| Route | Name | Purpose |
|-------|------|---------|
| `GET /projects` | `projects` | Paginated list with search, filters and view modes. |
| `GET /projects/create` | `projects.create` | Create form. |
| `GET /projects/item-suggestions` | `projects.item-suggestions` | Description-only item suggestions for the create/edit form. |
| `POST /projects` | `projects.store` | Save a new project. |
| `GET /projects/{project}` | `projects.show` | Detail page with fulfilment progress, print preview and workbook download. |
| `GET /projects/{project}/download` | `projects.download` | Summary `.xlsx`. |
| `GET /projects/{project}/edit` | `projects.edit` | Edit form. |
| `PUT /projects/{project}` | `projects.update` | Save edits. |
| `DELETE /projects/{project}` | `projects.destroy` | Permanent delete. |

## List page

- Server-side search (`q`) over title, reference number and procuring entity.
- Display filters: **entity**, **mode of procurement**, and **fulfilment
  status** (`Open` = at least one unfulfilled line, `Completed` = all
  fulfilled).
- Three view modes - **Content** (cards), **Details** (metadata columns) and
  **List** (dense table) - all read the same paginated slice (`?page=`).
- Pagination: 5 / 10 / 25 / 50 / 100 per page (default 10), with filters
  preserved in the query string.

## Project data

Each project line (`project_items`) carries:

- item, quantity, stock on hand, unit cost and awarded unit price,
- an optional box size (or an inherited default from the item),
- `fulfillment_status` (`pending` / `fulfilled`).

Progress is `fulfilled / total items` with a percentage. There is no
project-level status enum.

## Editing and the prep-list lock

- A line already compiled into a prep list is **locked** in the form: read
  only, greyed, lock icon, and a tooltip naming the prep list.
- Saving around locked lines works normally.
- Removing a sourced line is refused server-side; nothing is saved until the
  prep list no longer references it.
- The edit form posts an `expected_project_fingerprint` (md5 of the editable
  fields and rows). A stale submit is refused instead of silently overwriting
  another user's changes.
- `syncItems()` reconciles instead of wiping: existing rows are matched and
  updated, new rows created, and removed rows deleted only when unsourced.

## Form behaviour

- **Entity** is a type-to-search combobox: typing filters the procuring
  entities in a scrollable panel; arrow keys, Enter and Escape work, and the
  value is carried in a hidden field so server validation is unchanged.
- Item rows distinguish **required** fields (Description, Category, Unit,
  Quantity, Unit cost) from optional ones (Box of, Brand, Quoted price,
  In stock). A row with any data must fill the required fields; the form
  highlights them, lists the problems per line and refuses to submit.
- Unit cost, Quoted price and Amount awarded display thousands separators
  (`3,292.41`) at rest, plain digits while editing, and post raw numbers.

## Print and Excel output

- A folio-sized print sheet (8.5 × 13 in, landscape) renders in a print
  preview modal; **Print** calls `window.print()` with the correct `@page`
  size.
- The same content is produced as an `.xlsx` workbook by
  `App\Support\ProjectSummaryWorkbook` and streamed from
  `/projects/{project}/download`.

## Deleting a project

- Permanent - there is no soft delete.
- Refused while any prep list sources its items.
- If the project has linked quotations that are **only unprogressed**
  (no priced lines, no uploaded file, no PO), the prep list and those
  quotations are deleted with it. The confirmation modal lists them.
- If any linked quotation is progressed, the delete is refused with
  per-supplier reasons.

## Access

Manage access is required for the create/edit/delete routes; View access is
enough to browse and open the detail page. View-only roles see inert buttons
and the access-restricted dialog. See
[Authentication and access](../authentication-and-access.md).
