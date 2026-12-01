<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * A customer's other delivery addresses (migration 141).
 *
 * The account's own ship-to lives on `customers` and is not touched here.
 */
final class CustomerLocationRepository
{
    public function forCustomer(int $customerId, bool $includeInactive = true): array
    {
        $sql = 'SELECT * FROM customer_locations WHERE customer_id = :customer_id';

        if (!$includeInactive) {
            $sql .= ' AND is_active = 1';
        }

        $sql .= ' ORDER BY is_active DESC, is_default DESC, label';

        return Database::select($sql, ['customer_id' => $customerId]);
    }

    public function find(int $id): ?array
    {
        $row = Database::selectOne('SELECT * FROM customer_locations WHERE id = ?', [$id]);

        return $row === false ? null : $row;
    }

    public function create(int $customerId, array $d, ?int $userId): int
    {
        $id = (int)Database::insert(
            'INSERT INTO customer_locations
                (customer_id, label, attn, address_1, address_2, city, state, postal_code,
                 country, phone, notes, is_default, is_active, created_by, created_at, updated_at)
             VALUES
                (:customer_id, :label, :attn, :address_1, :address_2, :city, :state, :postal_code,
                 :country, :phone, :notes, :is_default, 1, :created_by, NOW(), NOW())',
            self::bind($d) + ['customer_id' => $customerId, 'created_by' => $userId]
        );

        if (!empty($d['is_default'])) {
            $this->clearOtherDefaults($customerId, $id);
        }

        return $id;
    }

    public function update(int $id, int $customerId, array $d): void
    {
        Database::update(
            'UPDATE customer_locations
                SET label       = :label,
                    attn        = :attn,
                    address_1   = :address_1,
                    address_2   = :address_2,
                    city        = :city,
                    state       = :state,
                    postal_code = :postal_code,
                    country     = :country,
                    phone       = :phone,
                    notes       = :notes,
                    is_default  = :is_default,
                    updated_at  = NOW()
              WHERE id = :id AND customer_id = :customer_id',
            self::bind($d) + ['id' => $id, 'customer_id' => $customerId]
        );

        if (!empty($d['is_default'])) {
            $this->clearOtherDefaults($customerId, $id);
        }
    }

    /** A site that has closed. Kept, so the orders that went there still read true. */
    public function setActive(int $id, int $customerId, bool $active): void
    {
        Database::update(
            'UPDATE customer_locations
                SET is_active  = :active,
                    is_default = CASE WHEN :active2 = 0 THEN 0 ELSE is_default END,
                    updated_at = NOW()
              WHERE id = :id AND customer_id = :customer_id',
            [
                // The same value under two names: a named parameter may appear only once
                // per query.
                'active'      => $active ? 1 : 0,
                'active2'     => $active ? 1 : 0,
                'id'          => $id,
                'customer_id' => $customerId,
            ]
        );
    }

    private function clearOtherDefaults(int $customerId, int $keepId): void
    {
        Database::update(
            'UPDATE customer_locations
                SET is_default = 0
              WHERE customer_id = ? AND id <> ? AND is_default = 1',
            [$customerId, $keepId]
        );
    }

    /**
     * The active locations as the order forms want them: a flat list ready to drop into
     * the ship-to fields, plus a one-line rendering for the dropdown.
     */
    public function pickerFor(int $customerId): array
    {
        $out = [];

        foreach ($this->forCustomer($customerId, false) as $row) {
            $out[] = [
                'id'          => (int)$row['id'],
                'label'       => (string)$row['label'],
                'attn'        => (string)($row['attn'] ?? ''),
                'address_1'   => (string)($row['address_1'] ?? ''),
                'address_2'   => (string)($row['address_2'] ?? ''),
                'city'        => (string)($row['city'] ?? ''),
                'state'       => (string)($row['state'] ?? ''),
                'postal_code' => (string)($row['postal_code'] ?? ''),
                'notes'       => (string)($row['notes'] ?? ''),
                'is_default'  => (int)$row['is_default'] === 1,
            ];
        }

        return $out;
    }

    private static function bind(array $d): array
    {
        $orNull = static function ($v): ?string {
            $v = trim((string)$v);
            return $v === '' ? null : $v;
        };

        return [
            'label'       => trim((string)($d['label'] ?? '')),
            'attn'        => $orNull($d['attn']        ?? null),
            'address_1'   => $orNull($d['address_1']   ?? null),
            'address_2'   => $orNull($d['address_2']   ?? null),
            'city'        => $orNull($d['city']        ?? null),
            'state'       => $orNull($d['state']       ?? null),
            'postal_code' => $orNull($d['postal_code'] ?? null),
            'country'     => $orNull($d['country']     ?? null),
            'phone'       => $orNull($d['phone']       ?? null),
            'notes'       => $orNull($d['notes']       ?? null),
            'is_default'  => !empty($d['is_default']) ? 1 : 0,
        ];
    }
}
