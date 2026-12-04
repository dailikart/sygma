# Multi-company (SaaS) mode and the owner control panel

One copy of the ERP serves many solar companies. Each company:

- opens the ERP at **its own address**, e.g. `https://sunpower.sygmasolar.in/`
  (or its own domain, e.g. `https://erp.sunpower.com/`);
- has **its own data**: its own tables in the database (`t_sunpower_leads`,
  `t_sunpower_invoices`, …) and its own upload folder (`writable/uploads/tenants/sunpower/`);
- has its own users, roles, settings, logo, modules and plan.

You manage all companies in the **owner control panel** at your own address,
e.g. `https://admin.sygmasolar.in/owner`.

Without `saas.enabled` the ERP works as a single company, exactly as before.
The current demo (`sygma.instivision.com/erp`) stays a single-company install.

## What the owner panel does

| Screen | What you can do |
|---|---|
| **Companies** | All companies with status, plan, paid-until date and last use. Counters for active, trial, expiring in 15 days, expired, suspended. Search. |
| **New company** | Name, code, web address, contact, GSTIN, state, plan, paid-until date, maximum users, modules, first Super Admin email and password. Creates all the company's tables in a few seconds. |
| **Company page** | Change details, address, plan, status (active / trial / suspended with your message), paid-until date, maximum users, modules and options. See usage (users, leads, customers, quotations, invoices, projects, sales), database status and history. |
| **Open as Super Admin** | Opens that company's ERP signed in as its Super Admin, for support. The link works once, for 2 minutes, and is recorded in the company's User Log. |
| **Super Admin login** | Set a new email / password when a client is locked out. |
| **Database updates** | For one company, or **Database updates for all** after each new version. |
| **Delete company** | Only when suspended, and you type its code. Removes all its tables and files. |
| **Activity** | Every owner sign-in, company created / changed / deleted, support login, update. |
| **Owner logins** | Change your password; add a partner who may use the panel. |

What the company sees:

- **Suspended**: a page "Account on hold" with your message, instead of the ERP.
- **After the paid-until date**: "Subscription ended … your data is safe".
- **10 days before the end**: a reminder at the top of the ERP for their administrators.
- **User limit reached**: they cannot add or re-activate a user ("Your plan allows N active users").
- Modules you switched off are not in their menu; their own Super Admin cannot switch them on.

## Setting it up on Hostinger (once)

Example names: main domain `sygmasolar.in`, owner panel `admin.sygmasolar.in`,
companies `<code>.sygmasolar.in`.

1. **Domain**: add `sygmasolar.in` to your Hostinger plan.
2. **Files**: deploy this repository with Git to the domain's `public_html`, as you did for
   the demo. Upload `vendor/` into `public_html/erp/` (or run `composer install --no-dev` there).
3. **Database**: hPanel → Databases → create a **new, empty** MySQL database and user
   (for example `u123_saas`). Do not reuse the demo database. You do not import anything:
   the ERP creates the tables itself.
4. **Wildcard sub-domain** (once): hPanel → Domains → Sub-domains → create `*` (shown as
   `*.sygmasolar.in`) with **custom folder** `public_html/erp`. This one entry serves the owner
   panel (`admin.sygmasolar.in`) and every company (`sunpower.sygmasolar.in`, …), so you never
   add sub-domains again. Then hPanel → Security → SSL: install SSL for `*.sygmasolar.in`
   (wildcard certificate). Open `https://admin.sygmasolar.in` once to check the padlock.
   A sub-domain that has no company shows "Company not found".
5. **Settings (one time, no file editing)**: open **`https://admin.sygmasolar.in/setup.php`** and fill the form:
   your domain, the database name / user / password from step 3, your owner email and password
   (and optionally the email mailbox for sending). Click **Save settings**. The page writes the
   `.env` file for you, with a new encryption key and only a hash of your password, and then
   switches itself off. (If you prefer, you can still write `.env` by hand; see the example below.)
