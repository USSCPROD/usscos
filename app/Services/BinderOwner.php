<?php

declare(strict_types=1);

namespace App\Services;

/**
 * What a binder file is filed against: a sales order, or a quote.
 *
 * Chip, 3 Dec 2026: "Can we let quotes hold files too? Like customer proofs."
 *
 * A proof usually arrives before anybody has accepted anything, so the binder had to
 * stop assuming a sales order exists. Rather than threading two nullable ints through
 * every service and view, the owner travels as one object that knows the three things
 * that actually differ: which column holds it, which folder its bytes go in, and which
 * URL its forms post to. Everything else about a file is identical either way.
 *
 * A row has exactly one owner — the database enforces it (migration 157). On conversion
 * the rows move to the order rather than being read from two places.
 */
final class BinderOwner
{
    public const ORDER = 'sales_order';
    public const QUOTE = 'quote';

    private function __construct(
        public readonly string $type,
        public readonly int $id,
    ) {
    }

    public static function order(int $id): self
    {
        return new self(self::ORDER, $id);
    }

    public static function quote(int $id): self
    {
        return new self(self::QUOTE, $id);
    }

    /** Built from a route segment, so one controller can serve both. */
    public static function fromType(string $type, int $id): self
    {
        return match ($type) {
            self::ORDER, 'sales_orders', 'sales-orders' => self::order($id),
            self::QUOTE, 'quotes'                       => self::quote($id),
            default => throw new \RuntimeException('A file has to be filed against an order or a quote.'),
        };
    }

    public function isQuote(): bool
    {
        return $this->type === self::QUOTE;
    }

    /** The owning column on job_artwork and job_documents. */
    public function column(): string
    {
        return $this->isQuote() ? 'quote_id' : 'sales_order_id';
    }

    /**
     * Where the bytes land, under public/uploads.
     *
     * Quotes get their own folder rather than borrowing the order's, because at upload
     * time there is no order to borrow. The path is stored in the database, so a file
     * uploaded on a quote keeps working after conversion without being moved.
     */
    public function folder(): string
    {
        return ($this->isQuote() ? 'quotes/' : 'jobs/') . $this->id;
    }

    /** The base every binder form on the page posts to. */
    public function urlBase(): string
    {
        return ($this->isQuote() ? '/quotes/' : '/sales-orders/') . $this->id;
    }

    /** What to call it on screen, when the wording has to say which. */
    public function noun(): string
    {
        return $this->isQuote() ? 'quote' : 'job';
    }
}
