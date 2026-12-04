-- Addresses we know mail cannot reach, recorded by a person.
--
-- Built 4 December 2026. email_events holds what the provider TOLD us, which is evidence
-- and is only ever as old as the webhook. This table holds what somebody KNOWS, which is
-- a different claim and has to be kept apart from the evidence rather than mixed into it.
--
-- The case it was built for: hpi@usscproducts.com, the owner of the company, hard-bounced
-- on 26 Nov 2026 and suppressed at SMTP2GO. Everything USSCOS sends him is rejected at
-- submission and nobody is told. It cannot be fixed from this side - the mailbox refuses
-- outside senders and that is Microsoft 365 work, deliberately deferred. Chip, 4 Dec 2026
-- "We will fix that when we are ready to do the 365 connection with everyone."
--
-- So until then USSCOS has to STOP LOSING THINGS SENT TO HIM. An address listed here is
-- not silently skipped - silence is the whole problem. Mail addressed to it is sent to
-- the fallback instead, with a line at the top saying who it was meant for and why it
-- came here, so the message arrives somewhere a person reads.
--
-- resolved_at, not DELETE. When Herman's mailbox is fixed the row is resolved and the
-- history of "we knew, and this is what we did about it" survives.
--
-- NOTE no semicolons in these comments. See the note in 054.

CREATE TABLE IF NOT EXISTS unreachable_addresses (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    email         VARCHAR(190) NOT NULL,

    -- In the provider's words where we have them, so it can be quoted to whoever fixes it.
    reason        VARCHAR(1000) NOT NULL,

    -- Where the knowledge came from - a dashboard somebody read, a webhook event, a phone
    -- call. Recorded because "the provider told us" and "a person decided" are different
    -- strengths of claim and the screen says which.
    source        VARCHAR(80)  NOT NULL DEFAULT 'manual',

    -- Where its mail goes instead. NULL means the system fallback.
    redirect_to   VARCHAR(190) NULL,

    noted_by      INT UNSIGNED NULL,
    noted_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    resolved_at   DATETIME     NULL,
    resolved_by   INT UNSIGNED NULL,

    CONSTRAINT fk_unreachable_noted_by FOREIGN KEY (noted_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_unreachable_resolved_by FOREIGN KEY (resolved_by) REFERENCES users (id) ON DELETE SET NULL,

    UNIQUE KEY uq_unreachable_email (email),
    INDEX idx_unreachable_open (resolved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- The one we know about. Quoted from SMTP2GO's own suppression list and the Exchange
-- Online rejection behind it, read in their dashboard on 3 Dec 2026.
INSERT INTO unreachable_addresses (email, reason, source, redirect_to)
SELECT 'hpi@usscproducts.com',
       '550 5.4.1 Recipient address rejected - Access denied (Exchange Online). Hard-bounced 26 Nov 2026 and suppressed at SMTP2GO, so later sends are rejected at submission. The mailbox exists - it refuses outside senders, which is a delivery restriction only a 365 admin can lift. See docs/EMAIL_EVENTS.md.',
       'smtp2go suppression list, read 3 Dec 2026',
       NULL
WHERE NOT EXISTS (SELECT 1 FROM (SELECT email FROM unreachable_addresses) AS existing WHERE existing.email = 'hpi@usscproducts.com');
