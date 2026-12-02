<?php

declare(strict_types=1);

namespace App\Services;

/**
 * One answer to "which state is this?", however it was typed.
 *
 * Lead territories are keyed on the two-letter code, but nothing guarantees a lead holds
 * one. The public form offers a datalist of FULL names, so a web lead says "Michigan";
 * the leads already in the system say "GA" and "CA"; and somebody typing by hand will
 * produce "mi", " Mich." or a trailing space. Three spellings of Michigan that do not
 * match each other would route the same town to three different places.
 *
 * Anything unrecognised comes back null, which is the honest answer and the safe one: an
 * international lead has no state, and guessing one would quietly hand a customer in
 * Ontario to whoever covers Ohio.
 */
final class UsStates
{
    /** Code => name. DC included because people order paint for schools there. */
    public const ALL = [
        'AL' => 'Alabama',        'AK' => 'Alaska',         'AZ' => 'Arizona',
        'AR' => 'Arkansas',       'CA' => 'California',     'CO' => 'Colorado',
        'CT' => 'Connecticut',    'DE' => 'Delaware',       'DC' => 'Washington DC',
        'FL' => 'Florida',        'GA' => 'Georgia',        'HI' => 'Hawaii',
        'ID' => 'Idaho',          'IL' => 'Illinois',       'IN' => 'Indiana',
        'IA' => 'Iowa',           'KS' => 'Kansas',         'KY' => 'Kentucky',
        'LA' => 'Louisiana',      'ME' => 'Maine',          'MD' => 'Maryland',
        'MA' => 'Massachusetts',  'MI' => 'Michigan',       'MN' => 'Minnesota',
        'MS' => 'Mississippi',    'MO' => 'Missouri',       'MT' => 'Montana',
        'NE' => 'Nebraska',       'NV' => 'Nevada',         'NH' => 'New Hampshire',
        'NJ' => 'New Jersey',     'NM' => 'New Mexico',     'NY' => 'New York',
        'NC' => 'North Carolina', 'ND' => 'North Dakota',   'OH' => 'Ohio',
        'OK' => 'Oklahoma',       'OR' => 'Oregon',         'PA' => 'Pennsylvania',
        'RI' => 'Rhode Island',   'SC' => 'South Carolina', 'SD' => 'South Dakota',
        'TN' => 'Tennessee',      'TX' => 'Texas',          'UT' => 'Utah',
        'VT' => 'Vermont',        'VA' => 'Virginia',       'WA' => 'Washington',
        'WV' => 'West Virginia',  'WI' => 'Wisconsin',      'WY' => 'Wyoming',
        'PR' => 'Puerto Rico',
    ];

    /**
     * Spellings people actually type that the table above would miss.
     *
     * Deliberately short. Every entry here is a guess about what somebody meant, and a
     * wrong guess routes a lead to the wrong rep — so this holds only forms with one
     * obvious reading, not a fuzzy matcher.
     */
    private const ALIASES = [
        // Keys are written as they look AFTER lowercasing and stripping trailing
        // punctuation, because that is the form they are looked up in. Writing 'd.c.'
        // here silently never matched: by the time it is compared it is 'd.c'.
        'd.c'                  => 'DC',
        'district of columbia' => 'DC',
        'washington d.c'       => 'DC',
        'washington, d.c'      => 'DC',
        'mich'                 => 'MI',
        'penn'                 => 'PA',
        'mass'                 => 'MA',
        'calif'                => 'CA',
        'conn'                 => 'CT',
        'tenn'                 => 'TN',
        'wash'                 => 'WA',
    ];

    /**
     * The two-letter code for whatever was typed, or null if it is not a US state.
     *
     * Null is a real answer, not a failure. Canada and overseas inquiries arrive
     * regularly and have no state at all.
     */
    public static function code(?string $input): ?string
    {
        $value = strtolower(trim((string)$input));
        // Trailing punctuation from "Mich." or "GA,".
        $value = rtrim($value, " .,\t\n\r\0\x0B");

        if ($value === '') {
            return null;
        }

        $upper = strtoupper($value);

        if (isset(self::ALL[$upper])) {
            return $upper;
        }

        if (isset(self::ALIASES[$value])) {
            return self::ALIASES[$value];
        }

        foreach (self::ALL as $code => $name) {
            if (strtolower($name) === $value) {
                return $code;
            }
        }

        return null;
    }

    /** The full name for a code, for anything a person reads. */
    public static function name(?string $code): string
    {
        return self::ALL[strtoupper(trim((string)$code))] ?? (string)$code;
    }
}
