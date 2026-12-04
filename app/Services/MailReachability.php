<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\UnreachableAddressRepository;

/**
 * Where a staff email actually goes when the address it is addressed to is dead.
 *
 * Built 4 December 2026 for one concrete problem: `hpi@usscproducts.com` is the owner of
 * the company and his mailbox refuses mail from USSCOS. The fix is a Microsoft 365
 * setting, deliberately deferred — Chip: *"We will fix that when we are ready to do the
 * 365 connection with everyone."* Until then every lead notification routed to him is
 * thrown away at the provider and nobody is told.
 *
 * THE POINT IS NOT TO STOP SENDING. Skipping the message would swap a silent loss for a
 * quieter one. The message is sent to the fallback instead, with a line at the top saying
 * who it was meant for and why it arrived here, so a person reads it today and the reason
 * travels with it.
 */
class MailReachability
{
    public function __construct(
        private UnreachableAddressRepository $repo = new UnreachableAddressRepository(),
    ) {
    }

    /**
     * Work out where this message should really go.
     *
     * @return array{to: string, redirected: bool, intended: string, reason: string}
     */
    public function route(string $to, string $fallback = ''): array
    {
        $plain = strtolower(trim($to));
        $clean = ['to' => $to, 'redirected' => false, 'intended' => $to, 'reason' => ''];

        if ($plain === '') {
            return $clean;
        }

        // One address per message here. A comma-separated list is left alone rather than
        // half-redirected: a partly rewritten recipient list is harder to reason about
        // than one that was not touched, and the failures table still records the bounce.
        if (str_contains($plain, ',') || str_contains($plain, ';')) {
            return $clean;
        }

        $bad = $this->repo->find($plain);

        if ($bad === null) {
            return $clean;
        }

        $target = (string)($bad['redirect_to'] ?? '') ?: ($fallback ?: $this->fallback());

        // Nowhere to send it is not a reason to drop it: better it goes to the dead
        // address and bounces, leaving evidence, than vanishes here leaving none.
        if ($target === '' || strtolower($target) === $plain) {
            return $clean;
        }

        return [
            'to'         => $target,
            'redirected' => true,
            'intended'   => $to,
            'reason'     => (string)$bad['reason'],
        ];
    }

    /**
     * The banner that goes at the top of a redirected message.
     *
     * Written to be read by whoever opens it with no idea why it arrived, and it names
     * the person it was for — a forwarded notification nobody can attribute is one
     * everybody assumes somebody else is handling.
     */
    public function notice(array $route): string
    {
        if (!$route['redirected']) {
            return '';
        }

        $e = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

        return '<div style="border-left:4px solid #b45309;background:#fffbeb;padding:.8rem 1rem;'
            . 'margin-bottom:1rem;font-size:.95em;color:#92400e">'
            . '<strong>This was meant for ' . $e($route['intended']) . ', and that address cannot receive mail.</strong>'
            . '<div style="margin-top:.4rem;color:#6b7280;font-size:.9em">' . $e($route['reason']) . '</div>'
            . '<div style="margin-top:.4rem">It has come to you so that it is not lost. '
            . 'Please pass it on, or deal with it yourself.</div>'
            . '</div>';
    }

    /** Where redirected mail goes when the entry does not name somewhere. */
    public function fallback(): string
    {
        $setting = (string)(\App\Core\Config::get('app.mail_fallback') ?: '');

        if ($setting !== '') {
            return $setting;
        }

        // The general lead inbox: the one address in the system that is already defined
        // as "somewhere a person looks when nobody more specific is named".
        try {
            $row = \App\Core\Database::selectOne(
                "SELECT setting_value FROM settings WHERE setting_key = 'lead_routing_general_email'"
            );

            if ($row !== false && trim((string)$row['setting_value']) !== '') {
                return trim((string)$row['setting_value']);
            }
        } catch (\Throwable) {
            // A missing settings table is not a reason to lose the message.
        }

        return 'sales@usscproducts.com';
    }
}
