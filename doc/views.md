# Views

| Address | Policy | What it does |
|---|---|---|
| `ticketsystem/list` | `read` | The tickets the user may read, newest activity first. View parameters: `(status)/open` (default: not resolved or closed), `(status)/done`, `(status)/all`; `(offset)/<n>`. Filters are view parameters, never GET parameters. Staff also have the filters of the searchable custom fields, `(cf_<identifier>)/<value>` ([custom-fields.md](custom-fields.md#filters-of-the-staff-list)). |
| `ticketsystem/new` | `create` | The form of a new ticket: subject, category, priority, the site it is about (Katalyst), the message. `(subscription)/<id>` preselects the site when it is one of the account's own (anything else is ignored), for "Get help with this service". |
| `ticketsystem/view/<number>` | `read` | One ticket with every post, oldest first, the reply form, the details and the status actions. A ticket the user may not read answers **404**, like a number that does not exist. `ticketsystem/view/<index id>` redirects to the number. |
| `ticketsystem/unsubscribe/<token>` | none (no sign-in) | A CC address stops the copies of one ticket ([watchers.md](watchers.md#cc-addresses)). GET shows the ticket number and a confirm button and changes nothing; the confirm POST needs the form token; the mail program's one-click POST (body, or a form with exactly that one field) needs only the signed token and answers an empty page. The page never shows the subject, the posts or the address. |
| `ticketsystem/import` | `manage` | The WHMCS import ([import-whmcs.md](import-whmcs.md)): the export's counts, a dry run, what was imported; upload an export (`TicketImportUpload`, file `ImportFile`) and run the import (`TicketImportRun`). Counts only. |
| `ticketsystem/mailin` | `manage` | Reply by e-mail ([mail-in.md](mail-in.md)): the settings in use and the latest inbound mails (time, result, ticket). |
| `ticketsystem/time` | `report` | Time tracking (1.2, [time-tracking.md](time-tracking.md)): the entries of a period, the sums per account, staff member and activity, `(activity)/<identifier>` or `(activity)/none` to filter by activity, `(format)/csv`. |
| `ticketsystem/tickets` | `use` | The original list of ticketsystem 1.x (the folder `[TicketSettings] TicketNodeID`); without that folder it redirects to `ticketsystem/list`. |

## Forms

Every form carries the session's form token (`TicketsystemToken`) and works without JavaScript. After a POST the view
redirects (post/redirect/get) with a one-time message.

| Button | View | Who | Effect |
|---|---|---|---|
| `TicketCreate` | new | `create` | opens the ticket (subject, body, category, priority, subscription) |
| `TicketReply` | view | `reply` | adds a post; staff choose the status after it (`TicketStatus`) |
| `TicketResolve` | view | `reply` | the customer marks the ticket solved |
| `TicketReopen` | view | `reply` | the customer opens a solved ticket again |
| `TicketSetStatus` | view | `manage` | staff set any status of `StaffChoices` |
| `TicketCreate` with `TicketForUser` or `TicketForCustomer`, `TicketNotify` | new | `manage` | 1.2: a ticket for a customer ([staff-opened-tickets.md](staff-opened-tickets.md)) |
| `TicketFollow`, `TicketUnfollow` | view | `read` | 1.2: follow the ticket by e-mail, or stop ([watchers.md](watchers.md)) |
| `TicketCcAdd` (`TicketCcAddress`), `TicketCcRemove` (`TicketCcID`) | view | `reply` | 1.2: CC addresses |
| `TicketWatchAdd` (`TicketWatcher`), `TicketWatchRemove` (`TicketWatcherID`) | view | `manage` | 1.2: staff watchers |
| `TicketFieldsRefresh` | new | `create` | redraws the new ticket form with the custom fields of the chosen queue; opens nothing ([custom-fields.md](custom-fields.md)) |
| `TicketFieldsSave` (`TicketField[<identifier>]`, `TicketFieldSent[<identifier>]`) | view | `reply` or `manage` | custom field values on the ticket; a value for a field the reader may not change is ignored ([custom-fields.md](custom-fields.md)) |
| `TicketMerge` (`TicketMergeInto`), `TicketSplit` (`TicketSplitPosts[]`, `TicketSplitSubject`) | view | `manage` | 1.2: merge and split ([merge-split.md](merge-split.md)) |
| `TicketTimeSpent`, `TicketTimeActivity` (an active activity; empty = the queue's default), `TicketTimeBillable` (`auto`, `1` or `0`), `TicketTimeRemark` with `TicketReply` or `TicketNote`; `TicketTimeRemove` (`TicketTimeID`) | view | `manage` | 1.2: time tracking ([time-tracking.md](time-tracking.md)) |

Limits: `[LimitSettings]` (subject length, message length, new tickets per user and hour).

The views check their policy themselves: a visitor who is not signed in is sent to the sign-in page and back to the
view afterwards; a signed-in user without the policy gets the kernel's "Access denied".


## The customer's support summary (1.1)

`fetch( 'ticketsystem', 'customer_summary', hash( 'limit', 5, 'subscription_id', 0 ) )` gives a customer's home (the
Katalyst account home, the "my" portal) what `ticketsystem/list` shows that customer, within the same read scope
(`ticketsystemAccess::listConditions()`): no other ticket is ever counted or listed.

| Key | What |
|---|---|
| `counts` | `open` (not resolved or closed), `waiting` (the status of the role `StaffReply`: waiting on the customer), `to_rate` (resolved or closed, opened by the user, no rating yet), `done`, `all` |
| `open` | up to `limit` rows of `ticketsystemView::row()` plus `waiting`, `subscription_id`, `rating`: the tickets waiting on the customer first, then the newest activity |
| `to_rate` | resolved tickets the customer may still rate (`ticketsystemService::mayRate()`), each rated on `ticketsystem/view/<number>#ts-rate` |
| `may_create` | the user has `ticketsystem/create` |
| `rating` | `[CSATSettings] Enabled` |

`subscription_id` limits every list and count to the tickets about one site. Without `ticketsystem/read` the result
is `false`.

## The administration: the tab TicketSystem

In an administration siteaccess (its `SiteDesign` or an additional design is admin4 or admin4l) the views
render the templates of `design/admin4/templates/ticketsystem/` inside the admin page frame, with or without
Katalyst. The classic design `admin` is not served by this extension; it has no templates here:

- **The tab** "TicketSystem" (`settings/menu.ini.append.php`, navigation part `ezticketsystemnavigationpart`) opens
  `ticketsystem/list`. It is shown to users with `ticketsystem/manage` ([permissions.md](permissions.md)). With
  Katalyst it stands next to Katalyst's own tab "Tickets", which reads the same tickets.
- **The left menu**: menu.ini `[Leftmenu_ticketsystem]` drawn by `parts/ini_menu.tpl` with the groups Tickets and Manage, the current page marked (`design/admin4/templates/parts/ticketsystem/menu.tpl`). The lists (Not resolved, Needs a staff reply, Assigned
  to me, Unassigned, Urgent, Escalated, Resolved or closed, All tickets, New ticket), then the management pages
  (Reports, Search, Canned replies, Custom fields, SLA and escalation (the board `ticketsystem/sla`), Satisfaction, Queues and categories, Mail, files and ratings; Import only
  when `[ImportSettings] Enabled=enabled`). Each list is a link with view parameters.
- **The list**, top down: the page head, the status figures (each a link to the same filter with that status), the
  filter bar (it posts and is redirected to view parameters), the active filters as removable chips, the sortable
  table and the pages. The path names the list: "TicketSystem > Needs a staff reply".
- **A ticket**: the details as "Label: value" facts with the status change, the staff's work (take it, assign,
  priority, queue), the SLA card, the conversation, the internal notes, the reply with canned replies, the rating
  and the history.

The pages use only the shared components of admin4 (`components.css`: `.a4-page`, `.a4-card`, `.a4-table`,
`.a4-filterbar`, `.a4-figures`, `.a4-facts`, `.a4-btn` ...) and one rule set of their own,
`design/admin4/stylesheets/modules/ticketsystem.css` (`.a4-ticketsystem-post`, tokens only). No `<style>`, no
`style=""`, no colour of their own; `tests/ticketsystemAdminStylingTest.php` checks it, and that a table has no row
headers (an `.a4-table` header is upper case and does not wrap) and that every fact of `.a4-facts` is a `<div>`
with its `<dt>` and `<dd>`.

Every control is a `<button>` (never `<input type="submit">`). A button or button link whose action the kernel
has an icon for starts with `<span class="a4-icon a4-bi-<name>" aria-hidden="true"></span>`; admin4 draws it as a CSS
mask in the text colour. Only icons the kernel defines are used, and `tests/ticketsystemAdmin4TemplatesTest.php`
checks that each one has a rule in the kernel's `components.css`. The same test keeps jQuery, inline handlers and
`<script>` without `src` out of the templates, except two classic content-edit templates that still carry an inline
handler (`override/templates/edit_ticket.tpl`, `templates/ticketsystem/ticketsystem.tpl`).

## The rules page: `ticketsystem/rules/<section>`

Policy function `rules` ([permissions.md](permissions.md)); a user without it gets access denied, and no POST is read.
Shown in the left menu (group Manage) and in the settings page to its holders only. Sections, as tabs:

- `transitions`: which status changes each role may make in a queue ([transitions.md](transitions.md)).
- `fields`: the field rights per role, queue and status; a select per field and status offers the modes
  (editable, required, read only, hidden) or "No rule".

The page is built top down: the sections, the queues (a badge says whether rules apply or today's rules are followed),
the roles, then the matrix of the chosen role and queue. View parameters `(role)/<role id>` and `(queue)/<identifier>`
(`all` for every queue; a queue named `all` or starting with `~` gets a leading `~`) keep the choice, and the links keep the section. Every form posts the form token and is
answered by a redirect with a message. "Start from today's rules" fills an empty queue, "Back to today's rules" (with a
confirmation) removes the queue's rows, and the list of stale rules (a removed role, queue, status or field) has a
button that removes them. A message says when a save or a removal leaves a queue without rules, so it follows today's
rules again. The page works without JavaScript. The templates are `design/admin4/templates/ticketsystem/rules.tpl`
(buttons with icons) and `design/standard/templates/ticketsystem/rules.tpl`.

## Staff pages: search, reports, canned replies (1.1)

| View | Policy | Page |
|---|---|---|
| `ticketsystem/search` | `report` (customers: `read` with `[SearchSettings] Customers=enabled`) | the search with its filters ([search.md](search.md)) |
| `ticketsystem/reports` | `report` | the figures of a period and queue, `(format)/csv` the export ([reports.md](reports.md)) |
| `ticketsystem/canned` | `canned` | the canned replies and macros: list, `(edit)/new`, `(edit)/<id>` ([canned-replies.md](canned-replies.md)) |
| `ticketsystem/notifications` | `read` | the signed-in user's mail preferences; buttons `TicketNotifySave` (`TicketNotifyScope`, `TicketNotifyDelivery`, for staff `TicketNotifyAssignment`, `TicketNotifySla`) and `TicketNotifyReset`; 404 with `[NotificationSettings] Preferences=disabled` ([notifications.md](notifications.md)) |
| `ticketsystem/queries` | `query` | the saved views the user sees: list, `(edit)/new` (filled from the desk's view parameters `status`, `q`, `priority`, `category`, `reply`, `assignee`, `sla`, `sort`, `order`; a GET stores nothing), `(edit)/<id>`; see [Saved views](#saved-views); 404 with `[SavedQuerySettings] Enabled=disabled` and for a view the user may not change ([saved-queries.md](saved-queries.md#keeping-views)) |
| `ticketsystem/fields` | `manage` to look, `fields` to change | the custom fields: list (with `(queue)/<category>`), `(edit)/new`, `(edit)/<id>` ([custom-fields.md](custom-fields.md)) |

Each has a plain template in `design/standard/templates/ticketsystem/` and one for the administration in
`design/admin4/templates/ticketsystem/`. Every filter form posts with the form token and is redirected to view
parameters; none of the views reads GET parameters.

## Saved views

A saved view is a stored ticket list ([saved-queries.md](saved-queries.md)). Three places show it.

**`ticketsystem/list/(query)/<id>`** opens a view the user sees, within the user's own scope. Staff get the desk with
the view's columns, customers their list with the view as a tab. A view the user does not see answers "not found";
with `[SavedQuerySettings] Enabled=disabled` the parameter is ignored. More view parameters apply to this request only
and change nothing in the stored view:

| View parameter | Meaning |
|---|---|
| `(sort)/<key>`, `(order)/asc\|desc` | the sort of this request, instead of the view's |
| `(offset)/<n>` | the page, as a number of tickets to skip |
| `(format)/csv` | the view as a CSV file ([reports.md](reports.md#export-of-a-saved-view)); needs staff and the `report` function, else access denied |

The head of an opened view has the name, the link "Change the view" (only where the user may change it) and, for
readers who may export, the link "Export CSV" (`(format)/csv`); only the admin4 desk shows that link (the plain
template has none), but the parameter works wherever the user has the right. Parts of the view that no longer fit are listed in a
notice, and a notice says when more tickets match than are shown. The desk's filter bar is replaced by the view; a
filtered desk list has the link "Save as view", which opens `ticketsystem/queries/(edit)/new` filled from the desk's
view parameters.

**`ticketsystem/queries`** lists the views with their owner and sharing, and holds the form. The form posts with the
form token and is answered by a redirect with a message. Buttons:

| Button | Fields it sends |
|---|---|
| `QuerySave` | `QueryID` (0 for a new view), `QueryName`, `QueryVisibility` (`private`, `group`, `staff`), `QueryGroup`, `QueryInMenu`, `QueryFilter[<filter>]`, `QueryField[<identifier>]` (or `[<identifier>][from]` and `[<identifier>][to]` for a range), `QueryColumns[]`, `QuerySort`, `QueryOrder`, `QueryLimit` |
| `QueryDelete` | `QueryID` |

The owner is never posted: it is the signed-in user, or stays as stored.

**The left menu** (admin4) lists the views marked for the menu under "Saved views", with a link "All saved views" to
`ticketsystem/queries`. A template can read the same lists:

```
{def $views = fetch( 'ticketsystem', 'saved_queries', hash( 'menu', true() ) )}
```

`menu` false (the default) gives every view the user sees, true only those marked for the menu (at most `MaxInMenu`).
Each row has `id`, `name`, `owner_id`, `owner`, `visibility`, `group_id`, `in_menu`, `url` and `may_edit`. The result
is an empty list unless the feature is on and the user is signed in with the `query` function or is staff.
