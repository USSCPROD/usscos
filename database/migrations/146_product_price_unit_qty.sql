-- How many invoiced units one price-list price covers.
--
-- Found 2 Dec 2026 on Chris Danis's commission statement, which read -$85,244 at -4.9%
-- margin for 2026. Invoice 275594 sold 960 of ASRB at $11.78 and was costed at $86.25
-- each, for a $148k "loss" on one invoice. $86.25 is the price of a 5 gallon pail; the
-- invoice counts gallons. The commission query multiplied gallons by the price of five
-- of them.
--
-- Across all 75,869 invoice lines the signature is unmistakable. Every unit sold as one
-- container prices out at roughly what it sold for (18 oz Can 0.86, Case (12) 0.94, 1 Gal
-- 1.14, 2.6 Gal 1.00). Only the two that are decanted are wrong, and each is wrong by
-- about its own container size: 5 Gal Pail 4.40, 55 Gal Drum 11.46.
--
-- So this is not "a price is wrong". It is two different units sharing one column, and the
-- fix is to record which, rather than to guess from uom_code in SQL — that field already
-- holds both '1.32  Gal' and '1.32 Gal', and parsing it would turn a typo into a pay
-- dispute. Default 1 means every product is priced per invoiced unit until somebody says
-- otherwise, which is true of all but three codes.
ALTER TABLE products
    ADD COLUMN price_unit_qty DECIMAL(10,4) NOT NULL DEFAULT 1
    COMMENT 'Invoiced units covered by one price-list price (5 for a 5 gal pail sold by the gallon)'
    AFTER units_per_case;

-- Measured: both of these show the mismatch in the invoice history.
UPDATE products SET price_unit_qty = 5  WHERE uom_code = '5 Gal Pail';
UPDATE products SET price_unit_qty = 55 WHERE uom_code = '55 Gal Drum';

-- Inferred, NOT measured: 20 products carry '5 Gal' and none of them appear on an invoice
-- line, so there is no ratio to read. It is the same pail under a shorter name. If that
-- turns out to be wrong, database/check_price_units.php will say so the moment real
-- invoices land on it.
UPDATE products SET price_unit_qty = 5 WHERE uom_code = '5 Gal';
