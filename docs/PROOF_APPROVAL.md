# Online proof approval

**Status: phase 1 built and deployed to the test site, 3 December 2026.** Designed,
decided and built the same day. Phases 2 and 3 are not built, and phase 3 should not be
until phase 1 has been used on real jobs.

Chip's idea, in his words:

> *"Could we have it where the customer can see the proof online, download it, print it
> and approve it online? Some don't have a way to send back a proof, so having an online
> way would do this. That way all of our stencils have an approval on them. This would be
> a good thing if possible. Not sure if we say approve and order, and that quote gets
> turned into a sales order, or approved but need to add to quote, or edit quote."*

---

## The problem, stated plainly

A stencil gets made to a proof. Today the proof goes out by email and the approval comes
back however it comes back — a reply, a phone call, a signed page scanned and sent, or
nothing at all. Whoever is holding the job then types a name into USSCOS and records that
it was approved.

Two things are wrong with that, and only one of them is about software.

**Some customers have no way to send anything back.** No scanner, no printer, a phone
they read email on. For them the proof loop is a phone call, and a phone call leaves
nothing behind. That is the gap Chip is pointing at.

**What we record is our own word for it.** The binder's approval trail is honest about
this — it stores `decision_source` and `decided_name` precisely because the decision
usually arrives outside the system. But "Hannah ticked approved and wrote *Dave*" is a
weaker record than "Dave clicked approve", and in an argument about a wrong stencil the
difference is the whole argument.

The prize is the one Chip named: **every stencil carries an approval**, because approving
became the easiest thing the customer could do rather than the hardest.

---

## The decision that shapes everything else: no login

**A unique link, emailed to them. No account, no password.**

A login would exclude exactly the people this is for. The customer who cannot scan a
signed proof is not going to create an account, remember a password, or ring up when the
reset email does not arrive. Every extra step is a customer who approves by phone
instead, and we are back where we started.

This also sidesteps the hard problem in [CUSTOMER_PORTAL.md](CUSTOMER_PORTAL.md) — who a
login belongs to when one company has three buyers and two sub-stores. A proof link does
not need to know. It is about one drawing, not one account.

### What the link proves, and what it does not

The link proves **possession of the email it was sent to**. It does not prove identity.
Forward it and the next person can click it.

So the record should say what actually happened, not more:

> Approved via the link sent to dave@acme.com · name given: Dave Jones · 3 Dec 2026,
> 2:14pm · from 71.x.x.x

That is weaker than a signature and much stronger than what exists now. Writing it down
honestly is what makes it useful later — a record that overclaims is worth nothing the
first time somebody tests it.

---

## What the customer sees

One page, no navigation, no sign-in:

- The proof, big, rendered in the browser.
- **Download / print** — a clean sheet with the drawing, the quote number, the customer's
  name and an approval block, for the ones who still want paper in a file.
- Who it is from and what it is for: USSC, quote number, the stencil's name.
- **The quote itself: the lines and the price.** Chip, 3 Dec 2026: *"The proof will be
  attached to the quote which will have a price, so you can bring that price in, or even
  show them the quote."*

  I had recommended leaving price off, on the grounds that it invites a negotiation in
  the middle of an approval. Chip's call stands and he is closer to the customers: they
  are looking at the drawing they are about to pay for, and hiding the number is the odd
  behaviour, not showing it. Worth knowing it makes this page most of a quote view — which
  is an argument *for* "approve and place the order" later, not against it.
- Two buttons.

### The three buttons

| Button | What it does | Why |
|---|---|---|
| **Approve this proof** | Asks for their name, records the approval against that revision, tells whoever wrote the quote | The whole point |
| **Request a change** | They type what is wrong — **required, the button does not submit without it**. It comes back as a note on the job and tells whoever wrote the quote | The loop that gets every stencil to an approval, instead of stalling at the first one that is not right |
| *(later)* **Approve and place the order** | Approves, and converts the quote | See below. Not in the first build |

