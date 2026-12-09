# Authentication and access control

Back to the [README](../README.md) · [Architecture](architecture.md).

## Signing in

- Routes: `GET /login` (name `login`), `POST /login` (throttled),
  `POST /logout` (name `logout`).
- The `login` field accepts **username or email**; the password is checked
  against the stored hash.
- An account must be **active** (`users.is_active`) and have a role.
- Login failures say exactly what is wrong: unknown account, inactive
  account, or wrong password.
- The login POST is throttled at **6 attempts per minute per IP**
  (`throttle:6,1`).
- After login the session is regenerated and `authenticated_at` is stored.
- Logout is a sidebar action with a confirmation modal; it invalidates the
  session.

## Sessions

| Setting | Default | Behaviour |
|---------|---------|-----------|
| Driver | `database` | Sessions are rows in the `sessions` table. |
| `session.lifetime` | 480 minutes | Laravel's normal session lifetime. |
| `session.expire_on_close` | `true` | The cookie does not survive a browser close. |
| `session.absolute_lifetime` | 480 minutes | Hard cap enforced by `EnsureSessionIsActive` (`session.active` middleware): after that, the user is logged out with a message. |

`config/session.php` also declares an `idle_lifetime` key, but no application
code reads it; idle expiry is whatever Laravel's `lifetime` does.

## Roles and the module matrix

Three roles are seeded by `AdminUserSeeder`:

| Role | Default access |
|------|----------------|
| **Administrator** | Everything. No matrix rows; the checks bypass it. |
| **Procurement Officer** | `Manage` on all six modules. |
| **Viewer** | `View` on all six modules. |

The matrix lives in `role_module_access` and is edited in
**Settings → Privileges** (Administrator only). Each cell is
`None / View / Manage`.

The six modules are `projects`, `preplist`, `quotation`, `item-catalog`,
`purchase-order` and `entities` (`App\Support\ModuleAccess::MODULES`).
Settings is outside the matrix and gated by `access-settings`.

## Enforcement

- `module:{module}` middleware wraps every module route group:
  - `GET`, `HEAD`, `OPTIONS` require **View**.
  - Any other verb requires **Manage**.
  - Administrators bypass the check.
- Direct URL access without permission renders the friendly
  **403 Access restricted** page.
- The `access-settings` gate restricts Settings to Administrators.
- UI affordances follow the same rules: modules the role cannot view are
  hidden from the sidebar, and blocked actions are rendered inert or open the
  shared amber access-restricted dialog. The dialog is cosmetic; the server
  checks are authoritative.

## What protects deletions

| Record | Rule |
|--------|------|
| Project | Refused while a prep-list source references its items. |
| Prep list | Refused while any linked quotation is progressed (prices, file, PO). Unprogressed quotations are deleted with it. |
| Supplier | Refused while any quotation or purchase order references it. |
| Procuring entity | Refused while any project references it. |
| Quotation | Unattached quotations can be deleted with Manage. Once a PO references them, only Administrators. |
| Purchase order | Administrator only, and only `draft` or `cancelled` orders. |

There are no soft deletes anywhere: every deletion is permanent, and the
guards exist so history does not point at missing rows.

## Password management

Password changes are done by an Administrator from Settings → Privileges.
There is no self-service password reset in the current build (see
[Known limitations](known-limitations.md)).
