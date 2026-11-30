<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * The website form behind a lead, kept as it arrived (migration 134).
 */
class LeadSubmissionRepository
{
    public function create(int $leadId, string $formType, ?string $label, ?string $site, array $payload): string
    {
        return Database::insert(
            'INSERT INTO lead_submissions (lead_id, form_type, form_label, source_site, payload)
             VALUES (?, ?, ?, ?, ?)',
            [
                $leadId,
                $formType,
                $label,
                $site,
                // JSON_THROW_ON_ERROR: a payload that will not encode must fail here,
                // where the webhook logs it, rather than write the string "false" into
                // a JSON column and fail later on a page nobody connects to the form.
                json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ]
        );
    }

    /** @return array<int,array<string,mixed>> newest first */
    public function forLead(int $leadId): array
    {
        $rows = Database::select(
            'SELECT id, form_type, form_label, source_site, payload, is_reconstructed, submitted_at
               FROM lead_submissions
              WHERE lead_id = ?
              ORDER BY submitted_at DESC, id DESC',
            [$leadId]
        );

        foreach ($rows as &$row) {
            $decoded = json_decode((string)$row['payload'], true);
            $row['payload'] = is_array($decoded) ? $decoded : [];
        }

        return $rows;
    }
}
