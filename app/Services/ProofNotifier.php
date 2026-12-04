<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Mailer;

/**
 * Telling USSC that a proof came back.
 *
 * Chip, 3 Dec 2026: "Approval will go to whomever wrote the quote the file is attached
 * to." And only them — "No, only the created by." The credited rep is not copied: a
 * notification two people can see is one neither acts on.
 *
 * Who wrote the quote is `quotes.created_by`, which is NOT NULL, rather than
 * `quotes.rep_id`, which can be somebody else or nobody at all — the same distinction as
 * processed-by versus sales credit on an order.
 */
class ProofNotifier
{
    public function __construct(private Mailer $mailer = new Mailer())
    {
    }

    /** @param array{action:string, link:array, revision:array, name:string, body?:string} $result */
    public function tell(array $result): bool
    {
        $link  = $result['link'];
        $to    = trim((string)($link['author_email'] ?? ''));

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            // Logged rather than thrown: the customer has answered, and their answer is
            // already recorded. Failing their page because our own address is missing
            // would lose the thing that matters to keep the thing that does not.
            Logger::error('Proof response with nobody to tell', [
                'quote' => $link['quote_number'] ?? null,
                'who'   => $link['author_name'] ?? null,
            ]);

            return false;
        }

        $ordered  = $result['action'] === 'approved_ordered';
        $approved = $ordered || $result['action'] === 'approved';
        $quote    = (string)($link['quote_number'] ?? '');
        $company  = (string)($link['company_name'] ?? 'A customer');

        /*
         * An order having been placed goes in the SUBJECT, not the body. This one needs
         * acting on today - there is a sales order in the queue that nobody at USSC
         * keyed - and a subject that reads like the other two gets opened in the
         * afternoon with the rest.
         */
        $subject = match (true) {
            $ordered  => 'Proof approved AND ORDER PLACED — ' . $quote . ' · ' . $company,
            $approved => 'Proof approved — ' . $quote . ' · ' . $company,
            default   => 'Change requested on proof — ' . $quote . ' · ' . $company,
        };

        $sent = $this->mailer->send($to, $subject, $this->body($result), 'USSCOS');

        if (!$sent) {
            Logger::error('Proof notification failed to send', [
                'to'    => $to,
                'quote' => $quote,
                'why'   => $this->mailer->getLastError(),
            ]);
        }

        return $sent;
    }

    private function body(array $result): string
    {
        $link     = $result['link'];
        $ordered  = $result['action'] === 'approved_ordered';
        $approved = $ordered || $result['action'] === 'approved';
        $e        = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

        $what = match (true) {
            $ordered  => '<strong style="color:#166534">approved the proof and placed the order</strong>',
            $approved => '<strong style="color:#166534">approved the proof</strong>',
            default   => '<strong style="color:#b45309">asked for a change</strong>',
        };

        // Said exactly as it happened. The link proves possession of an email address,
        // not identity, and the notification should not imply more than that.
        $html = '<p>' . $e($result['name']) . ' ' . $what . ' on quote '
              . $e($link['quote_number']) . ' for ' . $e($link['company_name'] ?? '') . '.</p>'
              . '<p style="color:#6b7280;font-size:.9em">Through the proof link sent to '
              . $e($link['sent_to']) . '. The name above is what they typed; the link confirms '
              . 'the email address it was sent to, not who they are.</p>';

        if (!empty($result['body'])) {
            $html .= '<p><strong>What they said:</strong><br>' . nl2br($e($result['body'])) . '</p>';
        }

        $base  = rtrim((string)($_ENV['APP_URL'] ?? 'https://os.usscos.com'), '/');
        $html .= '<p><a href="' . $base . '/quotes/' . (int)$link['quote_id'] . '#artwork">'
               . 'Open quote ' . $e($link['quote_number']) . ' in USSCOS</a></p>';

        if ($ordered && !empty($result['so_id'])) {
            $html .= '<p><a href="' . $base . '/sales-orders/' . (int)$result['so_id'] . '">'
                   . 'Open the sales order</a> — it was raised automatically and is already '
                   . 'confirmed, so it will reach shipping. Check it before it does.</p>';
        } elseif (!empty($result['order_failed'])) {
            /*
             * They pressed "approve and place the order" and no order exists. This is
             * the one outcome where staying quiet leaves two people each believing the
             * other has it: the customer has been told USSC will be in touch, and
             * nothing else will happen unless somebody reads this.
             */
            $html .= '<p style="color:#b45309"><strong>They asked to place the order and it '
                   . 'could not be raised automatically.</strong><br>'
                   . $e($result['order_failed'])
                   . '<br>The approval stands. The order does not exist — raise it by hand.</p>';
        } elseif ($approved) {
            $html .= '<p style="color:#6b7280;font-size:.9em">The quote still has to be '
                   . 'converted to a sales order by hand — approving the artwork does not '
                   . 'place the order.</p>';
        }

        return $html;
    }
}
