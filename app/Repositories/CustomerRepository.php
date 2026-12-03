<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\Repository;

class CustomerRepository extends Repository
{
    protected function getTable(): string
    {
        return 'customers';
    }

    public function search(string $term, array $columns = [], int $limit = 50): array
    {
        $term   = '%' . $term . '%';
        $params = [$term, $term, $term, $term];

        // A rep looks up customers from the sales order form, and this query had no
        // scope on it at all — so typing two letters returned every account in the
        // database with its phone, email and balance, including other reps'. The
        // customers LIST was scoped and this was not, which is the kind of gap that
        // only shows up where somebody actually types.
        [$scopeSql, $scopeParams] = \App\Services\AccessScope::customerCondition('customers');

        if ($scopeSql !== '') {
            $scopeSql = ' AND ' . $scopeSql;
            array_push($params, ...$scopeParams);
        }

        $params[] = $limit;

        return Database::select("
            SELECT id, company_name, quickbooks_name, phone, email, qb_balance, is_active
            FROM customers
            WHERE (company_name LIKE ? OR quickbooks_name LIKE ? OR phone LIKE ? OR email LIKE ?)
            AND is_active = 1
            {$scopeSql}
            ORDER BY company_name ASC
            LIMIT ?
        ", $params);
    }

    public function paginateWithBalance(int $page, int $perPage, string $search = '', string $filter = 'all', string $rep = ''): array
    {
        $params     = [];
        $conditions = ['1=1'];

        // Reps and distributors only ever see their own customers.
        [$scopeSql, $scopeParams] = \App\Services\AccessScope::customerCondition('c');
        if ($scopeSql !== '') {
            $conditions[] = $scopeSql;
            array_push($params, ...$scopeParams);
        }

        if ($search !== '') {
            $conditions[] = '(c.company_name LIKE ? OR c.quickbooks_name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)';
            $s = '%' . $search . '%';
            array_push($params, $s, $s, $s, $s);
        }

        if ($rep === 'none') {
            $conditions[] = 'c.sales_rep_id IS NULL';
        } elseif ($rep !== '') {
            $conditions[] = 'c.sales_rep_id = ?';
            $params[]     = (int)$rep;
        }

        if ($filter === 'balance') {
            $conditions[] = 'c.qb_balance > 0';
            $conditions[] = 'c.parent_id IS NULL';
        } elseif ($filter === 'inactive') {
            $conditions[] = 'c.is_active = 0';
            $conditions[] = 'c.parent_id IS NULL';
        } else {
            $conditions[] = 'c.is_active = 1';
            $conditions[] = 'c.parent_id IS NULL';
        }

        $where  = 'WHERE ' . implode(' AND ', $conditions);
        $offset = ($page - 1) * $perPage;

        $total = (int)(Database::selectOne(
            "SELECT COUNT(*) as total FROM customers c $where",
            $params
        )['total'] ?? 0);

        $rows = Database::select(
            "SELECT c.id, c.company_name, c.quickbooks_name, c.phone, c.email,
                    c.qb_balance, c.is_active, c.parent_id,
                    sr.name AS sales_rep_name, sr.rep_type AS sales_rep_type
             FROM customers c
             LEFT JOIN sales_reps sr ON sr.id = c.sales_rep_id
             $where
             ORDER BY c.company_name ASC
             LIMIT $perPage OFFSET $offset",
            $params
        );

        return [
            'data'         => $rows,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => (int)ceil($total / $perPage),
            'from'         => $offset + 1,
            'to'           => min($offset + $perPage, $total),
        ];
    }

    /**
     * Customers that look like the one being entered, for duplicate warnings.
     *
     * Deliberately NOT access-scoped. A rep must be stopped from re-adding a company
     * that already belongs to someone else, and they cannot see that record — so the
     * search runs across every customer and the caller decides how much to reveal.
     * Scoping this would defeat the entire point of the check.
     *
     * Matching is intentionally loose: an exact-name check alone misses "ABC Paint Co"
     * against "ABC Paint Company", which is exactly how duplicates get created.
     *
     * @param int|null $excludeId customer being edited, so it can't match itself
     */
    public function findPossibleDuplicates(string $companyName, string $email = '', string $phone = '', ?int $excludeId = null): array
    {
        $name = $this->normaliseName($companyName);

        if ($name === '' && $email === '' && $phone === '') {
            return [];
        }

        $clauses = [];
        $params  = [];

        if ($name !== '') {
            // Compare on a normalized form so punctuation and common suffixes don't hide a match.
            $clauses[] = "REPLACE(REPLACE(REPLACE(REPLACE(LOWER(c.company_name), '.', ''), ',', ''), '-', ''), ' ', '') LIKE ?";
            $params[]  = '%' . str_replace(' ', '', $name) . '%';

            $clauses[] = "REPLACE(REPLACE(REPLACE(REPLACE(LOWER(c.quickbooks_name), '.', ''), ',', ''), '-', ''), ' ', '') LIKE ?";
            $params[]  = '%' . str_replace(' ', '', $name) . '%';
        }

        if (trim($email) !== '') {
            $clauses[] = 'LOWER(c.email) = ?';
            $params[]  = strtolower(trim($email));
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) >= 7) {
            // Compare digits only — (555) 123-4567 and 555.123.4567 are the same number.
            $clauses[] = "RIGHT(REGEXP_REPLACE(COALESCE(c.phone,''), '[^0-9]', ''), 10) = RIGHT(?, 10)";
            $params[]  = $digits;
        }

        if ($clauses === []) {
            return [];
        }

        $where = '(' . implode(' OR ', $clauses) . ')';

        if ($excludeId !== null) {
            $where   .= ' AND c.id <> ?';
            $params[] = $excludeId;
        }

        return Database::select("
            SELECT c.id, c.company_name, c.email, c.phone, c.is_active,
                   c.sales_rep_id, sr.name AS sales_rep_name
            FROM customers c
            LEFT JOIN sales_reps sr ON sr.id = c.sales_rep_id
            WHERE {$where}
            ORDER BY c.is_active DESC, c.company_name
            LIMIT 10
        ", $params);
    }

    /** Lowercased, stripped of punctuation and the usual company suffixes. */
    private function normaliseName(string $name): string
    {
        $n = strtolower(trim($name));
        $n = str_replace(['.', ',', '-', '&'], ' ', $n);
        $n = preg_replace('/\b(inc|llc|ltd|co|corp|company|the)\b/', ' ', $n) ?? $n;
        $n = preg_replace('/\s+/', ' ', $n) ?? $n;

        return trim($n);
    }

    /** Create a customer. quickbooks_name is NOT NULL, so it falls back to the display name. */
    /** An active customer with exactly this email, the longest-standing first. */
    public function findActiveByEmail(string $email): array|false
    {
        return Database::selectOne(
            "SELECT id, company_name FROM customers WHERE is_active = 1 AND LOWER(TRIM(email)) = LOWER(TRIM(?)) ORDER BY id LIMIT 1",
            [$email]
        );
    }

    public function insertCustomer(array $d): int
    {
        $pdo = Database::connection();

        $pdo->prepare("
            INSERT INTO customers
                (company_name, quickbooks_name, email, phone, customer_type,
                 bill_address_1, bill_city, bill_state, bill_zip,
                 sales_rep_id, is_active)
            VALUES (:name, :qb, :email, :phone, :type,
                    :addr, :city, :state, :zip,
                    :rep, 1)
        ")->execute([
            ':name'  => $d['company_name'],
            ':qb'    => $d['quickbooks_name'] !== '' ? $d['quickbooks_name'] : $d['company_name'],
            ':email' => $d['email'] ?: null,
            ':phone' => $d['phone'] ?: null,
            ':type'  => $d['customer_type'] ?: null,
            ':addr'  => $d['bill_address_1'] ?: null,
            ':city'  => $d['bill_city'] ?: null,
            ':state' => $d['bill_state'] ?: null,
            ':zip'   => $d['bill_zip'] ?: null,
            ':rep'   => $d['sales_rep_id'] ?: null,
        ]);

        return (int)$pdo->lastInsertId();
    }

