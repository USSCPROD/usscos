# Feature Audit — 1 Dec 2026

> Updated 1 Dec 2026: contacts (137), application profiles (138) and customer issues
> (139), quote revisions (140), ship-to locations (141) and reorder reminders (142)
> are now **built**. Microsoft 365 is the one first-release item still open, and is deliberately parked —
> planned in `docs/MICROSOFT_365.md`, not scheduled. The table below is
> left as it was found, with the status line corrected, so the gap list stays readable
> as a record of where things stood.

Checked against the consolidated CRM requirements list. The method was the schema on
the server, `routes/web.php`, and the controller/service/repository inventory — not a
click-through of every screen, so "Built" here means the data and the route exist and
the code path is there, not that every field on the wish list is on the form.

Three marks are used:

- **Built** — exists and is in use.
- **Partial** — something real is there, but a named requirement is missing from it.
- **Missing** — no table, no route, no code.

---

## The short version

Most of the sales and order machinery is built. The gaps cluster in three places:

1. **Contacts.** `customers` holds exactly one person — `first_name`, `last_name`,
   `email`, `phone`. There is no contacts table, so "multiple contacts per company,
   job roles, decision-makers, purchasing contacts" has nowhere to live. This is the
   single biggest gap on the list and it is in the first-release scope.
2. **Microsoft 365.** Nothing. No OAuth, no token storage, no Graph calls. What exists
   is inbound-only intake from a shared mailbox (`/api/email/inbound`), which is a
   different thing.
3. **Everything forward-looking** — reorder prediction, seasonal planning, forecast
   snapshots, probability-weighted pipeline. The history to compute it from is all
   there; nothing computes it.

---

## Core CRM

| Feature | Status | Where it stands |
|---|---|---|
| Companies and contacts | **Built** | `customer_contacts` (migration 137) holds multiple people per account with roles, titles and their own numbers; the account's own contact stays on `customers`. Multiple ship-to locations in `customer_locations` (migration 141), pickable on a quote or order. |
| Customer application profiles | **Built** | `customer_profiles` (migration 138): surfaces, what they mark, equipment, products, pack sizes and buying season, plus colors, equipment detail, site count, incumbent brand, buying pattern and notes. Profile tab on the customer page. |
| Customer activity history | **Built** | `activity_log` plus `customer_notes`, shown on the customer record. |
| Lead management | **Built** | Capture, `source` + `source_site`, duplicate check on convert, assignment, `status` including `qualified`. |
| Sales opportunities | **Built** | Stage, `expected_value`, `probability`, `next_step`, `next_step_date`, `expected_close`, owner, `lost_reason_code`. |
| Follow-up tasks | **Built** | `tasks` with assignee, due date, status; overdue surfaces on the dashboard. No escalation when one goes overdue. |
| Search and saved views | **Partial** | Global `/search` and per-page filters. **No saved views** — no table, no route. |
| Daily sales dashboard | **Built** | KPIs, pipeline, leads, quotes, orders, overdue, and quiet accounts (90 days). |
| Usability / mobile | **Partial** | Quick actions and autocompletes throughout. Mobile not systematically tested. |
| Data controls | **Partial** | Roles, `AccessScope`, customer-specific pricing behind permission, `activity_log` as change history, nightly backups. No export-everything screen. |

## Sales and product

