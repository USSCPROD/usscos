<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/** Addresses we know mail cannot reach. See docs/EMAIL_EVENTS.md. */
class UnreachableAddressRepository
{
    /** @return list<array> open entries, newest first */
    public function open(): array
    {
        return Database::select("
            SELECT u.*,
                   TRIM(CONCAT(COALESCE(n.first_name,''), ' ', COALESCE(n.last_name,''))) AS noted_by_name
              FROM unreachable_addresses u
              LEFT JOIN users n ON n.id = u.noted_by
             WHERE u.resolved_at IS NULL
             ORDER BY u.noted_at DESC
        ");
    }

    public function find(string $email): ?array
    {
        $row = Database::selectOne(
            'SELECT * FROM unreachable_addresses WHERE email = ? AND resolved_at IS NULL',
            [strtolower(trim($email))]
        );

        return $row === false ? null : $row;
    }

    /** Every open address at once, lower-cased, for screens that check a list. */
    public function openEmails(): array
    {
        return array_map(
            static fn (array $r): string => strtolower((string)$r['email']),
            Database::select('SELECT email FROM unreachable_addresses WHERE resolved_at IS NULL')
        );
    }

    public function add(string $email, string $reason, string $source, ?int $userId, ?string $redirectTo = null): void
    {
        $plain = strtolower(trim($email));

        // Two steps rather than ON DUPLICATE KEY UPDATE: the address is unique, so the
        // update is exact, and the statement stays readable by anything that speaks SQL
        // — including the test harness, which is the only place this logic can be proved
        // without writing to the live table.
        $exists = Database::selectOne('SELECT id FROM unreachable_addresses WHERE email = ?', [$plain]);

        if ($exists !== false) {
            // Reopens a row that was resolved and has broken again, rather than leaving a
            // second entry for the same address beside the first.
            Database::statement('
                UPDATE unreachable_addresses
                   SET reason = ?, source = ?, redirect_to = ?, noted_by = ?,
                       resolved_at = NULL, resolved_by = NULL
                 WHERE id = ?
            ', [$reason, $source, $redirectTo, $userId, (int)$exists['id']]);

            return;
        }

        Database::statement('
            INSERT INTO unreachable_addresses (email, reason, source, redirect_to, noted_by)
            VALUES (?, ?, ?, ?, ?)
        ', [$plain, $reason, $source, $redirectTo, $userId]);
    }

    /** Fixed. Kept, not deleted — "we knew, and this is what we did" is worth keeping. */
    public function resolve(string $email, ?int $userId): void
    {
        Database::statement(
            'UPDATE unreachable_addresses SET resolved_at = NOW(), resolved_by = ? WHERE email = ? AND resolved_at IS NULL',
            [$userId, strtolower(trim($email))]
        );
    }
}
