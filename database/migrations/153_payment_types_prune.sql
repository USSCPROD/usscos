-- Chip, 3 Dec 2026, looking at the Payment Type dropdown on a sales order:
-- "you didn't delete many of them. We don't need all of those."
--
-- The list was 32 entries, nearly all of them QuickBooks history: PRE-PAID and PRE-PAY
-- and PREPAID, SAMPLES and SAMPLES- FREE, Bad Debt, TBD, STENCILS PLUS, 1% 10 Net 30.
-- Migration 152 added Chip's list without touching any of it, so the dropdown got longer
-- rather than shorter — which is the opposite of the point.
--
-- Deactivated, never deleted. Four of these are referenced by live records (AMAZON by 19
-- invoices, Due on Receipt by 3 quotes, PAID CREDIT CARD and PREPAID WIRE TRANSFER by one
-- invoice each), and the FK elsewhere is ON DELETE SET NULL — a delete would succeed and
-- quietly blank the terms on those documents. Inactive keeps every old document readable
-- and only takes the name out of the pickers.
--
-- Anything retired here comes back with one click in Admin > Payment Type.

-- 1. The ten Chip named, spelled the way he wrote them.
--
-- Six already existed under QuickBooks' shouting. Renamed rather than re-added, so the
-- invoices already pointing at them keep pointing at them. The QuickBooks export sends
-- this name as TermsRefFullName; QuickBooks matches its Terms list without regard to
-- case, so "Check" still finds "CHECK" at the other end.
UPDATE payment_terms SET name = 'Check'       WHERE name = 'CHECK';
UPDATE payment_terms SET name = 'Net 90'      WHERE name = 'NET 90';
UPDATE payment_terms SET name = 'Cash'        WHERE name = 'CASH';
UPDATE payment_terms SET name = 'Prepaid'     WHERE name = 'PREPAID';
UPDATE payment_terms SET name = 'Samples'     WHERE name = 'SAMPLES';
UPDATE payment_terms SET name = 'Credit Card' WHERE name = 'CREDIT CARD';

-- 2. Everything else leaves the picker.
--
-- An explicit keep list, not a delete list: the next QuickBooks import that invents
-- "PRE PAY" would slip through a list of names to remove, and would not slip through
-- this. 'PAID CREDIT CARD' is deliberately not kept — it is flagged as a card type, so
-- an order on it would sit behind the payment gate for ever while its own name claims
-- the money is already in.
UPDATE payment_terms
   SET is_active = 0
 WHERE name NOT IN (
        'ACH',
        'Check',
        'Net 30',
        'Net 60',
        'Net 90',
        '50% Down 50% Due on Completion',
        'Samples',
        'Prepaid',
        'Cash',
        'Credit Card'
       );

-- 3. And the ten are on, whatever they were before.
UPDATE payment_terms
   SET is_active = 1
 WHERE name IN (
        'ACH',
        'Check',
        'Net 30',
        'Net 60',
        'Net 90',
        '50% Down 50% Due on Completion',
        'Samples',
        'Prepaid',
        'Cash',
        'Credit Card'
       );

-- 4. Days due, so the invoice due dates these drive are right.
--    Everything not a Net term is due now, which is what 0 means here.
UPDATE payment_terms SET days_due = 30 WHERE name = 'Net 30';
UPDATE payment_terms SET days_due = 60 WHERE name = 'Net 60';
UPDATE payment_terms SET days_due = 90 WHERE name = 'Net 90';
UPDATE payment_terms SET days_due = 0
 WHERE name IN ('ACH', 'Check', '50% Down 50% Due on Completion',
                'Samples', 'Prepaid', 'Cash', 'Credit Card');

-- 5. One type holds a shipment, and it is the card.
UPDATE payment_terms SET is_credit_card = CASE WHEN name = 'Credit Card' THEN 1 ELSE 0 END;
