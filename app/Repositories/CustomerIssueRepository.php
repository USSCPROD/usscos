<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\AccessScope;

/**
 * Customer issues and their updates (migration 139).
 *
 * The lists live here rather than as enum columns, for the reason the migration gives.
 */
final class CustomerIssueRepository
{
    public const TYPES = [
        'shipping_damage' => 'Damaged in transit',
        'shortage'        => 'Short / missing items',
        'wrong_item'      => 'Wrong item shipped',
        'late'            => 'Late delivery',
        'quality'         => 'Product quality',
        'color'           => 'Color off',
        'packaging'       => 'Packaging',
        'billing'         => 'Billing / invoice',
        'other'           => 'Other',
    ];

    /** Status, in the order an issue moves through them. */
    public const STATUSES = [
        'open'              => 'Open',
        'investigating'     => 'Investigating',
        'waiting_customer'  => 'Waiting on customer',
        'resolved'          => 'Resolved',
        'closed'            => 'Closed',
    ];

    /** The statuses that mean nobody needs to do anything else. */
    public const DONE = ['resolved', 'closed'];

    public const PRIORITIES = [
        'low'    => 'Low',
        'normal' => 'Normal',
        'high'   => 'High',
        'urgent' => 'Urgent',
    ];

    /** The queue. Open first, urgent first within that, oldest first within that. */
    public function queue(array $filters = [], int $limit = 200): array
    {
        $where  = [];
        $params = [];

        $status = (string)($filters['status'] ?? 'open');
        if ($status === 'open') {
            // "Open" means anything still needing somebody, not literally status=open.
            $where[] = "i.status NOT IN ('resolved','closed')";
        } elseif ($status !== 'all' && isset(self::STATUSES[$status])) {
            $where[]          = 'i.status = :status';
            $params['status'] = $status;
        }

        if (!empty($filters['assigned_to'])) {
            $where[]               = 'i.assigned_to = :assigned_to';
            $params['assigned_to'] = (int)$filters['assigned_to'];
        }

        if (!empty($filters['customer_id'])) {
            $where[]               = 'i.customer_id = :customer_id';
            $params['customer_id'] = (int)$filters['customer_id'];
        }

        /*
         * Scoped like every other customer list. A complaint names a customer, what
         * went wrong and what we promised them, so an unscoped queue hands a rep the
         * whole book's problems.
         */
        [$scopeSql, $scopeParams] = AccessScope::customerConditionNamed('c');
        if ($scopeSql !== '') {
            $where[] = $scopeSql;
            $params += $scopeParams;
        }

        if (trim((string)($filters['search'] ?? '')) !== '') {
            $where[]          = '(i.summary LIKE :search OR c.company_name LIKE :search2)';
            // A named parameter may appear only once per query, so the same value goes
            // in twice under two names.
            $params['search']  = '%' . trim((string)$filters['search']) . '%';
            $params['search2'] = '%' . trim((string)$filters['search']) . '%';
        }

        $sql = 'SELECT i.*,
                       c.company_name,
                       so.so_number,
                       u.first_name AS owner_first, u.last_name AS owner_last
                  FROM customer_issues i
                  JOIN customers c ON c.id = i.customer_id
             LEFT JOIN sales_orders so ON so.id = i.sales_order_id
             LEFT JOIN users u ON u.id = i.assigned_to';

        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= " ORDER BY
                    CASE WHEN i.status IN ('resolved','closed') THEN 1 ELSE 0 END,
                    FIELD(i.priority, 'urgent', 'high', 'normal', 'low'),
                    i.reported_at
                  LIMIT " . max(1, min(500, $limit));

        return Database::select($sql, $params);
    }

