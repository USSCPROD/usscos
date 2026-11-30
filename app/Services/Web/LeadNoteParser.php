<?php

declare(strict_types=1);

namespace App\Services\Web;

/**
 * Reads a pre-migration-134 lead's notes back into form fields.
 *
 * Every website lead before 30 Nov 2026 has its answers only as prose in
 * leads.notes: the values survived, the questions did not. This recovers the
 * questions by recognising the labels the note builders wrote.
 *
 * WHAT COMES OUT OF HERE IS A RECONSTRUCTION, NOT A RECORD. lead_submissions
 * exists precisely because a parsed copy is not the same thing as the original,
 * so a row written from this is flagged is_reconstructed = 1 and the lead page
 * says so. The notes themselves are never altered and remain the source of truth.
 *
 * The shapes are not the ones WebhookController's builders produce today: older
 * notes lead with an address block the current builders never emit. This parses
 * what is actually in the table, which is the only thing there is to go on.
 */
final class LeadNoteParser
{
    /**
     * Label at the start of a line => payload key, and whether the value may run
     * over several lines until the next label.
     */
    private const LABELS = [
        'About'                        => ['about',               false],
        'Currently uses marking paint' => ['uses_paint',          false],
        'Current brand'                => ['current_brand',       false],
        'Color needed'                 => ['paint_color',         false],
        'Products needed'              => ['products',            true],
        'Lead source'                  => ['hear_about_us',       false],
        'Needed by'                    => ['needed_by',           false],
        'Needs paint'                  => ['needs_paint',         false],
        'Est. paint gallons'           => ['paint_gallons',       false],
        'Attachment'                   => ['attachment',          false],
        'Proof'                        => ['proof',               false],
        'Notes'                        => ['notes',               true],
        'Subject'                      => ['subject',             false],
    ];

    /** Which form a lead's source_detail describes, or null if it does not say. */
    public static function formType(?string $sourceDetail): ?string
    {
        $d = (string)$sourceDetail;

        return match (true) {
            str_contains($d, 'Contact') => 'contact',
            str_contains($d, 'Paint')   => 'paint_quote',
            str_contains($d, 'Stencil') => 'stencil_quote',
            default                     => null,
        };
    }

    /**
     * @return array<string,string> payload keys => values, empties dropped
     */
    public static function parse(string $formType, string $notes): array
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $notes));

        if ($formType === 'contact') {
            return self::parseContact($lines);
        }

        return self::parseQuote($formType, $lines);
    }

    /**
     * Labelled lines at the top, then the message to the end.
     *
     * Reading only line 0 was too strict: the storefront's own contact form writes
     * an "About: " line above the subject when the enquiry came from a listing, so
     * the subject sat on line 1 and was swallowed into the message instead.
     */
    private static function parseContact(array $lines): array
    {
        $out = [];

        while ($lines) {
            $hit = self::labelOn($lines[0]);

            if ($hit === null) {
                // A blank line between the labels and the message is separator, not
                // content; anything else means the message has started.
                if (trim($lines[0]) === '') {
                    array_shift($lines);
                    continue;
                }
                break;
            }

            [$key, , $rest] = $hit;
            if (trim($rest) !== '') {
                $out[$key] ??= trim($rest);
            }
            array_shift($lines);
        }

        $message = trim(implode("\n", $lines));
        if ($message !== '') {
            $out['message'] = $message;
        }

        return $out;
    }

    /**
     * Address block, a blank line, then free text and/or labelled answers.
     */
    private static function parseQuote(string $formType, array $lines): array
    {
        $out = [];

        /*
         * The address block is the run of lines before the first blank one, and
         * only when none of them is a labelled answer - a note that opens straight
         * into "Currently uses marking paint: No" has no address, and treating its
         * first line as one would file an answer under the wrong question.
         *
         * It is kept because nothing else on the lead page shows the address: the
         * Contact Info panel has email, phone, source, rep and date, and the lead's
         * own address columns are not rendered there at all.
         */
        $block = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                break;
            }
            if (self::labelOn($line) !== null) {
                $block = [];
                break;
            }
            $block[] = $line;
        }

        if ($block) {
            $out['address'] = trim(implode("\n", $block));
            $lines = array_slice($lines, count($block));
        }

        // Free text before the first labelled answer. On a stencil quote that is
        // the project description; on anything else it is an unlabelled message.
        $lead    = [];
        $current = null;
        $buffer  = [];

        $flush = static function () use (&$out, &$current, &$buffer): void {
            if ($current === null) {
                return;
            }
            $value = trim(implode("\n", $buffer));
            if ($value !== '') {
                // First wins: a label repeated later in a long message must not
                // overwrite the real answer at the top.
                $out[$current] ??= $value;
            }
            $current = null;
            $buffer  = [];
        };

        foreach ($lines as $line) {
            $hit = self::labelOn($line);

            if ($hit !== null) {
                [$key, $multiline, $rest] = $hit;
                $flush();
                if ($multiline) {
                    $current = $key;
                    $buffer  = [$rest];
                } elseif (trim($rest) !== '') {
                    $out[$key] ??= trim($rest);
                }
                continue;
            }

            if ($current !== null) {
                $buffer[] = $line;
            } else {
                $lead[] = $line;
            }
        }

        $flush();

        $leadText = trim(implode("\n", $lead));
        if ($leadText !== '') {
            $out[$formType === 'stencil_quote' ? 'project_description' : 'message'] ??= $leadText;
        }

        return array_filter($out, static fn (string $v) => $v !== '');
    }

    /**
     * @return array{0:string,1:bool,2:string}|null [key, multiline, remainder]
     */
    private static function labelOn(string $line): ?array
    {
        foreach (self::LABELS as $label => [$key, $multiline]) {
            if (str_starts_with($line, $label . ':')) {
                return [$key, $multiline, substr($line, strlen($label) + 1)];
            }
        }

        return null;
    }

    /**
     * Lines of the original that appear nowhere in the parsed values.
     *
     * The point of a dry run is to be shown what would be lost, and "it parsed"
     * is not that. Anything listed here would be dropped by the reconstruction.
     *
     * @return array<int,string>
     */
    public static function dropped(string $notes, array $parsed): array
    {
        $kept = implode("\n", $parsed);
        $out  = [];

        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $notes)) as $line) {
            $line = trim($line);
            if ($line === '' || self::labelOn($line) !== null) {
                continue;
            }
            if (!str_contains($kept, $line)) {
                $out[] = $line;
            }
        }

        return $out;
    }
}