**The reason is required.** Chip, 3 Dec 2026: *"Request a change, must state a reason."*
Same rule as a failed QA check would have had: a rejection with no reason teaches nobody
anything and turns into a phone call to find out what was wrong — which is the phone call
this whole feature exists to avoid.

---

## Approve is not the same as order

**Recommendation: the customer's Approve button approves the artwork and nothing else.**

A customer clicking Approve is saying *that is the right stencil*. They are not agreeing
to quantity, price, freight or payment terms, and the quote often still needs a PO number
before it can become an order at all. Wire Approve straight through to Convert and the
first person who clicks the link a second time to look at the drawing again has placed an
order nobody placed.

So approval flips the artwork to approved and tells the rep. **The rep presses Convert.**
One extra click internally, no accidental orders, and it matches how the business already
runs — reps and Hannah key the orders, not customers.

Chip's third option — *"approved but need to add to quote, or edit quote"* — is the
normal case rather than an exception, and this handles it without a special path: the
quote is edited as usual and converted when it is right. The approval is already on the
artwork and travels onto the order with it.

### "Approve and place the order" later

Worth having, as a **separate, explicit** button, and only when:

- the quote is otherwise complete (a customer, priced, terms set), and
- the page shows the total, the terms and the ship-to above the button, and
- it is obviously a second thing, not the default.

That is phase two. Building it first turns a proof approval into a checkout, and the
failure mode is an order USSC has to unpick.

---

## How it fits what is already built

Most of this exists. That is the main argument for doing it.

| Piece | State |
|---|---|
| Artwork with revisions and an approval trail | **Built.** `job_artwork`, `job_artwork_revisions` |
| `decision_source` including `customer_portal` | **Built**, and unused — the value was put there for this |
| `decided_name` as free text | **Built.** The person approving is usually not in our tables |
| Artwork on quotes, moving to the order on conversion | **Built 3 Dec 2026.** A proof can be approved before any order exists, and the approval follows the job |
| Public routes outside staff auth | **Built.** The shop, the lead webhook and Square's webhook already live there |
| Email sending (SMTP2GO) | **Built.** Quote emails, shipment notifications and the lead forms all send through it |
| The paperclip, so staff can see which jobs have proofs | **Built 3 Dec 2026** |

**What is new:** a token per revision, one public page, one email, the two handlers, and
a nudge back to the rep.

---

## The token, concretely

- One row per sent link: **the quote it is for**, a long random token, who it was sent
  to, when it was sent, when it was opened, when it was answered. The link is per quote
  because a quote may carry two stencils and the customer gets one link — see **How many
  proofs a job has**. Each proof on the page is approved or queried on its own.
- **A new revision supersedes the old one on the page.** The link stays live; what it
  shows changes. What must never happen is approving a drawing that has been superseded —
  the one failure here that produces a wrong stencil with a clean-looking approval on it —
  so an Approve submitted against a revision that is no longer current is refused, and the
  page says why rather than recording it.
- **Going back to an earlier version is a written request, not a button.** Chip, 3 Dec
  2026: *"Sometimes they will want to go back to a previous one and approve it, but that
  will have to be something they let us know in writing (in the change box)."*

  So the live link always shows the current proof. A customer who prefers Rev 2 presses
  **Request a change** and says so, and USSC records the approval against Rev 2 — with
  their words sitting on the job as the reason it went backwards. The alternative, a page
  of every revision each with its own Approve button, is how the wrong one gets approved
  by a mis-tap, and it is a tap nobody can later distinguish from a decision.
- **No expiry by time.** Proofs sit for weeks and a dead link is a phone call. Revoked by
  supersession and by the rep, not by the calendar.
- Rate-limited, and the token long enough that guessing is not a route in.

---

## How many proofs a job has

Chip, 3 Dec 2026: *"A majority of jobs just have one proof, the rest 2 and then the
occasional 3 and 4."*

So the common case is one drawing, approved first time, and the design should be shaped
for that rather than for the four-revision argument. One link, one proof, two buttons.

