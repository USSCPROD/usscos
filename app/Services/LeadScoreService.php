<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\LeadSubmissionRepository;

/**
 * Two scores for a lead, kept deliberately apart.
 *
 *   FIT    — are they the kind of customer we sell to? A school with fields, a striping
 *            contractor, a parks department. Nothing to do with whether they are ready
 *            to buy.
 *   INTENT — are they actually going to buy something? How much they told us, what they
 *            asked for, whether they gave us a date.
 *
 * Separate because the right move differs for each combination, and one blended number
 * hides which half is weak:
 *
 *            high intent          low intent
 *   good fit  call today           worth nurturing
 *   poor fit  answer, cheaply      leave it
 *
 * EVERY POINT CARRIES A REASON. A score on a screen with no explanation is a number
 * nobody acts on and nobody can argue with — and an unarguable number is worse than no
 * number, because it gets believed. The reasons are what a rep reads; the figure is
 * mostly for sorting.
 *
 * None of this touches authority, budget or timeline. A web form cannot tell you
 * whether the person filling it in can sign for anything — those are asked on a call
 * and stored in lead_qualification.
 */
final class LeadScoreService
{
    /** Organisations we sell to, matched loosely against the company name. */
    private const GOOD_FIT_WORDS = [
        'school' => 'a school', 'academy' => 'a school', 'college' => 'a college',
        'university' => 'a university', 'district' => 'a school district',
        'high school' => 'a school', 'middle school' => 'a school',
        'soccer' => 'a sports club', 'football' => 'a sports club',
        'baseball' => 'a sports club', 'lacrosse' => 'a sports club',
        'athletic' => 'an athletics organisation', 'sports' => 'a sports organisation',
        'ayso' => 'a youth soccer league', 'ymca' => 'a YMCA',
        'parks' => 'a parks department', 'recreation' => 'a parks department',
        'rec dept' => 'a parks department', 'city of' => 'a municipality',
        'town of' => 'a municipality', 'county' => 'a county',
        'striping' => 'a striping contractor', 'paving' => 'a paving contractor',
        'marking' => 'a marking contractor', 'landscape' => 'a landscape contractor',
        'golf' => 'a golf course', 'country club' => 'a club',
        'turf' => 'a turf business', 'church' => 'a church',
    ];

    public function __construct(
        private readonly LeadSubmissionRepository $submissions = new LeadSubmissionRepository(),
    ) {
    }

    /**
     * @return array{fit:array, intent:array}
     */
    public function score(array $lead): array
    {
        $submission = $this->submissions->forLead((int)$lead['id'])[0] ?? null;
        $payload    = is_array($submission['payload'] ?? null) ? $submission['payload'] : [];

        return [
            'fit'    => $this->fit($lead, $payload),
            'intent' => $this->intent($lead, $payload, $submission),
        ];
    }

    /** Are they the kind of organisation we sell to? */
    private function fit(array $lead, array $payload): array
    {
        $points  = [];
        $company = strtolower(trim((string)($lead['company_name'] ?? '')));
        $email   = strtolower(trim((string)($lead['email'] ?? '')));

        $matched = null;
        foreach (self::GOOD_FIT_WORDS as $word => $what) {
            if ($company !== '' && str_contains($company, $word)) {
                $matched = $what;
                break;
            }
        }

        if ($matched !== null) {
            $points[] = [35, 'Looks like ' . $matched];
        } elseif ($company !== '' && $company !== strtolower(trim(
            (string)($lead['first_name'] ?? '') . ' ' . (string)($lead['last_name'] ?? '')
        ))) {
            // An organisation we do not recognise still beats a private individual.
            $points[] = [15, 'An organisation, though not one we recognise the type of'];
        } else {
            $points[] = [0, 'No organisation given — may be a private individual'];
        }

        /*
         * A work address is a real signal and a free one. Gmail is not a disqualifier —
         * plenty of coaches and groundsmen use it — so this adds, and never subtracts.
         */
        /*
         * Consumer mail, including the big ISP addresses outside the US. The first
         * version listed only the American ones, so a Brisbane inquiry on bigpond.com
         * was credited with a "work email address" — which it is not, and the reason
         * line said so on screen.
         *
         * This list cannot be complete and does not need to be: a missed one costs 20
         * points on one lead, and the reason beside it is still readable by a human who
         * can see it is wrong.
         */
        $freeMail = [
            'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'ymail.com',
            'hotmail.com', 'hotmail.co.uk', 'outlook.com', 'live.com', 'msn.com',
            'aol.com', 'icloud.com', 'me.com', 'mac.com', 'protonmail.com', 'proton.me',
            'gmx.com', 'gmx.de', 'mail.com', 'zoho.com', 'yandex.com',
            // US consumer ISPs
            'comcast.net', 'verizon.net', 'att.net', 'sbcglobal.net', 'bellsouth.net',
            'cox.net', 'charter.net', 'earthlink.net', 'frontier.com', 'windstream.net',
            // Elsewhere — international inquiries are normal here
            'bigpond.com', 'bigpond.net.au', 'optusnet.com.au', 'telstra.com',
            'btinternet.com', 'sky.com', 'virginmedia.com', 'talktalk.net',
            'sympatico.ca', 'rogers.com', 'shaw.ca', 'telus.net', 'videotron.ca',
            'orange.fr', 'free.fr', 'wanadoo.fr', 'web.de', 't-online.de',
        ];
        $domain   = substr(strrchr($email, '@') ?: '', 1);

        if ($domain !== '' && !in_array($domain, $freeMail, true)) {
            $points[] = [20, 'Work email address (' . $domain . ')'];

            if (str_ends_with($domain, '.edu') || str_ends_with($domain, '.gov') || str_ends_with($domain, '.k12.us')) {
                $points[] = [15, 'A school or government domain'];
            }
        }

        if (!empty($lead['state']) || !empty($lead['city'])) {
            $points[] = [10, 'Told us where they are'];
        }

        // What they said they mark, when the form asked.
        foreach (['about', 'project_description', 'products'] as $field) {
            $value = $payload[$field] ?? null;

            if (is_array($value) && $value !== []) {
                $points[] = [10, 'Named the products they want: ' . implode(', ', $value)];
                break;
            }

            if (is_string($value) && trim($value) !== '') {
                $points[] = [10, 'Told us what the job is'];
                break;
            }
        }

        /*
         * Overseas is NOT a fit penalty. International inquiries arrive regularly and
         * are perfectly good business; they just ship differently. Noted so the rep
         * knows, scored at zero so the list does not quietly bury them.
         */
        $country = trim((string)($lead['country'] ?? ''));

        /*
         * The forms take country as free text, so "US", "USA", "United States" and
         * "U.S.A." all arrive — and a check for the first two alone told a lead from
         * Dawsonville, Georgia that it was outside the US. Normalise before deciding.
         */
        $normalised = strtoupper(preg_replace('/[^A-Z]/i', '', $country) ?? '');
        $isUS       = in_array($normalised, ['US', 'USA', 'UNITEDSTATES', 'UNITEDSTATESOFAMERICA', 'AMERICA'], true);

        if ($country !== '' && !$isUS) {
            $points[] = [0, 'Outside the US (' . $country . ') — ships differently, not worth less'];
        }

        return $this->band($points, 'fit');
    }

