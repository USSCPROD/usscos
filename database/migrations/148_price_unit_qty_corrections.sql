-- Correcting migration 146 with what the invoices actually say.
--
-- 146 populated price_unit_qty from uom_code, on the strength of a ratio computed across
-- each whole unit code. database/check_price_units.php was written to test that, and it
-- failed two of the three immediately — which is the only reason this is a migration and
-- not a pay dispute in January.
--
-- 55 Gal Drum: not decanted. Of the 26 invoice lines, most price out at exactly 1.00 per
-- drum. The whole 11.46 ratio that made the unit look wrong came from two SKUs whose own
-- descriptions say "30/55 Gallon" — those are 30 gallon drums sold by the gallon, and
-- they are handled by SKU below. Back to 1 for the rest.
UPDATE products SET price_unit_qty = 1 WHERE uom_code = '55 Gal Drum';

-- 5 Gal: inferred in 146 and wrong. The single invoice line carrying this code prices out
-- at 1.00 — it is sold as the pail, not by the gallon. 146 said out loud that this one was
-- a guess; it was a bad one.
UPDATE products SET price_unit_qty = 1 WHERE uom_code = '5 Gal';

-- The two zinc-rich primers, which are 30 gallon drums invoiced by the gallon. Their lines
-- divide by exactly 30, which is not a ratio anybody would arrive at by accident.
UPDATE products SET price_unit_qty = 30 WHERE sku IN ('PR-ZN.RI-55G', 'PR-B.ZN.RI-55G');

-- 5 Gal Pail stays at 5, but NOT because the data is clean. Of 3,209 lines, 1,861 price
-- out near 5 and 623 price out near 1: the same product is invoiced by the gallon on one
-- order and by the pail on the next, and no column on the product can be right for both.
-- 5 is right for the clear majority. The 623 will be costed at a fifth of their true
-- wholesale and will over-credit a rep, which is the direction that pays somebody money
-- they did not earn, so it is recorded here rather than left to be discovered.
--
-- This is an import artefact, not a bug: the extract carries whatever unit QuickBooks held
-- at the time. The lasting fix is already in place for anything invoiced from now on —
-- InvoiceRepository snapshots wholesale onto each line in that line's own unit, so a line
-- raised in USSCOS never has to be reinterpreted later.