**Revisions** are handled above: the live link follows the current one. The case the
numbers above do not cover is a quote carrying **several different stencils** — two
designs on one job, each needing its own approval. The binder already allows it, so:

> **Decided, Chip, 3 Dec 2026:** *"if there are multiple proofs, one link."*
>
> One link per quote, showing every proof on it that is still waiting, each with its own
> Approve and Request-a-change. One drawing is then the ordinary case rather than a
> special one, and two drawings do not mean two emails the customer has to reconcile —
> or two links to keep straight when only one of the two needs changing.

That makes the link's subject **the quote**, not a revision: it stays live while anything
on the quote is still waiting, and the page shows whatever the current proofs are at the
moment it is opened. Supersession still applies per proof — a new Rev 3 simply changes
what that proof shows, without breaking the link for the other stencil beside it.

---

## Risks, in the order they will actually bite

**Email deliverability.** A proof link in a spam folder looks exactly like a customer
ignoring you, and you find out when the job is late. It is the single most likely reason
this disappoints.

> **Checked 3 December 2026, and deferred on purpose.** SPF authorises SMTP2GO; there is
> **no DKIM record** for it on usscproducts.com, and DMARC is `p=none` reporting to
> Brevo. Both live test emails arrived. Chip: do DKIM as part of building the Microsoft
> 365 integration, since that work touches the sending domain anyway and needs Shane, who
> owns the DNS. Tracked in [MICROSOFT_365.md](MICROSOFT_365.md) under *Sending from the
> CRM*. Until then, the quote page shows whether a link has been opened — which is the
> cheap way to catch a proof that never arrived.
>
> **Strengthened 3 December 2026.** "Never opened" covers both a customer who has not got
> to it and an email that never arrived, and those need opposite responses. SMTP2GO's
> webhook now tells us which: bounces, spam complaints and rejections are recorded and
> shown on `/proofs` and on the quote, in the provider's own words. See
> [EMAIL_EVENTS.md](EMAIL_EVENTS.md). DKIM is still outstanding.

**The link gets forwarded.** Mitigated by recording what we know rather than claiming
identity, and by showing the rep who it was sent to versus who typed their name.

**Approval on a superseded revision.** Mitigated by killing old links on a new revision.
Worth a test, because it is silent.

**Nobody clicks.** The honest one. If the answer is that customers still ring up, the
feature has not failed — the approval gets recorded by phone as it is now, and nothing is
worse than before. But the "every stencil has an approval" prize only lands if the link
is genuinely easier than the phone, which means the page has to work on a phone, in one
hand, with no instructions.

---

## Build order

1. ~~**Phase 1 — the loop.**~~ **Built 3 December 2026.** `proof_links` and
   `proof_responses` (migration 158), `ProofApprovalService`, `ProofController` on the
   public routes `/proof/{token}` and `/proof/{token}/respond`, the customer page, the
   invitation email, the notification to whoever wrote the quote, and a panel on the
   quote showing the link, whether it has been opened, and what came back. 34 assertions
   in `tests/ProofApprovalTest.php`.
2. ~~**Phase 2 — the paper trail.**~~ **Built 3 December 2026.** `/proofs` is the chase
   list: every live link in three buckets — **never opened** (usually a spam folder, and
   until DKIM is in place the only warning that an email did not arrive), **opened, no
   answer** (a nudge), and **answered**. The two waiting buckets are ordered oldest
   first, because that is the order you ring people in. It scopes itself to the quotes a
   person wrote for roles that see only their own work.

   `/proofs/{id}/sheet` is the printable approval, linked from each answer on the quote.
   It exists because **the live link can never be the record of what was agreed** — it
   always shows the current drawing, so a later revision silently changes what it shows.
   The sheet names one revision and freezes it, shows the drawing, and states in plain
   words that it proves possession of a mailbox and not a signature. 46 assertions in
   `tests/ProofApprovalTest.php`.
