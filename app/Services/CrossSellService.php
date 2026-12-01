<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\CustomerProfileRepository;
use App\Repositories\ProductAffinityRepository;

/**
 * What else to ask a customer about.
 *
 * Two kinds of suggestion, and they are not the same strength, so they are labelled
 * differently on screen:
 *
 *   FROM WHAT OTHERS BUY — people who buy what this customer buys also buy this. A
 *                          statistical claim about the book, worth a sentence a rep can
 *                          say out loud: "most customers who take navy also take white".
 *   FROM THEIR PROFILE   — they told us they run a line-marking robot and have never
 *                          bought robot paint. Not statistics at all: a fact somebody
 *                          here recorded, which is stronger evidence and a better
 *                          opening.
 */
final class CrossSellService
{
    /** Shown at most this many, because a list of twenty is a list of none. */
    private const LIMIT = 5;

    /**
     * Below this share, "customers who buy X also buy Y" is not worth saying.
     *
     * At 40% the sentence is "plenty of customers who buy this also buy that", which is
     * weak but real. Below it, the rep is reading out noise.
     */
    private const MIN_CONFIDENCE = 0.4;

    public function __construct(
        private readonly ProductAffinityRepository $affinity = new ProductAffinityRepository(),
        private readonly CustomerProfileRepository $profiles = new CustomerProfileRepository(),
    ) {
    }

    /**
     * @return array{items:array, computed_at:?string}
     */
    public function forCustomer(int $customerId): array
    {
        $items = [];

        /*
         * One row per suggestion, keeping the strongest reason. The repository returns
         * the pairs already ordered, so the first time a product appears is its best
         * case — and a suggestion listed three times for three reasons reads as three
         * suggestions.
         */
        foreach ($this->affinity->candidatesFor($customerId) as $row) {
            $productId = (int)$row['product_id'];

            if (isset($items[$productId])) {
                continue;
            }

            $anchorBuyers = max(1, (int)$row['customers_anchor']);
            $confidence   = (int)$row['customers_together'] / $anchorBuyers;

            if ($confidence < self::MIN_CONFIDENCE) {
                continue;
            }

            $items[$productId] = [
                'product_id'  => $productId,
                'sku'         => (string)$row['sku'],
                'name'        => (string)$row['name'],
                'price'       => $row['price'] !== null ? (float)$row['price'] : null,
                'kind'        => 'affinity',
                'because'     => (string)$row['because_name'],
                'because_sku' => (string)$row['because_sku'],
                'confidence'  => $confidence,
                /*
                 * The evidence, in words, with the actual numbers in it. "9 in 10" is
                 * a claim somebody can check and argue with; "highly recommended" is
                 * not.
                 */
                'reason'      => sprintf(
                    '%d of the %d customers who buy %s also buy this',
                    (int)$row['customers_together'],
                    $anchorBuyers,
                    (string)$row['because_sku']
                ),
            ];
        }

        $items = array_slice(array_values($items), 0, self::LIMIT);

        return [
            'items'       => array_merge($this->fromProfile($customerId), $items),
            'computed_at' => $this->affinity->computedAt(),
        ];
    }

    /**
     * Gaps between what they told us they do and what they have bought.
     *
     * These come first wherever they exist: "you said you run a robot and we have never
     * sold you robot paint" is a better opening than any amount of arithmetic about
     * other customers.
     */
    private function fromProfile(int $customerId): array
    {
        $profile = $this->profiles->forCustomer($customerId);

        if ($profile === null) {
            return [];
        }

        $out       = [];
        $equipment = (array)($profile['equipment'] ?? []);
        $products  = (array)($profile['products'] ?? []);

        // Each gap is a pairing of something they said with something they have not
        // bought. Deliberately few and specific rather than a generated list.
        $gaps = [
            [
                'when'   => in_array('robot', $equipment, true) && !in_array('robot_paint', $products, true),
                'label'  => 'Robot paint',
                'reason' => 'They told us they run a line-marking robot, and robot paint is not on their profile',
            ],
            [
                'when'   => in_array('stencils', $equipment, true) && !in_array('stencils', $products, true),
                'label'  => 'Stencils',
                'reason' => 'They told us they use stencils, and stencils are not on their profile',
            ],
            [
                'when'   => in_array('airless', $equipment, true) && !in_array('bulk_field', $products, true),
                'label'  => 'Bulk field marking paint',
                'reason' => 'They run an airless sprayer, which is a bulk-paint machine',
            ],
            [
                'when'   => !empty($profile['competitor_brand']) && $profile['competitor_brand'] !== '',
                'label'  => 'The business they give ' . (string)$profile['competitor_brand'],
                'reason' => 'Their profile says they buy from ' . (string)$profile['competitor_brand'] . ' as well',
            ],
        ];

        foreach ($gaps as $gap) {
            if (!$gap['when']) {
                continue;
            }

            $out[] = [
                'product_id' => null,
                'sku'        => null,
                'name'       => $gap['label'],
                'price'      => null,
                'kind'       => 'profile',
                'because'    => null,
                'confidence' => null,
                'reason'     => $gap['reason'],
            ];
        }

        return $out;
    }
}
