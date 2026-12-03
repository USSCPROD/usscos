-- Chip, 3 Dec 2026: "Paid Credit Card is the same as credit card."
--
-- So the one invoice still pointing at PAID CREDIT CARD is moved onto Credit Card, and
-- the name stops being a thing the system knows about rather than merely a thing nobody
-- can pick. 153 took it out of the dropdown; this takes it out of the data.
--
-- The name was never a payment type anyway, it was a payment type and a status glued
-- together — and the invoice proves it: it says PAID CREDIT CARD and is overdue with the
-- whole balance still outstanding. Whether the card has been taken is what the payments
-- table is for; it is not something to spell into the name of a term, where nothing can
-- test it and it can go stale quietly, which is exactly what happened here.
--
-- The invoice was exported to QuickBooks in July and stays exported — qb_exported_at is
-- untouched, so this does not queue it to go over again.

UPDATE invoices
   SET payment_term_id = (SELECT id FROM (SELECT id FROM payment_terms WHERE name = 'Credit Card') x)
 WHERE payment_term_id = (SELECT id FROM (SELECT id FROM payment_terms WHERE name = 'PAID CREDIT CARD') y);

-- The row itself stays, inactive and unreferenced. Deleting it would gain nothing that
-- cannot be gained by leaving it alone, and a lookup row that has been live in a real
-- system is worth being able to look at again.
UPDATE payment_terms SET is_active = 0, is_credit_card = 0 WHERE name = 'PAID CREDIT CARD';
