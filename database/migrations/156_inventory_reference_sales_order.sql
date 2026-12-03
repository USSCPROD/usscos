-- The pallet scan has never actually moved any stock.
--
-- Chip, 3 Dec 2026: "In freight, when he scans what is on the pallet, that should update
-- the inventory." It was built, tested and deployed, and on the server every movement it
-- tried to write was refused: inventory_transactions.reference_type is an ENUM, it had no
-- 'sales_order' member, and MySQL runs here with STRICT_TRANS_TABLES. The log says so,
-- once per scan — "Data truncated for column 'reference_type'".
--
-- It failed quietly by design: the sync is wrapped so that a stock problem cannot stop a
-- man loading a pallet, and it returns a warning to the screen rather than an error. That
-- was the right call and it is also why this ran for a day looking like it worked. The
-- tests pass because they assert against a ledger stub, which has no enum — a schema the
-- code disagrees with is exactly what a stub cannot catch.
--
-- Adding the member rather than renaming what the code writes: 'sales_order' is the
-- honest name for a movement made when the goods left the rack for an order, hours or
-- days before any invoice exists, and the reassign-to-invoice step depends on the two
-- being tellable apart.

-- Left nullable with a NULL default, exactly as it is now: 33 existing movements have
-- no reference type at all and this is not the migration that decides what to do about
-- them. One member added, nothing else touched.

ALTER TABLE inventory_transactions
    MODIFY COLUMN reference_type
        ENUM('invoice','bill','adjustment','assembly','purchase_order','transfer',
             'return','count','fulfillment','sales_order') NULL DEFAULT NULL;
