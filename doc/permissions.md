# Policies, roles and sharing

## Policy functions of the module ticketsystem

| Function | Limitation | Grants |
|---|---|---|
| `read` | Scope: 1 Own, 2 Account, 3 All, 4 Project | the list and the ticket view |
| `reply` | Scope: 1 Own, 2 Account, 3 All, 4 Project | posting, marking solved, reopening |
| `create` | none | opening a ticket |
| `manage` | none | staff: posts count as support posts, any status can be set |
| `report` | none | staff: reports, the CSV export and the search, within the read scope ([reports.md](reports.md), [search.md](search.md)) |
| `canned` | CannedScope: 1 Personal, 2 Shared | keeping canned replies: one's own (Personal), the team's (Shared); none: both ([canned-replies.md](canned-replies.md)) |
| `fields` | none | creating, changing, retiring and deleting custom field definitions on `ticketsystem/fields`; looking at them needs `manage` ([custom-fields.md](custom-fields.md)) |
| `rules` | none | the rules page `ticketsystem/rules`: the transition table and the field rights per role and queue ([transitions.md](transitions.md)). Give it to administrators only: whoever holds it decides what every role may do. The installer does not grant it, and Ticket Support does not have it |
| `query` | QueryShare: 1 Private, 2 Group, 3 Staff | keeping saved ticket views: private ones (Private), shared with one user group (Group), shared with all staff (Staff); none: all three. Only staff (`manage`) share; see "Saved views" below |
| `use`, `deligate` | none | the functions of ticketsystem 1.x, kept for existing roles (`use`: `ticketsystem/tickets`) |

Every POST of the module checks the session's form token, with one exception: the one-click unsubscribe request of a
CC copy (`ticketsystem/unsubscribe/<token>`, body or form exactly `List-Unsubscribe=One-Click`, RFC 8058). A mail program sends
it without a session; the signed token is the authority, and the only effect is removing that one address from that
ticket. The confirm button on the page uses the form token.

A policy without a limitation means All. **Own** reaches the tickets the user opened; **Account** also every ticket
of the user's account; **All** every ticket.

## Accounts

`[AccountSettings] Resolver`:

- `owner`: a ticket belongs to its opener (`user:<id>`); Account is the same as Own.
- `katalyst`: a ticket belongs to the Katalyst customer the opener acts for (the customer console's account
  switcher), `katalyst:<customer id>`. Every user linked to that customer reads it with Scope Account.
  A user without a customer falls back to `user:<id>`.
  With Katalyst's users and permissions (its doc/my-portal.md), only the account's owner and the users of the
  account who hold the permission `tickets` share its tickets; a user without it opens and reads its own tickets
  (`user:<id>`) only (`ticketsystemAccount::mayTickets()`).
- `auto` (default): `katalyst` when the extension sevenx_katalyst is active, else `owner`.

The account is taken from the signed-in user, never from the request.

## Roles made by the installer

| Role | Assigned to | Policies |
|---|---|---|
| Ticket Customer | the groups of `--customer-group` | `ticketsystem/read` (Scope Account), `ticketsystem/reply` (Scope Account), `ticketsystem/create` |
| Ticket Support | Technical Support Group | `ticketsystem/read` and `reply` (Scope All), `create`, `manage`, `report`, `canned`, `query`, `use`; `user/login` (the front and admin siteaccesses), `user/selfedit`, `user/password`, `content/read` (section 1), `notification/use` |

A role whose policies differ is completed (missing policies added); nothing else is changed.

Ticket Customer does not get `query`. A site that wants customers to keep views adds `ticketsystem/query`
(QueryShare Private) to its customer role; a customer's views are private whatever the limitation says.

## Isolation

- Ticket objects are below user nodes, in the Users section: content/read of visitors and customers does not
  reach them.
- The views check the scope for every ticket; a ticket out of reach answers 404.
- Mails go only to followers who may still read the ticket (and to the poster).
- Internal notes are for staff (`manage`) only: not in the customer's views, mails, search or exports
  ([notes.md](notes.md)); the file of a note is served to staff only.
- Files (`ticketsystem/file/<id>`) are served only to users who may read the ticket ([attachments.md](attachments.md)).
- Assigning, claiming, the priority and the queue need `manage` ([assignment.md](assignment.md)).
- Field rights ([transitions.md](transitions.md)) only narrow: a rule never gives a customer a field the base rights
  withhold, and a staff-only custom field stays hidden from customers whatever a rule says.
- A hidden field is absent from the ticket view, its forms, the per-ticket field list and the history; lists, search, reports and
  exports follow the read scope and the staff-only setting instead.

## Saved views

A saved view is private (its owner sees it), shared with one user group, or shared with all staff.

- **Who keeps:** whoever holds `ticketsystem/query` creates, changes and deletes their own views with any level.
  Customers (no `manage`) keep private views only.
- **Who sees:** the owner, while holding `query`; a view shared with a group is seen by staff in that group or in a
  group below it; a view shared with all staff by every staff member. When the group is deleted, only the owner
  sees the view.
- **Who changes another's view:** a staff member who sees a shared view and whose `QueryShare` includes its level
  (Group or Staff) may change or delete it; the owner stays, the editor is recorded. A private view of another user
  answers "not found".
- **Sharing:** setting a view from one visibility to another needs the level of both; Private needs any level.
  A form asking for a level the user lacks stores nothing.
- A view always runs within the viewer's own read scope, never the owner's.

## The tab TicketSystem in the administration

- The top menu tab "TicketSystem" and its left menu are shown to users with `ticketsystem/manage` (menu.ini
  `[Topmenu_ticketsystem] PolicyList[]`); the role "Ticket Support" of the Technical Support Group has it. A menu
  policy cannot test a limitation, so staff who only read with Scope All open `ticketsystem/list` directly.
- In the left menu the lists need `manage`; Reports and Search need `report`; Canned replies, Custom fields, SLA, queues, mail and
  import need `manage`. Every page checks its policy again itself.

## Staff pages, notes and exports

- **Search** (`ticketsystem/search`, function `report`): within the read scope. The internal notes are searched only
  for staff (`manage`); customers search only when `[SearchSettings] Customers=enabled`, their own scope, never a
  note ([search.md](search.md)).
- **Reports and the CSV export** (`ticketsystem/reports`, function `report`): within the read scope; the CSV carries
  no note and no post text, and every cell is defused against formula injection ([reports.md](reports.md)).
- **Canned replies** (`ticketsystem/canned`, function `canned`): using them needs `manage`; keeping them needs
  `canned` with the scope of the canned reply's owner ([canned-replies.md](canned-replies.md)).
- **Notification settings** (`ticketsystem/notifications`): no policy function of its own; everyone with `read` sets their own mails ([notifications.md](notifications.md)).
- **Fetch functions** (`search`, `report`, `canned_replies`) answer for the signed-in user with the same rules.
