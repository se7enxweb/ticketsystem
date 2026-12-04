# Saved views: the query engine

A view is a stored ticket list: a set of filters, the custom field filters, the columns, the sort and the page size,
kept under a name. Opening a view runs its definition again, so the list always shows today's tickets.

A view stores a definition, never a list of tickets. What a reader sees is decided when the view is opened, from the
reader's own rights (see below).

## Filters

| Filter | Values |
|---|---|
| `q` | words, at most 100 characters; a whole ticket number in the year form (`7X-2026-00042`) opens the view on that number only; a project number such as `EXP-12` matches that number or the words |
| `status` | `active` (not resolved), `done` (resolved or closed), `all` (any status), or one status of the set |
| `category` | a queue identifier |
| `priority` | a priority identifier |
| `reply` | `staff` (needs a staff reply) or `customer` (answered by staff); staff only |
| `assignee` | `me`, `none` or a staff member; staff only |
| `sla` | `escalated`, `breached`, `on_track` or `none` (no target); staff only |
| `project` | a project key, or `none` for tickets outside any project |
| `opened_from`, `opened_to` | the day the ticket was opened |
| `updated_from`, `updated_to` | the day of the last change |
| `due_from`, `due_to` | the day the resolution is due; staff only; tickets without a target never match |

Both ends of a date range are inclusive. A value that is not allowed is refused when the view is saved, and a filter
the reader has no right to use is never offered.

### Relative dates

A date is `YYYY-MM-DD`, `today`, `today-<n>` or `today+<n>`, with `n` up to 3660. The relative forms are worked out
each time the view is opened, so `opened_from` = `today-7` always means the last week. `today-29` to `today` is the
last thirty days, counting today.

## Words

The words in `q` are looked up, in the order typed and without regard to case, in:

- the subject of the ticket,
- the text of every post the reader may read,
- the internal notes, for staff only; a customer never matches a note,
- the value of every searchable text and long text field the reader may see (only where the reader sees it).

A ticket found only through an internal note is marked as such in the list.

## Custom fields

A view can filter by the searchable custom fields the reader may see: a field is offered when the reader sees it in at
least one queue and status, and a filter counts only where the reader sees it. The filter depends on the type of the field:

| Type | Filter |
|---|---|
| Text, long text | words, matched in the value |
| Number | one value, or a range `from` and `to` (either may stay empty) |
| Date | one day, or a range `from` and `to` (either may stay empty) |
| Choice, multiple choice | one of the field's choices |
| Staff member | `me` or a staff member |
| Checkbox | yes or no; "no" also matches tickets where the field was never set |

Every field the reader may see is also a column, named after the field. These columns cannot be sorted by.

A field is left out for a reader who may not see it: a staff-only field and a staff member field never appear in a
customer's view, and a field that the role rules hide in a ticket's status counts only for the tickets where the
reader sees it. A field that is retired, or that the reader cannot see in any queue (per-role rules, staff-only), is left out with a
sentence. A field that no longer applies to some queues matches only the tickets of the queues it still applies to.

## Columns, sort and page size

| Column | Shows | Sort | Staff only |
|---|---|---|---|
| `number` | the ticket number | yes | no |
| `subject` | the subject | yes | no |
| `account` | the account of the opener | no | yes |
| `status` | the status | yes | no |
| `priority` | the priority | yes | no |
| `queue` | the queue | yes | no |
| `assignee` | the assigned staff member | yes | yes |
| `project` | the project | no | no |
| `sla` | the SLA state | yes, by due time | yes |
| `due` | the day the resolution is due | yes | yes |
| `posts` | the number of posts | yes | no |
| `created` | when the ticket was opened | yes | no |
| `updated` | the last change | yes | no |
| `last_post` | the time of the last post | yes | no |
| `source` | how the ticket was opened | no | yes |

A view needs at least one column. The page size is one of the sizes in `[SavedQuerySettings]` `PageSizes[]` (default 10, 25, 50, 100); the section is
read with these defaults when it is not set.

## Scope

A view always runs within the **reader's own scope and identity**, never the scope of the person who saved it. The
read scope of `ticketsystem/read` (own tickets, an account's tickets or all, see [permissions.md](permissions.md)) is
applied first; every other condition narrows what is left. Consequences:

- `me` in `assignee` or in a staff member field is the person who opens the view.
- A view saved by someone with a wide scope shows a reader with a narrow scope only that reader's tickets.
- Words are matched among the tickets the reader may read, so a narrow reader finds their tickets even when a very
  common word occurs in thousands of other tickets.

### What a customer's view may contain

A customer may keep private views only. It has no `due_from`, `due_to`, `sla`, `reply` or `assignee` filter, none of
the staff columns, no staff-only field and no staff member field, and never matches on an internal note.

## Limits

Matching in posts, notes and custom field values reads a bounded number of tickets, set in `settings/ticketsystem.ini`
under `[SavedQuerySettings]`:

| Setting | Default | Meaning |
|---|---|---|
| `MaxCandidates` | 20000 | tickets of the reader's scope that words and field filters are matched among, newest first |
| `MaxMatches` | 2000 | tickets one words or field filter may match in a table when the scope is not narrowed first |

When a limit cut the matching, the list is marked **incomplete**: it shows what was found, and the note says that more
tickets may match. Narrow the view (a status, a queue, a date range) to see the rest.

## Left out

A view keeps what it can still run. When a queue, a priority, a status, a custom field or a column no longer exists, or
the reader may no longer use it, that part is left out when the view is opened, with a sentence naming it; the rest of
the view still runs. A view with no column left shows the default columns, and a page size that is no longer offered
becomes the default one. Nothing is changed in the stored view until someone saves it.

## Keeping views

The page `ticketsystem/queries` (policy `query`) lists the views the user sees, with their owner and who sees them,
and opens the form of a new or a stored one: name and sharing, filters, custom fields, columns, sort and page size.

- **New view**: the owner is the signed-in user; a form field cannot name another owner. A user keeps at most
  `[SavedQuerySettings] MaxPerUser` views of their own (default 50).
- **Sharing**: private (only the owner), with one of the user's own user groups, or with all staff. Only staff
  (`manage`) share, each level only with the limitation `QueryShare` that allows it; a customer's view is always private.
- **Changing and deleting**: the owner (also after losing the staff role: they may always delete a view of theirs or
  take it back to private), or another staff member who sees a shared view and whose `QueryShare`
  includes its level. Both the stored and the new sharing must be allowed, so a level taken away meanwhile refuses
  the next save. A view the user may not change answers "not found".
- **Owner without the level**: an owner whose `QueryShare` no longer includes the level a view of theirs is shared at
  may still delete it, and change it when they move it to private ("Only me"); the form shows the stored sharing with
  a note. Keeping it shared, or moving it to another shared level they lack, is refused. Another staff member gets no
  such way: without the level the view answers "not found" to them.
- **Checked when saved**: every filter, field, column, sort and page size must be one the user may use; anything else
  refuses the save and names the field. The name is 1 to 100 characters.
- **Menu**: a view marked for the menu is listed in the left menu, at most `[SavedQuerySettings] MaxInMenu` (default
  10), by name.

Every form posts with the form token and is answered with a redirect. With `[SavedQuerySettings] Enabled=disabled`
the page answers "not found".
A view opens at `ticketsystem/list/(query)/<id>`; `(format)/csv` exports it to staff with the `report` function
([views.md](views.md#saved-views), [reports.md](reports.md#export-of-a-saved-view)). Templates read the views with
`fetch( 'ticketsystem', 'saved_queries' )`.
