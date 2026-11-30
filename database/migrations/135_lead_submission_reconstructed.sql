-- A reconstructed submission is not a record of one.
--
-- Rows written by database/backfill_lead_submissions.php are parsed back out of
-- leads.notes, where the answers survived but the questions did not. The parse is
-- a good guess and nothing more, so it is marked, the lead page says so, and the
-- notes it came from are never touched.
--
-- Without this column the table would quietly mix "this is what arrived" with
-- "this is what we think arrived", and nothing on screen could tell them apart -
-- which is the exact fault the table was added to fix.

ALTER TABLE lead_submissions
    ADD COLUMN is_reconstructed TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'Parsed back out of leads.notes, not captured at submission'
        AFTER payload;
