<?php
/**
 * Helpers shared by the binder partials, on an order or on a quote.
 *
 * jb-prefixed and guarded: two views declaring one function name in a single request is
 * a fatal error that renders half a page, and there is no global fileSize().
 */

if (!function_exists('jbFileSize')) {
    function jbFileSize(?int $bytes): string {
        if (!$bytes) return '';
        $u = ['B','KB','MB','GB']; $i = 0;
        while ($bytes >= 1024 && $i < 3) { $bytes /= 1024; $i++; }
        return round($bytes, $i ? 1 : 0) . ' ' . $u[$i];
    }
}

if (!function_exists('jbIsImage')) {
    function jbIsImage(?string $mime, string $path): bool {
        if ($mime && str_starts_with($mime, 'image/')) return true;
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png','jpg','jpeg','gif','webp'], true);
    }
}

if (!function_exists('jbSourceLabel')) {
    function jbSourceLabel(?string $s): string {
        return [
            'internal'        => 'internally',
            'customer_email'  => 'by email',
            'customer_phone'  => 'by phone',
            'customer_portal' => 'via the portal',
        ][$s] ?? '';
    }
}

if (!function_exists('jbDocType')) {
    function jbDocType(string $t): string
    {
        return \App\Services\JobDocumentService::TYPES[$t] ?? 'Document';
    }
}

$jbInp = 'width:100%;padding:.5rem .65rem;font-size:.9rem;font-family:inherit;border:1px solid #d1d5db;'
       . 'border-radius:5px;box-sizing:border-box;background:#fff;color:#111';
