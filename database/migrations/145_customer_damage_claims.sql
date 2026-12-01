-- Let a customer report a damaged or wrong delivery themselves, with photos.
--
-- Until now a complaint reached us by phone or email and somebody here typed it into
-- customer_issues. That works, but it loses the two things that settle a freight claim
-- fastest: the photographs, and the fact that they were taken on the day.
--
-- A claim raised this way is an ORDINARY ISSUE. It lands in the same queue, with the
-- same statuses, owner and promise fields, so nobody has a second list to watch. These
-- columns only record that the customer raised it and which sign-in did.

ALTER TABLE customer_issues
    ADD COLUMN source VARCHAR(20) NOT NULL DEFAULT 'staff'
        COMMENT 'staff | customer — who raised it'
        AFTER status,
    ADD COLUMN reported_by_login_id INT UNSIGNED NULL
        COMMENT 'customer_logins.id when the customer raised it themselves'
        AFTER reported_by,
    -- What the customer called their order when we could not offer them the right one
    -- to pick. Free text on purpose: a PO number, our order number, or "the pallet that
    -- came Tuesday" are all better than nothing.
    ADD COLUMN customer_reference VARCHAR(160) NULL
        COMMENT 'The order as the customer described it, when none was linked'
        AFTER sales_order_id,
    ADD KEY idx_issue_source (source, status);

-- The photographs.
--
-- Stored OUTSIDE the web root and served only through a signed-in staff route, like
-- lead artwork. A customer's upload served from our own origin is somebody else's file
-- running as us.
CREATE TABLE customer_issue_photos (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    issue_id      INT UNSIGNED NOT NULL,

    -- The name on disk: 32 hex characters and an extension, generated here. The
    -- customer's own filename is kept separately and never used to build a path.
    stored_name   VARCHAR(64)  NOT NULL,
    original_name VARCHAR(255) NULL,
    byte_size     INT UNSIGNED NULL,

    uploaded_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,

    KEY idx_photo_issue (issue_id, uploaded_at),

    CONSTRAINT fk_photo_issue FOREIGN KEY (issue_id)
        REFERENCES customer_issues (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
