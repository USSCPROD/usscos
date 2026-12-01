<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * What somebody here confirmed about a lead on a call (migration 144).
 *
 * Nothing in this class is calculated. These are answers.
 */
final class LeadQualificationRepository
{
    public const AUTHORITY = [
        'decides'    => 'Can decide',
        'influences' => 'Influences the decision',
        'passes_on'  => 'Passes it to somebody else',
        'unknown'    => 'Not established',
    ];

    public const NEED = [
        'urgent'    => 'Urgent — has a problem now',
        'clear'     => 'Clear need',
        'exploring' => 'Just looking',
        'none'      => 'No real need',
    ];

    public const TIMELINE = [
        'this_month'   => 'This month',
        'this_quarter' => 'This quarter',
        'this_year'    => 'This year',
        'no_date'      => 'No date',
    ];

    public const BUDGET = [
        'approved' => 'Approved',
        'expected' => 'Expected, not approved',
        'none'     => 'No budget',
        'unknown'  => 'Not established',
    ];

    public function forLead(int $leadId): ?array
    {
        $row = Database::selectOne(
            'SELECT q.*, u.first_name, u.last_name
               FROM lead_qualification q
          LEFT JOIN users u ON u.id = q.qualified_by
              WHERE q.lead_id = ?',
            [$leadId]
        );

        return $row === false ? null : $row;
    }

    public function save(int $leadId, array $d, ?int $userId): void
    {
        $pick = static fn (array $allowed, $value): ?string
            => isset($allowed[(string)$value]) ? (string)$value : null;

        Database::update(
            'INSERT INTO lead_qualification
                (lead_id, authority, need, timeline, budget, notes, qualified_by, qualified_at, created_at, updated_at)
             VALUES
                (:lead_id, :authority, :need, :timeline, :budget, :notes, :qualified_by, NOW(), NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                authority    = VALUES(authority),
                need         = VALUES(need),
                timeline     = VALUES(timeline),
                budget       = VALUES(budget),
                notes        = VALUES(notes),
                qualified_by = VALUES(qualified_by),
                qualified_at = NOW(),
                updated_at   = NOW()',
            [
                'lead_id'      => $leadId,
                'authority'    => $pick(self::AUTHORITY, $d['authority'] ?? ''),
                'need'         => $pick(self::NEED,      $d['need']      ?? ''),
                'timeline'     => $pick(self::TIMELINE,  $d['timeline']  ?? ''),
                'budget'       => $pick(self::BUDGET,    $d['budget']    ?? ''),
                'notes'        => trim((string)($d['notes'] ?? '')) ?: null,
                'qualified_by' => $userId,
            ]
        );
    }

    public static function label(string $list, ?string $value): string
    {
        $map = match ($list) {
            'authority' => self::AUTHORITY,
            'need'      => self::NEED,
            'timeline'  => self::TIMELINE,
            'budget'    => self::BUDGET,
            default     => [],
        };

        return $map[(string)$value] ?? '—';
    }
}
