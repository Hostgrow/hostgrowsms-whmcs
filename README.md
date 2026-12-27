# HOSTGROW SMS for WHMCS

**A WHMCS addon module that sends DLT-approved SMS to your clients and your team for invoices, payments, services, domains and support tickets. It sends through the [HOSTGROW SMS](https://sms.hostgrow.in) panel.**

![WHMCS](https://img.shields.io/badge/WHMCS-7.10%20%7C%208.x-1f6feb)
![PHP](https://img.shields.io/badge/PHP-7.2%2B-777bb4)
![Version](https://img.shields.io/badge/version-1.0.0-16a34a)
![SMS](https://img.shields.io/badge/SMS-India%20(DLT)-f59e0b)

Install the module, paste your API key, pick an approved DLT template for each event, and WHMCS starts sending SMS for that event. You don't need to edit any code.

> **Download:** get `hostgrowsms-whmcs-v1.0.0.zip` from the **Releases** page of this repository, extract it in your WHMCS root folder, then follow [Installation](#installation) below. The module itself is free; you only pay for the SMS you send through your HOSTGROW SMS wallet.

## Get a HOSTGROW SMS account

You need an active [HOSTGROW SMS](https://sms.hostgrow.in) account with wallet balance and approved DLT Sender ID + templates. Current per-SMS pricing (plus 18% GST, wallet recharge from ₹100):

| SMS type | Price per SMS |
|---|---|
| OTP | ₹0.24 |
| Transactional / Service | ₹0.22 |
| Promotional | ₹0.19 |

Sign up at [sms.hostgrow.in](https://sms.hostgrow.in), complete DLT registration (Sender ID + content templates), recharge your wallet, then create an API key under **Developer → API keys** and paste it into this module. Support: [support@sms.hostgrow.in](mailto:support@sms.hostgrow.in) · +91 79054 45686.

---

## Contents

1. [Features](#features)
2. [How it works](#how-it-works)
3. [Requirements](#requirements)
4. [Installation](#installation)
5. [Configuration](#configuration)
6. [DLT in 2 minutes](#dlt-in-2-minutes)
7. [Setting up SMS events](#setting-up-sms-events)
8. [Events reference](#events-reference)
9. [Merge fields reference](#merge-fields-reference)
10. [How values are made to fit DLT variables](#how-values-are-made-to-fit-dlt-variables)
11. [Mobile numbers](#mobile-numbers)
12. [Admin alerts](#admin-alerts)
13. [Domain expiry reminders](#domain-expiry-reminders)
14. [Client opt-out](#client-opt-out)
15. [Sending SMS by hand](#sending-sms-by-hand)
16. [SMS log](#sms-log)
17. [No duplicate SMS](#no-duplicate-sms)
18. [Admin screens](#admin-screens)
19. [HOSTGROW SMS API used](#hostgrow-sms-api-used)
20. [Database tables](#database-tables)
21. [File structure](#file-structure)
22. [Security and privacy](#security-and-privacy)
23. [Troubleshooting](#troubleshooting)
24. [Upgrading, deactivating and removing](#upgrading-deactivating-and-removing)
25. [FAQ](#faq)
26. [Changelog](#changelog)
27. [Support](#support)
28. [License](#license)

---

## Features

- **23 ready events.** There are 17 events for clients and 6 alerts for admins. They cover sign-up, orders, invoices, payments, payment reminders, services, domains, domain expiry, tickets and cancellations.
- **Your DLT templates and Sender IDs load from your panel**, so you choose them from a list. You never type template IDs.
- **Fill each template variable** with text and/or merge fields such as `{firstname}`, `{invoicenum}`, `{total}` or `{duedate}`. You can click a merge field to insert it.
- **Values are fitted to each DLT variable type** automatically (`{#var#}`, `{#numeric#}`, `{#alphanumeric#}` …), so the panel's DLT check accepts them.
- **No duplicate SMS.** Every notice carries a fixed reference, so if WHMCS runs a hook again, the client still gets the SMS only once.
- **Admin alerts** go to one or more admin mobile numbers.
- **Domain expiry reminders** go out from the WHMCS daily cron (for example 30, 7 and 1 days before expiry).
- **Manual sending** to one client, to any numbers, or to all active clients.
- **"Send SMS" link on every client summary page.**
- **Client opt-out** through a client custom field.
- **SMS log** shows the status, the panel message ID and the reason for every skip or failure.
- **Safe by design.** A failed SMS or a slow panel never stops or breaks a WHMCS action.
- **Settings are kept** when you deactivate the module.

---

## How it works

```mermaid
sequenceDiagram
    participant W as WHMCS (event)
    participant M as HOSTGROW SMS module
    participant P as HOSTGROW SMS panel
    participant O as Operator / DLT
    participant C as Client's phone

    W->>M: Hook fires (e.g. InvoicePaid, invoiceid = 55)
    M->>M: Is the event on? Load its template + variable setup
    M->>M: Read client / invoice details from the WHMCS database
    M->>M: Fill variables, fit them to DLT types, check the mobile number
    M->>P: POST /api/v1/sms/send/ (sender, template ID, variables, client_reference)
    P->>P: Check DLT template, sender, CTA whitelist, wallet balance
    P->>O: Submit SMS
    O->>C: SMS delivered
    P-->>M: 202 Accepted + message_id
    M->>M: Write a row in the SMS log
```

1. Something happens in WHMCS, for example an invoice is paid. WHMCS runs the module's hook for that event.
2. The module checks whether that event is switched on and has a DLT template chosen. If not, it does nothing.
3. The module reads the details it needs straight from the WHMCS database: the client's name, invoice number, total, due date and so on.
4. It builds the variable values from your setup, for example `{firstname}` becomes `Ramesh`. Each value is adjusted to fit the DLT variable type.
5. It sends **template ID + variable values** to your HOSTGROW SMS panel. The panel puts the values into the approved template text, so the final SMS always matches DLT exactly.
6. The panel checks the template, Sender ID, links and wallet balance, then sends the SMS.
7. The result is written to the module's **SMS log**: sent, failed or skipped, with the reason.

---

## Requirements

| Item | Needed |
|---|---|
| WHMCS | 7.10 or 8.x |
| PHP | 7.2 or newer, with the **cURL** extension |
| Outgoing HTTPS | WHMCS server → your SMS panel (port 443) |
| HOSTGROW SMS account | Active account with wallet balance |
| DLT | Approved **Sender ID (header)** and **content templates** on your panel account |
| WHMCS cron | Running normally (needed for domain expiry reminders) |

---

## Installation

1. **Download** the latest release zip, or clone this repository.
2. **Upload** the `hostgrowsms` folder to your WHMCS installation:

   ```
   <your-whmcs>/modules/addons/hostgrowsms/
   ```

   If you use the release zip, extract it in the WHMCS root folder (where `configuration.php` is). It already contains `modules/addons/hostgrowsms/`.

3. In WHMCS admin open **System Settings → Addon Modules** (WHMCS 7: *Setup → Addon Modules*).
4. Find **HOSTGROW SMS** and click **Activate**. The module creates its two tables (see [Database tables](#database-tables)).
5. Click **Configure** and fill in the settings (next section).
6. Under **Access Control**, tick the admin role groups that may use the module, for example *Full Administrator*.
7. Click **Save Changes**.
8. Open **Addons → HOSTGROW SMS**. The **Dashboard** should show **Connected** and your wallet balance.

---

## Configuration

Go to **System Settings → Addon Modules → HOSTGROW SMS → Configure**.

| Setting | Required | What to enter |
|---|---|---|
| **SMS panel address** | Yes | Your panel address, e.g. `https://sms.hostgrow.in` (no trailing path). |
| **API key** | Yes | Panel → **Developer → API keys → Create key**. It starts with `hg_live_`. It is stored in the WHMCS addon settings. |
| **Default Sender ID** | Yes | An **approved** 6-character DLT header, e.g. `HGSMSX`. Each event can use a different one. |
| **DLT Entity ID** | No | Your DLT PE ID. Leave it empty and the panel uses the entity linked to the template. |
| **Admin mobile numbers** | For admin alerts | Indian mobile numbers separated by commas, e.g. `9876543210, 9123456789`. |
| **Domain expiry reminder days** | No | Days before expiry to send the reminder, e.g. `30,7,1` (default). |
| **Client opt-out field** | No | Exact name of a **client custom field** (tick box) such as `No SMS`. Clients with it ticked get no SMS. |
| **Keep SMS log (days)** | No | Log rows older than this are deleted by the daily cron. Default `90`, minimum `7`. |

### Getting the API key

1. Sign in to your HOSTGROW SMS panel.
2. Open **Developer → API keys → Create key**, give it a name such as `WHMCS`, and copy the key. It is shown only once.
3. If you restrict the key to IP addresses, add your **WHMCS server's public IP**. Otherwise the panel answers "IP … is not allowed for this key".

---

## DLT in 2 minutes

In India every business SMS must use:

- a registered **Sender ID / header** (e.g. `HGSMSX`), and
- an approved **content template**, where the changing parts are variables.

Example of an approved template:

```
Dear {#var#}, invoice {#var#} of Rs {#numeric#} is due on {#var#}. - HOSTGROW
```

The SMS must match the template exactly, and only the variable parts can change. That is why the module sends **template ID + variable values** and never free text.

Variable types that the panel understands:

| Tag | Accepts |
|---|---|
| `{#var#}` | Any text, up to 30 characters |
| `{#numeric#}` / `{#number#}` | Digits only |
| `{#alphanumeric#}` | Letters, digits and spaces, up to 40 characters |
| `{#url#}` / `{#urlott#}` | A link that is whitelisted in your panel's CTA whitelist |
| `{#cbn#}` | A whitelisted call-back number |
| `{#email#}` | An email address |

**Tip:** register a separate template for each WHMCS event (welcome, invoice, payment, ticket …) under the **Service Implicit** or **Transactional** category. Templates must be **approved** in the panel (Panel → DLT → Templates) before they appear in WHMCS.

---

## Setting up SMS events

Open **Addons → HOSTGROW SMS → SMS events**. Each row is one event.

1. Tick **On**.
2. Choose a **Sender ID**, or leave it on *Default*.
3. Choose the **DLT template**. Its text is shown, with one input box per variable.
4. Fill each box. You can type plain text, click merge fields, or mix both, e.g. `#{ticketno}`.
5. Click **Save SMS events**.

An event with no template chosen is switched off automatically when you save.

### Example setups

| Event | Example approved template | Variable boxes |
|---|---|---|
| Invoice created | `Dear {#var#}, invoice {#var#} of Rs {#numeric#} is due on {#var#}. - HOSTGROW` | `{firstname}` · `{invoicenum}` · `{total}` · `{duedate}` |
| Payment received | `Hi {#var#}, we received Rs {#numeric#} for invoice {#var#}. Thank you. - HOSTGROW` | `{firstname}` · `{total}` · `{invoicenum}` |
| Service activated | `Dear {#var#}, your {#var#} for {#var#} is now active. - HOSTGROW` | `{firstname}` · `{productname}` · `{domain}` |
| Ticket reply | `Dear {#var#}, we replied to your ticket #{#var#}. - HOSTGROW` | `{firstname}` · `{ticketno}` |
| Domain expiry | `Dear {#var#}, your domain {#var#} expires in {#numeric#} days on {#var#}. - HOSTGROW` | `{firstname}` · `{domain}` · `{daysleft}` · `{expirydate}` |
| Admin: new order | `New order {#var#} of Rs {#numeric#} from {#var#}. - HOSTGROW` | `{ordernumber}` · `{amount}` · `{fullname}` |

> A domain name or link inside an SMS counts as a link. Add it to your panel's **DLT → CTA whitelist**, or the panel rejects the SMS with `cta_not_whitelisted`.

---

## Events reference

| Event (key) | WHMCS hook | Sent to | Event-specific merge fields | Duplicate reference |
|---|---|---|---|---|
| New client sign-up (`client_welcome`) | `ClientAdd` | Client | — | client ID |
| Order placed (`order_placed`) | `AfterShoppingCartCheckout` | Client | `orderid` `ordernumber` `amount` `invoiceid` | order ID |
| Order accepted (`order_accepted`) | `AcceptOrder` | Client | `orderid` `ordernumber` `amount` | order ID |
| Invoice created (`invoice_created`) | `InvoiceCreated` (only if total > 0) | Client | `invoiceid` `invoicenum` `total` `duedate` `paymentmethod` | invoice ID |
| Payment received (`invoice_paid`) | `InvoicePaid` | Client | `invoiceid` `invoicenum` `total` `paymentmethod` | invoice ID |
| Invoice payment reminder (`invoice_reminder`) | `InvoicePaymentReminder` | Client | `invoiceid` `invoicenum` `total` `duedate` `remindertype` | invoice ID + type + date |
| Service activated (`service_created`) | `AfterModuleCreate` | Client | `serviceid` `productname` `domain` `username` `ip` | service ID + minute |
| Service suspended (`service_suspended`) | `AfterModuleSuspend` | Client | `serviceid` `productname` `domain` `reason` | service ID + minute |
| Service unsuspended (`service_unsuspended`) | `AfterModuleUnsuspend` | Client | `serviceid` `productname` `domain` | service ID + minute |
| Service terminated (`service_terminated`) | `AfterModuleTerminate` | Client | `serviceid` `productname` `domain` | service ID + minute |
| Domain registered (`domain_registered`) | `AfterRegistrarRegistration` | Client | `domain` `expirydate` | domain ID + date |
| Domain renewed (`domain_renewed`) | `AfterRegistrarRenewal` | Client | `domain` `expirydate` | domain ID + date |
| Domain expiry reminder (`domain_expiry`) | `DailyCronJob` | Client | `domain` `expirydate` `daysleft` | domain ID + expiry date + days |
| Support ticket opened (`ticket_opened`) | `TicketOpen`, `TicketOpenAdmin` | Client | `ticketid` `ticketno` `subject` `department` | ticket ID |
| Support ticket reply (`ticket_reply`) | `TicketAdminReply` | Client | `ticketid` `ticketno` `subject` `department` `status` | ticket ID + reply ID |
| Support ticket closed (`ticket_closed`) | `TicketClose` | Client | `ticketid` `ticketno` `subject` `department` | ticket ID + minute |
| Cancellation request (`cancellation`) | `CancellationRequest` | Client | `serviceid` `productname` `domain` `type` | service ID |
| Admin: new client (`admin_new_client`) | `ClientAdd` | Admin numbers | — | client ID |
| Admin: new order (`admin_new_order`) | `AfterShoppingCartCheckout` | Admin numbers | `orderid` `ordernumber` `amount` `invoiceid` | order ID |
| Admin: payment received (`admin_invoice_paid`) | `InvoicePaid` | Admin numbers | `invoiceid` `invoicenum` `total` `paymentmethod` | invoice ID |
| Admin: new ticket (`admin_ticket_opened`) | `TicketOpen` | Admin numbers | `ticketid` `ticketno` `subject` `department` `priority` | ticket ID |
| Admin: client replied (`admin_ticket_reply`) | `TicketUserReply` | Admin numbers | `ticketid` `ticketno` `subject` `department` | ticket ID + reply ID |
| Admin: cancellation request (`admin_cancellation`) | `CancellationRequest` | Admin numbers | `serviceid` `productname` `domain` `type` | service ID |

The module also adds a **"Send SMS (HOSTGROW SMS)"** link to the client summary page, using the `AdminAreaClientSummaryActionLinks` hook.

---

## Merge fields reference

### Available in every event (client details)

| Field | Value |
|---|---|
| `{firstname}` | Client first name |
| `{lastname}` | Client last name |
| `{fullname}` | First + last name |
| `{companyname}` | Client's company name |
| `{email}` | Client email |
| `{clientid}` | WHMCS client ID |
| `{credit}` | Client credit balance, e.g. `250.00` |
| `{company}` | Your company name (WHMCS → General Settings) |
| `{url}` | Your WHMCS System URL |

### Event fields

| Field | Value |
|---|---|
| `{invoiceid}` | Invoice ID |
| `{invoicenum}` | Invoice number (falls back to the ID when sequential numbering is off) |
| `{total}` | Invoice total, e.g. `1180.00` |
| `{duedate}` | Due date, `DD-MM-YYYY` |
| `{paymentmethod}` | Payment gateway display name |
| `{remindertype}` | `Reminder`, `First overdue`, `Second overdue` or `Third overdue` |
| `{orderid}` / `{ordernumber}` / `{amount}` | Order ID, order number, order amount |
| `{serviceid}` / `{productname}` / `{domain}` / `{username}` / `{ip}` | Service details |
| `{reason}` | Suspension reason |
| `{type}` | Cancellation type (`Immediate` / `End of Billing Period`) |
| `{expirydate}` / `{daysleft}` | Domain expiry date (`DD-MM-YYYY`) and days left |
| `{ticketid}` / `{ticketno}` / `{subject}` / `{department}` / `{status}` / `{priority}` | Ticket details (`ticketno` is the masked number such as `ABC-123456`) |

Passwords are deliberately **not** available as merge fields. Service passwords should not travel by SMS.

---

## How values are made to fit DLT variables

The module reads the variable tags of the chosen template and adjusts each value before sending:

| Tag | What the module does | Example |
|---|---|---|
| `{#var#}` | Removes HTML and extra spaces, cuts to 30 characters. Empty → `-` | `Ramesh Kumar Gupta and Sons Pvt Ltd` → first 30 characters |
| `{#numeric#}` / `{#number#}` | Rounds decimals, keeps digits only. Empty → `0` | `1180.00` → `1180` |
| `{#alphanumeric#}` | Keeps letters, digits and spaces, cuts to 40 characters. Empty → `NA` | `INV-2026/055` → `INV2026055` |
| others | Trims, cuts to 200 characters | — |

So a value never makes the panel reject the SMS for a wrong length or type. Pick templates whose variable types suit the data: use `{#numeric#}` for amounts and `{#var#}` for names and invoice numbers.

---

## Mobile numbers

- **Client numbers** come from the **Phone Number** field of the client profile.
- These formats all work: `+91.9876543210`, `+91 98765 43210`, `09876543210`, `9876543210`, `919876543210`.
- Only valid **Indian mobile numbers** (10 digits starting with 6, 7, 8 or 9) are used. For any other number, the SMS is **skipped** and the log says *"No valid Indian mobile number on the client profile"*.
- A 10-digit number on a client whose country is not India is not treated as Indian.

---

## Admin alerts

Events named **"Admin: …"** go to every number in **Admin mobile numbers**. Each number gets its own SMS and its own log row. Invalid numbers are ignored.

---

## Domain expiry reminders

- The reminder runs on the WHMCS **daily cron** (`DailyCronJob` hook).
- For every value in **Domain expiry reminder days** (default `30,7,1`), active domains that expire exactly that many days from today get one SMS.
- `{daysleft}` holds the number of days.
- Make sure the WHMCS cron runs every day. You can check this under *Utilities → Automation Status*.

---

## Client opt-out

1. Create a client custom field: **System Settings → Custom Client Fields**, type **Tick Box**, name it e.g. `No SMS`. Tick *Show on Order Form* / *Admin only* as you like.
2. Enter the same name in the **Client opt-out field** setting.
3. Clients with the box ticked get **no client SMS**. The log shows *"Client turned SMS off"*. Admin alerts are not affected.

---

## Sending SMS by hand

**Addons → HOSTGROW SMS → Send SMS**

- **One client:** open the client's summary page and click **Send SMS (HOSTGROW SMS)**. The client is pre-selected and merge fields are filled from their profile.
- **Any numbers:** type numbers separated by commas or new lines.
- **All active clients:** tick *Also send to all Active clients* (up to 1,000 per send).
- Choose the Sender ID and template, then fill the variables. Merge fields work for clients. For plain numbers, client fields are left empty.
- Repeated numbers are sent only once.
- **Promotional** templates follow the TRAI time window. Outside 10 AM – 9 PM, the panel holds them and sends them when the window opens.

---

## SMS log

**Addons → HOSTGROW SMS → SMS log**

Every attempt is logged with:

- time and event
- client (linked to the client page) and mobile number
- template ID
- status: **sent**, **failed** or **skipped**
- details: for **sent**, the values that were filled in and the panel **message ID**; for **failed** or **skipped**, the reason

You can search by mobile number, client ID or text, filter by status, and page through 50 rows at a time. Rows older than **Keep SMS log (days)** are removed by the daily cron.

For delivery status (delivered or undelivered), open the **SMS log in your HOSTGROW SMS panel** and search for the message ID.

---

## No duplicate SMS

Every send carries a `client_reference` such as:

```
whmcs-invoice_paid-55
whmcs-invoice_reminder-55-firstoverdue-20270105
whmcs-admin_new_order-812-a1
```

If the same reference is sent again, the HOSTGROW SMS panel returns the **original message** and does **not** send or charge again. This protects you when WHMCS re-runs a hook, an admin presses a button twice, or an invoice is marked paid more than once.

---

## Admin screens

| Tab | What it shows |
|---|---|
| **Dashboard** | Panel connection, wallet balance, SMS sent, failed and skipped today, how many events are on, latest 10 SMS |
| **SMS events** | All 23 events with on/off, Sender ID, template, variable boxes and merge-field chips |
| **Send SMS** | Manual send to a client, to numbers, or to all active clients |
| **SMS log** | Full searchable history |
| **Help** | Short setup steps |

---

## HOSTGROW SMS API used

All calls use `Authorization: Bearer <API key>` over HTTPS with JSON.

| Purpose | Method and path |
|---|---|
| Wallet balance (Dashboard) | `GET /api/v1/sms/balance/` |
| Approved Sender IDs and templates | `GET /api/v1/dlt/` |
| Send one SMS | `POST /api/v1/sms/send/` |

Example request the module sends:

```http
POST /api/v1/sms/send/ HTTP/1.1
Host: sms.hostgrow.in
Authorization: Bearer hg_live_YOUR_API_KEY
Content-Type: application/json

{
  "mobile": "919876543210",
  "sender_id": "HGSMSX",
  "dlt_template_id": "1107000000000001",
  "variables": ["Ramesh", "INV-2026-055", "1180", "05-01-2027"],
  "client_reference": "whmcs-invoice_created-55"
}
```

Reply:

```json
{
  "status": "success",
  "message": "SMS request accepted",
  "message_id": "HG261227181933GY3DZD5T",
  "segments": 1,
  "encoding": "gsm",
  "credits_reserved": "0.2500",
  "currency": "INR",
  "sms_status": "queued"
}
```

The panel's public API documentation is at `https://<your-panel>/api-docs/`.

---

## Database tables

The tables are created on activation and kept on deactivation.

**`mod_hostgrowsms_events`**: one row per event.

| Column | Type | Meaning |
|---|---|---|
| `event` | varchar(40), primary key | Event key, e.g. `invoice_paid` |
| `enabled` | boolean | On / off |
| `sender` | varchar(11) | Sender ID; empty = default |
| `template_id` | varchar(30) | DLT template ID |
| `template_text` | text | Template text (used to read the variable types) |
| `vars` | text (JSON) | Variable values with merge fields, in order |

**`mod_hostgrowsms_log`**: one row per SMS attempt.

| Column | Meaning |
|---|---|
| `id`, `created_at` | Row ID and time |
| `event` | Event key or `manual` |
| `client_id` | WHMCS client ID (0 for plain numbers and admin alerts) |
| `mobile` | Number used (`91XXXXXXXXXX`) |
| `template_id` | DLT template ID |
| `message_id` | Panel message ID (sent only) |
| `status` | `sent` / `failed` / `skipped` |
| `info` | Values sent, or the reason |
| `reference` | `client_reference` used |

Settings such as the panel address and API key are stored by WHMCS in `tbladdonmodules` (module `hostgrowsms`).

---

## File structure

```
modules/addons/hostgrowsms/
├── hostgrowsms.php     # Module config, activate/deactivate, admin pages (Dashboard, SMS events, Send SMS, SMS log, Help)
├── hooks.php           # WHMCS hooks for all events + daily cron + client summary link
├── whmcs.json          # Module metadata
└── lib/
    ├── Api.php         # HOSTGROW SMS REST API client (cURL)
    ├── Events.php      # List of events and their merge fields
    └── Notifier.php    # Reads WHMCS data, fills and fits variables, sends, logs
```

---

## Security and privacy

- **CSRF protection** on every admin form (WHMCS token).
- **Admin-only:** the pages are available only to the admin roles ticked under *Access Control*.
- **Output escaping:** everything shown in the admin pages is HTML-escaped.
- **HTTPS with certificate checks** (`CURLOPT_SSL_VERIFYPEER`) for every API call, with an 8-second connect timeout and a 15–20 second request timeout.
- **No passwords in SMS:** service passwords are not offered as merge fields.
- **Fail-safe:** every hook is wrapped in error handling. A panel outage only creates a *failed* log row and never breaks invoices, orders or tickets.
- **Minimal data:** only the mobile number, the template ID and the filled-in variable values go to the panel.
- **Key safety:** keep your API key private. If it leaks, revoke it in the panel (Developer → API keys) and paste a new one into the module.

---

## Troubleshooting

Look at **SMS log → Details** first. It shows the panel's exact reason.

| Message / code | Meaning | Fix |
|---|---|---|
| *Panel address or API key is missing* | Settings not filled | Configure the module |
| *Could not reach the SMS panel* | Network, DNS or firewall problem, or an SSL error | Check outgoing HTTPS from the WHMCS server and the panel address |
| `Invalid API key.` / *Malformed API key* | Wrong or revoked key | Create a new key and paste it again |
| *IP … is not allowed for this key* | The key is IP-restricted | Add the WHMCS server IP to the key |
| `invalid_template` / `template_not_approved` | Template not on this account or not approved | Approve it in Panel → DLT, then choose it again |
| `sender_not_approved` / `invalid_sender` | Sender ID not approved or not linked to the template | Link the header to the template in the panel |
| `invalid_variables` | Wrong number or type of values | Open the event and fill every variable box |
| `template_mismatch` / `dlt_mismatch` | Text does not match the approved template | Re-select the template so its text is refreshed |
| `cta_not_whitelisted` | A domain or link in the SMS is not whitelisted | Add it under Panel → DLT → CTA whitelist |
| `insufficient_balance` | Wallet is empty | Add credits in the panel |
| `recipient_opted_out` / `recipient_suppressed` | The number opted out in the panel | Promotional only, expected |
| `account_inactive` / `subscription_required` | Panel account problem | Contact HOSTGROW SMS support |
| *No valid Indian mobile number on the client profile* | Phone empty or not Indian | Fix the client's phone number |
| *Client turned SMS off* | Opt-out field is ticked | Expected |
| *No Sender ID chosen* | No default and no per-event Sender ID | Set *Default Sender ID* |
| Nothing in the log at all | Event is off, has no template, or the module is inactive | Switch the event on and choose a template |
| Domain expiry reminders not going | WHMCS cron not running daily | Check *Utilities → Automation Status* |

---

## Upgrading, deactivating and removing

- **Upgrade:** replace the files in `modules/addons/hostgrowsms/`. WHMCS runs the upgrade step automatically when the version changes, and your settings and log are kept.
- **Deactivate:** System Settings → Addon Modules → *Deactivate*. Hooks stop, and the tables and settings stay.
- **Remove completely:** deactivate, delete the folder, then (optional) drop the tables:

  ```sql
  DROP TABLE mod_hostgrowsms_events;
  DROP TABLE mod_hostgrowsms_log;
  ```

---

## FAQ

**Can I send free text without a DLT template?**
No. Indian operators block business SMS that doesn't match an approved template. The module always sends a template ID plus values.

**Do I need a different template for every event?**
It is recommended. One template can be used for several events if its wording fits all of them.

**Are international numbers supported?**
Not yet. The HOSTGROW SMS panel sends to Indian numbers only.

**Will a client get two SMS if WHMCS runs a hook twice?**
No. See [No duplicate SMS](#no-duplicate-sms).

**Where do I see whether the SMS was delivered?**
In your HOSTGROW SMS panel's SMS log. Use the message ID shown in the module log.

**Does it slow down WHMCS?**
Each SMS is one short HTTPS call, and admin alerts make one call per number. Calls time out quickly, and a failure is only logged.

**Is OTP / two-factor login supported?**
Not in version 1.0. This module is for notifications.

---

## Changelog

### 1.0.0
- First release: 23 events (17 client, 6 admin), DLT template picker, merge fields, DLT value fitting, duplicate protection, admin alerts, domain expiry reminders, client opt-out, manual send, client summary link, SMS log with retention.

---

## Support

- Website: [sms.hostgrow.in](https://sms.hostgrow.in)
- Email: support@sms.hostgrow.in
- Phone / WhatsApp: +91 79054 45686
- Bugs and feature requests: open an issue in this repository. Include your WHMCS and PHP versions and the *Details* text from the SMS log (hide phone numbers and keys).

---

## License

This module is released under the [MIT License](LICENSE). You may use, copy, modify and redistribute it, including commercially, as long as the copyright notice is kept. SMS sending itself requires a HOSTGROW SMS account and is billed per SMS from your wallet.
