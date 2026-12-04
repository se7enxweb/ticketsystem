# Status transitions per role

By default every status change follows the rules of the status set ([statuses.md](statuses.md)): a person who may reply
marks a ticket solved or reopens a solved one, staff set any of the set's staff choices. A transition table narrows this
per role and per queue: it says which status may follow which, and for whom.

## The table

The table `ticketsystem_transition` has one row per allowed change:

| Column | Meaning |
|---|---|
| `role_id` | the role the row is for |
| `queue` | the queue (ticket category) the row applies to, or `*` for every queue |
| `from_status` | the ticket's current status, or `*` for any status |
| `to_status` | the status the ticket may get |

The table is created by `bin/php/install.php` and starts empty ([upgrade.md](upgrade.md)). The table
`ticketsystem_field_rule` is created by the same run; it does not take part in status changes.

The tables are edited on the rules page `ticketsystem/rules` ([views.md](views.md)), for holders of the policy function
`rules` ([permissions.md](permissions.md)); every change is written to the audit `ticketsystem-rules`. In the page's
address `*` (every queue) is written `(queue)/all`; a queue whose own identifier is `all` or starts with `~` is written
with a leading `~` (`(queue)/~all`).

## Governed queues

A queue is **governed** when any row names it, or names `*`. In a governed queue a person may make a chosen status
change only when a row of one of their roles allows the pair of current and new status.

- A queue without any row, and no row for `*`, is not governed: today's rules apply, with the same messages and the same
  offered choices. An empty table changes nothing.
- A governed queue gives a role without rows nothing: it allows that role no chosen change there.
- A table that does not exist (the installer has not run yet) means no rules.

## What is governed

Chosen status changes, on every path the service offers:

- `changeStatus()` with the actions `set` (a status of the set), `resolve` and `reopen` (the set's solved and reopen
  statuses). The usual gates stay: `resolve` and `reopen` need the right to reply to the ticket, `set` needs staff
  rights or the right to reply. The table then decides which pairs are allowed.
- A staff reply with a chosen status.
- A canned reply whose `set_status` is used as the chosen status.

A refused change leaves the ticket unchanged, records nothing in its history and tells the person which change is not
allowed. A refused reply posts nothing, sends no mail and keeps the draft in the form.

## What is not governed

- **Automatic statuses**: the status of a new ticket, of a customer's post (including a customer's reply by e-mail on a
  solved ticket, which reopens it), of a staff reply without a chosen status, the closing of solved tickets by the
  auto-close job, closing the source ticket of a merge, escalation, automatic assignment, imported statuses and a status written in the content editor of the
  ticket object.
- **The current status**: keeping it is not a change and is always allowed.
- **A reply's own status**: staff can always choose the status the set gives a staff reply (`StaffReply`) with a reply.
- **A status outside the staff choices**: if the table allows a status that is not in the set's `StaffChoices[]`, the
  status action offers it, but the reply form does not: a reply only sets a staff choice or its own `StaffReply` status.
  A request that sends such a status with a reply anyway does not set it; the post gets the `StaffReply` status,
  silently, as it does without a table. The table narrows what is allowed; it does not widen the staff choices of a
  reply.

## Reading the rows: failure and caching

The rows of a queue (and of `*`) are read once per instance of the facade `ticketsystemRules`; the service and the
field helper each hold one, and every request builds its own, so a long-running worker sees a rule change with its next
request. A save on the rules page makes every instance in the same process read the rows again. If a table is missing,
there are no rules. If a table cannot be read, chosen changes are refused with the message "The help desk rules could not
be read; nothing was changed." (fail-closed); automatic statuses still work.

## Which rows apply

- **Specific beats general, per role.** For a role that has rows naming the queue, those rows replace that role's `*`
  rows on tickets of that queue, even when none of them matches the current status. A role with rows only for `*`
  keeps them in every queue.
- **Roles add up.** A person's allowed changes are the union over all their roles, directly and through groups.
- **Wildcards.** `*` in `queue` means every queue; `*` in `from_status` means any current status. `to_status` is always a
  status.
- **Stale rows are ignored.** A row that names a status the status set does not have (for example after switching the
  set), a role that was removed or a queue that no longer exists allows nothing. It still counts as a rule for its
  queue, so a governed queue stays governed: removing a role or a status never opens a queue to today's rules. The
  rules page lists such rows for removal.

## Reading the result: the service

The service of a signed-in person exposes the decisions, so a view or another package does not need to repeat them:

- `statusChoices( $ticket )` returns the changes the person may choose now, as arrays of `id`, `label` and `action`
  (`set`, `resolve` or `reopen`). Without a table it equals today's offer; in a governed queue it lists the allowed
  targets in the order of the set, never the current status. It is empty when the person cannot read the ticket or the
  rules cannot be read.
- `mayChangeStatus( $ticket, $action, $status )` tells whether one change would be accepted now.
- `changeStatus( $ticket, $action, $status )` makes the change. Its result is an array with `ok`, `message` and
  `errors`; a refusal has `ok` false, the reason in `message` and, for a table refusal, in `errors['status']` (also when the table cannot be read).

