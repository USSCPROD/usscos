<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Past versions of a quote (migration 140).
 *
 * Write-once. There is no update() and no delete() here on purpose: a record of what was
 * quoted that can be edited afterwards is not a record of anything.
 */
final class QuoteRevisionRepository
{
    /**
     * Freeze the current state of a quote as a revision.
     *
     * Called with the quote and its line items as they stand BEFORE an edit is applied,
     * so what lands here is the version being replaced. Returns the revision number
     * written, or null when there was nothing to freeze.
     */
    public function snapshot(array $quote, array $lines, ?int $userId): ?int
    {
        $quoteId  = (int)($quote['id'] ?? 0);
        $revision = (int)($quote['revision_number'] ?? 1);

        if ($quoteId === 0) {
            return null;
        }

        $snapshot = [
            'quote'      => $quote,
            'line_items' => array_values($lines),
            'frozen_at'  => date('c'),
        ];

        Database::insert(
            'INSERT INTO quote_revisions
                (quote_id, revision_number, snapshot, total_amount, line_count,
                 emailed_at, superseded_by, created_at)
             VALUES
                (:quote_id, :revision_number, :snapshot, :total_amount, :line_count,
                 :emailed_at, :superseded_by, NOW())',
            [
                'quote_id'        => $quoteId,
                'revision_number' => $revision,
                'snapshot'        => json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'total_amount'    => $quote['total_amount'] ?? null,
                'line_count'      => count($lines),
                'emailed_at'      => $quote['emailed_at'] ?? null,
                'superseded_by'   => $userId,
            ]
        );

        return $revision;
    }

    /** The history of a quote, newest version first. Snapshots are not decoded here. */
    public function forQuote(int $quoteId): array
    {
        return Database::select(
            'SELECT r.id, r.revision_number, r.total_amount, r.line_count,
                    r.emailed_at, r.created_at,
                    u.first_name, u.last_name
               FROM quote_revisions r
          LEFT JOIN users u ON u.id = r.superseded_by
              WHERE r.quote_id = ?
           ORDER BY r.revision_number DESC',
            [$quoteId]
        );
    }

    /** One revision, with its snapshot decoded. */
    public function find(int $quoteId, int $revisionNumber): ?array
    {
        $row = Database::selectOne(
            'SELECT r.*, u.first_name, u.last_name
               FROM quote_revisions r
          LEFT JOIN users u ON u.id = r.superseded_by
              WHERE r.quote_id = ? AND r.revision_number = ?',
            [$quoteId, $revisionNumber]
        );

        if ($row === false) {
            return null;
        }

        $decoded = json_decode((string)$row['snapshot'], true);

        $row['quote_snapshot'] = is_array($decoded['quote'] ?? null)      ? $decoded['quote']      : [];
        $row['line_snapshot']  = is_array($decoded['line_items'] ?? null) ? $decoded['line_items'] : [];

        return $row;
    }

    public function countFor(int $quoteId): int
    {
        $row = Database::selectOne(
            'SELECT COUNT(*) AS n FROM quote_revisions WHERE quote_id = ?',
            [$quoteId]
        );

        return $row === false ? 0 : (int)$row['n'];
    }
}
