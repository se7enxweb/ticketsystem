# Die Ticket-API (Bereich tickets)

**Worum es geht.** Auf einem Exponential-Kernel mit dem Operationskatalog des API-Vertrags (6.0.15 und später) fügt
ticketsystem den Bereich `tickets` hinzu: den Helpdesk als typisierte Operationen der Content-REST-API und von GraphQL,
im OpenAPI-Dokument und im SDL, generierte Clients eingeschlossen (`@exponentialcms/api/tickets`). Ein Kundenportal,
eine App oder ein Agent eröffnet, listet, liest und beantwortet Tickets; das Support-Team weist sie zu und setzt ihren
Status.

| Operation | REST (unter `/api/content/v1/tickets`) | GraphQL | Richtlinie | Was |
|---|---|---|---|---|
| `tickets.categories` | `GET /categories` | `ticketsCategories` | `ticketsystem/read` | Queues, Prioritäten, Status (mit erledigt/geschlossen), Vorgaben, ob Bewertungen an sind |
| `tickets.list` | `GET /tickets[?status=&open=&mine=&limit=&offset=]` | `ticketsList` | `ticketsystem/read` | die Tickets des Lesebereichs (Own, Account, All, Project), zuletzt geänderte zuerst; zusammengeführte ausgelassen |
| `tickets.get` | `GET /tickets/{number}` | `ticketsGet` | `ticketsystem/read` | ein Ticket mit seinen Beiträgen, der eröffnende zuerst |
| `tickets.create` | `POST /tickets` | `ticketsCreate` | `ticketsystem/create` | Betreff, Text, Queue, Priorität; dieselben Prüfungen, dasselbe Limit und dieselbe Mail wie das Webformular |
| `tickets.reply` | `POST /tickets/{number}/replies` | `ticketsReply` | `ticketsystem/reply` | Text; das Team kann `status` mitgeben |
| `tickets.close` | `POST /tickets/{number}/close` | `ticketsClose` | `ticketsystem/reply` | als gelöst markieren |
| `tickets.reopen` | `POST /tickets/{number}/reopen` | `ticketsReopen` | `ticketsystem/reply` | ein gelöstes Ticket wieder öffnen (ein geschlossenes bleibt zu) |
| `tickets.rate` | `POST /tickets/{number}/rating` | `ticketsRate` | `ticketsystem/reply` | 1 bis 5 und ein Kommentar; der Kunde, solange das Ticket erledigt und CSAT an ist |
| `tickets.assign` | `POST /tickets/{number}/assign` | `ticketsAssign` | `ticketsystem/manage` | eine Benutzer-ID des Teams, 0 (selbst übernehmen) oder -1 (niemand) |
| `tickets.status` | `POST /tickets/{number}/status` | `ticketsStatus` | `ticketsystem/manage` | jeder Status, den die Übergangstabelle der Queue erlaubt |

Jede Mutation antwortet mit dem Ticket wie `tickets.get`. Jedes Ticket enthält `canReply`, `canRate` und
`statusChoices` (die Statuswechsel, die der Anfragende jetzt machen darf), damit ein Frontend nur Knöpfe zeigt, die
funktionieren. Alle Operationen sind intern: einer öffentlichen Anfrage nie gezeigt. Mutationen brauchen den Scope
`edit` (oder `graphql:write`).

**Standardmäßig aus.** ticketsystem registriert den Anbieter (`settings/rest.ini.append.php`); ein Siteaccess schaltet
den Bereich ein:

```ini
# settings/override/rest.ini.append.php
[ApiOperationSettings]
EnabledSetList[]=tickets
```

## Beispiele

```bash
curl -s -X POST -H 'Authorization: Bearer expk_...' -H 'Content-Type: application/json' \
     -d '{"subject":"Mail kommt nicht an","body":"Seit Montag.","category":"technical","priority":"high"}' \
     https://www.example.com/api/content/v1/tickets/tickets
curl -s -H 'Authorization: Bearer expk_...' 'https://www.example.com/api/content/v1/tickets/tickets?open=true'
```

```graphql
{ ticketsGet(number: "TS-2026-00001") { status statusLabel canReply statusChoices { id action } posts { author staff body } } }
```

## Wer was sieht

Die API geht durch denselben Dienst wie die Web-Ansichten (`ticketsystemService`): Lese- und Antwortbereich,
Katalyst-Konten und Projekte, Übergangstabellen, Feldregeln, das Limit (`[LimitSettings] MaxOpenPerHour`) und die
Mails sind dieselben. Ein Ticket außer Reichweite ergibt 404, wie eine unbekannte Nummer.

Nie geliefert: interne Notizen, eigene Felder, der Kontoschlüssel, die Benutzer-ID des Eröffners und der Verfasser,
SLA-Interna, die externe ID und der Bewertungskommentar. `assigneeId` nur für das Team; Kunden sehen `assigned` (wahr
oder falsch). Beitragstexte sind reiner Text, Absätze durch eine Leerzeile getrennt.

Anhänge werden gezählt (`attachmentCount`); Dateien über die API hochladen folgt mit den signierten Uploads des
Medien-Bereichs.

## Ereignisse

Ticket-Ereignisse gehen ins Ereignisjournal von Exponential; der Ereignis-Feed des API-Vertrags (Bereich `events`:
`GET /api/content/v1/events/feed?events=ticket.created,...`), GraphQL-Subscriptions und Webhooks zeigen sie:

| Art | Wann | Felder neben `ticketId`, `number`, `status` |
|---|---|---|
| `ticket.created` | ein Ticket wurde eröffnet (Web, Mail, API, Mitarbeiter für einen Kunden) | `category`, `priority`, `source` |
| `ticket.replied` | eine Antwort wurde gepostet | `staff` (bool), `postCount` |
| `ticket.status` | der Status hat sich geändert | `oldStatus` |
| `ticket.assigned` | zugewiesen, übernommen oder freigegeben | `assigneeId` (0: niemand), `previousAssigneeId` |
| `ticket.rated` | der Kunde hat bewertet (CSAT) | `score` |

Die Arten registriert `ticketsystemGraphQLEventKinds` (`settings/graphql.ini.append.php`) auf Kerneln mit
Ereignisarten von Paketen. Jede ist an das Inhaltsobjekt des Tickets gebunden: Wer es lesen darf, hört sie (die
Mitarbeiter; ein Kunde nur, wo seine Rolle Ticket-Objekte liest). Paket-Arten werden mit Namen angefragt. Die Felder
sind nur IDs, Nummern und Bezeichner, nie ein Betreff, ein Beitrag, ein Name oder eine Adresse. Wo die GraphQL-API aus
ist oder niemand zuhört, wird nichts vermerkt.

## Fehler

| HTTP | `code` | Wann |
|---|---|---|
| 401 / 403 | `unauthorized` / `forbidden` / `insufficient_scope` | nicht angemeldet; fehlende Richtlinie; ein Kunde wählt den Status einer Antwort; ein Nur-Lese-Schlüssel |
| 404 | `not_found` | kein solches Ticket für den Anfragenden, oder der Bereich ist aus |
| 409 | `conflict` | Bewertung eines nicht gelösten Tickets, bei ausgeschalteter Bewertung oder durch jemanden, der nicht sein Kunde ist |
| 422 | `invalid` | die Prüfungen des Webformulars schlagen fehl (leerer Text, zu langer Betreff, Statuswechsel nicht erlaubt, Limit); `errors[]` nennt die Felder |
