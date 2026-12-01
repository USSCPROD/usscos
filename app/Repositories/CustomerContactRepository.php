<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * The people at a customer (migration 137).
 *
 * The account's own contact — customers.first_name and friends — is not in here and is
 * not touched by this class. See the migration for why.
 */
final class CustomerContactRepository
{
    /**
     * The roles a contact can hold, as value => label.
     *
     * Kept in PHP rather than an enum column so adding one is an edit here, not an
     * ALTER on a live table.
     */
    public const ROLES = [
        'purchasing'       => 'Purchasing',
        'decision_maker'   => 'Decision maker',
        'accounts_payable' => 'Accounts payable',
        'operations'       => 'Operations / field',
        'shipping'         => 'Shipping & receiving',
        'other'            => 'Other',
    ];

    public static function roleLabel(?string $role): string
    {
        return self::ROLES[$role ?? ''] ?? '';
    }

    /** Everyone at a customer. Primary first, then active, then by name. */
    public function forCustomer(int $customerId, bool $includeInactive = true): array
    {
        $sql = 'SELECT c.*, u.first_name AS added_by_first, u.last_name AS added_by_last
                  FROM customer_contacts c
             LEFT JOIN users u ON u.id = c.created_by
                 WHERE c.customer_id = :customer_id';

        if (!$includeInactive) {
            $sql .= ' AND c.is_active = 1';
        }

        $sql .= ' ORDER BY c.is_active DESC, c.is_primary DESC, c.last_name, c.first_name';

        return Database::select($sql, ['customer_id' => $customerId]);
    }

    public function find(int $id): ?array
    {
        $row = Database::selectOne('SELECT * FROM customer_contacts WHERE id = ?', [$id]);
        return $row === false ? null : $row;
    }

    public function create(int $customerId, array $d, ?int $userId): int
    {
        $id = (int)Database::insert(
            'INSERT INTO customer_contacts
                (customer_id, first_name, last_name, job_title, contact_role,
                 email, phone, phone_ext, mobile, is_primary, notes, is_active,
                 created_by, created_at, updated_at)
             VALUES
                (:customer_id, :first_name, :last_name, :job_title, :contact_role,
                 :email, :phone, :phone_ext, :mobile, :is_primary, :notes, 1,
                 :created_by, NOW(), NOW())',
            self::bind($d) + ['customer_id' => $customerId, 'created_by' => $userId]
        );

        if (!empty($d['is_primary'])) {
            $this->clearOtherPrimaries($customerId, $id);
        }

        return $id;
    }

    public function update(int $id, int $customerId, array $d): void
    {
        Database::update(
            'UPDATE customer_contacts
                SET first_name   = :first_name,
                    last_name    = :last_name,
                    job_title    = :job_title,
                    contact_role = :contact_role,
                    email        = :email,
                    phone        = :phone,
                    phone_ext    = :phone_ext,
                    mobile       = :mobile,
                    is_primary   = :is_primary,
                    notes        = :notes,
                    updated_at   = NOW()
              WHERE id = :id AND customer_id = :customer_id',
            self::bind($d) + ['id' => $id, 'customer_id' => $customerId]
        );

        if (!empty($d['is_primary'])) {
            $this->clearOtherPrimaries($customerId, $id);
        }
    }

    /**
     * Deactivate, not delete: who was spoken to and when is worth keeping after the
     * person has moved on. The customer page offers this as "Mark as gone".
     */
    public function setActive(int $id, int $customerId, bool $active): void
    {
        Database::update(
            'UPDATE customer_contacts
                SET is_active = :active,
                    is_primary = CASE WHEN :active2 = 0 THEN 0 ELSE is_primary END,
                    updated_at = NOW()
              WHERE id = :id AND customer_id = :customer_id',
            [
                // Named parameters may appear only once per query, so the same value
                // goes in twice under two names.
                'active'      => $active ? 1 : 0,
                'active2'     => $active ? 1 : 0,
                'id'          => $id,
                'customer_id' => $customerId,
            ]
        );
    }

    public function delete(int $id, int $customerId): void
    {
        Database::delete(
            'DELETE FROM customer_contacts WHERE id = ? AND customer_id = ?',
            [$id, $customerId]
        );
    }

    /** Only one primary per customer — set here rather than hoped for. */
    private function clearOtherPrimaries(int $customerId, int $keepId): void
    {
        Database::update(
            'UPDATE customer_contacts
                SET is_primary = 0
              WHERE customer_id = ? AND id <> ? AND is_primary = 1',
            [$customerId, $keepId]
        );
    }

    /** Form input to bound values. Blank is stored as NULL, not ''. */
    private static function bind(array $d): array
    {
        $orNull = static function (?string $v): ?string {
            $v = trim((string)$v);
            return $v === '' ? null : $v;
        };

        $role = $orNull($d['contact_role'] ?? null);

        return [
            'first_name'   => trim((string)($d['first_name'] ?? '')),
            'last_name'    => $orNull($d['last_name']  ?? null),
            'job_title'    => $orNull($d['job_title']  ?? null),
            'contact_role' => isset(self::ROLES[(string)$role]) ? $role : null,
            'email'        => $orNull($d['email']      ?? null),
            'phone'        => $orNull($d['phone']      ?? null),
            'phone_ext'    => $orNull($d['phone_ext']  ?? null),
            'mobile'       => $orNull($d['mobile']     ?? null),
            'is_primary'   => !empty($d['is_primary']) ? 1 : 0,
            'notes'        => $orNull($d['notes']      ?? null),
        ];
    }
}