A request for a change that is not among these choices is refused by the service, whatever form it came from.

## Field rights

Field rights narrow what a person may see or change on a ticket, per role, queue and status. They live in the table
`ticketsystem_field_rule`, one row per rule:

| Column | Meaning |
|---|---|
| `role_id` | the role the row is for |
| `queue` | the queue the row applies to, or `*` for every queue |
| `status` | the ticket's status the row applies to, or `*` for any status |
| `field_key` | `priority`, `queue`, `assignee` or `cf_<identifier>` (a custom field of the ticket's queue) |
| `field_mode` | `editable`, `required`, `readonly` or `hidden` |

A row is unique per role, queue, status and field.

### Modes

- `editable`: the person may change the field.
- `required`: editable, and the field must have a value (see below).
- `readonly`: the person sees the value and cannot change it.
- `hidden`: the person does not see the field and cannot change it.

### Which rows apply

- **Specific beats general, per role.** For one role the most specific matching row counts, in this order: queue and
  status, queue and `*`, `*` and status, `*` and `*`.
- **Roles combine.** Over the person's roles that have a matching row, the most permissive visibility and change right
  wins (`editable` and `required` before `readonly` before `hidden`). The field is required when any of those roles says
  `required`. A role without a matching row does not take part: it neither lifts nor sets a restriction.
- **No matching row in any role means no rule**: today's behaviour applies.

### Narrowing only

The effective right is the base right **and** the rule. The base right is what the person has without any rule: staff
rights and the read scope for the built-in fields, and a custom field's own settings (staff-only, required) for custom
fields. A rule never widens the base: an `editable` row does not let a customer change the priority, and does not show a
staff-only custom field to a customer.

### Required

A field is required for a person in a status when a rule says so for that status. Then:

- A chosen change into that status by that person (a status choice, a reply with a chosen status, a canned reply that
  sets a status) is refused while the field is empty. An empty assignee is `no assignee`; a custom field is empty as its
  type defines. `priority` and `queue` always have a value, so `required` changes nothing for them.
- While the ticket is in that status the person cannot empty the field (for example unassign it).
- When a ticket is opened, the status is the set's `Default` status, and the field must be given.
- For a reply the check runs only for staff, and only when the chosen status differs from the current one and from the
  set's `StaffReply` status. `ClaimOnReply` counts as filling a required assignee, because the reply claims the ticket
  first.
- Automatic changes are never held up: the status of a new ticket, a customer's post, auto-close, escalation and
  automatic assignment do not look at required fields.
- Setting a required assignee through the canned macro `assign_self` is not counted as filling it; assign the ticket
  first, then change the status.

### Where fields are governed

- `changePriority()`, `changeQueue()`, `assign()` (claim, assign, nobody) and the writes of custom fields check the mode
  for the ticket's current status.
- A canned macro `set_priority` or `assign_self` that the person may not use is skipped, and the reply says so.
  `ClaimOnReply` is skipped when the assignee is not editable for the person.
- When a ticket is opened (`open()`, `openFor()`), the rules of the set's `Default` status for the chosen queue apply. A
  priority or queue that is hidden or read-only falls back to its default; required custom fields must be given.
- Field rights read by `fieldRights( $ticket )` give a view or another package the decision per field, in the same form
  the ticket view uses.
- If the rules cannot be read, `ticketsystemService::fieldRights()` reports every field as read-only and writes are
  refused (fail-closed); elsewhere the field is left out of forms, value lists and history, and opening a ticket reports
  an error on the field. If the table does not exist, there are no rules.

### What hidden covers

A hidden field is not rendered in the ticket view and its forms (no value, no control), is left out of the per-ticket
field list and the history the service hands out for that person, is blanked in canned reply texts, and cannot be
changed by them. The per-ticket field list is also what the search fetch returns as the `fields` of each ticket it
finds, so a hidden value is left out there too. Which tickets the lists, the desk and the search find, how they sort
and filter, reports and CSV exports are not narrowed: those follow the read scope and a custom field's staff-only
setting. A list shows many tickets in many statuses, so a column that depends on the status would leak through sorting
and filtering anyway. To keep a field from customers, mark it staff-only.

Merging tickets copies the custom field values the surviving ticket lacks, without looking at field rules; staff who may merge
may see both tickets.

## What this feature does not evaluate

Who holds which role is not decided here. The roles come from the kernel as they are, for the signed-in person directly
and through their groups; assigning roles, and which role a customer or an agent should have, stays with the kernel's
role administration ([permissions.md](permissions.md)).

## Known limitations

- Moving a ticket to another queue is not checked against the target queue's transition table or required fields. Where
  that matters, make the `queue` field read-only for the roles concerned.
- Merging closes the source ticket as an automatic status change, outside the table.
- When the rules cannot be read, a mail that would open a ticket is held back (with `RefusedAction=quarantine` the mail is kept and can be replayed; with `bounce` it is returned). The mail-in log names the reason.
- The audit of the rules page records row counts, not which pairs were granted or removed.
