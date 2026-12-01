-- When we expect a customer to buy again, and who said so.
--
-- The order history already implies a rhythm: a school that buys every March, a
-- contractor every six weeks. Nothing acted on it, so a reorder was remembered or it
-- was missed, and the accounts that went quiet went quiet silently.
--
-- The expected date has three possible sources and they are NOT equally good:
--
--   auto     - worked out from invoice history. A guess, and only offered when there
--              are at least three orders to guess from.
--   rep      - somebody here set it, because they know something the history does not.
--   customer - the customer said so. The only one that is a fact.
--
-- The source is stored and shown, because "they told us March" and "the maths says
-- March" should never look the same on screen.
--
-- A row here exists only once somebody has adjusted, confirmed, snoozed or muted an
-- account. No row means the suggestion is whatever the history says, which is the
-- honest default and keeps this table small.

CREATE TABLE customer_reorders (
    -- INT UNSIGNED to match customers.id; a plain INT makes the foreign key
    -- incompatible and the CREATE fails outright (migration 137 learned this).
    customer_id     INT UNSIGNED NOT NULL PRIMARY KEY,

    expected_date   DATE         NULL COMMENT 'The operative date, whatever set it',
    source          VARCHAR(20)  NOT NULL DEFAULT 'rep' COMMENT 'rep | customer',

    -- A cadence somebody here knows and the history does not: "they buy every spring,
    -- whatever the invoices say". Used to roll the date forward after an order lands.
    interval_days   INT UNSIGNED NULL,

    confirmed_with  VARCHAR(120) NULL COMMENT 'Who at the customer said so',
    confirmed_at    DATETIME     NULL,

    -- Not now, ask me later. Distinct from muted: a snooze expires on its own.
    snoozed_until   DATE         NULL,

    -- This account does not reorder on a rhythm and should stop appearing. Kept as a
    -- flag rather than a deletion so it does not quietly come back next time the
    -- history shifts.
    is_muted        TINYINT(1)   NOT NULL DEFAULT 0,

    notes           TEXT         NULL,

    updated_by      INT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_reorder_expected (expected_date),
    KEY idx_reorder_muted (is_muted, snoozed_until),

    CONSTRAINT fk_reorder_customer FOREIGN KEY (customer_id)
        REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
