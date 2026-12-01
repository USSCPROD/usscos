<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * A customer's application profile (migration 138): what they mark, with what, in what,
 * and when they buy it.
 *
 * The option lists live here rather than in the database. Adding a surface or a pack
 * size is then an edit to one array, not an ALTER on a live table — the same reason
 * customer_contacts keeps its roles in PHP.
 */
final class CustomerProfileRepository
{
    public const SURFACES = [
        'natural_grass'  => 'Natural grass',
        'synthetic_turf' => 'Synthetic turf',
        'asphalt'        => 'Asphalt',
        'concrete'       => 'Concrete',
        'dirt_clay'      => 'Dirt / clay',
        'track'          => 'Running track',
        'indoor_floor'   => 'Indoor floor',
        'roof'           => 'Roof',
    ];

    public const USES = [
        'football'   => 'Football',
        'soccer'     => 'Soccer',
        'baseball'   => 'Baseball / softball',
        'lacrosse'   => 'Lacrosse / field hockey',
        'track_field'=> 'Track & field',
        'golf'       => 'Golf',
        'parking'    => 'Parking lots',
        'roads'      => 'Roads / municipal',
        'warehouse'  => 'Warehouse / plant floor',
        'landscape'  => 'Landscape / utility marking',
    ];

    public const EQUIPMENT = [
        'walk_behind' => 'Walk-behind striper',
        'ride_on'     => 'Ride-on striper',
        'robot'       => 'Line-marking robot',
        'aerosol_wand'=> 'Aerosol wand',
        'airless'     => 'Airless sprayer',
        'by_hand'     => 'Roller / brush',
        'stencils'    => 'Stencils',
    ];

    public const PRODUCTS = [
        'bulk_field'  => 'Bulk field marking paint',
        'aerosol'     => 'Aerosol',
        'robot_paint' => 'Robot paint',
        'traffic'     => 'Traffic paint',
        'specialty'   => 'Specialty coatings',
        'stencils'    => 'Stencils',
        'janitorial'  => 'Janitorial',
        'equipment'   => 'Equipment / machines',
    ];

    public const PACK_SIZES = [
        'aerosol_18' => '18 oz aerosol',
        'aerosol_26' => '26 oz aerosol',
        'gal_1'      => '1 gallon',
        'gal_5'      => '5 gallon',
        'drum_55'    => '55 gallon drum',
        'tote'       => 'Tote',
    ];

    public const SEASONS = [
        'spring' => 'Spring',
        'summer' => 'Summer',
        'fall'   => 'Fall',
        'winter' => 'Winter',
    ];

    /** The JSON columns, as field => the option list it is chosen from. */
    public const LISTS = [
        'surfaces'      => self::SURFACES,
        'uses'          => self::USES,
        'equipment'     => self::EQUIPMENT,
        'products'      => self::PRODUCTS,
        'pack_sizes'    => self::PACK_SIZES,
        'buying_season' => self::SEASONS,
    ];

    /** Human headings for the same, in the order the form asks them. */
    public const LABELS = [
        'surfaces'      => 'Surfaces',
        'uses'          => 'What they mark',
        'equipment'     => 'Equipment',
        'products'      => 'Products bought',
        'pack_sizes'    => 'Pack sizes',
        'buying_season' => 'Buys in',
    ];

    /**
     * The profile, with the JSON columns already decoded to arrays.
     *
     * Returns null when nobody has filled one in. That is deliberately different from a
     * row of empty answers: the first reads as unknown, the second as "asked and they
     * said none", and those are not the same thing.
     */
    public function forCustomer(int $customerId): ?array
    {
        $row = Database::selectOne(
            'SELECT p.*, u.first_name AS updated_by_first, u.last_name AS updated_by_last
               FROM customer_profiles p
          LEFT JOIN users u ON u.id = p.updated_by
              WHERE p.customer_id = ?',
            [$customerId]
        );

        if ($row === false) {
            return null;
        }

        foreach (array_keys(self::LISTS) as $field) {
            $row[$field] = self::decode($row[$field] ?? null);
        }

        return $row;
    }

    /**
     * Write the profile, creating it on first save.
     *
     * One statement, because a customer has at most one profile and the alternative is
     * a read, a branch and two queries that can disagree with each other.
     */
    public function save(int $customerId, array $d, ?int $userId): void
    {
        $values = self::bind($d) + ['customer_id' => $customerId, 'updated_by' => $userId];

        Database::update(
            'INSERT INTO customer_profiles
                (customer_id, surfaces, uses, equipment, products, pack_sizes, buying_season,
                 colors, equipment_detail, competitor_brand, buying_pattern, field_count,
                 notes, updated_by, created_at, updated_at)
             VALUES
                (:customer_id, :surfaces, :uses, :equipment, :products, :pack_sizes, :buying_season,
                 :colors, :equipment_detail, :competitor_brand, :buying_pattern, :field_count,
                 :notes, :updated_by, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                surfaces         = VALUES(surfaces),
                uses             = VALUES(uses),
                equipment        = VALUES(equipment),
                products         = VALUES(products),
                pack_sizes       = VALUES(pack_sizes),
                buying_season    = VALUES(buying_season),
                colors           = VALUES(colors),
                equipment_detail = VALUES(equipment_detail),
                competitor_brand = VALUES(competitor_brand),
                buying_pattern   = VALUES(buying_pattern),
                field_count      = VALUES(field_count),
                notes            = VALUES(notes),
                updated_by       = VALUES(updated_by),
                updated_at       = NOW()',
            $values
        );
    }

    /** Is there anything in this profile, or is it a row of blanks? */
    public static function isEmpty(?array $profile): bool
    {
        if ($profile === null) {
            return true;
        }

        foreach (array_keys(self::LISTS) as $field) {
            if (!empty($profile[$field])) {
                return false;
            }
        }

        foreach (['colors', 'equipment_detail', 'competitor_brand', 'buying_pattern', 'field_count', 'notes'] as $field) {
            if (trim((string)($profile[$field] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /** The chosen values of one list, as their labels, ready to print. */
    public static function labelsFor(string $field, ?array $chosen): array
    {
        $options = self::LISTS[$field] ?? [];
        $out     = [];

        foreach ((array)$chosen as $value) {
            $out[] = $options[$value] ?? (string)$value;
        }

        return $out;
    }

    private static function decode(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if (!is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** Form input to bound values. Unknown options are dropped, not stored. */
    private static function bind(array $d): array
    {
        $out = [];

        foreach (self::LISTS as $field => $options) {
            $chosen = array_values(array_filter(
                (array)($d[$field] ?? []),
                static fn ($v) => isset($options[(string)$v])
            ));

            // NULL rather than "[]": nothing chosen is nothing known, and an empty
            // array would print as an answered question with no answers in it.
            $out[$field] = $chosen === []
                ? null
                : json_encode($chosen, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        foreach (['colors', 'equipment_detail', 'competitor_brand', 'buying_pattern', 'field_count', 'notes'] as $field) {
            $value       = trim((string)($d[$field] ?? ''));
            $out[$field] = $value === '' ? null : $value;
        }

        return $out;
    }
}
