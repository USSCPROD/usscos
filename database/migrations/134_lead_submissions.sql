-- The web form exactly as it arrived.
--
-- Until now a website enquiry was flattened into leads.notes: every answer run
-- together into prose, the field names lost, and the original payload thrown
-- away. The notification email got a labelled table while the CRM record - the
-- copy anyone actually works from - got the blob. This keeps the submission.
--
-- payload is the decoded form body, stored as JSON so a field added to a form
-- later needs no migration here. It is a RECORD: nothing rewrites it, and the
-- lead's own columns stay the editable copy.

CREATE TABLE IF NOT EXISTS lead_submissions (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    lead_id      INT UNSIGNED NOT NULL,
    form_type    VARCHAR(40)  NOT NULL COMMENT 'contact | paint_quote | stencil_quote',
    form_label   VARCHAR(100) NULL COMMENT 'What to call it on screen',
    source_site  VARCHAR(100) NULL,
    payload      JSON         NOT NULL,
    submitted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lead (lead_id, submitted_at),
    CONSTRAINT fk_lead_submissions_lead FOREIGN KEY (lead_id)
        REFERENCES leads (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