3. ~~**Phase 3 — approve and order.**~~ **Built 4 December 2026**, on Chip's decision:
   *"No, we can do it now. I tested that it worked."* The gate below said to wait for
   real customer use, and real customers do not touch USSCOS before go-live — so waiting
   meant waiting for cutover. Chip's call stands; the conditions designed for it were
   built exactly as written rather than loosened.

   A **separate** button, well below Approve, offered only when
   `ProofApprovalService::orderReadiness()` says the quote could actually be one: a
   customer rather than a lead, priced, payment terms set, lines on it, not already
   converted, not declined or expired. The total, the terms, the ship-to and their PO
   are shown immediately above it, and it asks for confirmation.

   Also only when **exactly one drawing is still waiting**. With two, approving one and
   ordering would commit a job whose other drawing nobody has agreed to, and the customer
   would have no way of knowing that is what they did.

   The readiness is checked **again** when the button is pressed, not trusted from the
   page — a quote can be edited, converted or declined while somebody is looking at it,
   and a stale tab is the ordinary way that happens.

   **If the order cannot be raised, the approval still stands.** It is recorded as a
   plain `approved`, the customer is told USSC will be in touch, and the notification to
   whoever wrote the quote says in words that the order was asked for, does not exist,
   and needs raising by hand. That outcome is the one where silence leaves two people
   each believing the other has it.

   `proof_responses.action` gained `approved_ordered` (migration 165) rather than a flag
   on the existing value: "approved" and "approved and ordered" are different events with
   different consequences, and that is exactly the question asked when somebody disputes
   an order. The binder sheet, the chase list and the quote page all say which happened.

   Staff see the reason the button is absent, on the quote page. A missing button with no
   explanation is how somebody concludes the feature is broken when the truth is that the
   quote has no payment terms on it.

~~Do not build phase 3 before phase 1 has been used on real jobs.~~ **Overtaken
4 December 2026** — see phase 3 above. The reasoning below is kept because it is the
argument the design answers, not because the gate still holds.

**Real use cannot happen before go-live.** Chip, 4 Dec 2026: "This is testing. No real
customer will use it." The only proof link in the database was sent to Chip himself on
3 December, opened four times and approved by him - which proves the loop works and says
nothing at all about whether a customer would use it.

So phase 3 is not a few weeks of use away. It is gated on go-live, plus however long it
then takes for real proofs to go out and come back. Read the gate that way rather than as
a build that is nearly unblocked.

The decision it waits on is genuinely unanswerable today: do customers click the link, or
do they still ring up? If they ring, phase 1 has not failed - the approval gets recorded
by phone exactly as it does now, and nothing is worse than before. But a button that lets
an outside party create a sales order is not the place to guess.

---

## Open questions for USSC

> **All four answered, 3 December 2026.** Kept here with the answers, because the
> reasoning behind a decision is the part that is lost first.

1. **Who gets told when a proof comes back?** *"Approval will go to whomever wrote the
   quote the file is attached to."* That is `quotes.created_by`, **not** `quotes.rep_id` —
   the same distinction as *processed by* versus *sales credit* on an order. Checked
   against the real data: of 21 quotes, 4 have no `rep_id` at all and on 2 the credited
   rep is somebody else. `created_by` is NOT NULL, so the notification always has an owner.

   **And only them.** *"No, only the created by."* The credited rep is not copied — one
   name, one owner, because a notification two people can see is one neither acts on.

2. **Must a change request give a reason?** *"Request a change, must state a reason."*
   Required, and the form does not submit without it.

3. **Does the proof page show the price?** Yes — the quote's lines and total, or the quote
   itself. Chip overrode the recommendation to leave it off, and the reasoning is in
   **What the customer sees**.

4. **One proof per job, or several?** Mostly one, sometimes two, occasionally three or
   four. Going back to an earlier revision is a written request through the change box,
   never a button. See **How many proofs a job has**.

---

## What is left to decide

Nothing. Every question is answered; the next step is phase 1 in **Build order**.
