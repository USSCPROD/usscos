-- People at a customer, as opposed to the one person the account carries.
--
-- `customers` holds exactly one contact — first_name, last_name, email, phone — which
-- is the name QuickBooks has and the name that prints on an invoice. Real accounts have
-- several: somebody who decides, somebody who raises the PO, somebody in AP who pays it,
-- and somebody at the dock who takes delivery. Until now the second and third of those
-- lived in the notes, where nothing could filter, mail or count them.
--
-- The account contact is deliberately NOT moved in here. It is wired into invoices,
-- statements and the QuickBooks sync, and two editable copies of one person is how they
-- come to disagree. This table is the other people; the customer page shows both, and
-- says which is which.

CREATE TABLE customer_contacts (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    -- Matches customers.id, which is INT UNSIGNED; a plain INT here makes the foreign
    -- key incompatible and the CREATE fails outright.
    customer_id     INT UNSIGNED NOT NULL,

    first_name      VARCHAR(100) NOT NULL,
    last_name       VARCHAR(100) NULL,
    job_title       VARCHAR(120) NULL,

    -- VARCHAR, not ENUM, on purpose: the list of roles will grow, and extending an enum
    -- means an ALTER on a live table that is easy to record as applied without having
    -- actually changed the column (migration 034). The allowed values live in PHP.
    contact_role    VARCHAR(40)  NULL COMMENT 'purchasing, decision_maker, accounts_payable, operations, shipping, other',

    email           VARCHAR(255) NULL,
    phone           VARCHAR(40)  NULL,
    phone_ext       VARCHAR(10)  NULL,
    mobile          VARCHAR(40)  NULL,

    -- The person to call first among these. Not the same as the account contact above.
    is_primary      TINYINT(1)   NOT NULL DEFAULT 0,

    notes           TEXT         NULL,

    -- People leave. Deactivating keeps the history of who was spoken to and when,
    -- which deleting would take with it.
    is_active       TINYINT(1)   NOT NULL DEFAULT 1,

    created_by      INT UNSIGNED NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    KEY idx_contact_customer (customer_id, is_active, is_primary),
    KEY idx_contact_email (email),
    KEY idx_contact_name (last_name, first_name),

    CONSTRAINT fk_contact_customer FOREIGN KEY (customer_id)
        REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
