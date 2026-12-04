# Databases

ticketsystem runs on every database of the kernel: MySQL/MariaDB, PostgreSQL, SQLite, Oracle (with the extension
ezoracle) and MongoDB.

## One definition

`ticketsystemSchema::definition()` is the only definition of the tables, in the kernel's generic schema format. The
installer (`bin/php/install.php`) creates a missing table with the kernel's schema handler of the database, and adds
the columns (and their indexes) that an older release's table lacks, with the handler's own `ALTER TABLE` statements.
On MongoDB a collection has no columns to add: the installer sets each new field to its default on the documents of
an older release that lack it (so `assignee_id = 0` or `source = 'web'` finds a 1.0 ticket as on the other databases)
and creates the indexes the collection lacks; the dry run lists both.
`bin/php/install.php --write-schema-files` writes from it:

| File | For |
|---|---|
| `sql/mysql/schema.sql`, `sql/postgresql/schema.sql`, `sql/sqlite/schema.sql`, `sql/oracle/schema.sql` | creating the tables by hand |
| `sql/mongodb/schema.json` | the collections and indexes on MongoDB |
| `share/db_schema.dba` | the MongoDB driver reads the types of the columns from it |

The tests check that every file is current.

## Tables

| Table | Holds |
|---|---|
| `ticketsystem_ticket` | the index of tickets: number, account, status, queue, priority (and its rank), assignee, SLA times and escalation, rating, counts; 1.2: `merged_into`, `time_minutes`, `billable_minutes` |
| `ticketsystem_counter` | the last ticket number per prefix and year |
| `ticketsystem_note` | internal notes ([notes.md](notes.md)) |
| `ticketsystem_event` | the history of every change |
| `ticketsystem_canned` | canned replies and macros |
| `ticketsystem_attachment` | files ([attachments.md](attachments.md)) |
| `ticketsystem_post` | the text of customer-visible posts for the staff search |
| `ticketsystem_mailin` | inbound mails handled (reply by e-mail) |
| `ticketsystem_import` | what imported records became |
| `ticketsystem_escalation` | the escalation steps taken, once per ticket and step ([sla.md](sla.md)) |
| `ticketsystem_cc` | 1.2: CC addresses of tickets ([watchers.md](watchers.md)) |
| `ticketsystem_time` | 1.2: time entries ([time-tracking.md](time-tracking.md)); its remark column is `remark`, as `comment` is reserved on Oracle; 1.4: `activity` (empty = none) with the index `ticketsystem_time_activity` |
| `ticketsystem_field` | definitions of custom fields: identifier, label, type (`field_type`, as `type` is reserved on some engines), queues, options as JSON, flags |
| `ticketsystem_field_value` | the value of one field on one ticket (canonical text, lower-case search text, integer form); an empty value has no row |
| `ticketsystem_notify` | 1.4: the mail preferences of a user (post scope, delivery, assignment notices, SLA alerts); one row per user, no row means the default of the role |
| `ticketsystem_digest` | 1.4: mail items waiting for a digest, one row per user, kind, ticket and post |
| `ticketsystem_cc_refusal` | 1.4: CC addresses that unsubscribed from a ticket, kept as the sha256 hash of the lower-case address |
| `ticketsystem_transition` | 1.4: the status changes a role may make in a queue (role, queue, from status, to status, `*` for any); no rows for a queue = today's rules |
| `ticketsystem_field_rule` | 1.4: the right of a role to see or change a field of a queue in a status (`field_key`, `field_mode`: hidden, readonly, editable, required); no rows = today's rules |
| `ticketsystem_query` | 1.4: saved ticket views: owner, name, visibility (`private`, `group`, `staff`), group, menu flag and the filter as JSON (`definition`); `visibility` is not called `share`, a reserved word on Oracle |

## Portable queries

The time report filters by a list of ticket ids (`ticket_id IN (...)`, in chunks Oracle takes) instead of a subquery
with the reader's scope: the SQL layer of the MongoDB driver does not read an `OR` inside an `IN` subquery.

The queries stay inside what every driver runs, so there is no branch per database except the ticket number counter on
MongoDB (an atomic `$inc`, as there is no row lock): single-table `SELECT` with `WHERE` (`=`, `<>`, `<`, `>`,
`IN`, `IN (SELECT ...)`, `LIKE` on `LOWER(column)`), `ORDER BY` on columns only (the priority sorts by its stored rank,
not a `CASE`), `COUNT(*) AS n` and `MAX(...) AS m` alone, paging by the driver's offset and limit; no `JOIN`, no `GROUP
BY` (counts per status are one count each), no `UPDATE`/`DELETE` without a `WHERE`. Rows are written through
`eZPersistentObject` with the id left to the database. On Oracle the columns `number` (ticketsystem_ticket) and `level` (ticketsystem_escalation), reserved words, are quoted by the driver
(`settings/ezoracle.ini.append.php`, `[QuotedIdentifierSettings] TypeColumnNames[]=number` and `level`). That setting needs
ezoracle 2.3.14 or later (2.3.13 and earlier do not know it).

## Proof

The maintainers' engine test installs the tables on an empty database of each engine (and upgrades a 1.0 table),
then runs the index, the numbers (four processes at once), the staff list's filters and sorting, notes, history, canned
replies, files, the search through the post index (a note found only by staff) and the SLA run, and drops everything.

## Tests

Run both suites from the root of an Exponential installation, with the class autoloads generated
(`php bin/php/ezpgenerateautoloads.php -e`).

The pure suite needs no database:

```
vendor/bin/phpunit --no-coverage -c extension/ticketsystem/phpunit.xml.dist
```

The database suite runs every test class on its own throwaway database (`exp_test_<pid>_<random>`), installs the
package's tables, classes and roles there once, and drops the database at the end of the run. It needs an account that
may create and drop databases named `exp\_test\_%`:

```
EXP_TEST_DB_USER=... EXP_TEST_DB_PASSWORD=... \
  vendor/bin/phpunit --no-coverage --group database extension/ticketsystem/tests/database/
```

It never writes to the database of a site. Without a suitable account its tests are skipped, and a skip is not a pass.
`phpunit.xml.dist` excludes `tests/database`, so the pure suite does not collect it.