    public function findWithDetails(int $id): array|false
    {
        $row = Database::selectOne("
            SELECT c.*,
                   p.company_name AS parent_name,
                   pt.name        AS payment_term_name,
                   u.first_name   AS rep_first_name,
                   u.last_name    AS rep_last_name,
                   sr.id          AS sales_rep_id_val,
                   sr.name        AS sales_rep_name,
                   sr.rep_type    AS sales_rep_type
            FROM customers c
            LEFT JOIN customers p      ON p.id  = c.parent_id
            LEFT JOIN payment_terms pt ON pt.id = c.payment_term_id
            LEFT JOIN users u          ON u.id  = c.rep_id
            LEFT JOIN sales_reps sr    ON sr.id = c.sales_rep_id
            WHERE c.id = ?
            LIMIT 1
        ", [$id]);

        // A guessed id must not open another rep's customer — treated as not found.
        if ($row !== false && !\App\Services\AccessScope::canSeeCustomer((int)$row['id'])) {
            return false;
        }

        return $row;
    }

    /**
     * Purchase rhythm and receivable figures for the Customer Intelligence block.
     *
     * Voided invoices are excluded throughout — they are not sales. Credit memos are
     * counted, since a negative invoice legitimately reduces lifetime revenue.
     *
     * NOTE: this overlaps getStats() below, which predates it and feeds the KPI row.
     * The genuinely new fields here are order_frequency_days, orders_per_year,
     * outstanding_balance and overdue_balance. Worth consolidating the two into one
     * method once nothing else depends on getStats()'s exact keys.
     */
    public function getProfileStats(int $customerId): array
    {
        // The balance figures - and ONLY those - are restricted to the A/R period.
        // Lifetime revenue, order count and the first/last order dates are perfectly
        // good history; it is only the balances that are wrong, and only because the
        // payments were never imported alongside the invoices. Filtering the whole
        // query would erase years of real sales history from the customer profile.
        [$inScope, $scopeParams] = (new \App\Services\ArPeriod())->inScopeExpr('i');

        $row = Database::selectOne("
            SELECT
                COUNT(*)                              AS order_count,
                COALESCE(SUM(i.total_amount), 0)      AS lifetime_revenue,
                COALESCE(AVG(i.total_amount), 0)      AS avg_order_value,
                MIN(i.invoice_date)                   AS first_order_date,
                MAX(i.invoice_date)                   AS last_order_date,
                COALESCE(SUM(CASE WHEN {$inScope} THEN i.balance_due ELSE 0 END), 0) AS outstanding_balance,
                SUM(CASE WHEN i.balance_due > 0 AND i.due_date < CURDATE() AND {$inScope}
                         THEN i.balance_due ELSE 0 END) AS overdue_balance
            FROM invoices i
            WHERE i.customer_id = ?
              AND i.status != 'void'
        ", [...$scopeParams, ...$scopeParams, $customerId]) ?: [];

        /*
         * The purchase figures come from PurchaseHistoryRepository, which is the one
         * place that decides what counts as a purchase: a sales order IS one.
         *
         * This card used to count invoices alone, while the KPI strip above it counted
         * orders too — so the page could say "7 orders, last activity 15 Nov" directly
         * above "No order in 491 days". The BALANCES below stay on invoices, because
         * money owed is money billed and an uninvoiced order is not yet owed.
         */
        $purchases = (new PurchaseHistoryRepository())->summary($customerId);

        $stats = [
            'order_count'         => (int)($purchases['order_count'] ?? 0),
            'lifetime_revenue'    => (float)($purchases['lifetime_revenue'] ?? 0),
            'avg_order_value'     => (float)($purchases['avg_order_value'] ?? 0),
            'first_order_date'    => $purchases['first_order_date'] ?? null,
            'last_order_date'     => $purchases['last_order_date'] ?? null,
            'outstanding_balance' => (float)($row['outstanding_balance'] ?? 0),
            'overdue_balance'     => (float)($row['overdue_balance'] ?? 0),
            'days_since_order'    => null,
            'order_frequency_days'=> null,
            'orders_per_year'     => null,
        ];

        if (!empty($stats['last_order_date'])) {
            $stats['days_since_order'] =
                (int)floor((time() - strtotime($stats['last_order_date'])) / 86400);
        }

        // Average gap between orders — only meaningful with at least two.
        if ($stats['order_count'] > 1 && $stats['first_order_date'] && $stats['last_order_date']) {
            $span = strtotime($stats['last_order_date']) - strtotime($stats['first_order_date']);
            $days = max(1, (int)floor($span / 86400));
            $stats['order_frequency_days'] = (int)round($days / ($stats['order_count'] - 1));
            $stats['orders_per_year']      = round($stats['order_count'] / max(1, $days / 365), 1);
        }

        return $stats;
    }

    /** What this customer buys most, by revenue. Orders count, not just invoices. */
    public function getTopProducts(int $customerId, int $limit = 5): array
    {
        return (new PurchaseHistoryRepository())->topProducts($customerId, $limit);
    }

    /** Revenue by month for the last N months, for a sparkline / trend read. */
    public function getRevenueByMonth(int $customerId, int $months = 12): array
    {
        return (new PurchaseHistoryRepository())->revenueByMonth($customerId, $months);
    }

    /**
     * Inactivity and receivable alerts. Thresholds are deliberately simple and
     * derived from this customer's own ordering rhythm where one exists — a customer
     * who orders monthly going quiet for 90 days matters more than one who orders yearly.
     */
    public function getAlerts(int $customerId, array $stats): array
    {
        $alerts = [];

        $days = $stats['days_since_order'];
        if ($days !== null && $stats['order_count'] > 0) {
            $freq = $stats['order_frequency_days'];

            if ($days >= 180) {
                $alerts[] = ['level' => 'danger',
                    'text' => "No order in {$days} days"];
            } elseif ($days >= 90) {
                $alerts[] = ['level' => 'warning',
                    'text' => "No order in {$days} days"];
            } elseif ($freq !== null && $freq > 0 && $days > $freq * 2 && $days >= 45) {
                $alerts[] = ['level' => 'warning',
                    'text' => "Ordering has slowed — usually every ~{$freq} days, last was {$days} days ago"];
            }
        }

        if ($stats['overdue_balance'] > 0) {
            $alerts[] = ['level' => 'danger',
                'text' => 'Overdue balance of ' . money($stats['overdue_balance'])];
        }

        // Quotes that will lapse in the next fortnight
        $expiring = Database::select("
            SELECT quote_number, expiry_date
            FROM quotes
            WHERE customer_id = ?
              AND status IN ('draft','sent')
              AND expiry_date IS NOT NULL
              AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)
            ORDER BY expiry_date ASC
        ", [$customerId]);
        foreach ($expiring as $q) {
            $alerts[] = ['level' => 'warning',
                'text' => 'Quote ' . $q['quote_number'] . ' expires ' . date('M j', strtotime($q['expiry_date']))];
        }

        // Quotes already lapsed but never closed out
        $lapsed = (int)(Database::selectOne("
            SELECT COUNT(*) c FROM quotes
            WHERE customer_id = ? AND status IN ('draft','sent')
              AND expiry_date IS NOT NULL AND expiry_date < CURDATE()
        ", [$customerId])['c'] ?? 0);
        if ($lapsed > 0) {
            $alerts[] = ['level' => 'neutral',
                'text' => $lapsed . ' quote' . ($lapsed === 1 ? '' : 's') . ' expired without a decision'];
        }

        return $alerts;
    }

    /**
     * One chronological feed of everything that happened with a customer.
     *
     * Built as a UNION rather than six separate queries the view interleaves, so it can be
     * paged and reused — the Rep Portal and Marketing both need the same feed.
     *
     * Each branch produces the same shape: when it happened, what kind of event, a title,
     * a detail line, an optional amount, and where to click through to. `sort_at` carries
     * a datetime for ordering even where the source only stores a date.
     */
    public function getActivityTimeline(int $customerId, int $limit = 60): array
    {
        $limit = max(1, min(300, $limit));

        // An imported invoice shows a balance it has no business claiming - its payments
        // stayed in QuickBooks - so outside the A/R period the row drops the
        // "outstanding" note rather than asserting a figure.
        [$inScope, $scopeParams] = (new \App\Services\ArPeriod())->inScopeExpr('i');

        return Database::select("
            (
                SELECT 'note' AS event_type,
                       n.created_at              AS sort_at,
                       DATE(n.created_at)        AS event_date,
                       COALESCE(NULLIF(n.note_type,''), 'Note') AS title,
                       n.body                    AS detail,
                       NULL                      AS amount,
                       NULL                      AS ref,
                       NULL                      AS link,
                       TRIM(CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,''))) AS actor
                FROM customer_notes n
                LEFT JOIN users u ON u.id = n.user_id
                WHERE n.customer_id = ?
            )
            UNION ALL
            (
                SELECT 'invoice',
                       COALESCE(i.created_at, i.invoice_date),
                       i.invoice_date,
                       CASE WHEN i.status = 'paid'  THEN 'Invoice paid'
                            WHEN i.status = 'void'  THEN 'Invoice voided'
                            ELSE 'Invoice issued' END,
                       CONCAT('Invoice ', i.invoice_number,
                              CASE WHEN i.balance_due > 0 AND {$inScope}
                                   THEN CONCAT(' — ', FORMAT(i.balance_due, 2), ' outstanding')
                                   ELSE '' END),
                       i.total_amount,
                       i.invoice_number,
                       CONCAT('/invoices/', i.id),
                       NULL
                FROM invoices i
                WHERE i.customer_id = ?
            )
            UNION ALL
            (
                SELECT 'order',
                       COALESCE(so.created_at, so.order_date),
                       so.order_date,
                       CONCAT('Sales order ', REPLACE(so.status, '_', ' ')),
                       CONCAT('SO ', so.so_number),
                       so.total_amount,
                       so.so_number,
                       CONCAT('/sales-orders/', so.id),
                       NULL
                FROM sales_orders so
                WHERE so.customer_id = ?
            )
            UNION ALL
            (
                SELECT 'payment',
                       COALESCE(p.created_at, p.payment_date),
                       p.payment_date,
                       CONCAT('Payment received — ', REPLACE(p.payment_method, '_', ' ')),
                       COALESCE(NULLIF(CONCAT('Ref ', p.reference_number), 'Ref '), 'Payment'),
                       p.amount,
                       p.reference_number,
                       NULL,
                       NULL
                FROM payments p
                WHERE p.customer_id = ?
            )
            UNION ALL
            (
                SELECT 'quote',
                       COALESCE(q.created_at, q.quote_date),
                       q.quote_date,
                       CONCAT('Quote ', q.status),
                       CONCAT('Quote ', q.quote_number),
                       q.total_amount,
                       q.quote_number,
                       CONCAT('/quotes/', q.id),
                       NULL
                FROM quotes q
                WHERE q.customer_id = ?
            )
            UNION ALL
            (
                SELECT 'task',
                       COALESCE(t.completed_at, t.created_at),
                       DATE(COALESCE(t.completed_at, t.created_at)),
                       CASE WHEN t.status = 'completed' THEN 'Task completed' ELSE 'Task created' END,
                       t.title,
                       NULL,
                       NULL,
                       CONCAT('/tasks/', t.id, '/edit'),
                       TRIM(CONCAT(COALESCE(u2.first_name,''), ' ', COALESCE(u2.last_name,'')))
                FROM tasks t
                LEFT JOIN users u2 ON u2.id = t.assigned_to
                WHERE t.customer_id = ?
            )
            UNION ALL
            (
                /*
                 * The activity log. Every other branch above is DERIVED - it infers an
                 * event from a record that still exists, which is why it can say 'invoice
                 * issued' but never 'rep changed', 'quote emailed to whom', or anything
                 * at all about a record that was since deleted. This branch is the only
                 * one carrying things somebody DID.
                 *
                 * The excluded events are the ones a branch above already derives from
                 * the record itself; logging them is still right - a deleted quote's
                 * history survives in the log - but showing both puts the same quote on
                 * the feed twice. Keep this list short, and only for exact overlaps.
                 */
                SELECT 'action',
                       a.created_at,
                       DATE(a.created_at),
                       /* Every other branch titles its rows as a sentence - 'Invoice
                          issued', 'Quote accepted' - so a bare 'call' read as a fragment
                          next to them. A logged interaction says what it is; a system
                          event keeps the event's own wording. */
                       CASE WHEN a.event LIKE 'note.%' THEN CONCAT(
                                UPPER(LEFT(SUBSTRING_INDEX(a.event, '.', -1), 1)),
                                SUBSTRING(SUBSTRING_INDEX(a.event, '.', -1), 2),
                                ' logged')
                            ELSE REPLACE(SUBSTRING_INDEX(a.event, '.', -1), '_', ' ')
                       END,
                       a.description,
                       NULL,
                       NULL,
                       NULL,
                       TRIM(CONCAT(COALESCE(u3.first_name,''), ' ', COALESCE(u3.last_name,'')))
                FROM activity_log a
                LEFT JOIN users u3 ON u3.id = a.user_id
                WHERE a.customer_id = ?
                  AND a.event NOT IN ('quote.created', 'order.created', 'customer.created')
            )
            ORDER BY sort_at DESC, event_date DESC
            LIMIT {$limit}
        ", [
            // Listed one per subquery, in the order the placeholders appear. Not
            // array_fill: the scope parameter sits inside the invoice subquery's SELECT,
            // ahead of that subquery's own customer_id, and positional binding follows
            // the order the placeholders appear in the SQL rather than anything tidier.
            $customerId,                 // notes
            ...$scopeParams,             // invoice subquery, in the SELECT list
            $customerId,                 // invoices
            $customerId,                 // sales orders
            $customerId,                 // payments
            $customerId,                 // quotes
            $customerId,                 // tasks
            $customerId,                 // activity log
        ]);
    }

    /** How many events exist in total, so the view can say what it's truncating. */
    public function countActivity(int $customerId): int
    {
        $row = Database::selectOne("
            SELECT
              (SELECT COUNT(*) FROM customer_notes WHERE customer_id = ?) +
              (SELECT COUNT(*) FROM invoices       WHERE customer_id = ?) +
              (SELECT COUNT(*) FROM sales_orders   WHERE customer_id = ?) +
              (SELECT COUNT(*) FROM payments       WHERE customer_id = ?) +
              (SELECT COUNT(*) FROM quotes         WHERE customer_id = ?) +
              (SELECT COUNT(*) FROM tasks          WHERE customer_id = ?) +
              (SELECT COUNT(*) FROM activity_log   WHERE customer_id = ?
                 AND event NOT IN ('quote.created','order.created','customer.created')) AS c
        ", array_fill(0, 7, $customerId));
        return (int)($row['c'] ?? 0);
    }

    public function getInvoices(int $customerId, int $limit = 50): array
    {
        return Database::select("
            SELECT i.id, i.invoice_number, i.po_number, i.invoice_date, i.due_date,
                   i.total_amount, i.balance_due, i.status, i.aging_days,
                   -- Paperwork hangs off the sales order, not the invoice, so an
                   -- invoice's files are its order's files. Counted here so the list
                   -- can show a clip without opening anything.
                   (SELECT COUNT(*) FROM job_documents d
                     WHERE d.sales_order_id = i.sales_order_id AND d.is_active = 1) AS doc_count,
                   (SELECT COUNT(*) FROM job_artwork a
                     WHERE a.sales_order_id = i.sales_order_id AND a.is_active = 1) AS art_count
            FROM invoices i
            WHERE i.customer_id = ?
            ORDER BY i.invoice_date DESC
            LIMIT ?
        ", [$customerId, $limit]);
    }

    public function getSalesOrders(int $customerId, int $limit = 50): array
    {
        return Database::select("
            SELECT so.id, so.so_number, so.order_date, so.requested_ship_date,
                   so.po_number, so.total_amount, so.status,
                   u.first_name AS rep_first, u.last_name AS rep_last,
                   (SELECT COUNT(*) FROM job_documents d
                     WHERE d.sales_order_id = so.id AND d.is_active = 1) AS doc_count,
                   (SELECT COUNT(*) FROM job_artwork a
                     WHERE a.sales_order_id = so.id AND a.is_active = 1) AS art_count
            FROM sales_orders so
            LEFT JOIN users u ON u.id = so.rep_id
            WHERE so.customer_id = ?
            ORDER BY so.order_date DESC, so.id DESC
            LIMIT ?
        ", [$customerId, $limit]);
    }

    /**
     * Every job for this customer that has a file on it, newest first.
     *
     * Chip, 3 Dec 2026: "someone may buy lots of stencils, but also buys lots of paint,
     * so I won't have to open all sales orders, just the ones with the file clip."
     *
     * Two things make this its own query rather than a filter over the lists above.
     * It carries the FILE NAMES, because the question being answered is "what size was
     * that stencil" and the answer is usually written on the file itself. And it has no
     * LIMIT: the orders list stops at the most recent 50, and a job from a few years ago
     * at a customer who orders often is exactly the one that falls off the end.
     */
    public function getAttachedJobs(int $customerId): array
    {
        return Database::select("
            SELECT so.id, so.so_number, so.order_date, so.po_number, so.total_amount, so.status,
                   (SELECT COUNT(*) FROM job_documents d
                     WHERE d.sales_order_id = so.id AND d.is_active = 1) AS doc_count,
                   (SELECT COUNT(*) FROM job_artwork a
                     WHERE a.sales_order_id = so.id AND a.is_active = 1) AS art_count,
                   (SELECT GROUP_CONCAT(a.title ORDER BY a.id SEPARATOR ' · ')
                      FROM job_artwork a
                     WHERE a.sales_order_id = so.id AND a.is_active = 1) AS art_titles,
                   -- The title where somebody gave one, otherwise the file's own name:
                   -- 'Walking Man 48in.pdf' is the answer far more often than 'customer_po'.
                   (SELECT GROUP_CONCAT(COALESCE(NULLIF(d.title, ''), d.file_name)
                           ORDER BY d.id SEPARATOR ' · ')
                      FROM job_documents d
                     WHERE d.sales_order_id = so.id AND d.is_active = 1) AS doc_names,
                   (SELECT GROUP_CONCAT(DISTINCT i.invoice_number ORDER BY i.invoice_number SEPARATOR ', ')
                      FROM invoices i WHERE i.sales_order_id = so.id) AS invoice_numbers,
                   (SELECT MIN(i.id) FROM invoices i WHERE i.sales_order_id = so.id) AS invoice_id
            FROM sales_orders so
            WHERE so.customer_id = ?
            HAVING doc_count + art_count > 0
            ORDER BY so.order_date DESC, so.id DESC
        ", [$customerId]);
    }

    public function getPayments(int $customerId, int $limit = 100): array
    {
        return Database::select("
            SELECT p.id, p.payment_date, p.payment_method, p.reference_number,
                   p.amount, p.memo, p.sales_order_id,
                   GROUP_CONCAT(i.invoice_number ORDER BY i.invoice_number SEPARATOR ', ') AS applied_to,
                   SUM(pa.amount_applied) AS total_applied
            FROM payments p
            LEFT JOIN payment_applications pa ON pa.payment_id = p.id
            LEFT JOIN invoices i ON i.id = pa.invoice_id
            WHERE p.customer_id = ?
            GROUP BY p.id
            ORDER BY p.payment_date DESC, p.id DESC
            LIMIT ?
        ", [$customerId, $limit]);
    }

    public function getSubCustomers(int $parentId): array
    {
        return Database::select("
            SELECT id, company_name, phone, email, qb_balance
            FROM customers
            WHERE parent_id = ?
            ORDER BY company_name ASC
        ", [$parentId]);
    }

    /**
     * Outstanding receivable across the customers this user can see.
     *
     * Scoped, because it is displayed above the customer list — unscoped it would show a
     * rep the company's total AR, which is exactly the financial visibility they aren't
     * meant to have.
     */
    public function getTotalAR(): float
    {
        $params = [];
        $where  = ['qb_balance > 0'];

        [$scopeSql, $scopeParams] = \App\Services\AccessScope::customerCondition('customers');
        if ($scopeSql !== '') {
            $where[] = $scopeSql;
            array_push($params, ...$scopeParams);
        }

        $row = Database::selectOne(
            'SELECT SUM(qb_balance) as total FROM customers WHERE ' . implode(' AND ', $where),
            $params
        );

        return (float)($row['total'] ?? 0);
    }

    public function getStats(int $customerId): array
    {
        $pdo = Database::connection();

        $inv = $pdo->prepare("
            SELECT COUNT(*) AS invoice_count,
                   COALESCE(SUM(total_amount), 0) AS lifetime_revenue,
                   COALESCE(AVG(total_amount), 0) AS avg_invoice,
                   MAX(invoice_date) AS last_invoice_date
            FROM invoices WHERE customer_id = :id AND status != 'void'
        ");
        $inv->execute([':id' => $customerId]);
        $invStats = $inv->fetch(\PDO::FETCH_ASSOC);

        // An order that has been invoiced is still ONE order. Counting sales orders
        // and invoices separately and adding them made every shipped order count
        // twice - a customer with one order read '2 total orders' and listed one.
        $so = $pdo->prepare("
            SELECT COUNT(*) AS so_count, MAX(order_date) AS last_order_date
            FROM sales_orders WHERE customer_id = :id AND status != 'cancelled'
        ");
        $so->execute([':id' => $customerId]);
        $soStats = $so->fetch(\PDO::FETCH_ASSOC);

        // Invoices raised without a sales order behind them - counter sales, manual
        // corrections, anything imported from QuickBooks. Those are orders in their
        // own right; the rest are already counted as their sales order.
        $standalone = $pdo->prepare("
            SELECT COUNT(*) AS n FROM invoices
            WHERE customer_id = :id AND status != 'void' AND sales_order_id IS NULL
        ");
        $standalone->execute([':id' => $customerId]);
        $standaloneCount = (int)($standalone->fetch(\PDO::FETCH_ASSOC)['n'] ?? 0);

        $lastActivity = max(
            $invStats['last_invoice_date'] ?? '',
            $soStats['last_order_date']    ?? ''
        ) ?: null;

        $daysSince = null;
        if ($lastActivity) {
            $daysSince = (int)floor((time() - strtotime($lastActivity)) / 86400);
        }

        /*
         * Revenue and the average come from the same purchase rule as the count, or the
         * card reads "7 orders" beside "$75" and nobody can make those two agree. A
         * sales order is a purchase; the money on it is revenue the same way.
         */
        $purchases = (new PurchaseHistoryRepository())->summary($customerId);

        return [
            'lifetime_revenue' => (float)($purchases['lifetime_revenue'] ?? 0),
            'invoice_count'    => (int)$invStats['invoice_count'],
            'so_count'         => (int)$soStats['so_count'],
            'order_count'      => (int)($purchases['order_count'] ?? 0),
            'avg_invoice'      => (float)($purchases['avg_order_value'] ?? 0),
            'last_activity'    => $lastActivity,
            'days_since'       => $daysSince,
        ];
    }

    public function getNotes(int $customerId): array
    {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare("
            SELECT cn.*, u.first_name, u.last_name
            FROM customer_notes cn
            LEFT JOIN users u ON u.id = cn.user_id
            WHERE cn.customer_id = :id
            ORDER BY cn.created_at DESC
            LIMIT 100
        ");
        $stmt->execute([':id' => $customerId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function addNote(int $customerId, int $userId, string $type, string $body): void
    {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare("
            INSERT INTO customer_notes (customer_id, user_id, note_type, body, created_at)
            VALUES (:customer_id, :user_id, :note_type, :body, NOW())
        ");
        $stmt->execute([
            ':customer_id' => $customerId,
            ':user_id'     => $userId,
            ':note_type'   => $type,
            ':body'        => $body,
        ]);
    }

    public function getAllPaymentTerms(): array
    {
        return Database::select("SELECT id, name, days_due FROM payment_terms WHERE is_active = 1 ORDER BY name ASC");
    }

    public function update(int|string $id, array $data): int
    {
        $pdo  = Database::connection();
        $stmt = $pdo->prepare("
            UPDATE customers SET
                company_name              = :company_name,
                first_name                = :first_name,
                last_name                 = :last_name,
                email                     = :email,
                cc_email                  = :cc_email,
                phone                     = :phone,
                work_phone                = :work_phone,
                mobile                    = :mobile,
                fax                       = :fax,
                account_number            = :account_number,
                payment_term_id           = :payment_term_id,
                credit_limit              = :credit_limit,
                preferred_delivery_method = :preferred_delivery_method,
                preferred_payment_method  = :preferred_payment_method,
                cc_number                 = :cc_number,
                cc_exp_date               = :cc_exp_date,
                cc_name                   = :cc_name,
                cc_billing_address        = :cc_billing_address,
                cc_billing_zip            = :cc_billing_zip,
                tax_exempt                = :tax_exempt,
                sales_tax_code            = :sales_tax_code,
                tax_rate_id               = :tax_rate_id,
                resale_number             = :resale_number,
                bill_address_1            = :bill_address_1,
                bill_address_2            = :bill_address_2,
                bill_city                 = :bill_city,
                bill_state                = :bill_state,
                bill_zip                  = :bill_zip,
                ship_company              = :ship_company,
                ship_contact              = :ship_contact,
                ship_phone                = :ship_phone,
                ship_address_1            = :ship_address_1,
                ship_address_2            = :ship_address_2,
                ship_city                 = :ship_city,
                ship_state                = :ship_state,
                ship_zip                  = :ship_zip,
                notes                     = :notes,
                is_active                 = :is_active,
                customer_type             = :customer_type,
                rep_id                    = :rep_id,
                sales_rep_id              = :sales_rep_id
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'                        => $id,
            ':company_name'              => $data['company_name'],
            ':first_name'                => $data['first_name']               ?: null,
            ':last_name'                 => $data['last_name']                ?: null,
            ':email'                     => $data['email']                    ?: null,
            ':cc_email'                  => $data['cc_email']                 ?: null,
            ':phone'                     => $data['phone']                    ?: null,
            ':work_phone'                => $data['work_phone']               ?: null,
            ':mobile'                    => $data['mobile']                   ?: null,
            ':fax'                       => $data['fax']                      ?: null,
            ':account_number'            => $data['account_number']           ?: null,
            ':payment_term_id'           => $data['payment_term_id']          ?: null,
            ':credit_limit'              => $data['credit_limit']             ?: null,
            ':preferred_delivery_method' => $data['preferred_delivery_method'] ?: null,
            ':preferred_payment_method'  => $data['preferred_payment_method']  ?: null,
            ':cc_number'                 => $data['cc_number']                ?: null,
            ':cc_exp_date'               => $data['cc_exp_date']              ?: null,
            ':cc_name'                   => $data['cc_name']                  ?: null,
            ':cc_billing_address'        => $data['cc_billing_address']       ?: null,
            ':cc_billing_zip'            => $data['cc_billing_zip']           ?: null,
            ':tax_exempt'                => (int)($data['tax_exempt'] ?? 0),
            ':sales_tax_code'            => $data['sales_tax_code']           ?: null,
            ':tax_rate_id'               => $data['tax_rate_id']              ?: null,
            ':resale_number'             => $data['resale_number']            ?: null,
            ':bill_address_1'            => $data['bill_address_1']           ?: null,
            ':bill_address_2'            => $data['bill_address_2']           ?: null,
            ':bill_city'                 => $data['bill_city']                ?: null,
            ':bill_state'                => $data['bill_state']               ?: null,
            ':bill_zip'                  => $data['bill_zip']                 ?: null,
            ':ship_company'              => $data['ship_company']             ?: null,
            ':ship_contact'              => $data['ship_contact']             ?: null,
            ':ship_phone'                => $data['ship_phone']               ?: null,
            ':ship_address_1'            => $data['ship_address_1']           ?: null,
            ':ship_address_2'            => $data['ship_address_2']           ?: null,
            ':ship_city'                 => $data['ship_city']                ?: null,
            ':ship_state'                => $data['ship_state']               ?: null,
            ':ship_zip'                  => $data['ship_zip']                 ?: null,
            ':notes'                     => $data['notes']                    ?: null,
            ':is_active'                 => (int)($data['is_active'] ?? 1),
            ':customer_type'             => $data['customer_type']            ?: null,
            ':rep_id'                    => $data['rep_id']                   ?: null,
            ':sales_rep_id'              => $data['sales_rep_id']             ?: null,
        ]);
        return $stmt->rowCount();
    }

    /**
     * Create a customer out of a converted lead.
     *
     * The lead's rep is a `users.id`. It was being written to `customers.rep_id`, which
     * is the dead column from the migration collision — the customer page reads it, so
     * the screen said ASSIGNED: CHRIS DANIS, while `AccessScope` scopes a rep's login by
     * `customers.sales_rep_id` and saw nothing. A rep converting their own lead ended up
     * unable to see the customer they had just created, with the page insisting it was
     * theirs.
     *
     * So the login is translated to the `sales_reps` row it belongs to, and both columns
     * are written: `sales_rep_id` because it is the one that decides anything, `rep_id`
     * because the display still reads it until that column is retired.
     *
     * Found 13 Nov 2026 on the Cherokee County Parks lead.
     */
    public function insertFromLead(array $data): int
    {
        $userId = ($data['rep_id'] ?? null) !== null ? (int)$data['rep_id'] : null;
        $repId  = null;

        if ($userId !== null) {
            $row = Database::selectOne(
                'SELECT id FROM sales_reps WHERE user_id = ? AND is_active = 1 LIMIT 1',
                [$userId]
            );

            $repId = $row === false ? null : (int)$row['id'];
        }

        $pdo  = Database::connection();
        $stmt = $pdo->prepare("
            INSERT INTO customers
                (company_name, quickbooks_name, first_name, last_name, email, phone,
                 rep_id, sales_rep_id, is_active)
            VALUES
                (:company_name, :quickbooks_name, :first_name, :last_name, :email, :phone,
                 :rep_id, :sales_rep_id, 1)
        ");
        $stmt->execute([
            ':company_name'    => $data['company_name'],
            ':quickbooks_name' => $data['company_name'],
            ':first_name'      => $data['first_name'] ?? null,
            ':last_name'       => $data['last_name']  ?? null,
            ':email'           => $data['email']      ?? null,
            ':phone'           => $data['phone']      ?? null,
            ':rep_id'          => $userId,
            ':sales_rep_id'    => $repId,
        ]);
        return (int)$pdo->lastInsertId();
    }
}
