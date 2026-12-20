# Changelog

## Unreleased

- Fixed: In the own frame the "All tickets" link above a ticket and the new ticket form keeps its size on a site
  whose stylesheet has a `.small` rule (the standard design shrinks it to 85 %); the frame sets its font size.

## 1.3.5 (2026-12-16)

Behaviour changes: `[MailInSettings] RequireToken` is `enabled` by default now (sites that rely on the ticket number
in the subject set it to `disabled` and fill `TrustedAuthServIds[]`); `[WatchSettings] CCOwnDomain` is on; a site
with the Bootstrap 5 design and `Chrome=auto` shows the new frame `bootstrap5`.

- Added: A third frame for the customer views and the staff views of a site, `bootstrap5`: on a siteaccess with the
  Bootstrap 5 design (`SiteDesign` or `AdditionalSiteDesignList` in `[ChromeSettings] Bootstrap5Designs[]`, default
  `bootstrap5`) the views use Bootstrap's components (card, table, badge, btn, form-control, form-select, alert,
  nav-tabs) and Bootstrap Icons, so they follow the site's theme and its colour mode. `Chrome=auto` picks it there (a
  Katalyst customer keeps the console), `Chrome=bootstrap5` forces it, `Chrome=standard` keeps today's look. The
  Bootstrap classes are a third class set in the same `class` attributes; the page wrapper is `.ts-bs`, so
  `ticketsystem.css` (still loaded) does not apply there, and `ticketsystem-bootstrap5.css` (Bootstrap variables only)
  draws the post thread, the grids, the status tones and 44 px controls. Behaviour change: a site with the
  Bootstrap 5 design and `Chrome=auto` sees the new frame without a setting. Tests: `tests/ticketsystemChromeTest.php`,
  `tests/ticketsystemBootstrap5TemplatesTest.php` (every element against the table in doc/design.md, and the frame
  classes of before, `tests/fixtures/frame-classes.json`, all still there), `tests/ticketsystemBootstrap5StylesheetTest.php`.
- Fixed: "Save as view" keeps the custom field filters of the desk list (`cf_<identifier>`): the form opens with
  them set, a range of a number or date field as from and to. Before, only the status and the other built-in filters
  came along. Test: `tests/ticketsystemSavedQueryTest.php`.
- Fixed: A staff member who is the ticket's customer (opened it for themselves or belongs to its account) no longer
  gets the status select under the reply form. Their reply is the customer's post and gives the ticket the set's
  `CustomerReply` status, so a chosen status was silently ignored; the form now says so instead
  (`reply_as_customer`, `ticketsystemService::repliesAsCustomer()`). Setting a status with the status control is
  unchanged. Tests: `tests/database/ticketsystemRulesViewVariablesTest.php`, `tests/ticketsystemRulesTemplateTest.php`.
