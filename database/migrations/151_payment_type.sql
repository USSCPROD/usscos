-- How this order is being paid for, agreed when it is taken.
--
-- Chip, 2 Dec 2026: "SO #29 and others do not have type payment listed. I need this on
-- all sales orders and invoices. Sales Orders that are credit card can not go to
-- shipping until paid."
--
-- NOT the same thing as sales_orders.payment_method, which already exists and is easily
-- confused with it. That column is written by collectPayment() and records how money
-- that HAS ARRIVED was taken; it is null on every unpaid order, which is exactly why
-- SO #29 shows nothing. This column is the arrangement made with the customer at order
-- time, and it has a value from the moment the order is keyed.
--
-- 'terms' is on account — the common answer for a trade customer, and the one the
-- shipping gate cares about precisely because it is NOT a card. It overlaps with
-- payment_term_id by design: that says WHEN (Net 30), this says WHAT.
--
-- Null is allowed, and means nobody has said. The 80 orders already in the system have
-- no answer and inventing one for them would be making it up.
ALTER TABLE sales_orders
    ADD COLUMN payment_type ENUM('credit_card','check','ach','cash','wire','terms','other') NULL
        COMMENT 'Agreed method for this order; NOT payment_method, which records money received'
        AFTER payment_method;

ALTER TABLE invoices
    ADD COLUMN payment_type ENUM('credit_card','check','ach','cash','wire','terms','other') NULL
        COMMENT 'Agreed method; carried from the sales order where there is one'
        AFTER payment_term_id;

-- The two orders that have already been paid by card said so in payment_method. That is
-- a fact, not a guess, so it can be carried across.
UPDATE sales_orders
   SET payment_type = 'credit_card'
 WHERE payment_method = 'credit_card' AND payment_type IS NULL;
