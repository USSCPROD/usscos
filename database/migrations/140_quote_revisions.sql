-- Keep every version of a quote that existed, not just the current one.
--
-- Editing a quote overwrote it. When a customer says "you quoted me $4,100 last month"
-- there was nothing to check that against — the line items had been replaced and the
-- total recalculated, and the only trace was an activity_log line saying somebody
-- edited it.
--
-- A revision is a SNAPSHOT, taken of the version being replaced, at the moment it is
-- replaced. Not a second live quote: nothing points at a revision, nothing converts one
-- to an order, and no total anywhere is summed from this table. It is a record of what
-- was said, and it is read-only forever.
--
-- The snapshot is the whole quote and all of its line items as JSON, deliberately
-- denormalised. A revision that reads back differently because a product was renamed or
-- a price list changed is not a record of what was quoted — it is a reconstruction, and
-- reconstructions are what this table exists to stop being necessary.

CREATE TABLE quote_revisions (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,

    -- quotes.id is INT UNSIGNED; a plain INT makes the foreign key incompatible and the
    -- CREATE fails outright (migration 137 learned this).
    quote_id         INT UNSIGNED NOT NULL,

    -- The number this version carried while it was the live one. Revision 1 is the
    -- original, so the first edit of a quote produces a row numbered 1 and moves the
    -- live quote to 2.
    revision_number  INT UNSIGNED NOT NULL,

    snapshot         JSON         NOT NULL COMMENT 'The quote and its line items as they stood',

    -- Pulled out of the snapshot so the history list can be read without decoding every
    -- row. These are a copy, not a second source of truth: the snapshot is the record.
    total_amount     DECIMAL(12,2) NULL,
    line_count       INT UNSIGNED  NULL,

    -- Whether the customer ever saw this version. The point of the whole table: "you
    -- quoted me $4,100" is answerable only if we know which version went out.
    emailed_at       DATETIME     NULL,

    superseded_by    INT UNSIGNED NULL COMMENT 'The user whose edit replaced this version',
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_quote_revision (quote_id, revision_number),
    KEY idx_revision_quote (quote_id, created_at),

    CONSTRAINT fk_revision_quote FOREIGN KEY (quote_id)
        REFERENCES quotes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The version the live quote is on now. Every existing quote is revision 1: none of
-- them have a stored history, and claiming otherwise would be inventing one.
ALTER TABLE quotes
    ADD COLUMN revision_number INT UNSIGNED NOT NULL DEFAULT 1
        COMMENT 'Bumped each time an edit pushes the previous version into quote_revisions'
        AFTER status,
    ADD COLUMN emailed_at DATETIME NULL
        COMMENT 'When this version was last sent to the customer; cleared by an edit'
        AFTER revision_number;
