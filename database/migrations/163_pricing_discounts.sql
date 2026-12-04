-- Percentage discounts, alongside the flat agreed prices already in migration 131.
--
-- Chip, 4 December 2026: "If a customer doesn't have an agreed upon price (distributors
-- as well) then they get retail pricing. We need a % off, or a flat-rate pricing. Some
-- people like BSN get a % for everything. Some are just select products."
--
-- That is three shapes of deal, and until now only one of them could be recorded:
--
--   1. a flat price on one product        - migration 131, already here
--   2. a percentage off everything        - new, customers.discount_percent
--   3. a percentage off select products   - new, customer_product_prices.discount_percent
--
-- WHY A PERCENTAGE OFF RETAIL AND NOT OFF THE TIER. The tier ladder is close to dead
-- already: of 41,232 customers, 41,232 minus 12 have no customer_type at all, and exactly
-- one is marked Distributor. Only 150 of 2,122 active products carry a 2026 distributor
-- price. A percentage off a column that is empty on 93% of the catalogue would be a
-- discount that silently does nothing. Retail is the one price every product has.
--
-- The percentage is stored, not the resulting figure. A list price rise should carry the
-- customer's deal with it - that is what agreeing a percentage MEANS, and storing the
-- computed price instead would quietly turn their 20% into a smaller number every time
-- the list moved.
--
-- NOTE no semicolons in these comments. See the note in 054.

ALTER TABLE customers
    ADD COLUMN discount_percent DECIMAL(5,2) NULL COMMENT 'Percent off retail on everything - the BSN shape of deal' AFTER customer_type,
    ADD COLUMN discount_note VARCHAR(255) NULL COMMENT 'Why, and who agreed it' AFTER discount_percent;


-- A per-product row is now EITHER a flat price OR a percentage off retail.
--
-- unit_price becomes nullable so that a percentage row does not have to invent one. The
-- CHECK is what stops a row being both or neither - a row carrying a flat price and a
-- percentage has no single right answer, and whichever the code picked would be wrong
-- half the time and silent about it.
ALTER TABLE customer_product_prices
    MODIFY COLUMN unit_price DECIMAL(12,4) NULL,
    ADD COLUMN discount_percent DECIMAL(5,2) NULL COMMENT 'Percent off retail for this product - the alternative to unit_price, never both' AFTER unit_price,
    ADD CONSTRAINT chk_cpp_one_or_other CHECK (
        (unit_price IS NOT NULL AND discount_percent IS NULL)
        OR (unit_price IS NULL AND discount_percent IS NOT NULL)
    );
