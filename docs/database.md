# Database

Back to the [README](../README.md) · [Architecture](architecture.md).

The schema is **47 migrations** deep. Domain tables group into auth/roles,
catalog, procurement (projects and prep lists), quotations, purchase orders,
and audit; the remaining tables are Laravel's framework tables (`sessions`,
`cache`, `jobs`, `failed_jobs`, …).

## ER diagram

```mermaid
erDiagram
    roles ||--o{ users : has
    roles ||--o{ role_module_access : grants
    users ||--o{ activity_logs : performs
    users ||--o{ projects : creates
    users ||--o{ preplists : creates
    users ||--o{ quotations : creates
    users ||--o{ purchase_orders : creates
    users ||--o{ purchase_order_receipts : receives
    users ||--o{ po_cart_items : holds
    procuring_entities ||--o{ projects : owns
    item_categories ||--o{ items : groups
    items ||--o{ project_items : describes
    items ||--o{ preplist_items : describes
    items ||--o{ purchase_order_items : describes
    projects ||--o{ project_items : contains
    preplists ||--o{ preplist_items : consolidates
    preplists ||..o{ quotations : "RFQ per supplier, no FK"
    preplist_items ||--o{ preplist_item_sources : "sourced from"
    project_items ||--o{ preplist_item_sources : feeds
    suppliers ||--o{ quotations : receives
    suppliers ||--o{ purchase_orders : supplies
    quotations ||--o{ quotation_items : lists
    preplist_items ||--o{ quotation_items : asked
    quotation_items ||--o{ po_cart_items : "staged in"
    quotations |o--o{ purchase_orders : awards
    purchase_orders ||--o{ purchase_order_items : lines
    quotation_items |o--o{ purchase_order_items : priced_by
    preplist_items |o--o{ purchase_order_items : "ordered as"
    purchase_order_items ||--o{ purchase_order_receipts : received_as
    purchase_order_items ||--o{ purchase_order_item_allocations : split_to
    project_items ||--o{ purchase_order_item_allocations : fulfils
    purchase_order_receipts ||--o{ purchase_order_receipt_allocations : delegated_to
    project_items ||--o{ purchase_order_receipt_allocations : "stock bump"

    roles {
        bigint id PK
        string name UK
        string description
    }
    role_module_access {
        bigint id PK
        bigint role_id FK, UK "unique with module"
        string module UK
        string level "default none"
        timestamp created_at
        timestamp updated_at
    }
    users {
        bigint id PK
        bigint role_id FK
        string name
        string email UK
        string password
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }
    activity_logs {
        bigint id PK
        bigint user_id FK
        string user_name
        string role_name
        string action
        string module
        string record_label
        string subject_type
        bigint subject_id
        timestamp created_at
    }
    number_sequences {
        bigint id PK
        string key UK
        smallint year UK
        int last_number
    }
    procuring_entities {
        bigint id PK
        string name
        string type
        string address
        string contact_person
        string contact_no
        string email
    }
    projects {
        bigint id PK
        bigint procuring_entity_id FK
        bigint created_by FK
        string title
        string reference_no
        string mode_of_procurement
        decimal amount_awarded
        date date_awarded
        smallint delivery_days
        date delivery_due_date
        text notes
    }
    item_categories {
        bigint id PK
        string name UK
    }
    items {
        bigint id PK
        bigint category_id FK
        string name
        string unit
        smallint default_min_shelf_life_months
        int box_size "nullable, units per box"
    }
    suppliers {
        bigint id PK
        string name UK
        string address
        string contact_person
        string contact_no
        string email
    }
    preplists {
        bigint id PK
        bigint created_by FK
        string name
        string reference_no UK
        text notes
        timestamp created_at
        timestamp updated_at
    }
    project_items {
        bigint id PK
        int item_no "nullable"
        bigint project_id FK
        bigint item_id FK
        int box_size "nullable"
        boolean box_size_overridden "default false"
        int quantity
        int in_stock "pieces when the item has a box_size"
        decimal unit_cost
        decimal awarded_unit_price
        string fulfillment_status
    }
    preplist_items {
        bigint id PK
        bigint preplist_id FK, UK "unique with item_id"
        bigint item_id FK, UK
        smallint min_shelf_life_months
    }
    preplist_item_sources {
        bigint id PK
        bigint preplist_item_id FK
        bigint project_item_id FK
        int qty
    }
    quotations {
        bigint id PK
        bigint preplist_id "indexed, no FK constraint"
        bigint supplier_id FK
        bigint created_by FK
        string rfq_number UK
        json requested_preplist_item_ids "nullable, null = whole prep list"
        timestamp generated_at
        timestamp sent_at
        string document_path
        string document_name
        int document_size
    }
    quotation_items {
        bigint id PK
        bigint quotation_id FK, UK "unique with preplist_item_id"
        bigint preplist_item_id FK, UK
        smallint min_remaining_months
        decimal unit_price
        int supplier_box_size "nullable"
        string supplier_unit "nullable"
        string brand
        date expiry
        int available_qty
        timestamp quoted_at
    }
    po_cart_items {
        bigint id PK
        bigint user_id FK, UK "unique with quotation_item_id"
        bigint quotation_item_id FK, UK
        int qty "default 1"
        timestamp created_at
        timestamp updated_at
    }
    purchase_orders {
        bigint id PK
        bigint quotation_id FK "nullable, null for local POs"
        string source "quotation or local"
        bigint supplier_id FK
        bigint created_by FK
        string po_number UK
        string status
        date issued_on
        date expected_delivery_on
        string payment_terms
        string deliver_to
        decimal delivery_fee
        text notes
        timestamp cancelled_at
        string cancel_reason
    }
    purchase_order_items {
        bigint id PK
        bigint purchase_order_id FK
        bigint quotation_item_id FK, UK "nullable, globally unique"
        bigint preplist_item_id FK "nullable, set on local lines"
        bigint item_id FK
        int qty
        int box_size "nullable"
        int cancelled_qty "default 0"
        decimal unit_price "nullable"
        smallint min_remaining_months
    }
    purchase_order_receipts {
        bigint id PK
        bigint purchase_order_item_id FK
        bigint received_by FK
        int received_qty
        string lot_no
        date expiry_date
        date received_on
    }
    purchase_order_receipt_allocations {
        bigint id PK
        bigint purchase_order_receipt_id FK
        bigint project_item_id FK
        int qty
    }
    purchase_order_item_allocations {
        bigint id PK
        bigint purchase_order_item_id FK
        bigint project_item_id FK
        int qty
    }
```

