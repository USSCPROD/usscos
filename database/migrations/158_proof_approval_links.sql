-- Letting the customer approve a proof without a phone call.
--
-- Designed in docs/PROOF_APPROVAL.md, decided with Chip on 3 December 2026. The whole
-- point is that some customers have no way to send a signed proof back - no scanner, no
-- printer - so today their approval is a phone call, and a phone call leaves nothing
-- behind. A link they can open on a phone turns the hardest thing they can do into the
-- easiest.
--
-- NO LOGIN, ON PURPOSE. A login would exclude exactly the people this is for. The link
-- carries a long random token instead. It proves possession of the email it was sent to,
-- NOT identity - so what gets recorded is what is actually known: the address it went
-- to, the name they typed, when, and from where. A record that overclaims is worth
-- nothing the first time somebody tests it.
--
-- ONE LINK PER QUOTE, not per drawing. Chip: "if there are multiple proofs, one link."
-- A quote can carry two stencils, and two links would be two emails for the customer to
-- reconcile. The link stays live while anything on the quote is still waiting, and each
-- proof on the page is approved or queried on its own.
--
-- NOTE no semicolons in these comments. See the note in 054.

CREATE TABLE IF NOT EXISTS proof_links (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quote_id        INT UNSIGNED NOT NULL,

    -- 64 hex characters from random_bytes. Long enough that guessing is not a route in.
    token           CHAR(64)     NOT NULL,

    sent_to         VARCHAR(190) NOT NULL COMMENT 'The address it was emailed to - half of what an approval actually proves',
    sent_by         INT UNSIGNED NULL     COMMENT 'Whoever sent it. The answer goes back to the person who wrote the quote',
    sent_at         TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- "Sent Tuesday, opened Tuesday, no answer" is a different conversation from
    -- "sent Tuesday, never opened", which is usually a spam folder.
    opened_at       DATETIME     NULL,
    opened_count    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_opened_ip  VARCHAR(45)  NULL,

    -- Revoked by hand when a quote is withdrawn or a link goes to the wrong address.
    -- There is deliberately no expiry by time: proofs sit for weeks, and a link that
    -- died on a timer is a phone call, which is the thing being abolished.
    revoked_at      DATETIME     NULL,
    revoked_by      INT UNSIGNED NULL,

    CONSTRAINT fk_proof_link_quote FOREIGN KEY (quote_id) REFERENCES quotes (id) ON DELETE CASCADE,
    CONSTRAINT fk_proof_link_sender FOREIGN KEY (sent_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_proof_link_revoker FOREIGN KEY (revoked_by) REFERENCES users (id) ON DELETE SET NULL,

    UNIQUE KEY uq_proof_link_token (token),
    INDEX idx_proof_link_quote (quote_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- What came back, kept whatever it was.
--
-- The approval itself still lands where every other approval lands - on the artwork
-- revision, with decision_source 'customer_portal' - so the binder has one answer to
-- "which version did they sign off" no matter how it arrived. This table is the other
-- half: the circumstances, which the revision has no room for, and the change requests,
-- which are not decisions at all.
CREATE TABLE IF NOT EXISTS proof_responses (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    proof_link_id   INT UNSIGNED NOT NULL,
    revision_id     INT UNSIGNED NOT NULL COMMENT 'The exact drawing they were looking at',

    action          ENUM('approved', 'change_requested') NOT NULL,

    -- Required on a change request. Chip: "Request a change, must state a reason."
    -- A rejection with no reason turns into a phone call to find out what was wrong,
    -- which is the call this whole feature exists to avoid.
    body            VARCHAR(2000) NULL,

    respondent_name VARCHAR(150) NOT NULL COMMENT 'What they typed. Not verified, and never presented as if it were',
    respondent_ip   VARCHAR(45)  NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_proof_response_link FOREIGN KEY (proof_link_id) REFERENCES proof_links (id) ON DELETE CASCADE,
    CONSTRAINT fk_proof_response_rev  FOREIGN KEY (revision_id) REFERENCES job_artwork_revisions (id) ON DELETE CASCADE,

    INDEX idx_proof_response_link (proof_link_id),
    INDEX idx_proof_response_rev (revision_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
