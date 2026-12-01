<?php

declare(strict_types=1);

namespace App\Services\Web;

use App\Core\Database;
use App\Repositories\CustomerIssueRepository;
use App\Services\Activity;

/**
 * A customer reporting a damaged or wrong delivery from their own account.
 *
 * What it produces is an ordinary row in customer_issues — same queue, same statuses,
 * same owner and promise fields. A separate "customer complaints" list would be a
 * second thing to watch, and the second thing is always the one nobody watches.
 */
final class DamageClaim
{
    /** Photographs only. A claim is not the place to accept a PDF or an archive. */
    public const PHOTO_TYPES = ['jpg', 'jpeg', 'png', 'heic', 'webp', 'gif'];

    public const PHOTO_MAX   = 12 * 1024 * 1024;

    /** Enough to show the pallet, the label and the damage; not an album. */
    public const PHOTO_COUNT = 6;

    /** What the customer can say went wrong, in their words rather than ours. */
    public const KINDS = [
        'shipping_damage' => 'It arrived damaged',
        'shortage'        => 'Something is missing',
        'wrong_item'      => 'The wrong thing came',
        'quality'         => 'There is a problem with the product',
        'other'           => 'Something else',
    ];

    /**
     * File the claim and return the new issue id.
     *
     * @param array $login   the signed-in customer_logins row
     * @param array $d       posted fields
     * @param array $files   the $_FILES entry for the photo input
     */
    public function file(array $login, array $d, array $files): int
    {
        $kind = (string)($d['kind'] ?? 'other');
        $kind = isset(self::KINDS[$kind]) ? $kind : 'other';

        $customerId = (int)($login['customer_id'] ?? 0);

        /*
         * "order:12" or "invoice:34", from a form the customer controls — so it is
         * checked against what THEIR customer record actually owns rather than
         * trusted. Anything that is not theirs is dropped, and whatever they typed in
         * the free-text box is kept instead.
         */
        [$orderId, $invoiceId] = $this->pickReference((string)($d['reference'] ?? ''), $customerId);

        if ($customerId === 0) {
            throw new \RuntimeException('This sign-in is not linked to a customer yet.');
        }

        $summary = trim((string)($d['summary'] ?? ''));

        if ($summary === '') {
            $summary = self::KINDS[$kind];
        }

        $issueId = (new CustomerIssueRepository())->create([
            'customer_id'    => $customerId,
            'sales_order_id' => $orderId,
            'invoice_id'     => $invoiceId,
            'issue_type'     => $kind,
            // Their own report, at the front of the queue's normal priority. Urgency is
            // a judgement somebody here makes after reading it, not one the form offers
            // — every form that offers "urgent" collects nothing else.
            'priority'       => 'high',
            'summary'        => mb_substr($summary, 0, 190),
            'detail'         => trim((string)($d['detail'] ?? '')) ?: null,
            'batch_lot'      => trim((string)($d['batch_lot'] ?? '')) ?: null,
            'status'         => 'open',
        ], null);

        Database::update(
            'UPDATE customer_issues
                SET source = :source,
                    reported_by_login_id = :login_id,
                    customer_reference   = :reference
              WHERE id = :id',
            [
                'source'    => 'customer',
                'login_id'  => (int)$login['id'],
                'reference' => trim((string)($d['order_reference'] ?? '')) ?: null,
                'id'        => $issueId,
            ]
        );

        $saved = $this->storePhotos($issueId, $files);

        Activity::log(
            'customer.issue_opened',
            'The customer reported a problem from their account: ' . $summary
                . ($saved > 0 ? ' (' . $saved . ' photo' . ($saved === 1 ? '' : 's') . ')' : ''),
            ['subject_type' => 'Customer', 'subject_id' => $customerId, 'customer_id' => $customerId]
        );

        return $issueId;
    }

    /**
     * Resolve "order:12" / "invoice:34" to ids this customer actually owns.
     *
     * @return array{0:?int,1:?int} sales order id, invoice id
     */
    private function pickReference(string $reference, int $customerId): array
    {
        if ($customerId === 0 || !str_contains($reference, ':')) {
            return [null, null];
        }

        [$kind, $raw] = explode(':', $reference, 2);
        $id = (int)$raw;

        if ($id <= 0) {
            return [null, null];
        }

        if ($kind === 'order') {
            $row = Database::selectOne(
                'SELECT id FROM sales_orders WHERE id = ? AND customer_id = ?',
                [$id, $customerId]
            );

            return $row === false ? [null, null] : [$id, null];
        }

        if ($kind === 'invoice') {
            $row = Database::selectOne(
                'SELECT id FROM invoices WHERE id = ? AND customer_id = ?',
                [$id, $customerId]
            );

            return $row === false ? [null, null] : [null, $id];
        }

        return [null, null];
    }