6. Open **`https://admin.sygmasolar.in/owner`** and sign in with that email and password.
   You never edit `.env` again: every company is added in the owner panel.

   <details><summary>Writing .env by hand instead (optional)</summary>

   ```ini
   CI_ENVIRONMENT = production
   app.baseURL = 'https://admin.sygmasolar.in/'
   app.forceGlobalSecureRequests = true
   encryption.key = hex2bin:PUT_64_HEX_CHARS_HERE
   database.default.hostname = localhost
   database.default.database = u123_saas
   database.default.username = u123_saas
   database.default.password = 'the-database-password'
   database.default.DBDriver = MySQLi
   saas.enabled       = true
   saas.ownerHosts    = 'admin.sygmasolar.in'
   saas.baseDomain    = 'sygmasolar.in'
   saas.ownerEmail    = 'you@example.com'
   saas.ownerPassword = 'Choose-A-Long-Password'   # remove after the first sign-in
   ```
   </details>
7. **Cron jobs** (hPanel → Advanced → Cron Jobs). Each runs for every active company:
   - every minute: `/usr/bin/php /home/u123/domains/sygmasolar.in/public_html/erp/spark saas:run "queue:work emails --stop-when-empty"`
   - every minute: `/usr/bin/php /home/u123/domains/sygmasolar.in/public_html/erp/spark saas:run "queue:work whatsapp --stop-when-empty"`
   - daily 08:00: `/usr/bin/php /home/u123/domains/sygmasolar.in/public_html/erp/spark saas:run "amc:remind"`
   - daily 09:00: `/usr/bin/php /home/u123/domains/sygmasolar.in/public_html/erp/spark saas:remind` (renewal reminders)
   - daily 09:30: `/usr/bin/php /home/u123/domains/sygmasolar.in/public_html/erp/spark saas:run "payments:remind"` (customers' payment reminders, every company)
   - every 10 minutes (if any company uses IndiaMART): `/usr/bin/php /home/u123/domains/sygmasolar.in/public_html/erp/spark saas:run "indiamart:pull"`

## Onboarding a client

1. Owner panel → **New company**: name, code (e.g. `sunpower`; the address fills itself),
   contact, GSTIN, state, plan, paid-until date, maximum users, modules, and the client's
   Super Admin email + password (**Generate** makes one).
2. **Create company**. The address works at once (wildcard sub-domain); nothing to do in hPanel. Then **Open login page** to check it, or **Open as Super Admin** to fill
   their settings (logo, bank, quotation terms, users) with them.
3. Send the client: the address, the Super Admin email and password. They change the password
   in their profile and add their own staff in Administration → Users.

**Client's own domain** (e.g. `erp.sunpower.com`): the client points it to your Hostinger
server (A record / CNAME as hPanel shows), you add it in hPanel pointing to `public_html/erp`,
and enter it as **Second address** on the company page.


Choose the **Plan** (Basic / Business / Pro) on the company form: the modules and the user
limit are set for you; change single modules if a client needs something extra. See
[MODULES.md](MODULES.md#plans-multi-company) for what each plan includes.

## Demo company (for showing clients)

1. Owner panel → open (or create) the company you use for demos, e.g. code `demo`.
2. Tick **Demo company** and save. The sample data is loaded into that company only: leads,
   quotations, invoices, projects at every stage, stock, purchases, AMC, payroll, photos.
3. Sign in at `https://demo.sygmasolarsuite.com` with the company's Super Admin login. The sample
   logins (ravi@…, store1@…, acct1@… — listed on the company page) use the same password.
4. Every night (on the first visit after midnight) the demo goes back to the sample data, with all
   dates moved to today. **Reset demo data now** on the company page does it at once.
   Optional cron for a fixed time: `/usr/bin/php …/erp/spark saas:demo-reset` (e.g. daily 02:00).

Inside the demo, users, roles and settings are view-only so the demo keeps working for the team.
Only companies ticked as **Demo company** are ever reset; every statement of the reset is checked
to touch only that company's own tables (`t_demo_*`) and its own upload folder.

## Leads: your own sales (owner panel → Leads)

Solar companies who are interested in Sygma Solar Suite, kept in the owner tables (never inside a client company).

| Where leads come from | How |
|---|---|
| **Facebook / Instagram Lead Ads** | Leads → **Meta ads setup**: copy the Callback URL (`https://admin.<your-domain>/owner/webhooks/meta`) and Verify token into your Meta app's Webhooks (Page → `leadgen`), paste the App secret and a long-lived Page access token. Each ad form filled arrives within seconds with the ad / campaign name. |
| **Website** "Book a demo" / "Call me back" | Added by themselves (also still emailed and saved to `sygma-requests/requests.csv`). |
| **Phone, WhatsApp, referral, IndiaMART, event** | **New lead**. |

The same phone or email as an open lead is not added twice: the enquiry is added to that lead's history.

Stages: **New → Contacted → Demo scheduled → Demo given → Quotation sent → Negotiation → Won** (or **Lost**, with a reason).

- **Follow-ups**: every lead has a next follow-up date; the red counter in the menu shows follow-ups due today or earlier. "Add follow-up" (call / WhatsApp / email / meeting) records what was discussed and the next date.
- **Demo**: set the demo date and time (stage becomes Demo scheduled); press **Demo given** after it.
- **Quotation**: plan, users, yearly amount, valid until and notes; **Quotation sent** records the date.
- **Won – create company**: opens New company filled from the lead (name, code, address, contact, plan, users, quoted amount in notes).
  When the company is created, the lead becomes **Won** and links to it. A lead is marked Won only this way.

## Quotations to leads (owner panel → Quotations)

1. **Business details** (once): your business name, address, state, GSTIN, phone, email, bank / UPI,
   GST % and default terms. They print on every quotation and invoice.
2. Open a lead → **New quotation**: it is filled from the lead. Enter the **one-time setup fee**, the
   **yearly subscription / AMC**, users, any extra lines, valid-until date and terms. Save.
   Number `SQ/2026-27/0001`; GST is CGST + SGST for your own state, IGST for other states.
3. **Send on WhatsApp** (opens WhatsApp with the message and the customer link) or **Email with PDF**.
   The lead moves to *Quotation sent* with a follow-up in 2 days.
4. The customer opens the link (no login): sees the quotation, downloads the PDF and can press **I accept**.
   You see "opened" and "accepted" on the quotation and in the lead's history; the lead moves to *Negotiation*.
   (Accepted by phone? Press **Accepted (by phone)**.)
5. **Create the company**: the company form is filled from the lead and the accepted quotation
   (plan, users, renewal amount, paid until one year from today). The lead becomes **Won**.

## Subscriptions and renewals (owner panel → Renewals)

- Each company has a **renewal amount** (before GST) and a **billing period** (yearly by default) on its page.
- **Renewals** lists companies due in 30 days / expired, the value due, what was received this month and this
  financial year, with WhatsApp and email reminder buttons.
- **Record a payment** on the company page (Subscription & payments): renewal, setup fee or other; GST is added,
  an invoice `SI/2026-27/0001` (PDF) is made and can be emailed. A renewal moves the **paid-until date** forward
  by the billing period (from the old date, so early payment is not lost). The latest payment can be deleted
  (the date moves back).
- **Automatic reminders** to the company email 30, 15, 7, 3 and 1 days before the paid-until date, on the day, and
  3 and 7 days after, plus one summary email a day to you. They go out on your first visit to the owner panel each
  day, or with a daily cron: `/usr/bin/php …/erp/spark saas:remind`.
- The client's administrators see a reminder inside their ERP from 30 days before, with the amount, your phone
  and payment details. After the date the company sees "Subscription ended" until you record the payment.
- Emails use the mailbox set in **Business details → Email sending (SMTP)** (server, port, mailbox, password,
  stored encrypted; **Send test** checks it), or else the one in `.env` (`email.*`).

## Login details to a new client

When you create a company, **Email the login details to the client** (ticked by default) sends the web address,
the company code (for `sygmasolarsuite.com/login.html`), the Super Admin email and password to the Super Admin email
and the company email. On the company page, **Super Admin login → Set login** can email a new login the same way.

## Connect Facebook (client companies' lead ads)

One Meta app (yours, e.g. "Sygma Leads") serves you and every client company.

**Once, in the owner panel → Leads → Meta ads setup:** App ID, App secret (and optionally a Facebook Login for
Business configuration ID). Copy the **Valid OAuth Redirect URI** shown there
(`https://admin.<domain>/owner/meta/callback`) into the Meta app: Facebook Login for Business → Settings.
The app's webhook (Page → `leadgen`) points to `https://admin.<domain>/owner/webhooks/meta`.

**Client:** Settings → Facebook / Instagram Lead Ads → **Connect Facebook** → Facebook login → tick their Page →
done. Sygma stores the Page token (encrypted) and subscribes the Page; each new lead of that Page goes into that
company's Leads (source Facebook / Instagram) with the form answers. A Page can belong to one company only;
**Disconnect** stops it. You see every connected Page and its company in Meta ads setup.

Until Meta approves the app (App Review: Advanced Access for `leads_retrieval`, `pages_show_list`,
`pages_read_engagement`, `pages_manage_metadata`, `pages_manage_ads`, `business_management`), only people with a
role on the app (App roles → Administrators / Testers) can connect.

## WhatsApp Cloud API (companies' own numbers)

One Meta app serves every company. In the Meta app add the **WhatsApp** use case and, under WhatsApp →
Configuration, the same Callback URL / Verify token as for lead ads, subscribed to the field **messages**.
In the owner panel (Leads → Meta ads setup) save a **System user access token** of your business
(`whatsapp_business_messaging`, `whatsapp_business_management`).

A company (e.g. KL Solar Tech) adds its number and a payment method in **its own** WhatsApp Manager (Meta bills
it directly), shares the WhatsApp account with your business as partner, and enters the Phone number ID and
WhatsApp Business Account ID in Sygma → Settings → WhatsApp Cloud API (Meta) → **Connect WhatsApp**. Messages
to that number are filed in that company only (by phone number ID): Marketing → WhatsApp Inbox, new leads,
auto-replies (Settings → WhatsApp auto-replies). All WhatsApp templates the company sends then go from its number.

## After each new version

Merge to main (Git deploy updates the files) → owner panel → **Database updates for all**.
Take a database backup first (hPanel → Databases → phpMyAdmin → Export, or Hostinger backups).

## Command line (optional, needs SSH)

```bash
php spark saas:list
```

```bash
php spark saas:create --code=sunpower --name="Sun Power" --domain=sunpower.sygmasolar.in --admin-email=boss@sunpower.com --admin-password='Strong#Pass1' --off=amc,design --expires=2027-03-31 --max-users=10
```

```bash
php spark saas:migrate
```

```bash
php spark saas:run "amc:remind" --company=sunpower
```

```bash
php spark saas:owner you@example.com 'New-Long-Password' "Your Name"
```

In multi-company mode, company commands (`migrate`, `amc:remind`, `queue:work`, …) must go
through `saas:run` / `saas:migrate`; run directly they are refused, so no tables are ever
created without a company prefix.

## How companies are kept apart

- The company is chosen from the web address before anything reads the database; an unknown
  address gets "Company not found".
- Every table of a company has its prefix. The database holds no app table without a prefix,
  so a query that forgot it fails instead of reaching another company's data.
- Uploads, cache and the login session are per company; a session from one company is not
  accepted by another.
- Tests: `tests/e2e/full_flow.sh` runs all 449 business checks inside a company
  (`E2E_SAAS=1`), and `tests/e2e/saas_flow.sh` checks the owner panel and that two companies
  never see each other's data, files or logins.
