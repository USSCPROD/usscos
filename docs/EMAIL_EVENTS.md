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
| Timestamp format | **Not documented**, and they publish no sample payload |
| Retries | Up to 48 hours, max 35 attempts; 10-second timeout |

Fields used here: `event`, `rcpt`, `email_id`, `time`, `message`, `context`, `host`,
`bounce`, `subject`. Note several of their other fields carry hyphens — `message-id`,
`user-agent`, `read-secs` — not underscores.

`event` is one of `processed`, `delivered`, `open`, `click`, `bounce`, `spam`,
`unsubscribe`, `resubscribe`, `reject`. There is no `hardbounce`/`softbounce`: hard versus
soft is the separate `bounce` field, and the docs give its values only in prose, so it is
compared case-insensitively.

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

A hard bounce and a soft one are worded differently on purpose: *"the address is wrong,
and will stay wrong"* versus *"temporarily undeliverable — a full mailbox or a server
problem"*. They need opposite responses.

---

## Setting it up on SMTP2GO

One-off, in the SMTP2GO dashboard (Chip's login), **Settings → Webhooks → Manage Webhooks
→ Add Webhook**:

| Field | Value |
|---|---|
| URL | `https://os.usscos.com/webhook/smtp2go` |
| Authorization | **Bearer**, value = `SMTP2GO_WEBHOOK_TOKEN` from the server's `.env` |
| Output type | **JSON** — the default is form-encoded; both are handled, but JSON is cleaner in the stored payload |
| Email events | `bounce`, `spam`, `reject` at minimum. `delivered` is useful and harmless |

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
