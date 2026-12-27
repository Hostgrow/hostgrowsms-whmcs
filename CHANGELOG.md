# Changelog

## 1.0.0 — 2026-12-28

First public release.

- 23 SMS events: 17 client events and 6 admin alerts (sign-up, orders, invoices, payments, payment reminders, services, domains, domain expiry, tickets, cancellations).
- Approved DLT Sender IDs and templates load from the HOSTGROW SMS panel; no template IDs to type.
- Merge fields per event, clicked to insert into template variables.
- Values automatically fitted to each DLT variable type (`{#var#}`, `{#numeric#}`, `{#alphanumeric#}`, …).
- Duplicate protection through a fixed `client_reference` per notice.
- Admin alerts to multiple numbers, domain expiry reminders from the WHMCS daily cron.
- Manual sending to one client, any numbers, or all active clients; "Send SMS" link on the client summary page.
- Client opt-out through a client custom field.
- Searchable SMS log with status, panel message ID and skip/failure reasons, with retention cleanup.
- Fail-safe hooks: a panel problem never breaks a WHMCS action.