| Feature | Status | Where it stands |
|---|---|---|
| Connected order history | **Built** | Sales orders, invoices, line items with actual prices, returns, fulfillment and tracking. |
| Quotes and revisions | **Built** | Quotes, line items, customer pricing, freight, `expiry_date`, attachments, status, and revision history: an edit freezes the version it replaces into `quote_revisions` as a JSON snapshot (migration 140), with whether the customer was ever sent it. |
| Quote-to-order tracking | **Built** | `quotes.sales_order_id`, convert route, `/opportunities/win-loss` with lost reasons. |
| Customer pricing | **Built** | `customer_product_prices`, distributor links, payment terms, credit limit. Quantity breaks and a discount-approval threshold are not modelled. |
| Product information access | **Built** | `product_documents`, images, components, packing rules. |
| Inventory and shipment visibility | **Built** | `product_stock`, locations, transfers, counts, fulfillment and `shipment_tracking`. |
| Reorder reminders | **Built** | `/reorders` queue (migration 142). Derived from invoice cadence, overridable by a rep, confirmable with the customer — the source is shown, since the three are not equally good evidence. Snooze and mute per account. |
| Seasonal account planning | **Built** | Seasonality detected from the months a customer actually buys in; a season beats the mean gap but never beats a person. Grouped by month on `/reorders` with a 45-day lead. |
| Inactive and declining accounts | **Built** | `/at-risk`: gone quiet, slowing down and spending less, kept apart as three signals. Silence measured against the account's own cadence, not a flat 90 days. Ranked by revenue at risk. |
| Related product opportunities | **Built** | `product_affinity` (migration 143), rebuilt by `database/build_product_affinity.php`. "Worth asking about" on the customer page, with the evidence and the numbers behind each line. Profile gaps rank above statistics. |
| Customer issue tracking | **Built** | `customer_issues` + `customer_issue_updates` (migration 139): type, priority, owner, status, what was promised and by when, batch/lot, links to order, invoice and product, and a threaded update history. Queue at `/issues`; panel on the customer page. |

## Microsoft 365

| Feature | Status |
|---|---|
| Individual mailbox connection | **Missing** |
| Entra ID app registration | **Missing** |
| Token storage | **Missing** |
| Incoming/outgoing logging | **Partial** — `email_intake` + `EmailMatcher` match inbound mail from a shared mailbox to customers; admin screen to attach or ignore. One mailbox, inbound only. |
| Send and reply inside the CRM | **Missing** — outbound mail is transactional only (quotes, invoices, tracking) via SMTP2GO. |
| Quote/opportunity association | **Partial** — intake attaches to a customer, not to a quote or opportunity. |
| Selective import | **Missing** |
| Conversation visibility controls | **Missing** |
| Connection management | **Missing** |
| Email follow-up workflow | **Missing** |

## Forecasting and reporting

| Feature | Status | Where it stands |
|---|---|---|
| Sales performance reporting | **Partial** | Commission, rep attribution, sales goals, A/R aging, win-loss. No conversion-rate or repeat-purchase reporting. |
| Separate forecast components | **Missing** | Pipeline exists; confirmed/open/expected/seasonal are not separated. |
| Probability-weighted opportunities | **Partial** | `probability` is stored and entered by hand; nothing derives it from historical conversion. |
| Quantity forecasting | **Missing** | Revenue only. |
| Forecast timing | **Partial** | `expected_close` on opportunities; not separated from ship dates in any forecast view. |
| Double-counting prevention | **Missing** | No reorder estimates exist yet to collide with. |
| Forecast accuracy | **Missing** | No snapshots. |
| Pipeline review | **Partial** | `/pipeline` and overdue next-steps. No stalled-deal or at-risk detection. |
| Lead-source reporting | **Partial** | `source` and `source_site` recorded since 24 Nov 2026; no report joins them to won revenue. |

## Later-stage ideas

All **Missing**, as expected — lead scoring, automated routing beyond the existing
round robin, segmentation, nurture sequences, calendar integration, contact
preferences and opt-outs, onboarding, rewards, gamification, open/click tracking, AI
assistance.

One correction to the list: **automated lead routing is built**, not an idea. Website
leads assign themselves — contact to sales, stencil to Chip, quote requests on a round
robin with the pool set in admin — and a stencil quote that needs paint raises a
follow-up task automatically.

---

---

## Channel integrations

Added to the list on 1 Dec 2026.

| Feature | Status | Where it stands |
|---|---|---|
| EDI | **Missing** | Nothing. No trading-partner records, no document mapping, no 850/855/856/810 handling, no AS2 or VAN connection. The orders and ASN data an 856 needs is all in the system — fulfillments, cartons, tracking — so the gap is the transport and the mapping, not the content. The first question is which partners are asking for it, because EDI is specified per partner, not in general. |
| Amazon | **Deferred, groundwork built** | `marketplace_settlements`, `marketplace_settlement_lines` and `marketplace_sku_map` exist. The integration is SP-API and registration gates it. Sized previously; parked until the registration goes through. |

EDI and Amazon are both channel integrations rather than CRM features, and both are
sized by somebody else's spec — a trading partner's, or Amazon's. Neither is blocked by
anything in this list, and neither blocks anything in it.

---

## What the synthetic history proved (1 Dec 2026)