    /**
     * What this customer could be complaining about, newest first.
     *
     * BOTH sales orders and invoices, because the customer recognises the paperwork
     * that came with the delivery, not our internal record. Testing this against a real
     * account found the dropdown empty: every imported customer has invoices and no
     * sales orders, so offering only orders would have shipped a picker that is blank
     * for almost everybody.
     *
     * Each row carries its own kind, and the form posts "order:12" or "invoice:34" so
     * the claim can be attached to whichever it was.
     *
     * Recent ones only: a list of five years is a list nobody scrolls, and the damaged
     * pallet arrived this month.
     */
    public function recentOrders(array $login, int $limit = 15): array
    {
        $customerId = (int)($login['customer_id'] ?? 0);

        if ($customerId === 0) {
            return [];
        }

        $cap = max(1, min(50, $limit));

        $orders = Database::select(
            "SELECT 'order' AS kind, id, so_number AS number, order_date AS dated, total_amount
               FROM sales_orders
              WHERE customer_id = ? AND status <> 'cancelled'
           ORDER BY order_date DESC, id DESC
              LIMIT {$cap}",
            [$customerId]
        );

        $invoices = Database::select(
            "SELECT 'invoice' AS kind, id, invoice_number AS number, invoice_date AS dated, total_amount
               FROM invoices
              WHERE customer_id = ? AND status <> 'void'
           ORDER BY invoice_date DESC, id DESC
              LIMIT {$cap}",
            [$customerId]
        );

        $all = array_merge($orders, $invoices);

        usort($all, static fn ($a, $b) => strcmp((string)$b['dated'], (string)$a['dated']));

        return array_slice($all, 0, $cap);
    }

    /**
     * Save the uploaded photographs. Returns how many were kept.
     *
     * A photo that will not save must never lose the claim: the words are the thing
     * that matters, and they are already written. Failures are logged and skipped.
     */
    private function storePhotos(int $issueId, array $files): int
    {
        $names = $files['name'] ?? null;

        if (!is_array($names)) {
            return 0;
        }

        $dir = BASE_PATH . '/storage/uploads/issue-photos';

        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            error_log('Damage claim: cannot create ' . $dir);
            return 0;
        }

        $saved = 0;

        foreach (array_keys($names) as $i) {
            if ($saved >= self::PHOTO_COUNT) {
                break;
            }

            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }

            $size = (int)($files['size'][$i] ?? 0);

            if ($size <= 0 || $size > self::PHOTO_MAX) {
                continue;
            }

            $original = (string)($files['name'][$i] ?? '');
            $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION));

            if (!in_array($ext, self::PHOTO_TYPES, true)) {
                continue;
            }

            // The name on disk is generated here. The customer's filename is recorded
            // but never used to build a path.
            $stored = bin2hex(random_bytes(16)) . '.' . $ext;
            $tmp    = (string)($files['tmp_name'][$i] ?? '');

            if ($tmp === '' || !is_uploaded_file($tmp) || !move_uploaded_file($tmp, $dir . '/' . $stored)) {
                error_log('Damage claim: could not store a photo for issue ' . $issueId);
                continue;
            }

            Database::insert(
                'INSERT INTO customer_issue_photos (issue_id, stored_name, original_name, byte_size, uploaded_at)
                 VALUES (?, ?, ?, ?, NOW())',
                [$issueId, $stored, mb_substr(basename($original), 0, 250), $size]
            );

            $saved++;
        }

        return $saved;
    }

    /** The photographs on an issue, for the staff page. */
    public static function photos(int $issueId): array
    {
        return Database::select(
            'SELECT id, stored_name, original_name, byte_size, uploaded_at
               FROM customer_issue_photos
              WHERE issue_id = ?
           ORDER BY uploaded_at, id',
            [$issueId]
        );
    }

    /** A stored photo's path, or null. Same shape as lead artwork, same reasoning. */
    public static function photoPath(string $name): ?string
    {
        if (!preg_match('/^[0-9a-f]{32}\.[a-z0-9]{2,4}$/', $name)) {
            return null;
        }

        $path = BASE_PATH . '/storage/uploads/issue-photos/' . $name;

        return is_file($path) ? $path : null;
    }
}
