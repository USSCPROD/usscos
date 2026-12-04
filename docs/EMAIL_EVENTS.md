# Knowing whether the email arrived

**Built 3 December 2026.** Endpoint `/webhook/smtp2go`, table `email_events`.

---

## Why

Proof approval phase 2 gave us a chase list that can say a link was **never opened**.
That one phrase covers two situations that need opposite responses:

- the customer has not got to it yet — leave it a day, then nudge;
- the email never arrived — a wrong address, a full mailbox, a spam filter. Nudging is
  useless; somebody has to find another address today.

From inside USSCOS the two are indistinguishable, and you find out which it was when the
job is late. SMTP2GO knows within seconds. Until now nobody asked it.

This is also the standing mitigation for the deliverability risk in
[PROOF_APPROVAL.md](PROOF_APPROVAL.md): **DKIM is still not set up** for usscproducts.com
and waits on the Microsoft 365 work. Until it is, mail is more likely to be filtered, and
this is the thing that tells you when it was.

---

## What is recorded

**Everything, for all outbound mail — not just proofs.** The webhook receives every event
for the account whether or not we store it, the table costs nothing extra, and *"did that
invoice ever arrive"* is the same question asked about a different document. Proofs are
simply the first place it is **shown**.

`email_events` keeps, per event: the provider's `email_id`, the event word, hard/soft on a
bounce, the recipient, the subject, the reason text **in the provider's own words**, the
server that rejected it, their timestamp where it could be read, and **the whole payload
as it arrived**.

That last one matters more than it looks. See below.

---

## What SMTP2GO actually provides

Checked against `developers.smtp2go.com` on 3 December 2026. The old support article
(`support.smtp2go.com`, article 223382787) now returns 403 to automated fetches;
`apidoc.smtp2go.com` redirects to the developer site, which is the current documentation.

| | |
|---|---|
| Method | POST |
| Body format | JSON **or** form-encoded — a per-webhook setting on their side, and **form is the default** |
| One event or many | **Not documented either way.** The flat parameter list implies one |
| Signature | **None. There is no HMAC and no signing scheme** |
| Timestamp format | Undocumented, but observed as ISO 8601 UTC — `2019-07-03T22:46:33Z` |
| Retries | Up to 48 hours, max 35 attempts; 10-second timeout |

Fields used here: `event`, `rcpt`, `email_id`, `time`, `message`, `context`, `host`,
`bounce`, `subject`. Note several of their other fields carry hyphens — `message-id`,
`user-agent`, `read-secs` — not underscores.

`event` is one of `processed`, `delivered`, `open`, `click`, `bounce`, `spam`,
`unsubscribe`, `resubscribe`, `reject`. There is no `hardbounce`/`softbounce`: hard versus
soft is the separate `bounce` field, and the docs give its values only in prose, so it is
compared case-insensitively.

**Confirmed against real payloads, 3 December 2026.** SMTP2GO's own *Test this webhook*
sent one of each of the four subscribed events to the live endpoint. All four returned
`HTTP 200 {"ok":true,"recorded":1}` and parsed correctly. What their test payloads showed
beyond the documentation:

- `time` is ISO 8601 UTC. It is stored here **converted to the server's timezone**, like
  every other timestamp in the system, so a bounce at `22:46Z` reads as `18:46`.
- The payload carries both `subject` and `Subject`, and both `message-id` and `Message-Id`.
  Only the lower-case ones are read.
- A `reject` also carries `srchost`; a `spam` event has an **empty** `message` and only
  `context: "feedback"` — which is why the wording on screen comes from the event type and
  not from the reason text.

**Because so much of this is undocumented, the intake is deliberately forgiving:** both
body formats are parsed without trusting the `Content-Type` header, a list of events works
as well as one, an event type nobody has written code for is stored as the word that
arrived rather than rejected, and a timestamp that cannot be read leaves a NULL instead of
a guess. The raw payload is kept beside every row, because when a payload does not match
the documentation the only thing that settles it is what actually turned up.

---

## Security