    /** Counts for the filter chips, so the queue says how much is waiting. */
    public function counts(): array
    {
        /*
         * Scoped the same way queue() is. These numbers sit on the chips directly above
         * the list, and an unscoped count over a scoped list tells a rep there are
         * eleven open complaints while showing them two — which reads as a broken page,
         * then as a reason to distrust the page that is right.
         */
        [$scopeSql, $scopeParams] = AccessScope::customerConditionNamed('c');
        $join  = $scopeSql === '' ? '' : ' JOIN customers c ON c.id = i.customer_id';
        $where = $scopeSql === '' ? '' : ' WHERE ' . $scopeSql;

        $row = Database::selectOne(
            "SELECT
                SUM(CASE WHEN i.status NOT IN ('resolved','closed') THEN 1 ELSE 0 END) AS open_count,
                SUM(CASE WHEN i.status NOT IN ('resolved','closed')
                          AND i.priority IN ('urgent','high')      THEN 1 ELSE 0 END) AS hot_count,
                SUM(CASE WHEN i.status NOT IN ('resolved','closed')
                          AND i.promised_by_date IS NOT NULL
                          AND i.promised_by_date < CURDATE()       THEN 1 ELSE 0 END) AS overdue_count,
                COUNT(*) AS all_count
             FROM customer_issues i{$join}{$where}",
            $scopeParams
        );

        return $row === false ? ['open_count' => 0, 'hot_count' => 0, 'overdue_count' => 0, 'all_count' => 0] : $row;
    }

    public function find(int $id): ?array
    {
        $row = Database::selectOne(
            'SELECT i.*,
                    c.company_name, c.email AS customer_email, c.phone AS customer_phone,
                    so.so_number,
                    inv.invoice_number,
                    p.sku, p.name AS product_name,
                    u.first_name AS owner_first, u.last_name AS owner_last,
                    r.first_name AS reporter_first, r.last_name AS reporter_last
               FROM customer_issues i
               JOIN customers c ON c.id = i.customer_id
          LEFT JOIN sales_orders so ON so.id = i.sales_order_id
          LEFT JOIN invoices inv ON inv.id = i.invoice_id
          LEFT JOIN products p ON p.id = i.product_id
          LEFT JOIN users u ON u.id = i.assigned_to
          LEFT JOIN users r ON r.id = i.reported_by
              WHERE i.id = ?',
            [$id]
        );

        if ($row === false) {
            return null;
        }

        // Not by guessing the number either.
        return AccessScope::canSeeCustomer((int)$row['customer_id']) ? $row : null;
    }

    /** Issues on one customer, for the panel on their page. */
    public function forCustomer(int $customerId): array
    {
        return $this->queue(['customer_id' => $customerId, 'status' => 'all'], 50);
    }

    public function updates(int $issueId): array
    {
        return Database::select(
            'SELECT up.*, u.first_name, u.last_name
               FROM customer_issue_updates up
          LEFT JOIN users u ON u.id = up.user_id
              WHERE up.issue_id = ?
           ORDER BY up.created_at, up.id',
            [$issueId]
        );
    }

    public function create(array $d, ?int $userId): int
    {
        return (int)Database::insert(
            'INSERT INTO customer_issues
                (customer_id, sales_order_id, invoice_id, product_id, batch_lot,
                 issue_type, status, priority, summary, detail,
                 promised_action, promised_by_date, assigned_to, reported_by,
                 reported_at, created_at, updated_at)
             VALUES
                (:customer_id, :sales_order_id, :invoice_id, :product_id, :batch_lot,
                 :issue_type, :status, :priority, :summary, :detail,
                 :promised_action, :promised_by_date, :assigned_to, :reported_by,
                 NOW(), NOW(), NOW())',
            self::bind($d) + ['reported_by' => $userId]
        );
    }

    public function update(int $id, array $d): void
    {
        Database::update(
            'UPDATE customer_issues
                SET sales_order_id   = :sales_order_id,
                    invoice_id       = :invoice_id,
                    product_id       = :product_id,
                    batch_lot        = :batch_lot,
                    issue_type       = :issue_type,
                    status           = :status,
                    priority         = :priority,
                    summary          = :summary,
                    detail           = :detail,
                    promised_action  = :promised_action,
                    promised_by_date = :promised_by_date,
                    assigned_to      = :assigned_to,
                    customer_id      = :customer_id,
                    updated_at       = NOW()
              WHERE id = :id',
            self::bind($d) + ['id' => $id]
        );
    }

