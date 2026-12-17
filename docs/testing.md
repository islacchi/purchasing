# Testing

Back to the [README](../README.md) · [Installation](installation.md)

## PHP suite

```bash
composer run test
# or
php artisan test
```

- PHPUnit 11, feature tests using `RefreshDatabase` on **in-memory SQLite** -
  the development database is never touched.
- Baseline at the time of writing: **365 passed / 2237 assertions**.
- Suites cover every module and the cross-cutting rules:

| Area | Suites |
|------|--------|
| Auth and users | `AuthenticationTest`, `UserPrivilegeTest`, `ModuleAccessTest` |
| Projects / prep lists | `ProjectTest`, `ProjectItemSuggestionTest`, `PreplistTest`, `MixedBoxSizeTest`, `InStockTest` |
| Quotations | `QuotationTest` |
| Purchase orders / cart | `PurchaseOrderTest`, `CartTest`, `LocalPurchaseTest` |
| Catalog / entities | `ItemCatalogTest`, `EntityTest` |
| Settings | `ActivityLogTest`, `ActivityLogPruneTest`, `BackupTest`, `BackupRestoreTest`, `PaginationTest`, `ToastSetupReminderTest` |
| Setup / maintenance | `InstallCommandTest`, `ResetProcurementDataTest` |
| Notifications / forms | `DeliveryNotificationsTest`, `FormSizeGuardTest` |

Quotation upload tests patch worksheet XML inside a generated RFQ workbook to
simulate what a supplier returns.

## JS suite

```bash
npm install
npm run test:js
```

- Runs `node --test` over `tests/js/*.test.cjs` with **jsdom**.
- Baseline: **32 passed**.
- Covers inline page scripts that are easy to break:
  - the shared animation helper (`animations.test.cjs`),
  - item-description suggestions (`item-suggestions.test.cjs`),
  - project row unlink (`project-row-unlink.test.cjs`),
  - scroll restoration after form submissions (`scroll-restore.test.cjs`).

The tests extract the inline script from its Blade file and run it against a
minimal jsdom document, so they stay close to the code that ships.

## Before committing

```bash
php artisan test
npm run test:js
php artisan view:cache   # catches Blade syntax errors
npm run build:css        # only when a view gained new Tailwind classes
```