    /** Are they going to buy something? */
    private function intent(array $lead, array $payload, ?array $submission): array
    {
        $points = [];
        $form   = (string)($submission['form_type'] ?? '');

        $points[] = match ($form) {
            'paint_quote'   => [30, 'Asked for a quote'],
            'stencil_quote' => [30, 'Asked for a stencil quote'],
            'contact'       => [10, 'Came through the contact form'],
            default         => [5,  'Source not recorded'],
        };

        if (!empty($lead['phone'])) {
            $points[] = [15, 'Gave a phone number'];
        }

        if (!empty($payload['needed_by'])) {
            $points[] = [20, 'Gave a date they need it by (' . $payload['needed_by'] . ')'];
        }

        if (!empty($payload['paint_gallons']) || !empty($payload['products'])) {
            $points[] = [15, 'Told us quantities or specific products'];
        }

        if (!empty($payload['attachment'])) {
            // Somebody who sends artwork has already done work on this.
            $points[] = [15, 'Sent artwork or a file'];
        }

        $message = trim((string)($payload['message'] ?? $payload['project_description'] ?? ''));
        if (strlen($message) >= 120) {
            $points[] = [10, 'Wrote a detailed message'];
        } elseif ($message !== '') {
            $points[] = [3, 'Wrote a short message'];
        }

        if (!empty($payload['uses_paint']) && strcasecmp((string)$payload['uses_paint'], 'yes') === 0) {
            $points[] = [10, 'Already buys marking paint from somebody'];
        }

        /*
         * Age cuts intent, because it should. A quote request from March that nobody
         * answered is not a hot lead in December, whatever it looked like on the day —
         * and a scoring screen that still calls it hot is lying about the work.
         */
        $days = (int)floor((time() - strtotime((string)($lead['created_at'] ?? 'now'))) / 86400);

        if ($days > 90) {
            $points[] = [-25, 'Came in ' . $days . ' days ago with no conversion'];
        } elseif ($days > 30) {
            $points[] = [-10, 'Came in ' . $days . ' days ago'];
        }

        return $this->band($points, 'intent');
    }

    /**
     * Total the points and name the band.
     *
     * The band is what the screen leads with. "Strong" is a claim somebody can weigh;
     * "73" invites an argument about whether it should have been 78, which is an
     * argument about nothing — the inputs are not that precise and pretending otherwise
     * is the whole problem with lead scores.
     */
    private function band(array $points, string $kind): array
    {
        $score = 0;
        foreach ($points as [$value]) {
            $score += $value;
        }

        $score = max(0, min(100, $score));

        [$label, $badge] = match (true) {
            $score >= 60 => ['Strong',   'badge--success'],
            $score >= 35 => ['Moderate', 'badge--info'],
            $score >= 15 => ['Weak',     'badge--warning'],
            default      => ['Very weak','badge--neutral'],
        };

        return [
            'kind'    => $kind,
            'score'   => $score,
            'label'   => $label,
            'badge'   => $badge,
            // Biggest contributions first: the reason at the top is the reason.
            'reasons' => array_map(
                static fn ($p) => ['points' => $p[0], 'why' => $p[1]],
                (static function (array $list): array {
                    usort($list, static fn ($a, $b) => abs($b[0]) <=> abs($a[0]));
                    return $list;
                })($points)
            ),
        ];
    }

    /** What to do with a lead, from the two scores together. */
    public static function advice(int $fit, int $intent): string
    {
        return match (true) {
            $fit >= 35 && $intent >= 35 => 'Good fit and ready to talk — call today.',
            $fit >= 35 && $intent <  35 => 'Good fit, not in a hurry. Worth keeping warm rather than chasing.',
            $fit <  35 && $intent >= 35 => 'Keen, but not obviously our kind of customer. Answer them, cheaply.',
            default                     => 'Little to go on. Answer if it is quick; do not build a campaign round it.',
        };
    }
}
