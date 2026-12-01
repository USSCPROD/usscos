-- Where else a customer takes delivery.
--
-- `customers` carries one ship-to block, and that is the account's own address. A school
-- district has a high school, a middle school and a maintenance yard; a chain has forty
-- stores. Until now the second address was typed onto the order by hand every time,
-- which is where the wrong-site deliveries come from.
--
-- The account's ship-to is NOT moved in here, for the same reason the account contact
-- was left on `customers` (migration 137): it is wired into orders, invoices, packing
-- slips and the QuickBooks sync, and two editable copies of one address is how they come
-- to disagree. These are the OTHER places, named.
--
-- Orders and quotes keep copying the address onto themselves as they already do. A
-- location is a convenience for filling that in, never a pointer the order reads later:
-- an order shipped to an address must still say that address in five years, after
-- somebody has edited or deleted the location it came from.

CREATE TABLE customer_locations (
    -- INT UNSIGNED to match customers.id; a plain INT makes the foreign key
    -- incompatible and the CREATE fails outright (migration 137 learned this).
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    customer_id    INT UNSIGNED NOT NULL,

    -- What the people there call it: "North High", "Maintenance yard", "Store 412".
    -- This is what somebody picks from a list, so it matters more than it looks.
    label          VARCHAR(120) NOT NULL,

    attn           VARCHAR(120) NULL COMMENT 'Name / Attn line as it should print',
    address_1      VARCHAR(255) NULL,
    address_2      VARCHAR(255) NULL,
    city           VARCHAR(100) NULL,
    state          VARCHAR(50)  NULL,
    postal_code    VARCHAR(20)  NULL,
    country        VARCHAR(60)  NULL COMMENT 'Blank means US',

    phone          VARCHAR(40)  NULL COMMENT 'The dock, not the office',

    -- Delivery instructions that belong to the place, not to the order: "no semi,
    -- box truck only", "gate code 4417", "deliveries before 2pm".
    notes          TEXT         NULL,

    -- Which of the named locations to offer first. Not the same as the account address,
    -- which is always offered and is not in this table.
    is_default     TINYINT(1)   NOT NULL DEFAULT 0,

    -- Sites close. Deactivating keeps the orders that went there readable as history,
    -- which deleting would not change but would make the list lie about what exists.
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,

    created_by     INT UNSIGNED NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_location_customer (customer_id, is_active, is_default),
    KEY idx_location_label (label),

    CONSTRAINT fk_location_customer FOREIGN KEY (customer_id)
        REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