    /**
     * Add an update, and move the status if this one moves it.
     *
     * Returns the status the issue is now in. resolved_at is stamped the first time it
     * reaches a finished state and cleared if it is reopened, so "how long did that take"
     * stays answerable.
     */
    public function addUpdate(int $issueId, ?int $userId, string $body, ?string $newStatus, ?string $resolution = null): string
    {
        $issue = $this->find($issueId);
        if ($issue === null) {
            throw new \RuntimeException('Issue not found.');
        }

        $from = (string)$issue['status'];
        $to   = ($newStatus !== null && isset(self::STATUSES[$newStatus])) ? $newStatus : $from;

        Database::insert(
            'INSERT INTO customer_issue_updates (issue_id, user_id, body, status_from, status_to, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())',
            [$issueId, $userId, trim($body) !== '' ? trim($body) : null, $from, $to !== $from ? $to : null]
        );

        if ($to !== $from || $resolution !== null) {
            $nowDone  = in_array($to, self::DONE, true);
            $wasDone  = in_array($from, self::DONE, true);

            Database::update(
                'UPDATE customer_issues
                    SET status      = :status,
                        resolution  = COALESCE(:resolution, resolution),
                        resolved_at = CASE
                            WHEN :now_done = 1 AND :was_done = 0 THEN NOW()
                            WHEN :now_done2 = 0                  THEN NULL
                            ELSE resolved_at
                        END,
                        updated_at  = NOW()
                  WHERE id = :id',
                [
                    'status'     => $to,
                    'resolution' => ($resolution !== null && trim($resolution) !== '') ? trim($resolution) : null,
                    // Repeated under a second name: a named parameter may appear only
                    // once per query.
                    'now_done'   => $nowDone ? 1 : 0,
                    'now_done2'  => $nowDone ? 1 : 0,
                    'was_done'   => $wasDone ? 1 : 0,
                    'id'         => $issueId,
                ]
            );
        }

        return $to;
    }

    public static function label(string $list, ?string $value): string
    {
        $map = match ($list) {
            'type'     => self::TYPES,
            'status'   => self::STATUSES,
            'priority' => self::PRIORITIES,
            default    => [],
        };

        return $map[(string)$value] ?? (string)$value;
    }

    private static function bind(array $d): array
    {
        $orNull = static function ($v): ?string {
            $v = trim((string)$v);
            return $v === '' ? null : $v;
        };

        $idOrNull = static function ($v): ?int {
            $v = (int)$v;
            return $v > 0 ? $v : null;
        };

        $type     = (string)($d['issue_type'] ?? 'other');
        $status   = (string)($d['status']     ?? 'open');
        $priority = (string)($d['priority']   ?? 'normal');

        return [
            'customer_id'      => (int)($d['customer_id'] ?? 0),
            'sales_order_id'   => $idOrNull($d['sales_order_id'] ?? null),
            'invoice_id'       => $idOrNull($d['invoice_id']     ?? null),
            'product_id'       => $idOrNull($d['product_id']     ?? null),
            'batch_lot'        => $orNull($d['batch_lot']        ?? null),
            'issue_type'       => isset(self::TYPES[$type])          ? $type     : 'other',
            'status'           => isset(self::STATUSES[$status])     ? $status   : 'open',
            'priority'         => isset(self::PRIORITIES[$priority]) ? $priority : 'normal',
            'summary'          => trim((string)($d['summary'] ?? '')),
            'detail'           => $orNull($d['detail']          ?? null),
            'promised_action'  => $orNull($d['promised_action'] ?? null),
            'promised_by_date' => $orNull($d['promised_by_date'] ?? null),
            'assigned_to'      => $idOrNull($d['assigned_to']   ?? null),
        ];
    }
}
