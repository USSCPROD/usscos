# Microsoft 365 email in USSCOS — the plan

Written 1 Dec 2026. Nothing below is built yet.

> **Parked 1 Dec 2026.** Phase 1 is deferred — the plan is settled, the work is not
> scheduled. Pick this up by reading this file; every decision in it is recorded with
> its reasoning, so nothing needs re-deciding.
>
> **Do not have Shane create the client secret yet.** Its expiry clock starts the moment
> it is made, and an expired secret stops every connected mailbox at once. The
> registration and the secret belong at the start of the work, not before it. If he
> wants to get ahead, the useful things to settle now are the tenant questions —
> Conditional Access, whether user consent is permitted, and whether connecting should
> be restricted to a sales group — because those can change the design and cost nothing
> to ask early.

Shane is the Microsoft 365 administrator. Every step that needs a tenant-level decision
is his, and they are gathered in one place at the bottom so he can do them in a sitting.

---

## What exists today, and why this is not a rewrite

Mail already reaches USSCOS: a rep BCCs `crm@usscproducts.com`, a Power Automate flow
posts the message to `/api/email/inbound`, `EmailMatcher` puts it on a customer or lead,
and anything it cannot place waits at `/admin/email-intake`. See
[EMAIL_INTAKE.md](EMAIL_INTAKE.md).

That design said the quiet part out loud: BCC captures less, but it is opt-in per
message and nobody has to be told their inbox is being read. Moving to Graph is a change
of **transport**, not of storage or matching — `email_intake`, `EmailMatcher` and the
activity timeline all stay. That is the reason this is a few weeks and not a rewrite.

**The BCC route stays switched on.** It is the fallback when a token expires, and it is
the only way a rep on a phone can file a message deliberately.

---

## The decision that shapes everything else

Graph can read mail two ways, and they are not the same product.

**Delegated** — each rep signs in with their own Microsoft account, consents, and USSCOS
holds a refresh token that can act *as that person*. Reaches only their mailbox. Breaks
when they leave, which is correct.

**Application** — one app identity reads any mailbox in the tenant, narrowed by an
Application Access Policy. No rep ever signs in. Nothing visibly changes for them, which
is exactly the problem.

**Use delegated.** The requirement says "each salesperson authorizes their account
through Microsoft sign-in, including MFA", and that is also the honest option: a mailbox
is read because its owner agreed, and the consent screen says so in Microsoft's words,
not ours. Application permissions would make USSCOS able to read the whole company's
mail on the strength of one secret in a `.env` file. We are not building that.

---

## What gets stored, and what does not

This is the part to get right before any code, because it is the part that is hard to
walk back.

**Only mail that matches a customer or a lead is stored.** Every message is checked
against the addresses and domains we already know; a match is written to `email_intake`
exactly as a BCC'd one is today, and **everything else is discarded without being
written anywhere** — not to a table, not to a log.

That single rule does three things at once: it is the privacy answer a rep will ask for,
it keeps the database to a usable size, and it means the "selective import" requirement
is the default behaviour rather than a setting somebody has to find.

Three consequences worth stating plainly:

- A reply from a customer's personal Gmail will not match until somebody places it by
  hand. The unmatched queue at `/admin/email-intake` already exists for this.
- **We never store the password.** OAuth means we never see it.
- Attachments are **not** synced in the first phase. Metadata only, plus the body text.
  Pulling every attachment out of every matched message is a storage and liability
  question that deserves its own decision.

---

## Schema

Three new tables, one change to an existing one.

```
user_mail_accounts        one row per rep who has connected a mailbox
  user_id (unique)        our user
  provider                'microsoft'
  mail_address            the UPN the token is for, as Microsoft gives it
  tenant_id
  refresh_token_enc       encrypted at rest, never logged, never rendered
  scopes                  what they actually consented to
  delta_link              where the last sync got to
  status                  connected | needs_reconnect | disconnected
  last_sync_at, last_error, last_error_at
  connected_at, updated_at

email_links               an email attached to the thing it is about
  email_intake_id
  subject_type            Quote | Opportunity | SalesOrder | Issue
  subject_id

email_sync_runs           one row per sync attempt, kept ~30 days
  user_mail_account_id, started_at, finished_at
  fetched, matched, stored, status, error
```

`email_intake` gains: `user_mail_account_id` (whose mailbox it came through),
`graph_message_id`, `conversation_id` (threading, and how a reply finds its quote), and
`source` (`bcc` | `graph`), so the two routes are distinguishable forever.

Two notes on the detail:

- `message_id` stays **unique**. When a rep and a manager are both on the same thread,
  the message exists once, credited to whichever mailbox reached us first. Storing it
  twice would double every count made from this table.
- `refresh_token_enc` is encrypted with a key in `.env` (`MAIL_TOKEN_KEY`, AES-256-GCM).
  **Losing that key disconnects everybody** — recoverable, since each rep can reconnect
  in two clicks, but it belongs in the password manager on day one.

---

## Sync: poll on a delta, do not subscribe

