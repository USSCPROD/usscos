-- Who collected a CPU order, and when.
--
-- Chip, 3 Dec 2026, describing how it already works: "Customer comes in, goes to Hannah,
-- she makes them sign and takes payment if needed. She prints out the receipt, grabs his
-- stuff and that order is complete."
--
-- The signature stays on paper and goes in her file; this is the system's half of the
-- same moment. A shipment at least has a carrier and a tracking number behind it — a
-- collection has nothing at all, so "I never picked that up" is an argument with no
-- record on either side of it. A name and a timestamp costs nothing at the counter and
-- settles it.
--
-- collected_by_name is free text on purpose. The person standing there is whoever the
-- customer sent — a driver, a foreman, a son — and is usually not in any of our tables.
-- Forcing it to match something would mean Hannah picking the nearest wrong option.

ALTER TABLE sales_orders
    ADD COLUMN collected_by_name VARCHAR(120) NULL AFTER packed_at,
    ADD COLUMN collected_at      DATETIME     NULL AFTER collected_by_name,
    -- Which of ours handed it over. The other half of the question: a dispute needs
    -- somebody who was there, not just a name on a line.
    ADD COLUMN collected_served_by INT UNSIGNED NULL AFTER collected_at,
    ADD CONSTRAINT fk_sales_orders_collected_by
        FOREIGN KEY (collected_served_by) REFERENCES users (id) ON DELETE SET NULL;