- Fixed: In dark mode the headings of the customer views (`.ts-h1`, `.ts-h2`, `.ts-h3`) and the icons of the card
  heads were nearly invisible inside a site frame with a light heading colour (Bootstrap's `--bs-heading-color`):
  they take the package's `--ts-ink` now. Test: `tests/ticketsystemAdmin4TemplatesTest.php`.
- Fixed: A saved view and the customer list no longer say "The field filter matched more tickets than can be listed"
  when nothing was cut: both `list.tpl` used a bare `false` (a string, so always set) as the fallback of
  `first_set()`, and only the desk branch passed `truncated`. Test: `tests/ticketsystemAdmin4TemplatesTest.php`.
- Fixed: `ticketsystem/queries` is in `[RoleSettings] PolicyOmitList[]` like the other views that check their policy
  themselves. The view names no `functions`, so the kernel asked for `ticketsystem/*` first: only administrators
  could open the saved views page, a staff member with `ticketsystem/query` got "Access denied" and could not save a
  view. Sites that override `PolicyOmitList[]` add the line there too. Test: `tests/ticketsystemPolicyOmitListTest.php`
  (every view has `functions` or an omit entry, and every omitted view checks its policy itself).
- Fixed: At phone width the last column of the status and field matrices on the admin4 rules page was out of reach:
  the fieldsets around them kept the browser default `min-width: min-content`, so the table did not scroll. The
  fieldsets carry `a4-ticketsystem-matrix` with `min-width: 0` (`design/admin4/stylesheets/modules/ticketsystem.css`).
  Test: `tests/ticketsystemRulesTemplateTest.php`.
- Fixed: The link "Notification settings" on both ticket lists shows only while `[NotificationSettings]
  Preferences=enabled`; with the preferences off the page answers "not found" and the link led there
  (`ts_admin.notify_settings`). Test: `tests/ticketsystemAdmin4TemplatesTest.php`.
- Fixed: Every value a template prints is escaped. The 1.x full view of a ticket (`design/standard/override/templates/ticket.tpl`)
  printed the ticket's name and its creator's name raw, so markup in a subject (also one that came in by mail) ran in
  the browser of the staff member who opened it; other templates printed labels, names and values without `wash`
  too. All of them use `wash` now. Test: `tests/ticketsystemTemplateEscapingTest.php` (every output tag of every
  template ends with `wash` or an operator that writes a safe value; the plain-text notification mails excepted).
- Fixed: Reply by e-mail no longer takes a forged sender through the ticket number in the subject.
  `[MailInSettings] RequireToken` is `enabled` by default, so only the signed reference of a ticket mail counts. Sites
  that set it to `disabled` need `TrustedAuthServIds[]` (new): the number then counts only when one of those mail
  servers reports `dmarc=pass`, or `dkim=pass` for the sender's domain, in `Authentication-Results`, and never for
  staff (`ticketsystem/manage`), whose posts set statuses and SLA times. Before, a missing or neutral result was
  accepted. Behaviour change: a site that relies on the number in the subject sets `RequireToken=disabled` and
  `TrustedAuthServIds[]`. Tests: `tests/ticketsystemMailInImportTest.php`, `tests/database/ticketsystemTransitionReplyTest.php`.
- Fixed: Merge keeps projects and openers apart. Tickets of different projects of an account are no longer merged
  (the posts of one project became readable for the members of the other), and tickets of different openers only
  when both openers read the account's or the project's tickets (else one read the other's posts and the other
  lost access to their own). Test: `tests/ticketsystemExtrasTest.php`.
- Fixed: A customer can no longer have the help desk mail every post to any address: with `[WatchSettings]
  CCOwnDomain=enabled` (new, the default) a customer adds only CC addresses of the domain of their own e-mail address
  and its subdomains; staff are not bound by it. Behaviour change for customers who copied outside addresses. Test:
  `tests/ticketsystemExtrasTest.php`.
- Fixed: Mail-in posts a mail once. The poll takes a lock (`var/<site>/ticketsystem/mailin.lock`): a run that starts
  while the last one still reads the mailbox does nothing (`busy`) instead of posting the same unread mails again. A
  mail is claimed in `ticketsystem_mailin` before it is posted and given back when its handling breaks off, so the
  next run (or, for the pipe, the mail server: exit 75) reads it again instead of it being lost. A claim of a run
  that was stopped without giving it back (killed, timed out) is taken over by the next run after an hour
  (`ticketsystemMailIn::STALE_CLAIM_SECONDS`), so the mail is not reported as a duplicate for ever.
  Test: `tests/ticketsystemMailInLockTest.php`.
- Fixed: Two replies at the same time (a mail and a staff reply) keep both counts. A reply locks the ticket's row and
  reads `post_count` and `attachment_count` again inside its transaction (`SELECT ... FOR UPDATE`; SQLite holds the
  database for the transaction, MongoDB has no row locks) instead of writing back the count it read before; before,
  both posts became the same "(#5)". Test: `tests/ticketsystemCounterLockTest.php`.
- Fixed: Closing resolved tickets after the waiting time goes through the status logic: the same rule as every
  status change (`ticketsystemService::statusChanges()`: SLA pause, resolved and closed times), a status event for
  the history and the reports, and a transaction per ticket. Before, it set the status and the time by hand, so the
  history and the reports missed it. Test: `tests/ticketsystemAutoCloseTest.php`.

## 1.3.4 (2026-12-05)

- Added: Ticket events in the Exponential event journal ([doc/tickets-api.md](doc/tickets-api.md#events)):
  `ticket.created`, `ticket.replied`, `ticket.status`, `ticket.assigned` and `ticket.rated`, so the events feed of the
  API contract (set `events`), GraphQL subscriptions and webhooks show them. Bound to the ticket's content object,
  ids and identifiers only. The kinds are registered by `ticketsystemGraphQLEventKinds`
  (`settings/graphql.ini.append.php`); nothing is noted where the GraphQL API is off or nobody listens, and on a
  kernel without event kinds of packages nothing changes. Test: `tests/ticketsystemJournalTest.php`.

## 1.3.3 (2026-12-05)

- Added: The feature set `tickets` of the Exponential API contract ([doc/tickets-api.md](doc/tickets-api.md), German
  [doc/tickets-api.ger-DE.md](doc/tickets-api.ger-DE.md)): `tickets.categories`, `tickets.list`, `tickets.get`,
  `tickets.create`, `tickets.reply`, `tickets.close`, `tickets.reopen`, `tickets.rate`, and for staff
  (`ticketsystem/manage`) `tickets.assign` and `tickets.status`, over REST and GraphQL, through the same service and
  checks as the web views; never public, internal notes and custom fields never answered. Registered in
  `settings/rest.ini.append.php`, off until a siteaccess sets `[ApiOperationSettings] EnabledSetList[]=tickets`; on a
  kernel without the operation catalogue nothing changes. Test: `tests/ticketsystemApiOperationsTest.php`.

## Unreleased before 1.3.3

Custom fields. Run `bin/php/install.php` after updating: it adds the tables `ticketsystem_field` and
`ticketsystem_field_value` on every database.

- Added: Custom fields per queue ([doc/custom-fields.md](doc/custom-fields.md)): field administration with the
  policy function `fields`, `[FieldSettings]` (`TextareaMaxLength`, `MaxFilterMatches`, `MaxChoices`).
- Added: Custom fields on the new ticket form and on the ticket view, with the history of their changes.
- Added: Merge and split copy the values of custom fields.
- Added: Filters on custom fields in the staff list, and the fields in the search.
- Added: Fetch functions for custom fields.
- Added: Custom field columns in the CSV export.
- Added: Custom field placeholders in mails and canned replies.
- Added: Activities of time entries (`[TimeSettings] Activities[]`, `InactiveActivities[]`, `DefaultActivity`,
  `QueueActivities[]`, `ActivityBillable[]`), the column `ticketsystem_time.activity` (run `bin/php/install.php`) and
  the optional parameter `$activity` of `ticketsystemTime::record()` ([doc/time-tracking.md](doc/time-tracking.md)).
- Added: The time report filters by activity (`(activity)` view parameter), sums per activity, and the CSV has the
  columns `activity` and `activity_name`.
- Updated: The billable checkbox of the time fields becomes a choice: automatic, billable, not billable. The ticket's
  time list shows the activity.
- Added: Tables `ticketsystem_notify`, `ticketsystem_digest` and `ticketsystem_cc_refusal` for notification preferences,
  the digest and unsubscribed CC addresses (run `bin/php/install.php`).
- Added: The notification settings page `ticketsystem/notifications` (site frame and administration), linked from the ticket list.
- Added: Notification preferences per user and per role (`[NotificationSettings]`, `[NotificationProfile_<name>]`,
  [doc/notifications.md](doc/notifications.md)): which ticket mails, at once or as an hourly or daily digest, and for
  staff the assignment notice and the SLA alerts. A customer still gets replies on their own tickets, and breaches and
  manual escalations still reach the staff they are meant for.
- Added: The digest as a script of the cronjob part `ticketsystem` (`cronjobs/ticketsystem_digest.php`, with a lock; no
  crontab change) and `bin/php/digest.php -s <siteaccess> [--dry-run]`; a post is queued once and marked sent after
  delivery.
- Added: CC copies carry a signed unsubscribe link and the `List-Unsubscribe` headers (one-click, RFC 8058); the page
  `ticketsystem/unsubscribe/<token>` removes the address from that ticket and keeps it from being added again
  ([doc/watchers.md](doc/watchers.md)).
- Added: A database test base on throwaway databases.
- Added: Tables `ticketsystem_transition` and `ticketsystem_field_rule` for status changes and field rights per role and
  queue (run `bin/php/install.php`; empty tables keep today's behaviour).
- Added: Status changes follow the transition table per role and queue: the status select, the Resolve and Reopen
  buttons, replies and canned replies offer and accept only the allowed changes, and a refused change writes nothing
  ([doc/transitions.md](doc/transitions.md)). A queue without rows behaves as before; a read error refuses (fails closed).
- Added: Field rights per role, queue and status for priority, queue, assignee and custom fields: editable, read-only,
  hidden or required. Hidden values are left out of the page, the history and the canned reply placeholders;
  the new ticket form follows the same rules.
- Added: The rules page `ticketsystem/rules` (policy function `rules`, not granted by the installer) to edit the transition
  table and the field rights per role and queue, with a link in the settings ([doc/views.md](doc/views.md)).
- Added: Saved views ([doc/saved-queries.md](doc/saved-queries.md), [doc/views.md](doc/views.md)): a table `ticketsystem_query`
  (run `bin/php/install.php`: it adds the table and the policy `ticketsystem/query` to the role Ticket Support; with
  `--skip-roles`, grant the policy by hand). A view keeps the filters, columns, sort and page size of a list, including custom field filters and columns;
  it is private, shared with one user group, or shared with all staff (policy limitation `QueryShare`; customers keep
  private views only). The page `ticketsystem/queries`, the list `ticketsystem/list/(query)/<id>`, a tab for customers,
  the left menu group "Saved views" and the fetch function `saved_queries`, with `[SavedQuerySettings]` (`Enabled`,
  `MaxPerUser`, `MaxInMenu`, `PageSizes[]`, `DefaultPageSize`, columns, `MaxCandidates`, `MaxMatches`).
- Added: A view's CSV export for staff with the report right.
- Fixed: The CSV cells of reports and view exports lose control characters (other than tab and line breaks) before the
  formula check, so they cannot hide a formula trigger; bytes that are not valid UTF-8 are not rejected, only their ASCII
  triggers are checked byte by byte.
- Fixed: A view's CSV export evaluates the view's words and custom fields once instead of once per page.
- Fixed: A custom field is offered in a view when the reader sees it in any status, not only in the default one.
- Fixed: The owner of a view may delete it or make it private even when they are no longer staff.
- Added: Views match words within the reader's scope first: the candidates are the reader's own tickets, so a shared view
  never shows a ticket the reader may not read, and internal notes are searched for staff only.
- Changed: The administration templates moved from `design/admin` to `design/admin4`; the classic design `admin` is no
  longer served, and the classic left menu is removed. Use admin4 or admin4l.
- Changed: Every control of the administration is a `<button>`.
- Added: Action icons on the administration's buttons and links, from the icons admin4 defines.
- Added: Bootstrap Icons 1.13.2 (MIT) as CSS masks in the customer views (`ts-icon`, `ts-bi-*`) instead of Font Awesome.
- Added: A guard test for the templates: every submit field of the former templates is kept, icons exist in the
  kernel, no jQuery, inline handlers, inline scripts or `<style>`.

## 1.3.0 (2026-11-30)

Projects of tickets. Run `bin/php/install.php` after updating: it adds the column `ticketsystem_ticket.project_key`
(default `''`) and its index `ticketsystem_ticket_project` on every database (MySQL/MariaDB, PostgreSQL, SQLite,
Oracle and MongoDB). Existing tickets keep the project `''`; without a project resolver nothing changes.

- Added: Projects of tickets ([doc/projects.md](doc/projects.md)): the column `ticketsystem_ticket.project_key` and
  its index, project resolvers (`ticketsystemProjectResolver`, `[ProjectSettings] Resolvers[]`), numbers per project
  with the project's prefix and an optional yearless counter (EXP-123), the policy limitation Scope 4 "Project" for
  `read` and `reply`, and `project_key` in `open()` and `openFor()`.
- Updated: The policy limitation Scope counts only 1 Own, 2 Account and 3 All on its scale; an unknown value above 3
  no longer counts as All.
- Updated: The ticket lookup and reply-by-e-mail references accept project numbers without a year (EXP-123); the
  search finds them as a number or as words of a subject.

## 1.1.1 (2026-11-25)

Merge and split, followers and CC, time tracking, tickets for customers, automatic tickets. Run `bin/php/install.php`
after updating: it adds the tables `ticketsystem_cc` and `ticketsystem_time` and the ticket columns `merged_into`,
`time_minutes`, `billable_minutes` on every database.

- Added: Merge of a duplicate into the ticket that stays, for tickets of the same account only: its posts, files,
  internal notes, time and CC addresses move, its followers follow, and its number redirects to the ticket that stays
  ([doc/merge-split.md](doc/merge-split.md)).
- Added: Split of replies into a new ticket of the same opener and account, with their files, time and search index.
- Added: Following and stopping for every reader; staff add and remove staff watchers; staff see who follows
  ([doc/watchers.md](doc/watchers.md)).
- Added: CC addresses (`[WatchSettings]`): a copy of every post, never a note; never matched to a user, no access, no
  reply reference, so an answer from one never becomes a post; at most `MaxCC`, optionally only `CCDomains[]`.
- Added: Time tracking (`[TimeSettings]`): minutes with a staff reply or note, billable unless an SLA or warranty
  (Katalyst entitlements) covers the account; the Time card, the report `ticketsystem/time` with its CSV, and
  `unbilled()` / `markBilled()` for billing integrations ([doc/time-tracking.md](doc/time-tracking.md)).
- Added: Tickets staff open for a customer: `ticketsystem/new` with `(user)/<id>` or `(customer)/<Katalyst customer
  id>`, with or without the opening mail; the customer is the opener ([doc/staff-opened-tickets.md](doc/staff-opened-tickets.md)).
- Added: Automatic tickets (`ticketsystemAutoTicket`, `[AutoTicketSettings]`): an internal ticket per key that repeats
  are added to, and a customer ticket once per key ([doc/auto-tickets.md](doc/auto-tickets.md)).
- Updated: A virus scanner's own failure (exit code other than 1) refuses the file with "Files cannot be checked right
  now" instead of naming a virus; the ClamAV set-up is documented ([doc/attachments.md](doc/attachments.md)).
- Updated: Mails of a post go to the ticket's CC addresses too; the log line counts them.
- Updated: The history names merges, splits, followers, CC changes, time entries and tickets opened for a customer.
- Added: The fetch function `customer_summary`: a customer's open tickets (those waiting on the customer first), the
  resolved tickets still to rate and the counts, within the customer's read scope, for the support card of an account
  home (doc/views.md).
- Updated: With Katalyst's users and permissions, a user of a customer account shares the account's tickets only with
  the permission `tickets`; mails to the customer side of a ticket go into the account's e-mail history when Katalyst
  keeps one (doc/permissions.md).
- Added: `ticketsystem/new/(subscription)/<id>` preselects the site a new ticket is about, when it is one of the
  account's own ("Get help with this service").
- Fixed: One mail of the mail-in poll that fails (an exception while it is handled) no longer stops the others: it
  stays unread on the server (or in the Maildir's `new/`) with the result `failed`, and is read again at the next run.
- Updated: Automatic mail is recognised with the kernel's shared rule (`expMailReceive`, Exponential 6.0.15) where
  the kernel has it; the help desk's own additions stay. A test runs the poll against the kernel's fake IMAP and POP3
  servers.

## 1.1.0 (2026-11-17)

The help desk for staff: assignment, notes, SLA, ratings, reports, canned replies, reply by e-mail, the WHMCS import,
the administration's tab TicketSystem, and every database of the kernel. `bin/php/install.php` upgrades a 1.0
installation (new tables, the new columns or fields, the options of the class's selections); run it after updating.

### Staff work on tickets

- Added: Assigning and claiming tickets: an assignee in the index, "Take it" and "Assign" for staff, a staff reply to
  an unassigned ticket assigns it to the replier (`[AssignmentSettings] ClaimOnReply`), optional round-robin per queue
  (`[AssignmentSettings] AutoAssign[]`); the staff list filters "assigned to me" and "unassigned".
- Added: Internal staff notes (`ticketsystem_note`): shown to staff only, never mailed, never in a customer's view or
  search; the files of a note are served to staff only.
- Added: Changing the priority and the queue of an open ticket (staff); the ticket object's attributes follow.
- Added: Attachments of new tickets, replies and notes (`[AttachmentSettings]`): size, type and content checks, an
  optional virus scanner, stored under random names outside the public storage, served only by `ticketsystem/file`
  to readers of the ticket.
- Added: A history of every change of a ticket (`ticketsystem_event`) for staff.
- Added: The staff desk (`ticketsystemDesk`): status figures, filters (search, status, priority, queue, last post,
  assigned to, SLA, account) and sorting as view parameters, for `ticketsystem/list` and Katalyst's ticket manager.
- Updated: The installer completes the options of the ticket class's status, queue and priority selections from the
  settings; existing options keep their ids, so tickets keep their values.

### SLA, escalation and satisfaction

- Added: SLA timers on business hours: targets per SLA level, priority and queue (`[SLA_<level>]`, minutes or texts
  such as "8 business hours"), working days, hours, holidays and time zone (`[SLASettings]`), the Katalyst SLA levels
  per plan, the clock paused while the ticket waits on the customer or is resolved, the state on track / due soon /
  breached / paused on the staff list, the ticket page and the SLA board `ticketsystem/sla`, and a hint for customers
  when the first answer is due (doc/sla.md).
- Added: Escalation in steps (`[SLASettings] EscalationSteps[]`): notify the assignee, then the queue leads
  (`QueueLeads[]`) or the support group, raise the priority, mark the ticket escalated; run by the cronjob part
  `ticketsystem`, each step once per ticket and target (the log `ticketsystem_escalation` and a lock), mails to staff
  only. The run can be limited to given tickets.
- Added: Satisfaction ratings (CSAT): the mail "How did we do?" when a ticket is resolved or closed, with a signed
  link per score (1 to 5) that works once and without sign-in (`ticketsystem/rate`), never for imported WHMCS
  history; the results for staff (`ticketsystem/satisfaction`) and the fetch functions `csat_summary` and
  `csat_latest` (doc/csat.md).
- Updated: SLA and ratings are on by default.

### Search, reports and canned replies

- Added: The search (`ticketsystem/search`) with filters for the number, status, priority, queue, assignee,
  customer, account and opening date; words are found in the subjects and in every customer-visible post, for staff
  also in the internal notes (never for a customer) (`[SearchSettings]`, doc/search.md).
- Added: Reports (`ticketsystem/reports`) for any period and queue: volume per day, week or month, first response
  and resolution times, SLA attainment and satisfaction, the backlog by age, queue and priority, and the workload of
  every staff member; a CSV export that carries no note and no post text and defuses formula cells
  (`[ReportSettings] MaxDays, MaxRows`; policy function `report`; doc/reports.md).
- Added: Canned replies and macros, personal and shared, per queue, under the policy function `canned`
  (`CannedScope` Personal / Shared); placeholders for the ticket, the customer's and the staff member's names and the
  links; inserted at the cursor by `ticketsystem-canned.js` (`[CannedSettings]`, doc/canned-replies.md).
- Added: The fetch functions `search`, `report`, `canned_replies`, `sla`, `sla_board`, `escalations` and `rating`.

### Reply by e-mail and the WHMCS import

- Added: Reply by e-mail (doc/mail-in.md): every ticket mail carries the signed reference of the ticket and its
  reader in its Message-ID too, so a plain reply finds its ticket without a "+" address; the number in the subject is
  enough when the sender may reply and passed SPF/DKIM/DMARC (`RequireToken=disabled`, the default); refused mail is
  quarantined or bounced (pipe, exit 77), a known sender gets a notice, an unknown one never gets mail; files go
  through the attachment checks. `bin/php/mailin.php` takes a piped mail; the cronjob part `ticketsystem_mailin` and
  `mailin.php --poll` fetch an IMAP or POP3 mailbox (with IMAP only ticket mail, so a shared mailbox keeps
  everything else unread). `OpenNewTickets` is off by default. The signatures' secret is a random one kept in the
  database unless `TokenSecret` is set.
- Added: The WHMCS import (doc/import-whmcs.md): `bin/php/whmcs_export.php` exports, `bin/php/import_whmcs.php` is a
  dry run unless `--execute`; staff replies as `StaffUserMap[<WHMCS admin id>]` or the import user, status by
  `StatusMap` (default Closed), queue by `DepartmentMap` or the department's name; the opening post names the WHMCS
  ticket; a later run adds new replies only (`[ImportSettings]`, the map `ticketsystem_import`).

### Administration

- Added: The tab TicketSystem with its left menu (settings/menu.ini) and the pages list, ticket, new ticket, search,
  reports, canned replies, SLA board, satisfaction, settings, import and mail-in. They live in design/admin, so
  admin4, admin4l and the classic design admin draw them; admin4 marks the list or page shown in the left menu.
  No inline CSS: the shared components and `stylesheets/modules/ticketsystem.css`.
- Updated: The README has a section "Administration" for installations without Katalyst; doc/views.md and
  doc/permissions.md describe the tab, its menu and its pages.

### Databases

- Added: MySQL/MariaDB, PostgreSQL, SQLite, Oracle and MongoDB. `ticketsystemSchema` defines every table once; the
  installer creates a missing table with the kernel's schema handler of the database and adds the columns (and their
  indexes) a 1.0 table lacks. On MongoDB it sets the new fields' defaults on the documents of 1.0 and adds the
  missing indexes. Every `sql/<engine>` file and `share/db_schema.dba` are generated from it
  (`bin/php/install.php --write-schema-files`). The installer finds existing tables in each database's own catalog.
- Added: On MongoDB, ticket numbers come from an atomic `$inc` on the counter (MongoDB has no row lock).
- Note: On Oracle the columns `number` and `level` (reserved words) must be quoted by the driver
  (`settings/ezoracle.ini.append.php`, `[QuotedIdentifierSettings] TypeColumnNames[]`). That setting of ezoracle is **not released yet**: the
  latest ezoracle release, 2.3.13, does not have it. Oracle needs ezoracle from its main branch until its next
  release.

### Fixes

- Fixed: No deprecation notice on PHP 8.4 and 8.5 for parameters made nullable by their default (the parameters are
  declared `?array`, which PHP 8.0 reads too); a test scans every PHP file of the extension for the pattern.
- Fixed: Two tickets opened at once on MySQL or MariaDB no longer deadlock on the first ticket number of a year (the
  counter row is made before the transaction that takes the number).
- Fixed: The attachments list of the original ticket template closes its `let` block, so every template passes the
  kernel's template check.
- Updated: The MongoDB ticket counter passes on every error but the duplicate key of a counter made at the same time.
- Fixed: On Oracle the escalation log is written: its column `level` is quoted like `number`.
- Fixed: On MongoDB the installer gives the tickets of 1.0 the new fields' defaults and the collections their new
  indexes.

## 1.0.0 (2026-11-16)

The first release after 7x took over the extension from xrow GbR.

- Added: Exponential 6.0.15 and PHP 8.0 to 8.5 support; the extension now sits at the root of its repository and
  installs with Composer (`se7enxweb/ticketsystem`).
- Added: The help desk views `ticketsystem/list`, `ticketsystem/new` and `ticketsystem/view/<number>`: mobile first,
  light and dark, no inline CSS; inside the Katalyst customer console they use its frame and components.
- Added: Readable ticket numbers (`[NumberSettings]`, e.g. `7X-2026-00042`), kept with every ticket in the index
  table `ticketsystem_ticket`.
- Added: Status sets: the 7x set by default and the original set; the cronjob part `ticketsystem` closes resolved
  tickets after `AutoCloseDays`.
- Added: The policy functions `read`, `reply` (limitation Scope: Own, Account, All), `create` and `manage`; the
  roles "Ticket Customer" and "Ticket Support" and the user group "Technical Support Group" (bin/php/install.php).
- Added: A mail of every post to its followers and to the poster, HTML and text with the full post, threaded.
- Added: The opener and everyone who posts follow the ticket node (Exponential notification subscriptions); the
  kernel's own subtree mails are not made for tickets, so a ticket never reaches someone who may not read it.
- Added: bin/php/install.php creates the tables, the classes (or adds what an existing 1.x class lacks), the group
  and the roles; idempotent, with --dry-run.
- Updated: The workflow event "Automatic ticket notification" is ported to Exponential 6 and also keeps the index of
  tickets edited in the administration.
- Updated: The original override rules now match the class ticket only (they changed every attribute named
  "state" or "assigned" before), and their templates live in override/templates as the kernel expects.
- Updated: The original templates use classes instead of inline styles.
- Removed: The setting `AvailableOperations=content_publish` of workflow.ini, which replaced the kernel's list.
- Updated: The help desk views check their policy themselves and send a visitor who is not signed in to the sign-in
  page and back (they are in the PolicyOmitList).