Graph offers webhooks (change notifications). They are lower latency and they cost: a
public validation handshake, and a subscription that **expires and must be renewed** —
sources disagree on whether the ceiling is under seven days or about three, which is
itself a reason to be wary. A renewal job that silently stops is a sync that silently
stops, and that is the failure shape this codebase keeps running into.

**Phase 1 polls** every 5 minutes on a cron, using a delta query per connected mailbox:
Graph returns only what changed since `delta_link`. Cheap, restartable, and a missed run
costs five minutes rather than a gap nobody notices. Webhooks become worth it only if
somebody needs mail to land in seconds.

Handle, explicitly, because each has bitten someone:

- **429 throttling** — honour `Retry-After`, never busy-retry.
- **Invalid refresh token** (password change, consent revoked, 90 days unused) — set
  `status = needs_reconnect`, show it on the connection screen, email the rep. Do not
  retry in a loop.
- **An expired client secret** breaks *every* account at once. Put its expiry date in
  the calendar the day it is created.

---

## Sending from the CRM

`Mail.Send` as the signed-in rep. Graph puts the sent copy in their own Sent Items, so
the thread is intact in Outlook too — which is the thing that makes reps trust it.
Outbound goes into `email_intake` as `direction = outbound`, so the timeline reads as a
conversation rather than half of one.

Transactional mail — quotes, invoices, tracking — **stays on SMTP2GO**. It must send
whether or not anybody has connected a mailbox.

### Herman's mailbox refuses mail from USSCOS

**Open as at 3 December 2026.** `hpi@usscproducts.com` — Herman Irani, the owner of the
company — hard-bounced on 26 Nov with `550 5.4.1 Recipient address rejected: Access
denied` and is now suppressed at SMTP2GO, so everything USSCOS sends him is rejected at
submission. Two lead notifications on 30 Nov went nowhere, silently.

The mailbox exists, and `chip@usscproducts.com` receives the same mail from the same
sender over the same route without trouble. That points at a **message delivery
restriction** on Herman's mailbox — "require that all senders are authenticated" or
"accept only from senders inside the organisation" — which refuses SMTP2GO while internal
Outlook mail arrives normally.

For Shane: *Recipients → Mailboxes →* `hpi@usscproducts.com` *→ Mail flow → Message
delivery restrictions*. Once that is sorted, the suppression has to be cleared at SMTP2GO
*Reports → Suppressions*, in that order. Detail in [EMAIL_EVENTS.md](EMAIL_EVENTS.md).

### DKIM belongs to this piece of work

**Chip, 3 December 2026: do DKIM when the 365 API is built, not before.**

`usscproducts.com` publishes SPF that authorises both Outlook and SMTP2GO, but there is
**no DKIM record for SMTP2GO**, and DMARC is `p=none` with the reports going to
`rua@dmarc.brevo.com` rather than to anyone at USSC. So transactional mail currently goes
out SPF-aligned and unsigned.

Nothing is broken today — the proof-approval emails arrived at both test addresses on
3 Dec. But unsigned mail from a domain that also sends through Outlook is the kind of
thing that starts landing in junk quietly, and the customer-facing feature most exposed
to that is online proof approval, where a link in a spam folder is indistinguishable from
a customer ignoring you. See [PROOF_APPROVAL.md](PROOF_APPROVAL.md).

Doing it here rather than separately is the right call: this work touches the sending
domain anyway, and it needs Shane, who owns the DNS and the tenant. Three things to
settle in one sitting — SMTP2GO's DKIM selectors on usscproducts.com, DMARC reports
pointed somewhere USSC reads, and only then any move away from `p=none`.

## Follow-ups

Emailing a quote creates a task to chase it. When a reply arrives on the same
`conversation_id`, the task is marked as answered and the quote's follow-up state moves.
This is the whole reason for storing `conversation_id` and it is where the integration
earns its keep: not "we have your email", but "nobody has replied to that quote in six
days".

## Who can see what

- A rep sees mail on their own records; owners, admins and managers see everything —
  decided, and spelled out below under "who sees what".
- A message can be marked **private** by the person who owns it, hiding the body from
  everyone else while leaving the fact of it on the timeline.
- The connection screen (`/settings/mail`) shows status, last sync, last error, and
  **Disconnect**, which deletes the token and stops the sync, and says that it does not
  delete mail already filed.

---

## Phases

| | What | Rough size |
|---|---|---|
| **0** | Shane registers the app (below). Nothing to build. | an hour of his time |
| **1** | Connect / disconnect, token storage, delta polling (from the connection date — no backfill), matched mail on timelines, connection screen | the bulk of it |
| **2** | Send and reply from inside USSCOS | small, once 1 works |
| **3** | Attach to quote / opportunity / issue, reply-detected follow-up tasks | medium, the valuable part |
| **4** | Calendar, attachments, private-flag refinements | later, if wanted |

Stop after any phase and what exists still works. Phase 1 alone replaces the BCC habit.

---

## What Shane needs to do

In **Microsoft Entra admin centre → App registrations → New registration**:

