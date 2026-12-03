<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\EmailEventRepository;

/**
 * Turning an SMTP2GO webhook POST into rows we can read.
 *
 * Checked against developers.smtp2go.com on 3 December 2026. The parts that matter, and
 * why this is more defensive than it looks:
 *
 *   - The body may be JSON **or** form-encoded. Form is their DEFAULT, and the output
 *     format is a per-webhook setting on their side — somebody editing a dropdown in a
 *     dashboard should not be able to silence bounce recording here.
 *   - Whether a POST ever carries a batch of events is NOT documented. One event per
 *     request is what the flat parameter list implies, so a list is handled too rather
 *     than assumed away.
 *   - Field names are flat, and several carry hyphens: `message-id`, `user-agent`. The
 *     ones read here are `event`, `rcpt`, `email_id`, `time`, `message`, `context`,
 *     `host`, `bounce`, `subject`.
 *   - The format of `time` is not documented and no sample payload is published, so it
 *     is parsed leniently and left NULL rather than guessed at.
 *
 * Nothing is rejected for being unfamiliar. An event type we have never seen is stored
 * as the word it arrived as, with the whole payload beside it: an unrecognised bounce is
 * still a bounce, and a row nobody wrote code for is more use than a 400.
 */
class EmailEventIntake
{
    public function __construct(
        private EmailEventRepository $events = new EmailEventRepository(),
    ) {
    }

    /**
     * Read the body however it was sent.
     *
     * @return list<array> the events in it, in order
     */
    public function parse(string $raw, string $contentType = ''): array
    {
        $raw = trim($raw);

        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            // Form-encoded, which is their default. Not keyed on the Content-Type
            // header: its exact value is undocumented, and the body says what it is.
            parse_str($raw, $form);
            $decoded = $form;
        }

        if ($decoded === []) {
            return [];
        }

        // Every email event they document carries `event`. Requiring it is what keeps a
        // body that is not one of theirs — a health check, a stray POST, a line of text
        // that parse_str happily turned into a key — from becoming a row that looks like
        // an event and says nothing.
        $isEvent = static fn ($v): bool => is_array($v) && isset($v['event']) && is_scalar($v['event']);

        // A list of events, or one event. array_is_list is the honest test: an event is
        // a map of named fields, so a list of anything is a batch.
        if (array_is_list($decoded)) {
            return array_values(array_filter($decoded, $isEvent));
        }

        // Some providers wrap a batch in a key. Handled because it costs one condition
        // and the alternative is dropping every event in the request.
        foreach (['events', 'data'] as $key) {
            if (isset($decoded[$key]) && is_array($decoded[$key]) && array_is_list($decoded[$key])) {
                return array_values(array_filter($decoded[$key], $isEvent));
            }
        }

        return $isEvent($decoded) ? [$decoded] : [];
    }

    /** One event, flattened to the columns we keep. */
    public function normalise(array $e): array
    {
        $str = static function ($v): string {
            return is_scalar($v) ? trim((string)$v) : '';
        };

        // `message` is the provider's error text and `context` is whatever else they had.
        // Both are kept, joined, and never paraphrased: a bounce reason in our own words
        // is one nobody can search for or quote back to a customer.
        $reason = array_values(array_filter([$str($e['message'] ?? ''), $str($e['context'] ?? '')]));

        return [
            'email_id'    => mb_substr($str($e['email_id'] ?? ''), 0, 120),
            'event'       => mb_substr(strtolower($str($e['event'] ?? '')), 0, 40),
            'bounce_type' => mb_substr(strtolower($str($e['bounce'] ?? '')), 0, 20),
            'recipient'   => mb_substr($str($e['rcpt'] ?? ($e['recipients'] ?? '')), 0, 190),
            'subject'     => mb_substr($str($e['subject'] ?? ''), 0, 500),
            'reason'      => mb_substr(implode(' — ', array_unique($reason)), 0, 1000),
            'remote_host' => mb_substr($str($e['host'] ?? ''), 0, 190),
            'occurred_at' => $this->when($e['time'] ?? null),
            'payload'     => json_encode($e, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: null,
        ];
    }

    /**
     * Their timestamp, if it can be read at all.
     *
     * The format is not documented and they publish no sample payload, so this accepts
     * an epoch or anything strtotime understands and gives up quietly otherwise. A NULL
     * here means "they did not tell us when" — `created_at` still says when it arrived,
     * which is the fact we can actually vouch for.
     */
    private function when($value): ?string
    {
        if (is_int($value) || (is_string($value) && ctype_digit(trim($value)) && trim($value) !== '')) {
            $ts = (int)$value;

            // Milliseconds, if the number is far too large to be seconds.
            if ($ts > 100_000_000_000) {
                $ts = (int)($ts / 1000);
            }

            return $ts > 0 ? date('Y-m-d H:i:s', $ts) : null;
        }

        if (is_string($value) && trim($value) !== '') {
            $ts = strtotime($value);

            return $ts === false ? null : date('Y-m-d H:i:s', $ts);
        }

        return null;
    }

    /**
     * Store a whole request's worth.
     *
     * An event with no type is dropped: it says nothing and would only make the table
     * harder to read. Everything else is kept.
     *
     * @return int how many were stored
     */
    public function intake(string $raw, string $contentType = ''): int
    {
        $stored = 0;

        foreach ($this->parse($raw, $contentType) as $event) {
            $row = $this->normalise($event);

            if ($row['event'] === '') {
                continue;
            }

            $this->events->record($row);
            $stored++;
        }

        return $stored;
    }

    /** Did this event mean the message did not arrive? */
    public static function isFailure(string $event): bool
    {
        return in_array(strtolower($event), EmailEventRepository::FAILURES, true);
    }

    /**
     * What to put on a screen, in words somebody can act on.
     *
     * A hard bounce and a full mailbox need opposite responses, so they must not read the
     * same.
     */
    public static function words(array $event): string
    {
        $kind = strtolower((string)($event['event'] ?? ''));
        $type = strtolower((string)($event['bounce_type'] ?? ''));

        return match (true) {
            $kind === 'bounce' && $type === 'hard' => 'The address was rejected — it is wrong, and will stay wrong',
            $kind === 'bounce' && $type === 'soft' => 'Temporarily undeliverable — a full mailbox or a server problem',
            $kind === 'bounce'                     => 'The email bounced',
            $kind === 'spam'                       => 'Marked as spam by the recipient',
            $kind === 'reject'                     => 'Rejected before it was sent',
            default                                => 'The email did not get through',
        };
    }
}
