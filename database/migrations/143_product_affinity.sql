-- "Customers who buy this also buy that", worked out once instead of per page load.
--
-- The obvious way to do this is a query at the moment somebody opens a customer: find
-- what they buy, find who else buys it, find what else those people buy. Written that
-- way against this data it took SEVENTY-FIVE SECONDS, which is not a feature, it is an
-- outage with a nice name.
--
-- So the arithmetic runs once over the whole book and lands here, and the customer page
-- does an indexed lookup. 385 products and under 10,000 customer-product pairs means
-- the whole computation takes seconds; the table is rebuilt by
-- database/build_product_affinity.php.
--
-- `lift` is the number that stops this recommending the best-seller to everybody:
--
--     lift = P(buys B | buys A) / P(buys B)
--
-- A lift of 1 means knowing they buy A tells you nothing about B. Below 1 and it is
-- evidence against. Only pairs meaningfully above 1 are stored, which is why white
-- field paint — which nearly everybody buys — recommends itself to nobody.

CREATE TABLE product_affinity (
    product_id         INT UNSIGNED NOT NULL COMMENT 'They bought this',
    related_product_id INT UNSIGNED NOT NULL COMMENT 'So consider this',

    -- How many customers bought both. The evidence behind the lift, kept so a
    -- suggestion can say how much it rests on.
    customers_together INT UNSIGNED NOT NULL,

    -- Customers who bought the anchor product at all, so confidence can be shown
    -- without a second query.
    customers_anchor   INT UNSIGNED NOT NULL,

    lift               DECIMAL(8,2) NOT NULL,

    computed_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (product_id, related_product_id),
    KEY idx_affinity_lift (product_id, lift)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