## Table reference

### Auth and roles (4)

| Table | Purpose |
|-------|---------|
| `roles` | Seeded roles: `Administrator`, `Procurement Officer`, `Viewer`. |
| `role_module_access` | One grant per role per module; `level` is `none`, `view` or `manage`. Administrator has no rows and bypasses the matrix. |
| `users` | Accounts with `role_id`, `is_active`, and a hashed password. |
| `number_sequences` | Per-year counters for `RFQ-`, `PL-` and `PO-` numbers, locked during allocation. |

### Catalog (4)

| Table | Purpose |
|-------|---------|
| `item_categories` | Groups items (`drugs and medicines`, `supplies and equipments`, …). |
| `items` | Orderable goods with a default minimum shelf life and an optional `box_size`. |
| `procuring_entities` | The buying institutions. |
| `suppliers` | External suppliers. Deleting is refused while quotations or POs reference them. |

### Projects and prep lists (5)

| Table | Purpose |
|-------|---------|
| `projects` | The procurement job; `reference_no` is indexed. |
| `project_items` | Lines inside a project: item, quantity, stock, unit cost, awarded price, fulfilment status, optional box size. |
| `preplists` | Compiled prep lists (`PL-YYYY-NNNN`). |
| `preplist_items` | One row per item per prep list, with the minimum shelf life. |
| `preplist_item_sources` | Which project lines each prep-list line is sourced from, and how many pieces. |

### Quotations (3)

| Table | Purpose |
|-------|---------|
| `quotations` | One row per prep list + supplier; `rfq_number` is unique and `requested_preplist_item_ids` records the supplier's RFQ scope. |
| `quotation_items` | Supplier prices per prep-list item, including supplier pack size, brand, expiry and available quantity. |
| `po_cart_items` | Per-user staging area for awarded lines before checkout. |

### Purchase orders (5)

| Table | Purpose |
|-------|---------|
| `purchase_orders` | `status`: `draft`, `sent`, `partially_received`, `completed`, `cancelled`. |
| `purchase_order_items` | PO lines; `quotation_item_id` is globally unique so a quoted line can only be ordered once. |
| `purchase_order_item_allocations` | Proportional split of each PO line back onto the project lines it fulfils. |
| `purchase_order_receipts` | One row per delivery event, with the quantity received that trip. |
| `purchase_order_receipt_allocations` | Split of each receipt onto the project lines it satisfies. |

### Audit (1)

| Table | Purpose |
|-------|---------|
| `activity_logs` | Append-only trail written by `ActivityLogger`, read by Settings → Logs, pruned by `activity:prune`. `subject_type` + `subject_id` identify the affected record. |

## Framework tables

`sessions` (database session driver), `cache`, `cache_locks`, `jobs`,
`job_batches`, `failed_jobs`, and `password_reset_tokens` are the standard
Laravel tables created by the migrations. Backups include them; a restore
deliberately skips `sessions` so signed-in administrators stay signed in.

## Conventions

- No soft deletes: deletions are permanent and guarded by reference checks.
- Foreign keys are named and constrained where a historical deletion must be
  refused.
- Composite unique indexes protect junction tables (`preplist_items`,
  `quotation_items`, `purchase_order_items`, `po_cart_items`).
- `number_sequences` rows are locked (`lockForUpdate`) while allocating a new
  number, so concurrent requests cannot collide.
