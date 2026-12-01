-- What a customer actually does: the surfaces they mark, the equipment they run, the
-- products and colors they buy, and when they buy them.
--
-- This is the question a rep currently answers by reading back through old orders, or
-- by asking the customer again. The order history says WHAT was bought; it does not say
-- that they run a line-marking robot, that their fields are synthetic, or that they buy
-- in March before the season. That is what this holds.
--
-- One row per customer (customer_id is the primary key), because a customer either has
-- a profile or does not. No row means nobody has filled it in yet, which reads as
-- unknown — the honest answer — rather than as a set of empty answers.
--
-- The multi-answer fields are JSON arrays. MySQL 8 has a real JSON type and this is the
-- same shape lead_submissions already stores, so one habit covers both. The allowed
-- values live in PHP, so adding a surface or a pack size is an edit to one array rather
-- than an ALTER on a live table.

CREATE TABLE customer_profiles (
    -- Matches customers.id, which is INT UNSIGNED. A plain INT makes the foreign key
    -- incompatible and the CREATE fails outright (migration 137 learned this).
    customer_id        INT UNSIGNED NOT NULL PRIMARY KEY,

    surfaces           JSON         NULL COMMENT 'natural grass, synthetic turf, asphalt…',
    uses               JSON         NULL COMMENT 'football, soccer, parking lots…',
    equipment          JSON         NULL COMMENT 'walk-behind, ride-on, robot, aerosol wand…',
    products           JSON         NULL COMMENT 'bulk field paint, aerosol, traffic, stencils…',
    pack_sizes         JSON         NULL COMMENT '18 oz aerosol, 5 gal, 55 gal…',
    buying_season      JSON         NULL COMMENT 'spring, summer, fall, winter',

    -- Free text on purpose. A color is "white and Carolina blue, and the away kit is
    -- maroon"; a list of swatches would lose that and gain nothing.
    colors             VARCHAR(255) NULL,
    equipment_detail   VARCHAR(255) NULL COMMENT 'robot make and model, sprayer, anything specific',
    competitor_brand   VARCHAR(120) NULL COMMENT 'what they buy today, if not ours',

    -- When they buy, in their words: "every March" is more use than a date field that
    -- has to be guessed at.
    buying_pattern     VARCHAR(255) NULL,

    field_count        VARCHAR(60)  NULL COMMENT 'how many fields, lots or sites — text, since "about 12" is a real answer',

    notes              TEXT         NULL,

    updated_by         INT UNSIGNED NULL,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_profile_customer FOREIGN KEY (customer_id)
        REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
