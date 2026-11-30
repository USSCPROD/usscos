<?php

declare(strict_types=1);

namespace App\Services\Web;

/**
 * A stored web form, as a person reads it.
 *
 * The payload is whatever the form posted, so this does two things: it puts the
 * fields in the order the visitor met them, and it gives each one a label. An
 * unrecognised key is still shown - a field added to a form on the website must
 * appear here without a deploy, because the alternative is a silently missing
 * answer, which is the fault this whole table exists to fix.
 */
final class LeadForm
{
    /** Human names for the payload keys. */
    private const LABELS = [
        'first_name'          => 'First name',
        'last_name'           => 'Last name',
        'company'             => 'Company',
        'email'               => 'Email',
        'phone'               => 'Phone',
        'about'               => 'Inquiry about',
        'address'             => 'Address',
        'address_line1'       => 'Address',
        'proof'               => 'Proof',
        'address_line2'       => 'Address 2',
        'city'                => 'City',
        'state'               => 'State',
        'postal_code'         => 'ZIP / postcode',
        'country'             => 'Country',
        'subject'             => 'Subject',
        'message'             => 'Message',
        'uses_paint'          => 'Currently uses marking paint',
        'current_brand'       => 'Current brand',
        'paint_color'         => 'Color needed',
        'products'            => 'Products needed',
        'project_description' => 'Project description',
        'needed_by'           => 'Needed by',
        'needs_paint'         => 'Needs paint',
        'paint_gallons'       => 'Est. paint gallons',
        'attachment'          => 'Attachment',
        'hear_about_us'       => 'How they heard about us',
        'notes'               => 'Notes',
    ];

    /**
     * Keys that are plumbing, not answers.
     *
     * The secret above all: it is the shared credential, and a form record that
     * prints it puts it on every screen and in every screenshot of a lead.
     */
    private const HIDDEN = ['secret', 'form_type', 'site', 'source_site', 'token', 'nonce'];

    /** The field order per form, so the record reads like the form did. */
    private const ORDER = [
        'contact'       => ['first_name', 'last_name', 'company', 'email', 'phone', 'subject', 'message'],
        // 'address' is the single recovered block a reconstruction yields, where a
        // captured submission has the separate line1/city/state/postal_code fields.
        'paint_quote'   => ['about', 'first_name', 'last_name', 'company', 'email', 'phone',
                            'address', 'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country',
                            'uses_paint', 'current_brand', 'paint_color', 'products', 'hear_about_us', 'message', 'notes'],
        'stencil_quote' => ['about', 'first_name', 'last_name', 'company', 'email', 'phone',
                            'address', 'address_line1', 'address_line2', 'city', 'state', 'postal_code', 'country',
                            'project_description', 'needed_by', 'needs_paint', 'paint_gallons',
                            'uses_paint', 'current_brand', 'paint_color', 'products',
                            'attachment', 'proof', 'hear_about_us'],
    ];

    public const TITLES = [
        'contact'       => 'Contact form',
        'paint_quote'   => 'Paint quote request',
        'stencil_quote' => 'Stencil quote request',
    ];

    public static function title(string $formType, ?string $label = null): string
    {
        return $label ?: (self::TITLES[$formType] ?? ucfirst(str_replace('_', ' ', $formType)));
    }

    /**
     * The submission as ordered label/value pairs, empties dropped.
     *
     * @return array<int,array{key:string,label:string,value:string,long:bool}>
     */
    public static function fields(string $formType, array $payload): array
    {
        $order = self::ORDER[$formType] ?? [];

        // Known order first, then anything the form sent that this file has never
        // heard of. Appending rather than dropping is the point.
        $keys = array_merge(
            array_values(array_intersect($order, array_keys($payload))),
            array_values(array_diff(array_keys($payload), $order))
        );

        $out = [];
        foreach ($keys as $key) {
            if (in_array($key, self::HIDDEN, true)) {
                continue;
            }

            $value = self::flatten($payload[$key]);
            if ($value === '') {
                continue;
            }

            $out[] = [
                'key'   => (string)$key,
                'label' => self::LABELS[$key] ?? ucfirst(str_replace('_', ' ', (string)$key)),
                // A long answer wants the full width under its label; a one-word
                // answer beside it. Deciding per field is why this is not a <dl>.
                'long'  => strlen($value) > 60 || str_contains($value, "\n"),
                'value' => $value,
            ];
        }

        return $out;
    }

    /** A posted value as text: checkbox groups arrive as arrays. */
    private static function flatten(mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_filter(array_map(
                static fn ($v) => is_scalar($v) ? trim((string)$v) : '',
                $value
            ), static fn (string $v) => $v !== ''));
        }

        return is_scalar($value) ? trim((string)$value) : '';
    }
}
