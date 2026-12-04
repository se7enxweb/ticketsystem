# Custom fields

A custom field is an extra entry on a ticket that the help desk defines itself: an order number, a contract date, a
product, a flag. The definition says what kind of value it takes, which queues it applies to and who may see it; the
value belongs to one ticket.

## The types

| Type | Input | Stored and shown as |
|---|---|---|
| Text (one line) | one line, at most 255 characters (the field's maximum length if smaller) | the text |
| Text (several lines) | line breaks kept, at most 5000 characters by default (`[FieldSettings] TextareaMaxLength`) | the text |
| Number | `-12`, `3.5` or `3,5`; at most the field's decimal places (0 to 4); within its minimum and maximum | `12.50` with the decimal places |
| Date | `YYYY-MM-DD`, a real calendar date | the same |
| Choice | one of the field's choices | the choice's label |
| Multiple choice | any of the field's choices | the labels, separated by commas |
| Staff member | a member of the support staff | the name |
| Checkbox | yes or no | yes or no |

An empty entry stores nothing. A checkbox shown on a form always stores yes or no, so "no" can be told from "never
asked". A required checkbox must be ticked.

## Queues

A field applies to the queues ticked on its form; with none ticked it applies to every queue. Queues that are no longer
in `[TicketSettings] Categories` are dropped when the field is saved. If queues were chosen but none of them exists
any more, the field applies to no queue and the list shows "no queue" until someone changes it.

Values are kept when a ticket changes queue; a ticket shows only the fields of its current queue, so moving it back
shows the old value again.

## Flags

- **Required**: the form that shows the field does not accept an empty entry.
- **For staff only**: customers neither see the field nor set it; staff do.
- **Searchable**: the field can be used as a filter in the staff search and the lists.
- **Retired**: the field is hidden everywhere; its values are kept. Restoring brings it back.

## Managing the fields

Open **Custom fields** in the left menu of the TicketSystem tab (or the tab of that name on the help desk settings).
The list shows each field's name, identifier, type, queues, flags and the number of tickets that carry a value; with
`(queue)/<category>` (the filter on top) it shows one queue's fields.

- **New field** and **Change** open the form. The identifier (a to z, digits and `_`, starting with a letter, at most 29
  characters) names the field in filters and exports and cannot be changed afterwards.
- Choices are written one per line as `key=Label`; a line without `=` gets a key made from its label. Keys use a to z,
  digits and `_`.
- While tickets carry values, the type cannot be changed, the decimal places of a number cannot be changed and no
  choice can be removed.
- **Delete** removes a field without values; a field with values is retired instead.

Every form carries a form token. A form sent without a valid token saves nothing and asks to be sent again.

## On tickets

- **New ticket form:** the fields of the chosen queue are part of the form (the button `TicketFieldsRefresh` redraws it for another queue and
  opens nothing); customers never see staff-only or user fields. An empty value has no row. A form sent without
  `TicketFieldSent` for every field of the chosen queue is redrawn for that queue and opens nothing, so a queue changed
  without the button cannot skip a required field.
- **On the ticket:** the card shows the visible fields of the ticket's queue. The form `TicketFieldsSave` (with
  `TicketField[<identifier>]` and `TicketFieldSent[<identifier>]`, the fields the form showed) saves them all or none. Staff who can read the ticket change every field of its
  queue; anyone else needs the right to reply, an open ticket, and a field that is neither staff-only nor a user field.
  A value sent for a field the reader may not change is ignored.
- **History:** each change writes an event `cf_<identifier>` with the old and the new value.
- **Merge and split:** the ticket that stays after a merge takes the merged ticket's values for fields it has no value
  for and keeps its own values otherwise (history entries for the values taken). A ticket split off another starts with
  the values of the original, without history entries ([merge-split.md](merge-split.md)).

## Filters of the staff list

Every searchable field that is not retired is a filter of the staff list, named `cf_<identifier>` and carried as a view
parameter: `ticketsystem/list/(cf_due)/2026-12-01..2026-12-31`. Staff-only fields are filters for staff only. A value the
field does not accept is dropped, and the list shows as without it.

| Type | Value |
|---|---|
| text, long text | words, all of which must occur (the first 255 characters of a long text are searched) |
| number, date | one value, or a range `from..to`; either end may stay open (`500..`, `..2026-12-31`); a number as the field writes it (`3,5` and `3.5` both work), a date as `YYYY-MM-DD` |
| choice, multichoice | one choice key |
| staff member | a user id, or `me` |
| checkbox | `1` or `0` |

The filter bar offers an input for each, active filters appear as removable chips, and the status figures and pages follow
them. A field filter is resolved to the ids of the newest matching tickets, at most `[FieldSettings] MaxFilterMatches`
(default 5000) per filter; when more match, the list shows the newest and says that the filter was cut.

## Fetch functions

```
{def $defs = fetch( 'ticketsystem', 'fields', hash( 'queue', 'billing' ) )}
{def $vals = fetch( 'ticketsystem', 'ticket_fields', hash( 'ticket_id', $id ) )}
```

- `fields`: the definitions of a queue (every queue when `queue` is empty) as the signed-in user may see them, or `false`
  without `ticketsystem/read`. Customers do not get the staff-only fields.
- `ticket_fields`: the visible values of a ticket the user may read (`identifier`, `name`, `type`, `staff_only`,
  `value_text`, `display`, `empty`), or `false` when the ticket does not exist or may not be read.
- `search` takes `cf_<identifier>` keys in `filter` (the same rules as the search view) and every row carries `fields`,
  the visible values of that ticket as `ticket_fields` gives them.

## The policy

| Function | Grants |
|---|---|
| `ticketsystem/manage` | looking at the list and the forms |
| `ticketsystem/fields` | saving, retiring, restoring and deleting fields |

The role "Ticket Support" does not get `ticketsystem/fields` by default; give it to the roles that should define
fields. Without it the page is read only and every change is refused.
