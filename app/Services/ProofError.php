<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Something the customer needs told, on a page with no session.
 *
 * The proof page is public, and public pages here do not start a session — so there is
 * nowhere to flash a message to. The code travels in the query string instead and the
 * page turns it back into words, which keeps the customer's own text out of the URL and
 * means a refresh or a shared link cannot replay somebody else's message.
 */
final class ProofError extends \RuntimeException
{
    public const NAME   = 'name';      // no name typed
    public const REASON = 'reason';    // change requested with nothing said
    public const STALE  = 'stale';     // a newer revision exists
    public const GONE   = 'gone';      // link withdrawn, or the proof is not there any more
    public const WRONG  = 'wrong';     // the proof does not belong to this link

    // Named `reason`, not `code`: Exception already has a $code and redeclaring it is
    // a fatal error rather than a shadow.
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    /** The same words, for the page to show after a redirect. */
    public static function words(string $reason): ?string
    {
        return [
            self::NAME   => 'Please enter your name.',
            self::REASON => 'Please tell us what needs changing — we cannot act on a blank message.',
            self::STALE  => 'A newer version of this proof has been sent since this page was opened. '
                          . 'It is shown below — please check that one before approving.',
            self::GONE   => 'This link is no longer active. Please contact us.',
            self::WRONG  => 'That proof is not part of this quote.',
        ][$reason] ?? null;
    }
}
