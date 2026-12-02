-- Accounts a rep gets credit for but earns no commission on.
--
-- Chip, 2 Dec 2026, on SiteOne: "He did bring in the first SiteOne so his name is on that
-- one or two stores. He doesn't get commission from them, but he does get credit."
--
-- Credit and commission are two different things and this is the first account where they
-- part company. The rep keeps the attribution — the revenue is theirs, the account is
-- theirs, it belongs on their dashboard and in their customer list — and the commission
-- line reads $0.
--
-- This is per customer rather than per rep or per invoice, because it is a fact about the
-- account: anyone who sells to SiteOne earns nothing on it.
ALTER TABLE customers
    ADD COLUMN pays_commission TINYINT(1) NOT NULL DEFAULT 1
    COMMENT 'Rep earns commission on this account (credit is unaffected)'
    AFTER customer_type;

UPDATE customers
   SET pays_commission = 0
 WHERE company_name LIKE '%SITEONE%' OR company_name LIKE '%SITE ONE%';