**There is nothing to verify.** No signature means no signature verification — writing
some would be theatre. What SMTP2GO offers instead is a static `Authorization` header that
*we* choose and configure on their side, so that is the protection:

- `SMTP2GO_WEBHOOK_TOKEN` in `.env`, compared with `hash_equals`;
- Bearer and Basic are both accepted, since which one is in use is a dropdown on their
  side and the value is the secret either way.

**This endpoint fails closed**, which is the opposite of `/webhook/lead`. That one must
stay open because the live WordPress site posts real customer leads to it without a
secret, and closing it takes lead capture down silently. Nothing legacy posts here — the
endpoint and its only sender were set up together — so an unauthenticated request is
refused, and an unset token refuses everything with a 503. SMTP2GO shows that as a failed
notification in their dashboard rather than letting it pass unnoticed.

It never returns a 500. A 500 buys 35 retries of a payload that will fail the same way
each time; the useful outcome is a 200 and the evidence in the log.

---

## Where it shows up

- **`/proofs`** — a new bucket, **Did not arrive**, above *Never opened*, because it is
  the only one of the three with a fact in it rather than an absence of news. It gives the
  provider's own reason, never paraphrased: a bounce in our words is one nobody can search
  for or quote back to a customer. A bounce that was answered anyway does not appear —
  they got it some other way, so there is nothing to chase.
- **The quote's proof panel** — the same message, above the opened/not-opened line, since
  a bounce the sender never sees may as well not have been recorded.
- **`/admin/email-failures` — "Undelivered mail"** — the whole-account view, for owners,
  admins and the bookkeeper (a rep sees their own failed proofs on `/proofs`). Addresses
  first, messages second: one address failing ten times is one thing to fix, not ten
  things to read. Each address is matched to the login, customer or lead it belongs to, so
  a row names a person rather than a string; where an address is both a login and a
  customer contact the login wins, because that is the one somebody can fix.

  Its empty state deliberately says when recording began and tells you to check the
  webhook before concluding all is well. **An empty screen that looks like good news while
  nothing is being recorded is the failure this whole piece of work exists to stop.**

A hard bounce and a soft one are worded differently on purpose: *"the address is wrong,
and will stay wrong"* versus *"temporarily undeliverable — a full mailbox or a server
problem"*. They need opposite responses.

---

## Setting it up on SMTP2GO

**Done 3 December 2026.** Recorded here because the next person to wonder why bounces
stopped arriving will look for it.

The SMTP2GO login is **info@stencilsplus.com**, and that one account holds all three
sending keys: `api-2C41E131E9F6` (usscproducts WordPress), `api-AAC41FDBAC86` (StencilsPlus
website) and `api-0137A9B74660` (**usscos** — this system). The webhook is scoped to the
usscos key alone, so `email_events` holds mail USSCOS sent and not two websites' traffic
that nothing here will ever look up.

Settings → Webhooks → Add Webhook:

| Field | Value |
|---|---|
| URL | `https://os.usscos.com/webhook/smtp2go` |
| Authorization | **Bearer**, value = `SMTP2GO_WEBHOOK_TOKEN` from the server's `.env` |
| Output type | **JSON** — the default is form-encoded; both are handled, but JSON is cleaner in the stored payload |
| Email events | Bounced, Rejected, Marked as spam, Delivered to recipient |
| Users | **api-0137A9B74660 (usscos) only** |

There is a **Test this webhook** button; failures are listed under **Settings → Webhooks →
Failed Notifications**, where they can be retried.

Free plans allow one webhook, paid plans up to ten.

---

## Known limits

- **A proof sent before this was built has no `email_id`**, so its bounce cannot be tied to
  it. The event is still recorded against the address.
- **A silent discard is not a bounce.** Some providers accept a message and drop it. Then
  there is no event at all and the link simply stays unopened — which is the honest
  answer, and the reason the *Never opened* bucket keeps its warning.
- `delivered` means the receiving server accepted it. It does not mean a person saw it.
- **A suppressed address never reaches the webhook as a bounce.** Once SMTP2GO has
  suppressed a recipient, later sends are `reject`ed at submission instead — which is why
  `reject` is subscribed and treated as a failure here. See the note below.

