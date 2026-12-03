-- What the mail provider told us happened after we pressed send.
--
-- Built 3 December 2026, after proof approval phase 2. The chase list can say a proof
-- link was never opened, which covers two different situations: the customer has not got
-- to it yet, and the email never arrived at all. Those need opposite responses and look
-- identical from here. SMTP2GO knows which it was within seconds, and until now nobody
-- asked it.
--
-- THE RECORD IS KEPT FOR ALL MAIL, not only proofs. The webhook receives every event for
-- the account whether or not we store it, the table costs nothing extra, and "did that
-- invoice ever arrive" is the same question asked about a different document.
--
-- NO SIGNATURE EXISTS TO VERIFY. SMTP2GO publishes no HMAC or signing scheme - checked
-- against developers.smtp2go.com on 3 Dec 2026. The endpoint is protected by a bearer
-- token we choose and configure on their side, so the raw payload is kept here as it
-- arrived: when a payload does not match the documentation, the only thing that settles
-- it is what actually turned up.
--
-- NOTE no semicolons in these comments. See the note in 054.

CREATE TABLE IF NOT EXISTS email_events (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    -- SMTP2GO's own identifier, from data.email_id on the send response and email_id on
    -- the webhook. This is the only thing that ties an event back to a particular send.
    email_id        VARCHAR(120)  NULL,

    -- processed, delivered, open, click, bounce, spam, unsubscribe, resubscribe, reject.
    -- Deliberately VARCHAR and not an ENUM - a provider adding an event type should land
    -- in the table as an unfamiliar word, not be rejected at the door.
    event           VARCHAR(40)   NOT NULL,

    -- hard or soft, on a bounce event only. A hard bounce means the address is wrong and
    -- will stay wrong. A soft one is a full mailbox and may clear on its own.
    bounce_type     VARCHAR(20)   NULL,

    recipient       VARCHAR(190)  NULL COMMENT 'rcpt - the address it was addressed to',
    subject         VARCHAR(500)  NULL,

    -- The provider's own words about what went wrong. Shown to staff as given - a bounce
    -- paraphrased is a bounce that cannot be searched for or quoted to anybody.
    reason          VARCHAR(1000) NULL COMMENT 'message, and context where it adds anything',
    remote_host     VARCHAR(190)  NULL COMMENT 'The recipient server that bounced it',

    occurred_at     DATETIME      NULL COMMENT 'Their time field, where it could be read',

    -- Exactly what arrived. See the note above about having no signature to check.
    payload         JSON          NULL,

    created_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_email_event_email (email_id),
    INDEX idx_email_event_recipient (recipient),
    INDEX idx_email_event_kind (event),
    INDEX idx_email_event_when (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Which send a proof link was, so a bounce arriving minutes later can be pointed at the
-- proof it belongs to rather than only at an address.
--
-- Nullable on purpose and never required: an invitation that goes out while the provider
-- is having a bad afternoon still has to produce a usable link, and a link with no
-- email_id is only one that cannot be correlated, not a broken one.
ALTER TABLE proof_links
    ADD COLUMN email_id VARCHAR(120) NULL COMMENT 'SMTP2GO data.email_id for the invitation' AFTER sent_to,
    ADD INDEX idx_proof_link_email (email_id);
