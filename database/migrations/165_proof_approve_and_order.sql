-- "Approve and place the order" — proof approval phase 3.
--
-- Built 4 December 2026. Phase 1 recorded an approval and phase 2 made it chaseable and
-- printable. This is the third button: the customer approves the drawing AND says go
-- ahead, and the quote becomes a sales order without anybody keying it.
--
-- A SEPARATE ACTION, not a flag on the existing one. "Approved" and "approved and
-- ordered" are different events with different consequences, and recording them under
-- one value would mean nobody could ever tell afterwards which of the two happened -
-- which is the exact question asked when somebody disputes an order.
--
-- The condition for the button appearing at all is in ProofApprovalService
-- ::orderReadiness(): a customer rather than a lead, priced, terms set, lines on it, and
-- not already converted. It is checked again at the moment of submission, because a
-- quote can change between the page rendering and the button being pressed.
--
-- NOTE no semicolons in these comments. See the note in 054.

ALTER TABLE proof_responses
    MODIFY COLUMN action ENUM('approved', 'change_requested', 'approved_ordered') NOT NULL
        COMMENT 'approved_ordered also converted the quote - see proof_links.quote_id';
