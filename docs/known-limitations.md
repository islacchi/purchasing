# Known limitations

Back to the [README](../README.md)

Accepted trade-offs in the current build - worth knowing before relying on
the numbers.

## Data and calculations

- **Requested quantity is an upper bound.** It is the sum of quantities in
  existing projects; it is not reduced by received PO quantities, stock on
  hand or fulfilment status.
- **Savings estimates are estimates.** They use requested quantity ×
  (average − best) from current quotes and ignore freight, taxes, lead time,
  minimum order quantities, unit conversions and delivery windows.
  Supplier-stated brand and expiry are shown but not enforced against a
  project's delivery date.
- **Ties count as a win for every tied supplier** in the competitiveness
  scorecard.
- **Deleting an uploaded quotation file deletes its priced lines.** That price
  history cannot be rebuilt from the file afterwards.

## Behaviour

- **Supplier colour is not persisted.** Chart colours follow the sorted
  supplier order, so adding or removing a supplier can reassign them.
- **Suppliers with history cannot be deleted.** A supplier referenced by any
  quotation or purchase order is refused at delete time. The same reference
  guards apply to projects, prep lists and procuring entities.
- **Notifications are live by design.** The bell shows current delivery risks
  only; there is no stored notification log or read state, and the badge clears
  when the risk resolves. Projects with no items never alert.
- **No self-service password reset.** Password changes are done by an
  Administrator in Settings → Privileges.
- **`idle_lifetime` is declared but unused.** `config/session.php` documents a
  custom idle lifetime, but no application code reads it; idle expiry is
  Laravel's normal session `lifetime`.

## Forms and limits

- **Large forms rely on JavaScript for their uncapped path.** Projects, prep
  list compile, local purchase, PO create, PO record purchase and cart
  checkout submit their rows as one JSON payload, so `max_input_vars` cannot
  truncate them. Without JavaScript those forms fall back to classic posts,
  and `RejectTruncatedFormPost` rejects a post that hit `max_input_vars`
  instead of silently saving part of it.
- The JSON path is still bounded by `post_max_size` and `memory_limit`. A
  request over `post_max_size` renders the styled 413 page; a file over
  `upload_max_filesize` gets a validation message naming the limit.
  `memory_limit` exhaustion is a PHP fatal error and cannot be handled
  gracefully.

## Operations

- **Restore is not transactional.** A failed restore is recovered by restoring
  the automatic safety backup taken before the replay.
- **Pruned activity logs are gone.** Retention defaults to 365 days; there is
  no archive. Export first or raise the window if a longer trail is required.
- **Last writer wins** on edit forms without an optimistic checkpoint (prep
  lists, entities, RFQ regeneration).
- **A quotation can outlive its prep list only through direct database
  edits.** The app deletes unprogressed quotations with the prep list and
  blocks deletion when any quotation is progressed. If a prep list row
  disappears out-of-band, quotation pages still render with a "Prep list
  removed" notice and the quotation can be deleted.

## Possible future work

- Replace the hand-built OOXML writers with PhpSpreadsheet if `ext-gd` is ever
  enabled.
- Self-service password changes for non-administrators.
