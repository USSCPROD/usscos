-- What somebody here CONFIRMED about a lead, as opposed to what we guessed.
--
-- Fit and intent are scored from what the lead did and what they told the form, and
-- those are inferences. Authority, budget and timeline are not inferable from anything
-- — a web form cannot tell you whether the person filling it in can sign for it. They
-- have to be asked on a call, which means this table exists to hold answers, not
-- calculations.
--
-- Kept apart from the scores deliberately. A screen that mixes "we worked this out" with
-- "they told us on Tuesday" ends up trusted for the wrong half.
--
-- A row exists only once somebody has qualified the lead. No row means nobody has
-- spoken to them yet, which is a different thing from "we asked and they said no".

CREATE TABLE lead_qualification (
    -- leads.id is INT UNSIGNED; a plain INT makes the foreign key incompatible and the
    -- CREATE fails outright (migration 137 learned this).
    lead_id        INT UNSIGNED NOT NULL PRIMARY KEY,

    -- VARCHAR, not ENUM: these lists will be argued about and changed, and extending an
    -- enum is the ALTER that gets recorded as applied without having changed anything
    -- (migration 034). The allowed values live in PHP.
    authority      VARCHAR(20) NULL COMMENT 'decides | influences | passes_on | unknown',
    need           VARCHAR(20) NULL COMMENT 'urgent | clear | exploring | none',
    timeline       VARCHAR(20) NULL COMMENT 'this_month | this_quarter | this_year | no_date',
    budget         VARCHAR(20) NULL COMMENT 'approved | expected | none | unknown',

    -- What they actually said, in their words. The four fields above are for filtering;
    -- this is for the person who picks the lead up next.
    notes          TEXT        NULL,

    qualified_by   INT UNSIGNED NULL,
    qualified_at   DATETIME     NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_qual_timeline (timeline),
    KEY idx_qual_authority (authority),

    CONSTRAINT fk_qual_lead FOREIGN KEY (lead_id)
        REFERENCES leads (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
