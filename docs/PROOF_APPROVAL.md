# Online proof approval

**Status: designed, not built. Written 3 December 2026.**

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
- Three buttons.

### The three buttons

| Button | What it does | Why |
|---|---|---|
| **Approve this proof** | Asks for their name, records the approval against that revision, tells the rep | The whole point |
| **Request a change** | They type what is wrong. It comes back as a note on the job and nudges the rep | The loop that gets every stencil to an approval, instead of stalling at the first one that is not right |
| *(later)* **Approve and place the order** | Approves, and converts the quote | See below. Not in the first build |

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

- One row per sent link: the revision it is for, a long random token, who it was sent to,
  when it was sent, when it was opened, when it was answered.
- **A new revision kills the old links.** Rev 2 going out must make Rev 1's link dead, or
  somebody approves a drawing that has already been superseded — the one failure here
  that produces a wrong stencil with a clean-looking approval on it.
- **No expiry by time.** Proofs sit for weeks and a dead link is a phone call. Revoked by
  supersession and by the rep, not by the calendar.
- Rate-limited, and the token long enough that guessing is not a route in.

---

## Risks, in the order they will actually bite

**Email deliverability.** A proof link in a spam folder looks exactly like a customer
ignoring you, and you find out when the job is late. This deserves a check of the sending
domain's SPF/DKIM before anything leans on it. It is the single most likely reason this
disappoints.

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

1. **Phase 1 — the loop.** Token, public page, download/print, Approve, Request a change,
   rep notification. This is the whole idea and is worth having on its own.
2. **Phase 2 — the paper trail.** The printable approval sheet, and the record of opened
   versus answered so a rep can see "sent Tuesday, opened Tuesday, no answer".
3. **Phase 3 — approve and order**, under the conditions above, if phase 1 shows
   customers actually use it.

Phase 1 is roughly a day. Do not build phase 3 before phase 1 has been used on real jobs.

---

## Open questions for USSC

> One of four answered so far.

1. ~~**Who gets told when a proof comes back approved?**~~ **Answered, Chip, 3 Dec 2026:**
   *"Approval will go to whomever wrote the quote the file is attached to."*

   That is `quotes.created_by`, **not** `quotes.rep_id` — the same distinction as
   *processed by* versus *sales credit* on an order. Who keyed the quote is not
   necessarily who earns on it. Checked against the real data: of 21 quotes, 4 have no
   `rep_id` at all and on 2 the credited rep is somebody other than the person who wrote
   it. `created_by` is NOT NULL and always right for this, so the notification always has
   an owner.

   Still open, and small: **when the credited rep is a different person, should they be
   copied?** Default assumed here is no — one name, one owner, no shared inbox effect.
2. **Does a rejected proof need a reason?** Recommended yes, and required, for the same
   reason a failed QA check needed one: a rejection with no reason teaches nobody
   anything and generates a phone call to find out.
3. **Should the customer see the price on the proof page?** Recommended no for phase 1.
   The page is about the drawing. Price belongs on the quote they were sent, and putting
   it here invites a negotiation in the middle of an approval.
4. **Is one proof per job the norm, or several?** The binder already handles several, but
   it changes whether a link is per-revision or per-job. Per-revision is assumed here.
