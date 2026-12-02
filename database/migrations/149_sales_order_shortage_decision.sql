-- What the customer said to do about the part we do not have.
--
-- Chip, 2 Dec 2026, from a sales person and a shipping person in the room: a sales person
-- entering an order needs to know at that moment that an item is short, and the customer
-- is on the phone right then — which is the only moment anybody can ask them whether to
-- split the shipment (and pay twice for freight) or hold the order until stock arrives.
-- Shipping then needs to SEE that answer rather than ring the customer again.
--
-- One decision per order, not per line. Shipping gets one instruction per order and
-- cannot be handed two lines that contradict each other.
--
-- NULL is meaningful and is the default: it means nobody has recorded an answer. That is
-- NOT the same as "no shortage" — whether an order is short is worked out from stock at
-- the time it is read, because stock moves after the order is taken. An order with a
-- shortage and a NULL decision is one shipping must not pick, and it says so on screen.
ALTER TABLE sales_orders
    ADD COLUMN shortage_decision ENUM('split','hold') NULL
        COMMENT 'What the customer chose about short items; NULL means not asked yet'
        AFTER status,
    ADD COLUMN shortage_decided_by INT UNSIGNED NULL
        COMMENT 'Who recorded it - shipping is relying on this promise'
        AFTER shortage_decision,
    ADD COLUMN shortage_decided_at DATETIME NULL
        AFTER shortage_decided_by,
    ADD COLUMN shortage_note VARCHAR(255) NULL
        COMMENT 'Who at the customer agreed, and anything shipping needs'
        AFTER shortage_decided_at;

ALTER TABLE sales_orders
    ADD CONSTRAINT fk_so_shortage_decided_by
    FOREIGN KEY (shortage_decided_by) REFERENCES users(id) ON DELETE SET NULL;
