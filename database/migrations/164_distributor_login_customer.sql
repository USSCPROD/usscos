-- Which account a distributor login belongs to.
--
-- Built 4 December 2026. A distributor signs in to see THEIR OWN orders - the ones where
-- they are the customer. Until now there was no column saying which customer a login is,
-- and `distributor` was scoped exactly like a rep, through sales_reps.user_id ->
-- customers.sales_rep_id. A distributor owns no accounts, so that join matched nothing
-- and the portal would have been empty. It failed closed rather than leaking, which is
-- the right direction to fail, but it is the wrong question.
--
-- ONLY MEANINGFUL FOR role='distributor'. It is deliberately not an enum-guarded CHECK:
-- a login that changes role should not fail to save because of a column it no longer
-- uses, and the scope reads the role and the column together anyway.
--
-- ON DELETE RESTRICT, not SET NULL. A distributor login whose customer record vanished
-- would silently become a login scoped to nothing - which looks exactly like an empty
-- portal and exactly like a bug. Refusing the delete puts the question in front of a
-- person instead.
--
-- Chip, 4 Dec 2026, on what the portal is: "They only will see their orders. They can
-- search for ship to for the customers they shipped to. Their customers will not be in
-- our database." So there is no second tier of identity here - one login, one customer
-- record, and the people they sell to are an address on an order and nothing more.
--
-- NOTE no semicolons in these comments. See the note in 054.

ALTER TABLE users
    ADD COLUMN customer_id INT UNSIGNED NULL
        COMMENT 'The customer this login IS - distributor portal logins only' AFTER rep_code,
    ADD CONSTRAINT fk_users_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
        ON DELETE RESTRICT;
