-- Something went wrong for a customer, and somebody here owns putting it right.
--
-- Damaged shipments, shortages, the wrong item, a late delivery, paint that did not
-- cover, a color that did not match. Until now these lived in the notes on a customer,
-- or in somebody's inbox, which meant nothing could answer "what is still open", "who
-- is on it", or "what did we promise them".
--
-- Two tables: the issue, and every update made to it. The updates are separate rather
-- than an ever-appended text column so each one keeps its author, its time, and the
-- status it moved the issue to — a paragraph edited in place loses all three.
--
-- Links are nullable on purpose. A customer rings up about a damaged pallet before
-- anybody has found which order it was; requiring the order first would mean either not
-- recording the call or guessing, and both are worse than a link added five minutes later.

CREATE TABLE customer_issues (
    -- INT UNSIGNED throughout, matching customers.id and users.id. A plain INT makes
    -- the foreign key incompatible and the CREATE fails outright (migration 137).
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id        INT UNSIGNED NOT NULL,

    sales_order_id     INT UNSIGNED NULL,
    invoice_id         INT UNSIGNED NULL,
    product_id         INT UNSIGNED NULL,

    -- "batch information when available": what is written on the pail or the can. Text,
    -- because it is read off a label by whoever is standing in front of it.
    batch_lot          VARCHAR(80)  NULL,

    -- VARCHAR, not ENUM: the list will grow, and extending an enum is the ALTER that
    -- gets recorded as applied without having changed anything (migration 034).
    issue_type         VARCHAR(40)  NOT NULL COMMENT 'shipping_damage, shortage, wrong_item, late, quality, color, packaging, billing, other',
    status             VARCHAR(30)  NOT NULL DEFAULT 'open' COMMENT 'open, investigating, waiting_customer, resolved, closed',
    priority           VARCHAR(20)  NOT NULL DEFAULT 'normal' COMMENT 'low, normal, high, urgent',

    summary            VARCHAR(200) NOT NULL,
    detail             TEXT         NULL,

    -- What we told the customer we would do, and by when. Separate from the detail
    -- because a promise is the thing that gets checked, and it should be answerable
    -- without reading a paragraph.
    promised_action    TEXT         NULL,
    promised_by_date   DATE         NULL,

    assigned_to        INT UNSIGNED NULL,
    reported_by        INT UNSIGNED NULL,
    reported_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    resolution         TEXT         NULL,
    resolved_at        DATETIME     NULL,

    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    -- The queue reads "open, oldest first" and "mine": both are served by these.
    KEY idx_issue_status (status, priority, reported_at),
    KEY idx_issue_customer (customer_id, status),
    KEY idx_issue_assigned (assigned_to, status),
    KEY idx_issue_order (sales_order_id),
    KEY idx_issue_promised (promised_by_date),

    CONSTRAINT fk_issue_customer FOREIGN KEY (customer_id)
        REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every update, kept whole.
--
-- A status change with no words is still an update worth keeping: knowing an issue sat
-- at "investigating" for nine days is the finding.
CREATE TABLE customer_issue_updates (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    issue_id      INT UNSIGNED NOT NULL,
    user_id       INT UNSIGNED NULL,

    body          TEXT         NULL,
    status_from   VARCHAR(30)  NULL,
    status_to     VARCHAR(30)  NULL,

    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    KEY idx_update_issue (issue_id, created_at),

    CONSTRAINT fk_update_issue FOREIGN KEY (issue_id)
        REFERENCES customer_issues (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
