# Roadmap

Status as of **August 2026**. Last reconciled with `USSCOS_CRM_Vision.docx` in
July — see the note at the top of [Next up](#next-up).

The original blueprint (`Custom_BMS_Blueprint_InHouse.docx`, June 2026) laid out seven
phases over twelve months. Actual build order diverged — CRM and the sales document flow
came first, accounting was deliberately deferred, and several things were added that
weren't in the original plan.

---

## What USSCOS is, and is not

A stated decision rather than an emergent one, because without it the inventory module
will settle the question by accident.

There are three things USSCOS could become:

1. **The ERP itself** — it owns the general ledger
2. **An operating layer above the ERP** — QuickBooks keeps the books
3. **A business platform replacing portions of the ERP** — deliberate division of ownership

**The intent is (3).** Today it is (2) in practice, and it should move to (3) on purpose,
not drift into (1).

The dividing line is not features, it is **which system owns which record**:

| Record | Owner | Notes |
|---|---|---|
| Leads, opportunities, tasks | **USSCOS** | Never existed in QuickBooks |
| Quotes | **USSCOS** | |
| Sales orders, fulfillment, artwork | **USSCOS** | Including the Digital Job Binder |
| Products, categories, media, specs | **USSCOS** | Spreadsheet is the source of truth for content |
| Customers | **USSCOS** | Synced to QuickBooks for invoicing |
| Invoices and payments | **USSCOS** originates | Exported to QuickBooks, which records them financially |
| Inventory **quantity** | **USSCOS** | Once the inventory module lands |
| Inventory **valuation** | **Undecided** | See `ACCOUNTANT_QUESTIONS.md` §1a — blocks the inventory module |
| General ledger, trial balance, financial statements | **QuickBooks** | Unless the accountant says otherwise |
| AP, payroll, tax filing | **QuickBooks** | Not planned for USSCOS |

**Why not own the ledger.** It is the most regulated, least differentiated and highest-risk
part to rebuild, and it wins nothing competitively. The differentiation is entirely in the
operating layer — the job binder, distributor and customer portals, stencil artwork
workflow, tiered pricing. No off-the-shelf ERP does those for a paint and stencil
manufacturer, and that is the whole argument for building rather than buying. It does not
require the general ledger.

**The one open item is inventory valuation**, and it is genuinely load-bearing. Quantity is
operational and clearly ours. Value is a balance-sheet figure that drives COGS, so whoever
owns it is doing accounting. If both systems value stock independently they will diverge,
and the divergence lands on the balance sheet. This is why `ACCOUNTANT_QUESTIONS.md` §1a
must be answered **before** the inventory module is built, not after.

---

## Built

### Sales & CRM
- [x] Public lead capture forms (contact, paint quote, stencil quote with file upload)
- [x] Webhook lead intake with per-form routing and round-robin paint assignment
- [x] Leads with status workflow and conversion to customers
- [x] Opportunity pipeline board and detail page with stage control
- [x] Tasks linked polymorphically to any record
- [x] Quote builder, editor, and branded email; status cascades to lead and opportunity
- [x] Sales orders with status workflow, packing slips, payment collection
- [x] **Ship & Invoice** — tracking capture, invoice generation, order closeout
- [x] Invoices with receipt-vs-invoice email logic
- [x] Payments applied to specific invoices

### CRM depth — November 2026
Built in one pass on 24 Nov 2026. The theme: the system could say what it *held* but not
what anyone had *done*.

- [x] **Activity log, finally written to.** `activity_log` was created in migration 003 and
      nothing had ever inserted a row. Now records quote drafted/sent/converted, order
      shipped, invoice approved, payment received, lead created/status/owner/converted, and
      customer created/rep/type/credit-limit/deactivated — written through
      `App\Services\Activity`, which is static and never throws, both deliberately.
      Migration 126 added a party axis (`customer_id`, `lead_id`) so a timeline is one
      indexed read rather than a seven-way UNION. See [DATABASE.md](DATABASE.md).
- [x] **Logged calls, emails and meetings** on leads and opportunities. Previously the only
      writable field on a lead was the `notes` blob the website webhook also appends to.
- [x] **Opportunity next step and the nag** (migration 128) — open deals with no next step,
      a next step past its date, a passed close date, or nothing recorded for a fortnight,
      surfaced above the dashboard and the pipeline board. Nothing ever creates a task from
      an opportunity, so one with nothing planned raised no flag at all.
- [x] **Win/loss reporting with lost reasons** (migration 129). `lost_reason` had existed
      since the initial commit and never held a value — the board's "Lost" button posted the
      stage and nothing else. A loss now requires a reason, refused rather than defaulted.
- [x] **Duplicate check on lead → customer**, with the option to attach the lead to the
      customer that already exists rather than only warning. Hand-entry had warned since it
      was built; the convert path had no check at all.
- [x] **Which site a web lead came from** (migration 127). Both public sites wrote
      `source='web'` with nothing recording which. Not backfilled — see
      [HANDOFF_WEBSITE.md](HANDOFF_WEBSITE.md).
- [x] **Email into the CRM via a BCC mailbox** (migration 130) — matched to a customer or
      lead by address, or by company domain with free-mail providers excluded; unmatched
      mail queues rather than disappearing. See [EMAIL_INTAKE.md](EMAIL_INTAKE.md).

> **Six pre-existing faults were found by testing this**, two of them destroying data on
> save and both live since the initial commit of 3 Aug 2026: editing a lead threw a 500 on
> every save, and saving an opportunity silently unlinked it from its account. Both had the
> same cause — one parameter map serving two statements with different columns. Also fixed:
> the Move Stage panel was hidden on closed deals, so a loss could never be given a reason
> after the fact; the dashboard feed printed every description twice, linked every reference
> to `#`, and its "View all activity" pointed at a route that has never existed.

### Fulfillment, the job binder, proof approval and undelivered mail — 3 December 2026

One day's work, in two halves. The morning was the shop floor: what a scan is actually
allowed to mean. The afternoon was paperwork: where a file lives, who can see it, and
how a customer says yes to a drawing.

**The shop floor**

- [x] **The pallet scan moves the stock.** On freight and customer pick-up there is no
      pick area — the scan *is* the pick, so `qty_picked` and `qty_packed` are written
      together and pack status is judged against `qty_ordered`, never against picked,
      which was tautological and always true. The movement is made against the sales
      order and reassigned to the invoice when one is raised.
      > **This had never once worked.** `inventory_transactions.reference_type` had no
      > `sales_order` value and MySQL runs STRICT_TRANS_TABLES, so every scan since
      > deploy was refused with "Data truncated" in the log and nothing on screen. Found
      > by checking foreign keys, not by a test: the tests assert against a ledger stub,
      > which has no enum. Migration 156.
- [x] **Cancelling or deleting an order puts the goods back.** Both used to leave stock
      standing as gone. An order with anything shipped now refuses to be deleted and says
      to cancel it or raise a credit memo instead.
- [x] **The customer pick-up counter.** One screen for the moment at Hannah's desk: what
      is in the collection area, what is owed, who is taking it, and one button that
      invoices it and opens the receipt to print. Plus **"Not collecting — put it back"**,
      which returns the stock with nothing to scan. Who collected and when is recorded
      (migration 155) and prints on the receipt beside the signature line.
- [x] **The shipping queue chases collections.** An age tag on every pulled pick-up, and
      a banner naming the ones that have been standing two days or more. Nobody was
      chasing them, because nothing was.
- [x] **Payment types: ten, not thirty-two**, with one field instead of terms-and-method.

**The job binder**

- [x] **Drag and drop** on artwork and on the binder's documents, which takes several
      files at once and names every one it took. Progressive enhancement — the real file
      input is still what uploads.
- [x] **Job notes and the QA checklist removed.** Both were built for a shop that mixes
      to order and inspects before shipping. USSC does neither: *"We don't mix colors. We
      just sell premade colors that we produce."* QA is conditional rather than deleted,
      so one check added under Admin brings it back; job notes are gone.
- [x] **Quotes hold files too.** A proof usually arrives with the enquiry, before anybody
      has accepted anything — so `job_artwork` and `job_documents` now hang off a quote
      *or* an order, with a CHECK enforcing exactly one owner (migration 157). On
      conversion the rows **move** to the order, approval trail intact, and the files
      themselves stay where they are. The artwork and document sections are shared
      partials, one copy, used by both pages.
- [x] **The paperclip.** A Files column saying which jobs have something on them, on the
      Sales Orders, Invoices and Quotes lists and on the matching tabs of the customer
      record. An invoice shows its order's files; a quote shows its own, or its converted
      order's.
- [x] **A Files tab on the customer**, listing only the jobs with something and naming
      the files, with **no 50-row cap** — the old stencil job at a customer who orders
      monthly is exactly the one that falls off a recent-50 list. Built for the question
      *"they ordered stencils a few years ago and can't remember the size"*.

**Online proof approval — phase 1**

- [x] **The customer approves from a link, with no login.** One link per quote, emailed;
      they open it on a phone, see the drawing and the quote's prices, download or print
      it, and either approve it or say what needs changing — a reason being required,
      because a blank rejection is the phone call this abolishes. Migration 158,
      `/proof/{token}` outside the staff auth group.
      - Approving is **not** ordering: the rep still presses Convert. A second click on a
        link must not become an order nobody placed.
      - A superseded drawing cannot be approved, checked again at submit rather than
        trusted from the form. That is the one failure that produces a wrong stencil with
        a clean-looking approval on it.
      - What is recorded says only what is known: the address it was sent to, the name
        they typed, the time, the IP. `decided_by` stays null — nobody at USSC is
        credited with a decision they did not make.
      - The answer goes to `quotes.created_by` and nobody else.
      - The quote page shows the link, whether it has been **opened**, and what came back.
      Designed and decided in [PROOF_APPROVAL.md](PROOF_APPROVAL.md).

**Online proof approval — phase 2, and knowing whether the email arrived**

- [x] **`/proofs`, the chase list.** Every live proof link in three buckets: **did not
      arrive**, **never opened**, **opened but no answer**, then answered. The two waiting
      buckets are ordered oldest first, because that is the order you ring people in. It
      scopes itself to the quotes a person wrote for roles that see only their own work.
- [x] **A printable approval sheet** for each answer, linked from the quote. The live link
      **cannot** be the record of what was agreed — it always shows the current drawing, so
      a later revision silently changes what it shows. The sheet names one revision and
      freezes it, and states in plain words that it proves possession of a mailbox and not
      a signature.
- [x] **`/webhook/smtp2go` and `email_events`** (migration 159). *"Never opened"* covered
      two situations needing opposite responses — a customer who has not got to it, and an
      email that never arrived. The provider knew within seconds and nobody had asked.
      Recorded for **all** outbound mail, not just proofs.
      - SMTP2GO **signs nothing** — no HMAC, no signature header, checked against their
        developer documentation rather than assumed. Writing verification against an
        invented scheme would have looked right and protected nothing. The protection is a
        bearer token configured on their side, and unlike `/webhook/lead` this endpoint
        **fails closed**.
      - Their body format is a dropdown on their side, a batch is undocumented either way,
        and no sample payload is published — so the intake trusts none of it and keeps the
        raw body beside every row.
      - Set up on the SMTP2GO account (login `info@stencilsplus.com`) and **scoped to the
        `usscos` sending key**, not the two websites' keys. Tested from their end: all four
        events returned 200 and parsed first time.
- [x] **`/admin/email-failures` — "Undelivered mail".** The whole-account view, for owners,
      admins and the bookkeeper. Addresses first and messages second, because one address
      failing ten times is one thing to fix and not ten things to read. Each address names
      the login, customer or lead it belongs to.
      Written up in [EMAIL_EVENTS.md](EMAIL_EVENTS.md).

> **It found something the day it was built.** `hpi@usscproducts.com` — Herman Irani, the
> **owner of the company** — hard-bounced on 26 Nov and is suppressed at SMTP2GO. Every
> message USSCOS has sent him since was rejected at submission, including two lead
> notifications on 30 Nov that nobody saw and nothing reported. `chip@usscproducts.com`
> receives the same mail from the same sender over the same route without trouble, which
> puts the cause on his mailbox rather than on DNS or the tenant — characteristically a
> delivery restriction requiring authenticated senders, which refuses SMTP2GO while
> internal Outlook mail arrives untouched. **That is why nobody noticed.**
>
> For Shane, and then the suppression cleared at SMTP2GO in that order — see
> [MICROSOFT_365.md](MICROSOFT_365.md).

> **Proven end to end on real data, 3 Dec 2026:** a proof emailed to two addresses,
> opened and approved on a phone, the approval mailed back to the person who wrote the
> quote, the lead converted to a customer, the quote converted to **SO #90044** — and the
> approved artwork arriving on that order with its trail intact.
>
> **Still open from this work:** DKIM for usscproducts.com, deliberately deferred to the
> Microsoft 365 build. See [MICROSOFT_365.md](MICROSOFT_365.md).
>
> Tests grew from 69 assertions across 4 files to 317 across 12 — eight new files
> (pallet loading, pallet stock, the quote binder, proof approval, email events,
> mail reachability, the login throttle, two-factor), covering the faults above that
> no test had caught.

### Products & data
- [x] Product page with image gallery and document library (SDS/TDS/flyers)
- [x] ~100 product fields covering EDI, Amazon, GS1, packaging, compliance, specs
- [x] Product master importer (idempotent upsert, dry-run first)
- [x] Vendors, purchase orders, raw materials
- [x] Inventory transactions

### Platform
- [x] Custom MVC framework, session auth, nine roles
- [x] Admin area — users, departments, company defaults, lookups, lead routing
- [x] Role-aware dashboard
- [x] USSCOS moved to its own subdomain, separated from the public website
- [x] Transactional mail through the SMTP2GO API. Mailgun was removed 2026-11-24 (dead
      account), and with it ~80 lines of hand-rolled SMTP client that nothing ever called
      and four `MAIL_*` settings that configured nothing

### Reps, access and reporting — August 2026
- [x] `sales_reps` as its own entity, imported and corrected against the QuickBooks Rep list
- [x] Rep credentials entered directly on the rep form (no linked-login dropdown)
- [x] Access scoping — reps and distributors see only their own customers' invoices and
      sales orders, enforced in repositories so a guessed URL can't bypass it
- [x] `invoices.processed_by` imported from QuickBooks, and **Sales by Employee** built on it
- [x] Date-range periods on the sales reports, defaulting to year to date
      (`App\Services\ReportPeriod`, reusable by the remaining accounting reports)
- [x] Customer creation with duplicate flagging — unscoped search, redacted results, so a
      rep is stopped from re-adding a company they cannot see
- [x] Deactivate everywhere, and delete only where nothing references the row, across all
      eight admin lists
- [x] My Profile with self-service password change
- [x] CSRF enforced

## Waiting on someone else

Not blocked on build effort — listed so they aren't mistaken for work in progress.

| Item | Waiting on |
|---|---|
| Shipping & inventory | Accountant: who owns inventory valuation (`ACCOUNTANT_QUESTIONS.md` §1a) |
| Teardown and clean reimport | QuickBooks SKU rename, then a dry-run match **before** anything is deleted |

**The reimport is a connection, not an export.** Chip, 4 Dec 2026: "we won't be importing
the same way. Last time we used reports. This time we are connecting to quickbooks." So
the cutover load comes through the QODBC bridge in [QUICKBOOKS_SYNC.md](QUICKBOOKS_SYNC.md),
reading the transaction tables, rather than through `database/import_quickbooks.php` and
an A/R aging CSV.

That removes a class of problem rather than working around it. The report was the cause:
it listed only the outstanding balance, so a part-paid invoice arrived as a smaller
invoice, and payments had no source at all — which is why 32,452 of the 35,050 invoices
in the test data have an `amount_paid` of zero against a written `balance_due`. The
transaction tables carry both figures separately.

It also means `database/import_quickbooks.php` may have no role at cutover. Its three
known faults are worth leaving alone until that is decided.
| Blank invoice fields (Terms, Ship Via, P.O.) | A QuickBooks export carrying those columns — never in the original 10-column import |
| Sales by Distributor | The distributor list (Turf Tank, BSN, others) |

Agreed 2026-08: only **two to three years** of history needs importing, since QuickBooks
keeps the ledger. The current data is already ~25 months, so this is a confirmation of
present practice rather than a change. Worth pruning customers at the same time — 41,164
records exist but only 4,156 have ever ordered.

## Next up

> Reconciled July 2026 with `USSCOS_CRM_Vision.docx`, which proposed a fuller CRM
> layer (Customer Intelligence, Marketing, expanded Rep Portal). That document's
> sequencing is folded in below rather than tracked separately, so there's one list.

1. ~~**Version control and a deploy script**~~ — done 2026-08-03. Repo at
   `github.com/USSCPROD/usscos`; deploys via `deploy/deploy.sh`. The platform also moved
   to a DigitalOcean droplet with HTTPS — see [DIGITALOCEAN.md](DIGITALOCEAN.md).
2. ~~**Customer Intelligence**~~ — done 2026-08. 360° profile (lifetime revenue, order
   count, avg order size, purchase frequency, top products, outstanding balance), a
   unified activity timeline, and inactivity alerts judged against each customer's own
   rhythm rather than a fixed threshold. Built as queries on existing tables — no
   `activities` or `customer_alerts` table was needed after all.
   > **Superseded in part, 2026-11-24.** Queries over existing tables answer "what does this
   > customer have", but they can only infer events from records that still exist — they can
   > say "invoice issued" and never "rep changed", "who a quote went to", or anything a
   > person did. `activity_log` now carries that, and joins the customer timeline as an
   > eighth branch rather than replacing the derived seven. See **CRM depth** under Built.
3. **Quoting: customer-specific pricing** — account-level price overrides per customer
   per product, layered under the existing retail/distributor/stocking-distributor
   tiers, plus volume discount rules. Self-contained, doesn't depend on anything else
   in this list. New `customer_product_prices` and volume-discount-rules tables.
   > **Built and deployed 4 Dec 2026, and barely used.** Agreed prices per customer and
   > product (flat or a percentage off), plus a percentage off everything for the account
   > - Chip: "Some people like BSN get a % for everything. Some are just select products."
   > Percentages are stored as percentages, so they follow a list-price change instead of
   > going stale. Quotes, sales orders and the signed-in storefront all price through
   > `CustomerPricing` now; before this, every order to every customer came in at retail.
   >
   > **Paused 4 Dec 2026, waiting on the corrected product price file** - the one I was
   > given had wrong figures. Flat agreed prices will want review after that import;
   > percentages adjust themselves.
   >
   > **One row exists in the whole database.** Chip: "The screens exist; the deals don't.
   > We will come back to this. I think we may do tiered pricing on distributors which
   > will make this easier." That is the cheaper shape - the tier ladder already reads
   > `stocking_dist` and `dist_price_2026`, and `stocking_dist` is empty on every product
   > today, so a second distributor tier is columns to fill rather than code to write.
   > A tier priced once covers every distributor on it; a per-customer deal is a row
   > somebody has to key, per customer, per product, and then remember.
4. **Rep portal (expanded scope)** — supersedes the original "own orders and
   commissions, no leads or opportunities" scope. Now includes: a rep-scoped dashboard
   (my customers, my pipeline, my tasks, MTD/YTD vs. goal, at-risk customers from #2's
   alerts), a daily task dashboard with overdue alerts (absorbs the small remaining
   Pipeline & Leads polish — disqualify-reason tracking, overdue notifications), and
   commission tracking (rate per rep or product category, calculated on invoice paid
   vs. sent, monthly statement, adjustments for returns/credits). Depends on #2 and #3.
   > **Prerequisite — mostly cleared as of 2026-08.** The earlier note here said there was
   > no rep data anywhere. That is no longer true, and the approach it described has been
   > superseded.
   >
   > Reps are their own entity in `sales_reps` (migration 048), not users — most are
   > outside or former reps with no login, and their QuickBooks history has to survive
   > either way. The join key is `sales_reps.quickbooks_name`; a rep's login, where they
   > have one, hangs off `sales_reps.user_id`. **`customers.rep_id` and `invoices.rep_id`
   > are legacy and are not the columns to use** — attribution lives in
   > `customers.sales_rep_id` and `invoices.sales_rep_id`.
   >
   > Current state: 33 reps, **9,339 of 34,729 invoices** credited, 314 customers assigned.
   > The gap is because the QuickBooks Sales by Rep export covered 2026 only — it fills in
   > when the fuller history is imported.
   >
   > Also done: rep and distributor logins are created directly on the rep form; access
   > scoping limits them to their own customers' invoices and sales orders
   > (`App\Services\AccessScope`); `invoices.processed_by` records who keyed each order,
   > which is **not** attribution — see `Sales by Employee`.
   >
   > Still outstanding for this item: the rep-scoped dashboard, commission calculation and
   > statements, and `sales_goals` (migration 045) is still empty, so MTD/YTD vs. goal has
   > no targets. No user carries `role='rep'` yet either — the capability exists, nobody
   > has been given it.
5. **Customer portal** — order history, invoices, quotes, and a **Reorder** button that
   creates a new sales order from a past one. Accounts created internally via an invite
   sent from the customer record.
   > Now the authenticated half of the public site rather than a separate build — see
   > [Website & Publishing](#website--publishing). Best done alongside that work, since
   > both need the same public-facing layout and login.
6. **Digital Job Binder** — expand the sales order into a full job record: artwork with
   revision history, production notes, QA checklist, shop-floor photos, shipping
   documents. Everything about a job in one place, retrievable years later.
   > **Mostly built, and trimmed by use, 2026-12-03.** Artwork with revisions and an
   > approval trail, documents, and the binder on quotes as well as orders — a proof
   > usually arrives before anybody has accepted anything, and it moves onto the order on
   > conversion. Production notes and the QA checklist came out: USSC keeps neither.
   > **Online proof approval — phases 1 and 2 are built and deployed**, 3 Dec 2026: the
   > customer approves or requests a change by link instead of by phone, `/proofs` is the
   > chase list that separates "never opened" from "opened, no answer", and each answer
   > prints as a sheet for the binder. The mail provider's bounces now feed it, so a proof
   > that never arrived no longer reads as a customer taking their time — see
   > [EMAIL_EVENTS.md](EMAIL_EVENTS.md). Phase 3 ("Approve and place the order") waits
   > until phase 1 has been used on real jobs. See
   > [PROOF_APPROVAL.md](PROOF_APPROVAL.md).
7. **Security hardening** — ~~2FA~~ ~~login lockout~~ ~~Audit log~~ all done.
   > **Login lockout, 4 Dec 2026.** `config/auth.php` had carried a `throttle` block since
   > the beginning that nothing read, so guessing a password was free. The counter is kept
   > per identifier **and** IP: counting by IP alone shuts the whole warehouse crew out of
   > the shipping station mid-shift, and counting by identifier alone hands anybody who
   > knows a username a denial of service that needs no password. Five attempts, fifteen
   > minutes, plus a ceiling of twenty per address. Verified against the real login form
   > on the test site. Blocked attempts are not themselves recorded, so hammering it does
   > not extend the wait — extending on refusal would be the denial of service again.
   >
   > **Two-step sign-in, 4 Dec 2026.** Opt-in, not enforced; enforcement by role is a
   > later decision once there are real enrolments. Set up at `/settings/two-factor`.
   > The parts that matter: a secret is not in force until a code from the app has been
   > checked, so a failed scan cannot lock anyone out; ten recovery codes are issued in
   > the same breath, shown once and stored hashed; the session is not created until the
   > code checks out; and the code box is throttled on its own, keyed to the user id so
   > the count cannot be shaken off by signing in again. `Totp` is checked against all
   > five RFC 6238 Appendix B vectors.
   >
   > **The way back in** is `database/two_factor_off.php` — for the day both the phone and
   > the codes are gone. Dry run by default, server only, deliberately not a screen in the
   > application: anything that can turn somebody else's second factor off is a way around
   > that second factor.
   >
   > **Still open:** there is no QR code on the enrolment page. It gives the secret to type
   > in by hand and an `otpauth://` link that works when opened on the phone itself. A QR
   > needs either a new composer dependency or a hand-written encoder, and there is no way
   > to verify a hand-written one here — an unscannable QR would look perfectly fine on
   > screen.
   >
   > CSRF is now enforced (2026-08). The middleware existed but was applied to no route;
   > 36 POST forms were missing tokens and have been fixed. `/api/*` and `/webhook/*`
   > stay exempt by design.
   >
   > The audit log is `activity_log`, readable at `/admin/activity` by owners, admins and
   > the bookkeeper. Entries are not editable or removable and the screen says so.
   >
   > **Still open, and the one item here with a live exposure behind it:**
   > `LEAD_WEBHOOK_SECRET` was committed to the public repo in `41ead2f`. It was rotated on
   > 24 Nov 2026, but the old secret is still accepted (`LEAD_WEBHOOK_SECRET_PREVIOUS`)
   > because the live WordPress site authenticates with it and is deliberately not being
   > changed. More importantly the endpoint still accepts posts with **no** secret at all,
   > so rotation protects the senders and not the endpoint — closing it means setting
   > `LEAD_WEBHOOK_REQUIRE_SECRET=true`, which cannot happen until every sender holds the
   > current secret or usscproducts.com is retired.

## Website & Publishing

Decided 2026-08-03, after usscproducts.com (WordPress) was compromised. **The public
website becomes part of USSCOS rather than a separate CMS.**

The reasoning is as much practical as security: the catalog already lives here. 891
products with descriptions, images, documents and pricing, plus columns built for exactly
this — `publish_to_website`, `website_description`, `website_price`, `website_image_url`,
and `is_public` on every document. A separate CMS means maintaining the catalog twice or
building a sync layer. One system means "publish" is a flag the public routes respect, so
a published product is live the moment it's saved. Nothing to export, rebuild, or push.

It also removes the attack surface that caused the incident: no plugins, no third-party
code executing, one auth system.

Target structure — one application, three audiences separated by authentication:

```
usscproducts.com            Public site — catalog, product pages with SDS/TDS
                            downloads, content pages, lead forms
usscproducts.com/account    Customer portal (authenticated)
os.usscproducts.com         USSCOS internal
```

### Structure — confirmed August 2026

The live site is the model: *"usscproducts.com is what we want to copy. Get as close to
that as possible. Mobile matters a lot."* Its category structure governs — see
**[WEBSITE_TAXONOMY.md](WEBSITE_TAXONOMY.md)** for the full tree.

```
Category (L1)     Field Marking Paints
  Category (L2)   Aerosol Field Marking Paints        ← leaf
    Group         DuraStripe Fat Cans                 ← one page, one URL
      SKU         DSWFC / DSRFC / DSYFC …             ← color × pack picker
```

Categories run **2–3 levels** (three under Striping Machines), with **product groups**
below them and SKUs as variants. Roughly 8 top-level and 85 subcategories — no pruning;
Specialty Coatings keeps all 26 children.

**Variants are display-only grouping, not a schema refactor.** A group is
`(brand, product_line)`; options come from `color` and `pack_level`. The site renders one
page with pickers and add-to-cart resolves to the real SKU. Products stay flat internally,
which is correct — each variant is genuinely made, stocked and shipped as its own item with
its own barcode and weight. The data already supports it: 42 product lines over 627
products, 726 carrying a color (Fat Can = 7 SKUs/7 colors; T-Tip = 84/41, second axis
being pack).

**The spreadsheet is the source of truth for which products exist.** The hand-written
taxonomy contains discontinued lines, so validate every group against the current workbook
(now in OneDrive, not on the Desktop) before building category pages.

**Correction to migration 044:** `Resale` was flagged `show_on_website = 0`. That's wrong —
striping machines, robots, janitorial and field maintenance are all resold and are a major
part of the online catalog. Fix before publishing.

What the current site uses, for reference: Porto theme, Elementor Pro (page builder),
RevSlider (banners), WooCommerce, **woo-discount-rules-pro** (volume pricing today),
flexible-shipping, and google-listings-and-ads — so the product model must keep supporting
a Google Shopping feed. Brand color is **#730b12**, not the admin navy; fonts are
Montserrat, Oswald, Roboto and Roboto Slab.

### Build order

**1. Categories** — foundational, and already required by EPIM Chapter 3.
`products.category` is a flat string today. Needs a real `categories` table (nested
parent/child, slug, description, image, sort order) plus a `product_categories` join so a
product can belong to several. Drives site navigation, category landing pages, filtering,
and fixes the variant/brand confusion that produced the junk brands.

**2. Product publishing + public catalog** — the highest-value step, and it lands early.
- Publish toggle on the product page; **bulk publish** from the product list; publish an
  entire category in one action
- A **Website** tab per product: web title, marketing copy, hero image, gallery,
  which documents are public, SEO title and meta description
- Public catalog and product detail pages reading straight from the same database

Once this ships, 891 products are live with real categories and downloadable SDS sheets —
before the page builder is even started. Marketing pages can stay simple HTML meanwhile.

**3. Rotating banners** — `banners` table: image, headline, subhead, button text, link,
sort order, active flag, optional start/end dates so promos expire on their own. Admin
screen to reorder and preview. Small, self-contained, very visible.

**4. Page builder — section-based** (confirmed 2026-08-03, not drag-and-drop).

A page is an ordered list of typed sections; you pick a type, fill its fields, drag to
reorder. Roughly a fifth the effort of a visual builder and it produces better pages,
because every section is designed rather than freely positioned — the same model Shopify
and Squarespace use underneath.

| Section type | Fields |
|---|---|
| Hero | Image, headline, subhead, button |
| Banner carousel | Pulls from the banners table |
| Text | Rich text |
| Text + image | Copy, image, side |
| Product grid | By category or hand-picked products |
| Feature columns | 2–4 icon/title/text blocks |
| Document list | SDS, TDS, catalogs |
| Contact form | Which form to embed |
| Video / Gallery / CTA | — |

Tables: `pages` and `page_sections` (type, sort order, JSON payload of that type's fields).

**5. Media library, navigation menus, per-page SEO.**

### Notes

- Absorbs the "Website Publish" workflow from the EPIM outline.
- Reshapes the **customer portal** below: it stops being a bolt-on and becomes the
  authenticated half of a site being built anyway.
- Needs a small content editor for marketing pages so copy changes don't require a
  developer — that was WordPress's only real advantage here.

## Planned

### Operations
- **Inventory** — barcode scanning in and out; invoice deducts stock; low-stock alerts
- **Shipping** — FedEx API for labels and automatic tracking; freight carriers with
  Bill of Lading printing
- **Production module** — batch records, versioned paint formulas, raw material
  consumption with variance, QC sign-off, labor and waste feeding true cost per batch

### Intelligence
- **Email integration** — Microsoft 365 OAuth per user; customer emails on the record
  timeline; send from inside the system. *Blocked on Azure AD credentials.*
- **AI layer** — reorder prediction, quiet-account alerts, AI-drafted quotes, plain-English
  Q&A over job history, daily morning brief, margin anomaly alerts
- **Reporting** — Business Health Score, job profitability, role dashboards,
  natural-language search, custom report builder
- **Marketing** — email campaigns (template editor, scheduled sends, open/click
  tracking, unsubscribe handling), dynamic customer segments built from live purchase
  data (top customers, at-risk, new, by product line, by region, by rep), and
  behavior-triggered automations (welcome, re-engagement, quote follow-up, thank-you,
  low-inventory alert). Largest lift of anything in this document — needs a segment
  engine, a send/tracking pipeline, and a trigger runner built from scratch. Placed
  last because it depends directly on the activity/alert data from Customer
  Intelligence, above.

### Enterprise Product Information Management (EPIM)

Outlined in `EnterPrise Product Information Management Outline.docx` — a business-first
spec written *before* any schema, in nine chapters (Vision → Philosophy → Information
Architecture → Digital Product Model → Functional Requirements → UI → Database → API →
Workflows), with every chapter closing on Business Rules, AI Opportunities, and Future
Expansion.

The product module already covers a good part of Chapter 4's information model
(~100 fields across identity, marketing, pricing, inventory, accounting, shipping,
website, Amazon, EDI, media, documents). What EPIM adds beyond what exists:

- **Category → Brand → Product → Variant hierarchy.** Today there are brands and a flat
  `category` string. No category table, and no variant concept — colors and sizes are
  separate SKUs, which is why `DURASTRIPE WHITE` ended up misfiled as a brand.
  *(The category half is now step 1 of [Website & Publishing](#website--publishing);
  variants remain open.)*
- **Product relationships** — related, replacement, accessory, cross-sell.
- **Approval and publish workflows** — separate publish states for website, distributor,
  and Amazon, with revision control and document approval. *(The website half is now
  scheduled under [Website & Publishing](#website--publishing).)*
- **Bulk edit and a media manager** across the catalog rather than per product.
- **Versioning** — product history, not just `updated_at`.
- **AI panel** — auto-generate SEO copy and Amazon listings, detect missing SDS, suggest
  related products, flag missing images.

Sequencing note: this is a large design effort and the catalog is functional today.
Worth writing the spec in parallel with building the Next-up list rather than pausing
delivery for it — with one exception, the **category table and variant model**, which
get harder to retrofit the longer the catalog grows.

### Business structure
- **Distributor portal** — tier pricing (retail / distributor / stocking distributor)
  with commission on the spread. *Awaiting detail on how the two distributor types differ.*
- **Intercompany** — TCC (Technical Coatings) and USSC as two legal entities, with an
    intercompany PO flow and entity-level access scoping. **This is structural, not a
    feature** — see [INTERCOMPANY.md](INTERCOMPANY.md). Cheapest to retrofit during the
    clean reimport, since everything is being reloaded anyway.
- **Internal messaging** — employee DMs with notification badge
- **Website port** — usscos.com → usscproducts.com, same structure

## Accounting

A full technical spec now exists:
**[USSCos_Accounting_Module_Spec.md](USSCos_Accounting_Module_Spec.md)** (August 2026).
Accrual basis, C-corp equity, three-stage manufacturing inventory, multi-state sales tax.
Contains a paint-manufacturer chart of accounts, entity definitions, journal entry logic
per workflow, a reconciliation schedule, and an anti-patterns list.

The accounting judgment is sound — immutable ledger with reversing entries, undeposited
funds for checks, gross revenue with processor fees posted separately, one Sales Tax
Payable account plus a jurisdiction sub-ledger, and a recommendation to use Avalara or
TaxJar rather than building nexus logic in-house.

**Sequenced behind [Website & Publishing](#website--publishing)**, which has a hard driver
(usscproducts.com is a compromised WordPress install) where accounting has none —
QuickBooks works today. Building the website also advances this work, since the cart
produces the `online_orders` data the spec's §4.2 depends on.

### Before writing code from the spec

It was written without access to the codebase, so it reads greenfield when most of it
already exists.

**Already built** — `sales_orders`, `invoices`, `payments`, `payment_applications`,
`vendors`, `purchase_orders`, `bills`, `bill_line_items`, `inventory_transactions`.
Sections 3.2–3.4 are a mapping exercise, not new construction.

| Spec name | Actual table |
|---|---|
| `accounts` | `chart_of_accounts` |
| `inventory_items` | `products` (`item_type` already includes `raw_material`) |
| `bill_of_materials` | `product_components` |
| line item `quantity` | `qty_ordered` (SO lines) / `qty` (invoice lines) |

**Genuinely new** — `online_orders`, `production_runs`, `production_run_consumption`,
`tax_jurisdictions`, `sales_tax_collected`, the five posting services, and seeding the
chart of accounts.

### The decision this rests on

`chart_of_accounts`, `journal_entries` and `journal_entry_lines` have existed since
migrations 015–017 and are **empty** — but they were built to *mirror* QuickBooks. They
carry `quickbooks_id` and `last_synced_at`, and use QuickBooks' 15-value account-type enum
rather than the spec's six-way split.

The spec assumes USSCOS **replaces** QuickBooks. That fork drives everything downstream —
opening balances, who runs month-end, what the CPA touches. **Settle it before
implementation starts.**

The stated position is in [What USSCOS is, and is not](#what-usscos-is-and-is-not):
QuickBooks keeps the ledger, USSCOS owns the operating layer. The live sub-question is
inventory valuation — `ACCOUNTANT_QUESTIONS.md` §1a — which blocks the inventory module.

### Gaps in the spec

- **Opening balances.** Not covered in §9. Becoming the ledger of record requires a cutover
  trial balance: every account's opening figure, open AR by invoice, open AP by bill,
  inventory on hand at cost. Usually the hardest part of an accounting migration, and it
  needs the CPA involved.
- **Period close / locking.** Entries are immutable, but nothing prevents posting into a
  month already reconciled and filed. A `closed_through_date` hard block is cheap insurance.
- **§4.8 side effect.** Capitalising overhead by crediting 6700/6950 leaves those expense
  accounts with odd — occasionally negative — balances between quarterly true-ups. Inherent
  to the simplified v1 and the spec is honest about it, but the bookkeeper should expect it.

### Dependencies

COGS recognition (§4.1) needs `production_runs` and per-unit cost — the **production
module**, not built. `online_orders` (§4.2) is the **e-commerce cart**, part of the website
module. Accounting cannot complete before both exist.

### Worth pulling forward regardless

Neither needs a general ledger, and both would be used weekly:

- **AR aging** — who owes what, how overdue
- **Job costing** — materials + labour + shipping against what was charged; this is what
  actually feeds job profitability reporting

## Corrections to `features.docx`

That document flagged several items as "unclear" or guessed at their status. Checked
against the schema and views in July 2026 — these are the ones it got wrong:

| It said | Actually |
|---|---|
| Quote expiration date is "Future, not a current field" | **Exists** — `quotes.expiry_date`, on the quote form and document |
| Quote status `expired` is "Future" | **Exists** in the enum. What's missing is anything that flips it automatically |
| Close date per deal "unclear" | **Exists** — `opportunities.expected_close`, shown on the detail page |
| Drag to move between pipeline stages "Built" | **Not built** — no drag handlers; stage changes go through a dropdown |
| Disqualify-with-reason "unclear" | **Split** — `opportunities.lost_reason` is captured; `leads` has no reason field, only `dead` status |
| Assigned rep on customer profile "partially built" | **Column exists, data doesn't** — `customers.rep_id` came in with migration 026 but is populated on 1 of 41,233 rows; rep was never exported from QuickBooks (see the Rep Portal prerequisite above) |
| Call/email/meeting task types "unclear" | **Not built** — no `type` column on `tasks` |
| Stages "New → Qualified → Quoted → Negotiating → Closed" | Actual: `prospecting`, `proposal`, `negotiation`, `closed_won`, `closed_lost` — three open stages, no separate "Quoted" |

Small items worth folding into the Next-up work rather than tracking separately:
auto-expiring quotes past `expiry_date`, a `lead.lost_reason` field, task types, and
drag-and-drop on the pipeline board (JavaScript only — unaffected by the table-layout
convention).

## Known cleanup items

- **Junk brands from the import** — `DURASTRIPE WHITE/BLUE/YELLOW/RED` (colors treated as
  brands) and six `PleeFix …` variants (product names treated as brands). Deferred until
  the master spreadsheet is final, since re-importing would recreate them.
- **Spreadsheet gaps** — ~70 SKUs missing (the ROBO line especially); the Brand column on
  the secondary tabs holds product names; the `Amazon Deals` tab has no header row.
- **Ten products price distributors ABOVE retail** — `dist_price_2026 > price`. An import
  artefact, confirmed by Chip 24 Nov 2026, and deferred to the clean reimport since fixing
  it now would be undone by it. **Worth checking in the reimport dry-run**, because this is
  live pricing in the meantime and the tier ladder will quietly charge it.
  `PT-WHT.5G` $95 → $575, `DTMR-5G` and `DTMW-5G` $47.95 → $189.75 (all three look like a
  unit-of-measure mismatch between the two columns), `DSWGLO` +$15, `AS-IGOW-1.3` +$10,
  `ASNCB` +$4, `BWBLACK`/`BWBROWN`/`BWRED` +$4, `AS-CUBEW` +$0.95.
  The query: `SELECT sku, price, dist_price_2026 FROM products
  WHERE dist_price_2026 > price AND price > 0;`
- **`price` vs `retail_price`** — duplicate columns on `products`. `price` is canonical
  and `retail_price` is kept mirrored; the dead column could be dropped.
- **Product documents are per-product** — a shared library with per-product links would
  stop the same catalog being uploaded dozens of times.
- **Inconsistent field naming** — the same product description is labeled "Sales
  Description", "Short Description", and "Sales" in three different places.
- **The flex/grid convention** is probably based on a misdiagnosis and is worth
  retesting; see [CLAUDE.md](../CLAUDE.md#layout-use-tables-not-flexgrid). Half an hour:
  one page, a plain `display:flex` block, nothing else unusual. If it works the convention
  goes and every view afterwards gets simpler.
- **41,164 customer records, 4,156 of which have ever ordered.** Dormant records are also
  false positives for the lead-conversion duplicate warning, and that warning only works
  while people trust it. Prune at the clean reimport.
- **11 web leads read "site not recorded"** and always will — they predate migration 127
  and must not be backfilled with a guess.
