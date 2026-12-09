# Settings

Back to the [README](../../README.md) · [Modules](README.md) · [Workflow](../workflow.md)

Route: `/settings` · Administrator only (`access-settings` gate)

Settings is outside the role × module matrix. Only users whose role is
`Administrator` can reach it.

| Route | Name | Purpose |
|-------|------|---------|
| `GET /settings` | `settings` | Settings landing page. |
| `GET /settings/logs` | `settings.logs` | Activity log viewer. |
| `GET /settings/privileges` | `settings.privileges` | Users and the role matrix. |
| `GET /settings/privileges/search` | `settings.privileges.search` | Live user search. |
| `GET /settings/privileges/create` | `settings.privileges.create` | New user form. |
| `POST /settings/privileges` | `settings.privileges.store` | Create a user. |
| `PUT /settings/privileges/{id}` | `settings.privileges.update` | Update a user. |
| `POST /settings/privileges/{id}/toggle-status` | `settings.privileges.toggle-status` | Activate/deactivate. |
| `DELETE /settings/privileges/{id}` | `settings.privileges.destroy` | Delete a user. |
| `GET /settings/privileges/{id}/edit` | `settings.privileges.edit` | Edit a user. |
| `POST /settings/privileges/access` | `settings.privileges.access.update` | Save the role × module matrix. |
| `GET /settings/backup` | `settings.backup` | Backup history. |
| `POST /settings/backup` | `settings.backup.store` | Create a backup. |
| `GET /settings/backup/download/{file}` | `settings.backup.download` | Download one. |
| `POST /settings/backup/restore` | `settings.backup.restore` | Restore one. |
| `DELETE /settings/backup/{file}` | `settings.backup.destroy` | Delete one. |
| `POST /settings/toast-reminder/dismiss` | `settings.toast-reminder.dismiss` | Hide the toast reminder. |
| `POST /settings/toast-reminder/install` | `settings.toast-reminder.install` | Install the Windows scheduled task. |

## Privileges (`/settings/privileges`)

- User management: list, search, create, edit, toggle status, delete.
- You cannot deactivate or delete your own account.
- Passwords are set by the Administrator; there is no self-service reset.
- The **Role × Module** matrix sets `None / View / Manage` for every seeded
  role and each of the six modules. Administrator rows are locked full access
  and are not stored.
- Every user or matrix change is written to `activity_logs`.

## Activity Logs (`/settings/logs`)

Every module write (create / edit / delete) writes an `activity_logs` row:
`user_name`, `role_name`, `action`, `module`, `record_label`, `subject_type`,
`subject_id`, plus a timestamp.

- Filters: module, user, action, from date, to date, and free-text search.
- Pagination: default **50** per page, selectable 5 / 10 / 25 / 50 / 100.
- The page is read-only.
- The table prints cleanly: the print stylesheet releases the app's scroll
  containers, so all rows print across pages instead of the visible viewport.
- Retention: `php artisan activity:prune` deletes entries older than a window
  (default **365 days**), with `--days=N` and `--dry-run`. It is scheduled
  weekly and needs `php artisan schedule:run` from cron/Task Scheduler. Pruned
  entries are deleted, not archived.

## Backup (`/settings/backup`)

- One-click full database dump: schema **and** contents, produced through the
  application's own connection (`App\Support\DatabaseDumper`), no external
  `mysqldump`.
- Backups live in `storage/app/private/backups/` with timestamped names; the
  **15 newest** are kept.
- Download or delete any backup from the history table.
- **Restore**: pick a backup, type `RESTORE` to confirm. Before replaying
  anything the system takes a safety backup of the current state. The file is
  validated (it must end with the dump-completed marker) and the `sessions`
  table is not replayed, so signed-in administrators stay signed in.
- Restore has no transactional guarantee; the safety snapshot is the recovery
  path if a restore fails midway.
- The page also carries plain-language instructions for a non-technical
  administrator.

The practical routine (weekly USB copy of the database, quotation files and
`.env`) lives in [RUNBOOK.md](../RUNBOOK.md).

## Toast reminder

The header can show a reminder that Windows toast notifications are not set up
yet. An Administrator can dismiss it or install the scheduled task from
Settings; the install uses `App\Support\SchedulerInstaller`.
