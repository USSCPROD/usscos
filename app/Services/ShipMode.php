<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Which bench an order belongs to, and what that means for how it is worked.
 *
 * Chip, 3 Dec 2026: "For Freight, we don't need a pick area because he just loads the
 * pallet, wraps it and puts the BOL info on it. He would just scan what he's putting on
 * the pallet(s)."
 *
 * Parcel is two jobs done by two people at two times: somebody pulls the order to a
 * bench, and somebody else checks the box against what was pulled before it is taped
 * shut. The second step catches the first step's mistakes, which is the whole reason
 * it exists.
 *
 * A pallet is one job. The goods go from the rack onto the pallet and the pallet is
 * wrapped — there is no bench in between for anything to go wrong on, and no second
 * person to check it. Asking for a pick and then a pack is asking the same man to count
 * the same drums twice and sign that he agrees with himself, which produces a tick, not
 * a check.
 *
 * So on a pallet order the scan IS the pick: what he scans onto the pallet is what was
 * picked, what was packed, and what gets invoiced. The thing worth testing is whether
 * the pallet matches the ORDER, and that is what the screen compares against.
 */
final class ShipMode
{
    /** ship_via.ship_mode for anything going out on a pallet. */
    public const PALLET = 'freight';

    /** ship_via.ship_mode for an order the customer comes and collects. */
    public const PICKUP = 'pickup';

    /**
     * The benches where one person does the whole job, so the scan is the pick.
     *
     * Freight: the drums go from the rack onto the pallet and it is wrapped.
     * CPU: they are pulled to the collection area and the customer comes for them.
     *
     * Neither has a bench in between for anything to go wrong on, and neither has a
     * second person to catch it — so asking for a pick and then a pack is asking the
     * same man to count the same goods twice and sign that he agrees with himself.
     */
    private const SCAN_IS_PICK = [self::PALLET, self::PICKUP];

    /** Is this order loaded onto a pallet rather than packed into boxes? */
    public static function isPallet(?string $mode): bool
    {
        return (string)$mode === self::PALLET;
    }

    /** Does the customer come and collect this one? */
    public static function isPickup(?string $mode): bool
    {
        return (string)$mode === self::PICKUP;
    }

    /**
     * One job rather than two: what is scanned is what was picked.
     *
     * The behaviour. isPallet() and isPickup() are for the WORDING — a pallet is
     * wrapped and a collection is set down in the designated area, and a screen that
     * calls one the other is a screen nobody trusts.
     */
    public static function scanIsPick(?string $mode): bool
    {
        return in_array((string)$mode, self::SCAN_IS_PICK, true);
    }

    /**
     * How much of a line this shipment is supposed to carry.
     *
     * The baseline the scan screen counts towards, and the only difference between the
     * two benches worth writing down. A parcel box is checked against what was picked —
     * a deliberate short pick of four out of ten means four in the box is correct, and
     * comparing against the order would flag every short ship until people stopped
     * reading the warning. A pallet has no pick to check against, so it is checked
     * against the order itself.
     *
     * Both are net of what has already gone out, because an earlier shipment is not in
     * front of anybody and counting it made a part-shipped order read as complete.
     */
    public static function baseline(array $line, bool $scanIsPick): float
    {
        $target = $scanIsPick
            ? (float)($line['qty_ordered'] ?? 0)
            : (float)($line['qty_picked'] ?? 0);

        return max(0.0, $target - (float)($line['qty_shipped'] ?? 0));
    }
}
