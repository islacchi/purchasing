# Entities

Back to the [README](../../README.md) · [Modules](README.md) · [Workflow](../workflow.md)

Route: `/entities` · Module key: `entities`

The directory of the two outside parties in the procurement chain:
**procuring entities** (the buying institutions) and **suppliers**.

## Screens and routes

| Route | Name | Purpose |
|-------|------|---------|
| `GET /entities` | `entities` | Directory with one tab per type. |
| `GET /entities/{type}/{id}` | `entities.show` | Profile page. |
| `GET /entities/{type}/create` | `entities.create` | Create form. |
| `GET /entities/{type}/{id}/edit` | `entities.edit` | Edit form. |
| `POST /entities/{type}/store` | `entities.store` | Save. |
| `PUT /entities/{type}/{id}` | `entities.update` | Update. |
| `DELETE /entities/{type}/{id}` | `entities.destroy` | Permanent delete. |

`{type}` is `procuring_entity` or `supplier`; the same views render both.

## Fields

Only what the jurisdiction needs is stored:

- name, type (procuring entities), address,
- contact person, contact number, email.

## Behaviour

- Both tabs are server-side: search, a Filter popover, and pagination with a
  per-page selector, all alphabetical by name.
  - Procuring entities filter by **entity type** and **project link**
    (with / without projects).
  - Suppliers filter by **history** (has quotations / has purchase orders /
    no activity yet).
- The page itself does not scroll: the toolbar and footer stay put and only
  the table scrolls, like the Projects module.
- The profile page shows the record's details; for a supplier it also shows
  **purchase history**: every item bought from that supplier with order
  counts, average, best and latest price, spend and share.
- Deletion is permanent and refused while the record is referenced:
  - a procuring entity with projects,
  - a supplier with quotations or purchase orders.

  This keeps historical quotations and POs pointing at live rows.

## Access

View access browses the directory; Manage access is required for the write
routes. View-only roles see inert controls and the access-restricted dialog.