---

## Known bad addresses, and what USSCOS does about them

`email_events` holds what the provider **told** us. `unreachable_addresses` (migration
160) holds what somebody **knows** — a different strength of claim, kept in its own table
rather than mixed into the evidence, and shown separately on the screen.

An address listed there is **not silently skipped.** Skipping would swap a silent loss for
a quieter one. Staff mail addressed to it is sent to the fallback instead — the general
lead inbox, `lead_routing_general_email` — with a banner at the top naming who it was
meant for and quoting the reason, and `[for someone@example.com]` appended to the subject.
So the message reaches a person today and the reason travels with it.

Deliberate limits, all of them chosen so that **nothing is ever dropped**:

- An entry that redirects to itself sends to the dead address anyway. Better it bounces
  and leaves evidence than vanishes here leaving none.
- A comma-separated recipient list is left alone rather than half-rewritten.
- With no setting to read, there is still a fallback.
- **Customer mail is not touched.** Only staff notifications route through this: a proof
  link redirected to `sales@` would be a customer who never got their proof *and* a
  record saying it was sent.

Resolving an entry keeps the row. "We knew, and this is what we did about it" is worth
keeping.

---

## Found while setting this up: hpi@usscproducts.com is blocked

Herman's address — `hpi@usscproducts.com`, user 5, role `owner` — **hard-bounced on 26
November 2026 and is on SMTP2GO's suppression list.** Microsoft's reason:

> `550 5.4.1 Recipient address rejected: Access denied` … `previously hard-bounced and is
> currently blocked`

Every message USSCOS has sent him since has been **rejected at submission** — two lead
notifications on 30 November that nobody saw and nobody was told about. That is the entire
case for this piece of work, having already happened to an owner before it was built.

**The mailbox exists** — Chip confirmed it, 3 Dec 2026. Herman Irani is the owner of the
company. So this is not a wrong address, and the cause has been narrowed by what else is
working:

| Fact | Checked |
|---|---|
| `usscproducts.com` MX points at Microsoft 365 | `usscproducts-com.mail.protection.outlook.com` |
| SPF authorises SMTP2GO | `v=spf1 include:spf.protection.outlook.com include:spf.smtp2go.com -all` |
| **`chip@usscproducts.com` receives USSCOS mail normally** | Delivered, three times, 3 Dec |
| `hpi@usscproducts.com` is refused | `550 5.4.1 … Access denied` |
| DKIM for SMTP2GO | **Still absent** — no CNAME on any usual selector |

Same sender (`noreply@usscproducts.com`), same route, same domain, one mailbox accepts and
the other refuses. **That puts the cause on Herman's mailbox, not on DNS and not on the
tenant.** In Exchange Online, `5.4.1 Access denied` on a mailbox that exists is
characteristically a **message delivery restriction** — "require that all senders are
authenticated", or "accept only from senders inside the organisation". SMTP2GO is an
outside server even though it sends as the domain, so that setting refuses it while
internal Outlook mail arrives untouched, which is why nobody noticed.

For Shane, in the Exchange admin centre: *Recipients → Mailboxes →* `hpi@usscproducts.com`
*→ Mail flow → Message delivery restrictions*. See [MICROSOFT_365.md](MICROSOFT_365.md).

Order matters:

1. **Fix the mailbox setting first.**
2. **Then remove the suppression** at *Reports → Suppressions* in SMTP2GO. Clearing it
   while the mailbox still refuses just earns another hard bounce and another block.
3. **Then resolve the `unreachable_addresses` row**, so his mail stops being forwarded.

> **Deferred on purpose, 4 December 2026.** Chip: *"We will fix that when we are ready to
> do the 365 connection with everyone."* So steps 1 and 2 wait for that work. In the
> meantime his address is recorded in `unreachable_addresses` and **his notifications go
> to the general inbox instead of being thrown away** — which is the part that could be
> done from this side, and the part that was losing leads.
