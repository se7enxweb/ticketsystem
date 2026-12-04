# Coming from ticketsystem 1.x

- The extension is now at the root of the repository; install it with Composer or clone it to
  `extension/ticketsystem`.
- `settings/ticketsystem.ini.append.php` became `settings/ticketsystem.ini`. `[TicketSettings] TicketNodeID` keeps
  its meaning for `ticketsystem/tickets` (default 0: none).
- Run `bin/php/install.php`: your classes are kept and get `ticket_number` and `subscription`; the tables and roles
  are added. Set `[StatusSettings] StatusSet=original` to keep the 1.x statuses.
- Tickets made before have no index row yet: add the workflow event ([workflow.md](workflow.md)) and publish them
  again, or open new tickets through `ticketsystem/new`.
- The override rules for the attributes `state` and `assigned` now match the class ticket only.
- `workflow.ini` no longer sets `[OperationSettings] AvailableOperations` (it replaced the kernel's list).
- Custom fields: run `bin/php/install.php` again (as a dry run with `--dry-run` first); it adds the tables
  `ticketsystem_field` and `ticketsystem_field_value`. Grant the policy `ticketsystem/fields` to the roles that
  manage them ([custom-fields.md](custom-fields.md)).
- The policy functions `use` and `deligate` stay; the new views need `read`, `reply`, `create` and `manage`.

## Updating to 1.4

- Run `bin/php/install.php -s <admin siteaccess> --dry-run`, then without `--dry-run`: it adds the column `activity`
  and its index to `ticketsystem_time`. Entries recorded before have no activity.
- Activities are off until `[TimeSettings] Activities[]` lists some ([time-tracking.md](time-tracking.md)).
- Notification preferences: run `bin/php/install.php`: it adds three tables (`ticketsystem_notify`, `ticketsystem_digest`,
  `ticketsystem_cc_refusal`).
- Transitions and field rights per role: run `bin/php/install.php -s <admin siteaccess> --dry-run`, then without: it adds the
  tables `ticketsystem_transition` and `ticketsystem_field_rule`. They start empty, and empty tables change nothing, so
  the order of updating and installing does not matter. A deploy of a host installation does not ship the package, so the run is
  part of updating the package.
- Saved views: run `bin/php/install.php -s <admin siteaccess>` (with `--dry-run` first): it adds the table `ticketsystem_query` and the policy function `ticketsystem/query`, which the installer grants to the role Ticket Support; grant it to other staff roles ([permissions.md](permissions.md), [saved-queries.md](saved-queries.md)). With `--skip-roles` the installer grants nothing: grant `ticketsystem/query` by hand. Without the policy a role sees no views.