1. **Name**: `USSCOS CRM`.
2. **Supported account types**: *Accounts in this organizational directory only* —
   single tenant.
3. **Redirect URI**: Web → `https://os.usscos.com/settings/mail/callback`
   (exact, including https and no trailing slash).
4. **Certificates & secrets** → new client secret, longest expiry offered. Send the
   **value** (not the ID) to Chip once, through something that is not email if possible;
   it is shown only at creation. **Write its expiry date in the calendar** — when it
   lapses, every connected mailbox stops syncing at once.
5. **API permissions** → Microsoft Graph → *Delegated*:
   - `offline_access` — so the connection survives the hour
   - `User.Read` — who signed in
   - `Mail.Read` — read matched mail
   - `Mail.Send` — phase 2, send as them
   - (`Calendars.Read` only if phase 4 happens)
6. **Grant admin consent** for the tenant — so a rep sees a normal sign-in rather than a
   consent screen their own policy may block.
7. Send over: **Application (client) ID**, **Directory (tenant) ID**, and the secret
   value. These go in `.env` as `MS_CLIENT_ID`, `MS_TENANT_ID`, `MS_CLIENT_SECRET`.

Worth asking him at the same time:

- Is there a **Conditional Access** policy that would block a non-Microsoft app, or
  require a compliant device? That decides whether this works from home.
- Should connecting be **restricted to a group** (sales only) rather than open to the
  whole tenant?
- Does the tenant allow **user consent** at all? If not, step 6 is not optional.

**Nothing on our side is blocked waiting for him** — the schema, the connection screen
and the matching all exist or can be built against a test tenant. The three values are
needed only to connect the first real mailbox.

---

## Decided: no backfill

**A connected mailbox syncs from the moment it is connected, and never reaches
backwards.** Chip, 1 Dec 2026.

Graph would happily hand over 90 days of history and it would make the timelines look
populated on day one. It would also import mail that was sent when nobody had agreed to
it being imported — including the half of every thread written by a customer. Consent
given today does not reach back over messages written in September.

What this costs, stated plainly so nobody is surprised by it:

- **The first week looks empty.** A rep connects, nothing appears, and the natural
  conclusion is that it is broken. Say so on the connection screen in as many words:
  *mail from here on, not before.*
- **A reply to a thread that started before connection still arrives**, because it is a
  new message. But the quote it refers to may not be linked, since the message that
  carried the quote was never stored. Phase 3 matches on `conversation_id`, and that
  thread has no stored first message to match against. It will settle itself within a
  cycle of quoting.
- **The BCC route still fills gaps deliberately.** Anyone who wants an old thread on a
  record can forward it to `crm@usscproducts.com` and place it — a per-message choice by
  the person who owns the mail, which is the right shape for an exception.

Implementation: on connect, take an **initial delta query and keep only its
`deltaLink`** — discard the page of current state it returns. The next poll then returns
changes since connection and nothing before it. Getting this wrong in the other
direction is loud rather than subtle: a first sync that imports thousands of messages is
obvious immediately.

---

## Decided: who sees what, and who goes first

**Managers see reps' customer mail.** Chip, 1 Dec 2026.

Concretely, by the roles that exist in `users.role`:

| Role | Sees |
|---|---|
| `owner`, `admin`, `manager` | Every stored message on every customer and lead |
| `rep`, `employee` | Messages on the records they can already see |
| `shipping`, `warehouse`, `readonly`, `distributor` | No mail at all |

This is a deliberate choice and it should be said out loud rather than discovered: a
message filed against a customer is a company record, not private correspondence, and
the people who answer for that account can read it. The honest way to run it is to tell
every rep that at the moment they connect — on the connection screen, before they click
— rather than letting them find out when a manager quotes their email back at them.

The **private flag** still exists and is the pressure valve: the owner of a message can
mark it private, which hides the body from everyone else while leaving the fact of it on
the timeline. Nothing disappears; a manager sees that a message exists, from whom and
when, and cannot read it. Anything genuinely personal should not be filed against a
customer in the first place, and the matching rule means it mostly cannot be.

**Chip connects first.** Owner, highest and most varied volume — a fortnight on his
mailbox alone will surface the matching misses, the throttling and the token edges
before anybody else is exposed to them. He will also be the first to meet the empty
first week, which is the right person to meet it.

Only when that fortnight is boring does a second mailbox connect.

---

## Open questions

None outstanding. The three that were here — who connects first, backfill, and manager
visibility — were all decided on 1 Dec 2026 and are recorded above.

---

Sources for the Graph specifics, checked 1 Dec 2026:
[change notifications overview](https://learn.microsoft.com/en-us/graph/change-notifications-overview),
[subscription update / lifetime](https://learn.microsoft.com/en-us/graph/api/subscription-update?view=graph-rest-1.0),
[delivery through webhooks](https://learn.microsoft.com/en-us/graph/change-notifications-delivery-webhooks).
The subscription-lifetime figure is disputed between sources; confirm against Microsoft
Learn before relying on it, which the polling design avoids having to do.
