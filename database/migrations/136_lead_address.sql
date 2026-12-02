-- Where the lead is.
--
-- The website quote forms have always asked for an address and `leads` has never
-- had anywhere to put one: the answers went into the notes paragraph and, since
-- migration 134, into the stored submission. Readable both ways, queryable
-- neither. "Show me quote requests from Georgia" had no answer, and territory
-- routing had nothing to route on.
--
-- All nullable. A lead is a stranger who filled in a form; location is optional
-- on every form that asks for it (Chip, 30 Nov 2026), so a NOT NULL column here
-- would reject the inquiries this is meant to record.
--
-- country is free text and deliberately has no default: writing 'US' into every
-- row would invent an answer nobody gave, and one of the 19 existing leads is
-- from Australia.

ALTER TABLE leads
    ADD COLUMN address_line1 VARCHAR(255) NULL AFTER website,
    ADD COLUMN address_line2 VARCHAR(255) NULL AFTER address_line1,
    ADD COLUMN city          VARCHAR(100) NULL AFTER address_line2,
    ADD COLUMN state         VARCHAR(50)  NULL AFTER city,
    ADD COLUMN postal_code   VARCHAR(20)  NULL AFTER state,
    ADD COLUMN country       VARCHAR(60)  NULL AFTER postal_code,
    ADD KEY idx_leads_state (state, created_at),
    ADD KEY idx_leads_postal (postal_code);
