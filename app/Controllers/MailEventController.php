<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\EmailEventIntake;

/**
 * SMTP2GO's webhook. Public, like the lead and Square webhooks.
 *
 * THERE IS NO SIGNATURE TO VERIFY. SMTP2GO publishes no HMAC or signing scheme — checked
 * against developers.smtp2go.com on 3 December 2026. What they offer instead is a static
 * Authorization header that we choose and configure on their side, so that is what is
 * checked here, with hash_equals.
 *
 * This endpoint FAILS CLOSED, unlike /webhook/lead. That one has to stay open because a
 * live WordPress site posts real customer leads to it without a secret, and closing it
 * takes lead capture down silently. Nothing legacy posts here: the endpoint and its only
 * sender were set up together, so there is no reason to accept an unauthenticated
 * request and every reason not to.
 *
 * They retry a failure for up to 48 hours and time out after 10 seconds, so the work
 * here stays small and the answer goes back immediately.
 */
class MailEventController extends Controller
{
    public function smtp2go(Request $request, Response $response): Response
    {
        $expected = (string)(Config::get('app.smtp2go_webhook_token') ?: '');

        if ($expected === '') {
            // No token configured means the endpoint is not ready. Refusing is the
            // honest answer: accepting anonymous posts to a table would be worse than
            // not recording bounces at all, and SMTP2GO will show it as a failure in
            // their dashboard rather than letting it pass unnoticed.
            error_log('SMTP2GO webhook: refused, SMTP2GO_WEBHOOK_TOKEN is not set');

            return $response->json(['error' => 'Not configured'], 503);
        }

        if (!$this->authorised($expected)) {
            error_log('SMTP2GO webhook: bad or missing Authorization from ' . ($_SERVER['REMOTE_ADDR'] ?? '?'));

            return $response->json(['error' => 'Unauthorized'], 401);
        }

        $raw = (string)file_get_contents('php://input');

        // Their 10-second timeout is on the whole request. A body this large is not one
        // of their events.
        if (strlen($raw) > 500_000) {
            return $response->json(['ok' => true]);
        }

        try {
            $stored = (new EmailEventIntake())->intake($raw, (string)($_SERVER['CONTENT_TYPE'] ?? ''));
        } catch (\Throwable $e) {
            // Never 500 at them. A 500 buys 35 retries of a payload that will fail the
            // same way each time, and the thing worth keeping is the evidence.
            error_log('SMTP2GO webhook: could not record an event: ' . $e->getMessage()
                . ' body=' . substr($raw, 0, 500));

            return $response->json(['ok' => true]);
        }

        if ($stored === 0) {
            error_log('SMTP2GO webhook: nothing recognisable in the body: ' . substr($raw, 0, 500));
        }

        return $response->json(['ok' => true, 'recorded' => $stored]);
    }

    /**
     * The Authorization header they were told to send.
     *
     * Bearer and Basic both accepted, because which one is in use is a dropdown on their
     * side and the value is the secret either way. Compared with hash_equals: a timing
     * difference on a token comparison is a slow way to read the token.
     */
    private function authorised(string $expected): bool
    {
        $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');

        if ($header === '') {
            return false;
        }

        $given = preg_replace('/^\s*(Bearer|Basic)\s+/i', '', trim($header)) ?? '';

        return $given !== '' && hash_equals($expected, $given);
    }
}