`database/seed_test_history.php` creates eight customers named `ZZ TEST — …`, each
shaped to exercise one behaviour, because the loaded extract cannot demonstrate a
pattern over time. Run against the reorder queue, every fixture behaved as its own
description predicted:

| Fixture | Mean gap | Expected | Result |
|---|---|---|---|
| Steady Contractor | 42 days | 28 Nov | **Due**, 3 days over — correct to the day |
| Due This Week | 30 days | 3 Dec | **Coming up**, in 2 days — correct to the day |
| Declining Account | 57 days | 13 Nov | **Due**, 18 days over |
| Lapsed Account | 60 days | Dec 2025 | **Lapsed**, not listed as due |
| Continuous Buyer | 4 days | — | **Excluded** — no rhythm to remind about |
| Two Orders Only | — | — | **Excluded** — two orders is not a rhythm |
| Growing Account | 91 days | Mar 2027 | Outside the horizon, correctly absent |
| Seasonal School | 180 days | **8 Feb 2027** | **Wrong by a month — see below** |

### The seasonal finding — fixed 1 Dec 2026, see below

The school buys in **March and August**. The gaps alternate 153 days and 212 days, and
the mean of those is 180 — which lands the prediction on **8 February**, in the gap
between the two times they actually buy. It is never right, and it is confidently
wrong: a rep called in February is a month early, and by the time March comes the
reminder has been dismissed.

This is not a bug in the reorder code; it is the limit of a mean. It is the concrete
argument for **seasonal account planning** being its own feature rather than something
the cadence average can cover, and it is worth building before a season rather than
after one. A mean gap is only honest when the gaps are roughly equal — which is true of
a contractor and false of a school, and USSC sells to both.

### How seasonality is decided

Built the same day the finding above was recorded. A customer is seasonal when:

- they have **four or more orders over at least two years**;
- the months holding a tenth or more of their orders number **two or three** — one is an
  annual order, which the mean already handles; four is a quarterly buyer, who is
  regular rather than seasonal;
- those months account for **80%** of their buying; and
- **every one of those months has happened in at least two different years.**

That last rule is the one that matters, and it was added after spot-checking. Without
it, four orders spread across January, November and December came back as a seasonal
pattern — which is not a pattern, it is four orders. A season is a thing that came
round again; if March only ever happened once, there is no evidence it will happen next
March.

Two earlier versions were wrong in instructive ways, both caught against real data
rather than in review:

1. **"The three busiest months covering 75%"** — a quarterly buyer uses four months
   evenly, so its top three reach exactly 75% by arithmetic. The quarterly test account
   was duly filed as seasonal.
2. **No recurrence test** — 161 accounts were flagged, most of them thin.

With the rules above, **10 accounts** in the current book qualify. That number is small
because the extract covers about two and a half years, so a month has had few chances to
repeat; it is not evidence that seasonality is rare here. Expect it to grow
substantially once real history is imported — which is also the moment to re-check that
these rules still behave.

---

## The anchor problem (1 Dec 2026)

Both the reorder queue and the at-risk page have to answer "compared to when", and the
honest answer is **not today**. The invoice import runs to **June 2026** at about 1,500
invoices a month; every month after it holds a dozen or so — orders raised in USSCOS
itself plus a few late rows.

Measured against today, the last twelve months are half empty, and the whole book reads
as having stopped buying and spending 40% less. That is a fact about the import and
nothing about the business.

`AccountRiskRepository::anchorDate()` therefore anchors on the last month of **dense**
trading, judged against the median of the twelve busiest months. The page says which
date it used, in words, at the top. Once the real history is imported the anchor lands
on the current month and the rule stops mattering — but it should be re-checked then
rather than assumed.

Three bugs found by reading the output rather than the code, all of the same family —
arithmetic that is correct and meaningless:

- **`MAX(invoice_date)` as the anchor** put six near-empty months inside "the last
  twelve", flagging 905 accounts as gone quiet. With the dense-month anchor: 318.
- **A zero-day cadence.** BSN Sports has 7,000-odd invoices, so its mean gap rounds to
  zero, and twice zero is zero — it was permanently "gone quiet" the moment it stopped
  ordering for an afternoon. There is now a 30-day floor, and the screen says
  "continuously" rather than "every 0 days".
