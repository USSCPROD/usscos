-- Who owns a state's leads.
--
-- Chip, 2 Dec 2026: "We were doing round robin for the employees selected in the admin.
-- But if it is Michigan, it will go to Chris Danis. If no state, round robin."
--
-- So this does not replace the rota, it sits in front of it. A lead whose state belongs
-- to somebody goes to that person; everything else falls through to the round robin
-- exactly as before. That matters for the rota's fairness as much as anything: the
-- stored index only advances when the rota is actually used, so a run of Michigan leads
-- no longer silently pushes everyone else down the list.
--
-- "Not sure how this will work for future" — the shape is deliberately the smallest one
-- that answers today's question and can grow. One row per state. Adding a rep means
-- adding rows; moving a state means editing one. If territories ever need to be finer
-- than a state (a city, a product line, a national account), that is a new column on
-- this table rather than a different design.
CREATE TABLE lead_territories (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,

    -- The two-letter code, always. Leads arrive holding 'Michigan', 'MI' or 'mi'
    -- depending on which door they came in by, so App\Services\UsStates normalises
    -- before anything is compared. UNIQUE because a state has one owner: it is the
    -- whole point of the feature that "whose lead is it" has one answer.
    state_code  CHAR(2)      NOT NULL,

    -- A users.id, not a sales_reps.id. Leads are assigned to logins — leads.rep_id and
    -- the round robin pool are both user ids — and mixing the two id spaces is the
    -- mistake that has already cost this project a day.
    user_id     INT UNSIGNED NOT NULL,

    notes       VARCHAR(255) NULL COMMENT 'Why, for whoever inherits this',

    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_lead_territories_state (state_code),
    KEY idx_lead_territories_user (user_id),

    CONSTRAINT fk_lead_territories_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
