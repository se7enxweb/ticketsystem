# Reports

`ticketsystem/reports` shows the figures of the help desk for a period. Staff only: the policy function
`ticketsystem/report`, which the role "Ticket Support" has. Every figure stays within the reader's read scope (a
staff member with Scope Account sees the figures of their account's tickets only).

## The period and the queue

View parameters, never GET parameters:

| View parameter | Meaning |
|---|---|
| `(from)/YYYY-MM-DD`, `(to)/YYYY-MM-DD` | the period, both days included; default: the last `[ReportSettings] DefaultDays` days up to today |
| `(queue)/<category>` | one queue only |
| `(period)/day\|week\|month` | how the volume is grouped; default by the length of the period (up to 31 days by day, up to 182 by week, else by month) |
| `(days)/<n>` | the last n days (the links of 1.1) |
| `(format)/csv` | the CSV export of the same period and queue |

The form posts (`ReportRun`, with the form token) and is redirected to the view parameters. A period longer than
`MaxDays` is cut to its last `MaxDays` days; a period whose end is before its start is turned around.

## The figures

- **Volume**: the tickets opened in the period and, of these, how many are solved or still open, unassigned or
  escalated; the tickets opened and solved per day, week or month; the tickets opened by status, queue and priority.
- **First response**: from the opening to the first staff reply (`responded`): average and median in minutes.
- **Resolution**: from the opening to solving (`resolved`, else `closed`) of the tickets solved: average and median
  in hours.
- **SLA attainment**: of the tickets with an SLA target, how many met the first response and the resolution target.
  Shown as "SLA timers are off" while `[SLASettings] Enabled=disabled`.
- **Satisfaction (CSAT)**: the average rating and the number of ratings per star. Shown as "Ratings are off" while
  `[CSATSettings] Enabled=disabled` and nothing was rated.
- **Backlog**: the tickets not solved now, by how long they have been open (less than a day, 1 to 3, 3 to 7, 7 to 30,
  more than 30 days), by queue and by priority; the age of the oldest one.
- **Workload**: per staff member, the tickets not solved assigned to them now, their replies in the period and the
  number of tickets those replies went to; "Nobody" holds the unassigned tickets.

Satisfaction comes from the SLA part's aggregate, the fetch function `csat_summary`
(`ticketsystemFunctionCollection::csatSummary( $from, $to, $queue )`, [csat.md](csat.md)): the ratings given in the
period, their average, the share of satisfied customers and the response rate of the rating mails. It counts every
ticket, so it is used for readers who read every ticket (Scope All); for a reader with a narrower scope the report
counts the ratings of the tickets opened in the period within that scope. SLA attainment is counted from the index
columns (`response_due`, `resolve_due`, `responded`, `resolved`) that the SLA timers keep ([sla.md](sla.md)). The
satisfaction figure says where it came from (`data-ts-source`: `fetch`, `index` or `off`).

Every part counts at most `[ReportSettings] MaxRows` tickets; a period with more says so.

## The CSV export

`ticketsystem/reports/(from)/.../(to)/.../(format)/csv`: one line per ticket opened in the period (and queue), within
the reader's scope, with the same policy as the page.

Columns: number, subject, account, status, queue, priority, assignee, created, first_response_minutes, resolved,
resolution_hours, sla_level, escalation, breached, rating, posts, source, then one column `cf_<identifier>` for every
custom field that is not retired (see `custom-fields.md`), in the order of the definitions.

- A custom field column holds the value as the ticket shows it (a choice as its label, a number as a number without trailing zeros, a
  checkbox as 1 or 0), empty where the ticket has no value or the field does not apply to its queue.
- Staff-only fields have a column only for readers with the `manage` function; for anyone else neither the column nor
  its values are in the file.

- **Never** the text of a post, never an internal note, never a rating comment.
- **Formula injection** is guarded: a cell that starts with `=`, `+`, `-`, `@`, a tab or a carriage return (also
  after spaces, also the full-width forms) gets a leading apostrophe, so a spreadsheet shows it as text. Numbers stay
  numbers.
- UTF-8 with a byte order mark, comma separated, CRLF line ends, quotes doubled (RFC 4180); control characters are
  removed. Written by `ticketsystemReport::csvLine()`, not `fputcsv()`.
- Sent with `Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`.

The export contains customer names (the account column): it is for readers with the `report` function, like the page.

## Export of a saved view

`ticketsystem/list/(query)/<id>/(format)/csv` sends a [saved view](saved-queries.md) as a CSV file
(`view-<id>.csv`), the same list the view shows, within the reader's own scope.

- **Right**: staff (`manage`) with the `report` function, like the report export; anyone else gets access denied.
  The "Export CSV" link is shown only to those who may.
- **Columns**: the view's columns, with their labels in the first line; dates as ISO 8601. Only these columns are
  written, never the text of a post, an internal note or a rating comment.
- **Rows**: one per ticket in the view's sort, at most `[ReportSettings] MaxRows` (at least 100). A view with more
  rows is cut at that number without a notice; narrow the view to get the rest.
- **Incomplete results are not exported**: if the view matches more than it can list (see the limits in
  [saved-queries.md](saved-queries.md#limits)), no file is sent; the reader is taken back to the view with the note
  to narrow it.
- **Safe cells**: written by `ticketsystemReport::csvLine()` like the report: a cell that starts with `=`, `+`, `-`,
  `@`, a tab or a carriage return gets a leading apostrophe, control characters are removed, UTF-8 with a byte order
  mark, CRLF. Bytes that are not valid UTF-8 are written as they are; for them only the ASCII formula triggers are
  checked, byte by byte.
- Sent with `Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`.

## How it runs on every database

Every query is a single-table `SELECT` with plain comparisons, `IN` lists (in chunks of 500) and `OR`; the figures
are counted in PHP. MySQL/MariaDB, PostgreSQL, SQLite, Oracle and MongoDB answer them the same way.

## Fetch function

```
{def $r = fetch( 'ticketsystem', 'report', hash( 'from', '2026-11-01', 'to', '2026-11-30', 'queue', 'billing' ) )}
{$r.figures.opened} {$r.backlog.total}
```

`result`: `ticketsystemReport::report()` (figures, volume, backlog, workload, period, csat_source, sla_enabled,
csat_enabled, truncated) plus `range`, or `false` without the policy.

## Settings

```ini
[ReportSettings]
DefaultDays=30
MaxDays=1100
MaxRows=20000
```
