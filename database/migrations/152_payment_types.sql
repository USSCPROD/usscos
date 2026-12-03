-- One field, not two.
--
-- Chip, 3 Dec 2026: "On the sales orders, we have terms and payment type. We want to
-- delete terms and add under payment types ACH, Check, Net 30, Net 60, Net 90, 50% Down
-- 50% Due on Completion, Samples, Prepaid, Cash."
--
-- Sales orders and invoices carried both a Terms dropdown (this table) and a Payment type
-- dropdown (the sales_orders.payment_type enum added yesterday in 151). The distinction
-- was real on paper — when payment is due versus by what means — and useless in practice:
-- the people keying orders have one answer in their head, and asking it twice gets it
-- recorded inconsistently rather than twice as precisely.
--
-- This table wins because it is the one an admin can edit. The enum column stays where it
-- is, no longer written or read, rather than being dropped: two orders have a value in it
-- and a dropped column cannot be looked at again.
--
-- Nothing existing is removed. "Net 15" and "Due on Receipt" are not on Chip's list but
-- are referenced by customers and invoices already; deactivating one is now a job for
-- Admin > Payment Type, where it takes a click and leaves the history readable.
--
-- INSERT IGNORE, because payment_terms.name is UNIQUE and this file must survive being
-- re-run. "CREDIT CARD" already exists with is_credit_card = 1 and is deliberately not
-- re-inserted under a tidier name: the QuickBooks export matches on it.

INSERT IGNORE INTO payment_terms (name, days_due, is_credit_card, is_active) VALUES
    ('ACH',                             0, 0, 1),
    ('Check',                           0, 0, 1),
    ('Net 90',                         90, 0, 1),
    ('50% Down 50% Due on Completion',  0, 0, 1),
    ('Samples',                         0, 0, 1),
    ('Prepaid',                         0, 0, 1),
    ('Cash',                            0, 0, 1);

-- The orders table never had this column.
--
-- Found while merging the two fields: sales order create and edit both posted
-- payment_term_id and the repository has never written it, because sales_orders has had
-- no such column since 021. The Terms dropdown on an order has therefore been decorative
-- for the life of the system — chosen, submitted, and dropped on the floor, with the
-- order's terms taken from the customer record afterwards. Invoices do store it.
--
-- So this is the column the merged Payment Type field writes to.
ALTER TABLE sales_orders
    ADD COLUMN payment_term_id INT UNSIGNED NULL AFTER po_number,
    ADD CONSTRAINT fk_sales_orders_payment_term
        FOREIGN KEY (payment_term_id) REFERENCES payment_terms (id) ON DELETE SET NULL;
