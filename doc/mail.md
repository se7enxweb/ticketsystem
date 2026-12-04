# Mail

Every post is mailed: the opening post and every reply, staff's and the customer's own.

- **Who**: everyone subscribed to the ticket node (an Exponential notification subscription) who may still read the
  ticket, and the poster. The opener and everyone who posts are subscribed automatically; a user can unsubscribe in
  the kernel's notification settings. `[MailSettings] StaffRecipients[]` adds further addresses.
  Every mail to a user (posts, the assignment notice, SLA alerts) ends with "Choose which mails you get: <site>/ticketsystem/notifications",
  the page of the personal notification preferences ([notifications.md](notifications.md)); the copies to CC
  addresses and the mails to `StaffRecipients[]`/`AlertRecipients[]` addresses have no such link.
- **What**: one mail per reader (nobody sees another reader's address), `multipart/alternative`: a text part and an
  HTML part in the kernel's mail layout (`design:mail/layout.tpl`), both with the **full post**, the ticket's number,
  subject, status, category and priority, and a link to the ticket. The poster's copy says it is their own message.
- **Custom fields**: below the priority, one row per custom field ([custom-fields.md](custom-fields.md)) that has a
  value on the ticket and applies to its queue (retired fields are left out). Values of **staff-only** fields are
  only in the mails to readers who may manage tickets (`ticketsystem/manage`) and are not of the ticket's account;
  the customer's mail, the copies to CC addresses and the mails to `StaffRecipients[]` addresses get the other
  fields alone. The rows are in the template variable `mail_rows` with the other details, and on their own in
  `ticket_fields` (a list of `label`/`value`) for sites with their own mail layout.
- **Subject**: `[7X-2026-00042] <subject>`, replies `Re: [7X-2026-00042] <subject>`.
- **Threading**: `Message-ID` per post (per post and reader with reply by e-mail on: it carries the signed reference
  of the ticket and the reader), `References` and `In-Reply-To` to the ticket, `X-Ticket-Number`.
- **Replies by e-mail**: see [mail-in.md](mail-in.md). With `[MailInSettings] Enabled` the text starts with
  "## Reply above this line ##" and `ReplyAddress` puts the reference in the `Reply-To` address too.
- **Sender**: `[MailSettings] Sender` (else site.ini `EmailSender`, then `AdminEmail`), `SenderName`, `ReplyTo`.
- **Links**: `[MailSettings] SiteURL` (else site.ini `SiteURL`).

The kernel's own subtree mails are not made for ticket objects: the help desk publishes them without the
notification event, so a ticket is never mailed to someone subscribed to the Users tree who may not read it.

## Test addresses

Mails to `[MailSettings] CaptureDomains[]` (default `invalid`, i.e. `*.example.invalid`) are never sent; they are
written as `.eml` files to `CaptureDirectory` (default `var/log/ticketsystem-mail`). `var/log/ticketsystem.log`
counts the mails of each post (sent, captured, failed), never an address.
