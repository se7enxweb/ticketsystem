# The tickets API (feature set tickets)

**What this is.** On an Exponential kernel with the API contract's operation catalogue (6.0.15 and later), ticketsystem
adds the feature set `tickets`: the help desk as typed operations of the content REST API and of GraphQL, in the
OpenAPI document and the SDL, generated clients included (`@exponentialcms/api/tickets`). A customer portal, an app or
an agent opens, lists, reads and answers tickets; staff assign them and set their status.

| Operation | REST (below `/api/content/v1/tickets`) | GraphQL | Policy | What |
|---|---|---|---|---|
| `tickets.categories` | `GET /categories` | `ticketsCategories` | `ticketsystem/read` | queues, priorities, statuses (with done/closed), defaults, whether rating is on |
| `tickets.list` | `GET /tickets[?status=&open=&mine=&limit=&offset=]` | `ticketsList` | `ticketsystem/read` | the tickets of the read scope (Own, Account, All, Project), last changed first; merged tickets left out |
| `tickets.get` | `GET /tickets/{number}` | `ticketsGet` | `ticketsystem/read` | one ticket with its posts, the opening post first |
| `tickets.create` | `POST /tickets` | `ticketsCreate` | `ticketsystem/create` | subject, body, category, priority; the same checks, rate limit and mail as the web form |
| `tickets.reply` | `POST /tickets/{number}/replies` | `ticketsReply` | `ticketsystem/reply` | body; staff may add `status` |
| `tickets.close` | `POST /tickets/{number}/close` | `ticketsClose` | `ticketsystem/reply` | mark it solved |
| `tickets.reopen` | `POST /tickets/{number}/reopen` | `ticketsReopen` | `ticketsystem/reply` | open a solved ticket again (a closed one stays closed) |
| `tickets.rate` | `POST /tickets/{number}/rating` | `ticketsRate` | `ticketsystem/reply` | score 1 to 5 and a comment; its customer, while the ticket is done and CSAT is on |
| `tickets.assign` | `POST /tickets/{number}/assign` | `ticketsAssign` | `ticketsystem/manage` | a staff user id, 0 (take it) or -1 (nobody) |
| `tickets.status` | `POST /tickets/{number}/status` | `ticketsStatus` | `ticketsystem/manage` | any status the queue's transition table allows |

Every mutation answers the ticket as `tickets.get` does. Every ticket carries `canReply`, `canRate` and
`statusChoices` (the status changes this requester may make now), so a front end shows only the buttons that work.
All operations are internal: never shown to a public request. Mutations need the key scope `edit` (or
`graphql:write`).

**Off by default.** ticketsystem registers the provider (`settings/rest.ini.append.php`); a siteaccess switches the set
on:

```ini
# settings/override/rest.ini.append.php
[ApiOperationSettings]
EnabledSetList[]=tickets
```

## Examples

```bash
curl -s -X POST -H 'Authorization: Bearer expk_...' -H 'Content-Type: application/json' \
     -d '{"subject":"Mail does not arrive","body":"Since Monday.","category":"technical","priority":"high"}' \
     https://www.example.com/api/content/v1/tickets/tickets
curl -s -H 'Authorization: Bearer expk_...' 'https://www.example.com/api/content/v1/tickets/tickets?open=true'
curl -s -X POST -H 'Authorization: Bearer expk_...' -H 'Content-Type: application/json' \
     -d '{"body":"It works again, thank you."}' https://www.example.com/api/content/v1/tickets/tickets/TS-2026-00001/replies
```

```graphql
{ ticketsGet(number: "TS-2026-00001") { status statusLabel canReply statusChoices { id action } posts { author staff body } } }
```

```ts
import { ticketsList } from '@exponentialcms/api/tickets';
const page = await ticketsList(client, { open: true, limit: 10 });
```

## Who sees what

The API goes through the same service as the web views (`ticketsystemService`): the read and reply scopes, Katalyst
accounts and projects, the transition tables, the field rules, the rate limit (`[LimitSettings] MaxOpenPerHour`) and
the mails are the same. A ticket out of reach answers 404, like an unknown number.

Never answered: internal notes, custom fields, the account key, the opener's user id, the author's user id of a post,
the SLA internals, the external id and the rating comment. `assigneeId` is answered to staff only; customers see
`assigned` (true or false). Post bodies are plain text, paragraphs separated by an empty line.

Attachments are counted (`attachmentCount`); uploading files through the API follows with the signed uploads of the
media set.

## Events

Ticket events go into the Exponential event journal, so the events feed of the API contract (set `events`:
`GET /api/content/v1/events/feed?events=ticket.created,...`), GraphQL subscriptions and webhooks show them:

| Kind | When | Fields beside `ticketId`, `number`, `status` |
|---|---|---|
| `ticket.created` | a ticket was opened (web, mail, API, staff for a customer) | `category`, `priority`, `source` |
| `ticket.replied` | a reply was posted | `staff` (bool), `postCount` |
| `ticket.status` | the status changed | `oldStatus` |
| `ticket.assigned` | assigned, claimed or unassigned | `assigneeId` (0: nobody), `previousAssigneeId` |
| `ticket.rated` | the customer rated (CSAT) | `score` |

The kinds are registered by `ticketsystemGraphQLEventKinds` (`settings/graphql.ini.append.php`) on kernels with event
kinds of packages. Each is bound to the ticket's content object: who may read that object hears it (the staff; a
customer only where their role reads ticket objects). Package kinds are asked for by name. The fields are ids,
numbers and identifiers only, never a subject, a post, a name or an address. Nothing is noted where the GraphQL API
is off or nobody listens.

```bash
curl -s -H "Authorization: Bearer $KEY" "https://support.example.com/api/content/v1/events/feed?after=$POSITION&events=ticket.created,ticket.replied,ticket.status,ticket.assigned,ticket.rated"
# {"events":[{"event":"ticket.created","data":{"ticketId":2,"number":"TS-2026-00002","status":"open","source":"api","category":"technical","priority":"high"},...},
#            {"event":"ticket.status","data":{...,"status":"waiting_customer","oldStatus":"open"},...}, ...],"position":"..."}
```

## Errors

| HTTP | `code` | When |
|---|---|---|
| 401 / 403 | `unauthorized` / `forbidden` / `insufficient_scope` | not signed in; a policy the requester lacks; a customer choosing the status of a reply; a read-only key |
| 404 | `not_found` | no such ticket for the requester, or the set is off |
| 409 | `conflict` | rating a ticket that is not solved, with rating off, or by someone who is not its customer |
| 422 | `invalid` | the checks of the web form failed (empty body, subject too long, status change not allowed, rate limit); `errors[]` names the fields |

## Tests

`tests/ticketsystemApiOperationsTest.php` (phpunit, without the kernel): descriptors, policies and schemas, a ticket
and a post answered without internals, failures as problems with their fields.
