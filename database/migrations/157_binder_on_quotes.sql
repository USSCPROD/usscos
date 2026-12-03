-- A quote can hold files too.
--
-- Chip, 3 Dec 2026: "Can we let quotes hold files too? Like customer proofs."
--
-- Until now the binder hung off a sales order only, which meant the proof a customer
-- sent with their enquiry had nowhere to live until somebody accepted the quote. The
-- work happens before the order exists - that is the whole point of a proof.
--
-- ONE OWNER, NEVER TWO. A binder row belongs to a quote OR to a sales order, and the
-- CHECK enforces it. When the quote converts, the rows MOVE: sales_order_id is filled
-- in and quote_id is cleared, so the job binder on the new order shows the proof that
-- was approved before the order existed, and nothing has to look in two places. The
-- file itself does not move - the stored web path keeps working.
--
-- NO SECOND UPLOAD PATH. These are the same two tables, the same JobFileStore and the
-- same .htaccess that refuses to execute anything. A quote_documents table would have
-- meant a second route for bytes to arrive by, and the one that drifts is the one with
-- the hole in it.
--
-- NOTE no semicolons in these comments. See the note in 054.

ALTER TABLE job_artwork
    MODIFY COLUMN sales_order_id INT UNSIGNED NULL,
    ADD COLUMN quote_id INT UNSIGNED NULL AFTER sales_order_id,
    ADD CONSTRAINT fk_job_artwork_quote FOREIGN KEY (quote_id) REFERENCES quotes (id) ON DELETE CASCADE,
    ADD INDEX idx_job_artwork_quote (quote_id),
    ADD CONSTRAINT chk_job_artwork_owner CHECK (
        (sales_order_id IS NOT NULL AND quote_id IS NULL)
     OR (sales_order_id IS NULL     AND quote_id IS NOT NULL)
    );

ALTER TABLE job_documents
    MODIFY COLUMN sales_order_id INT UNSIGNED NULL,
    ADD COLUMN quote_id INT UNSIGNED NULL AFTER sales_order_id,
    ADD CONSTRAINT fk_job_documents_quote FOREIGN KEY (quote_id) REFERENCES quotes (id) ON DELETE CASCADE,
    ADD INDEX idx_job_documents_quote (quote_id),
    ADD CONSTRAINT chk_job_documents_owner CHECK (
        (sales_order_id IS NOT NULL AND quote_id IS NULL)
     OR (sales_order_id IS NULL     AND quote_id IS NOT NULL)
    );