- **Unsigned silence.** `diff()->format('%a')` gives distance without direction, so an
  account that had ordered *more recently* than the anchor was reported as 135 days
  silent. Ordering since the anchor is zero days of silence.

After all three: **318 gone quiet, 187 slowing, 355 spending less, $2.0M of last year's
revenue not repeating** — about a tenth of a $20M business, which is the right order of
magnitude for a figure like this.

---

## Related products: what the numbers had to be stopped from doing

Three failure modes, all of them the kind that produce a plausible screen:

**Recommending the best-seller to everyone.** The fix is *lift* — how much more likely
somebody is to buy B given they buy A, against how likely anyone is to buy B. A product
nearly everybody buys has a lift near 1 and recommends itself to nobody.

**Ranking by lift.** Lift is the right gate and the wrong sort order: the rarer the
product, the higher it scores. Sorting by it put seven customers who buy every colour of
iGo machine paint at the top of the book with a lift of 483. The list is ordered by
**confidence** instead — the share of people who buy the anchor and also buy the
suggestion — which is also the sentence a rep can say out loud: *"35 of the 54 customers
who buy this also buy that."* The anchor needs 20 buyers and 10 in common before it is
stored at all.

**Doing it live.** Written as one query at page load it ran for **75 seconds** and
returned a lift of 457 for a product with 288 buyers — wrong, and unreadable, because
nothing in a stack of CTEs can be inspected halfway. It is now precomputed in plain PHP
loops that print their working, in **0.33 seconds** for the whole book, and the page
does an indexed lookup.

Rebuild after any bulk import:

```
php database/build_product_affinity.php            # reports, writes nothing
php database/build_product_affinity.php --commit
```

The page shows the date the patterns were computed, because an old table quietly
recommending last year's range is the failure nobody notices.

---

## Lead scoring: what it refuses to do

Two scores, never blended. The right move differs for each pair, and one number hides
which half is weak:

| | High intent | Low intent |
|---|---|---|
| **Good fit** | Call today | Worth keeping warm |
| **Poor fit** | Answer, cheaply | Leave it |

**Every point carries a reason, and the reasons are the feature.** A score with no
explanation cannot be argued with, and an unarguable number gets believed. The screen
leads with a band — Strong, Moderate, Weak — because "73" invites an argument about
whether it should have been 78, which is an argument about nothing: the inputs are not
that precise and pretending otherwise is the whole problem with lead scores.

**It does not score authority, budget or timeline.** A web form cannot tell you whether
the person filling it in can sign for anything. Those are asked on a call and kept in a
separate panel headed "What we have confirmed", below one headed "What we can tell from
the enquiry". Blending them would get the whole thing trusted for the wrong half.

Two deliberate non-penalties:

- **Outside the US scores zero, not negative.** International enquiries are normal and
  ship differently; they are not worth less. It is noted so the rep knows.
- **Free email is not a disqualifier.** Plenty of coaches and groundsmen use Gmail. A
  work domain adds; a consumer one simply does not.

Age *does* cut intent. A quote request from March that nobody answered is not a hot lead
in December, and a screen that still calls it hot is lying about the work.

Two bugs found by reading real leads rather than the code: `"United States"` was treated
as outside the US, because the check knew only `US` and `USA`; and `bigpond.com` was
credited as a work address, because the consumer-mail list held only the American
domains.

---

## What the first release is missing

Against the suggested scope — companies and contacts, application profiles, connected
order history, quotes, opportunities, follow-up tasks, Microsoft 365 email, customer
issues, search, permissions, dashboard — four items are not built:

1. ~~**Contacts** (multiple people per company, with roles)~~ — built 1 Dec 2026
2. ~~**Application profiles** (what they mark, with what, in what)~~ — built 1 Dec 2026
3. ~~**Customer issues** (complaints and shipping problems, owned and resolved)~~ — built 1 Dec 2026
4. **Microsoft 365 email**

~~And one is half-built: **quote revisions**~~ — built 1 Dec 2026. An edit now freezes
the superseded version, and the history records which versions the customer was sent.

The first three are each a table, a screen and a panel on the customer record. The
fourth is a different size of job — an Entra registration, per-user OAuth, token
refresh, and a sync worker — and it is the one worth sequencing deliberately rather
than slotting in beside the others.
