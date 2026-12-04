<?php
/*
 * Menu items for things that are planned but not built.
 *
 * Reports, Banking, Payroll, Production, AI Assistant and Settings had links in this
 * menu with no route behind them, so clicking one gave a 404 — which reads as "the
 * system is broken" rather than "that part is not written yet", and did it in front of
 * whoever happened to click.
 *
 * The markup is kept rather than deleted: each is a real intention, and this is one
 * word away from coming back. Flip this to true as each one gets a page, or better,
 * move the item out of the guard when its route exists.
 */
$showUnbuilt = false;

if (\App\Services\CompanyAccess::current() !== 'ussc') {
    ?>
    <div style="padding:1rem"><strong>Technical Coatings</strong></div>
    <nav style="padding:1rem"><p><a href="/companies">Company workspace</a></p><p><a href="/settings/profile">My profile</a></p></nav>
    <?php
    return;
}
$user    = \App\Core\Auth::user();
$current = $_SERVER['REQUEST_URI'] ?? '/';

// Reps and distributors get the sales-facing nav only. The routes refuse these
// sections anyway (InternalOnlyMiddleware) — this just avoids showing dead ends.
$restricted = \App\Services\AccessScope::isRestricted();
$current = strtok($current, '?') ?: '/';

function isActive(string $prefix): string {
    global $current;
    return str_starts_with((string)$current, $prefix) ? 'is-active' : '';
}

/**
 * For a parent entry that has its own children in the sidebar.
 *
 * isActive is a prefix match, so /shipping would light up while somebody is on
 * /shipping/pull and two entries would look selected at once. This matches the section
 * but yields to any child path listed beside it.
 */
function isActiveExcept(string $prefix, array $children): string {
    global $current;
    foreach ($children as $child) {
        if (str_starts_with((string)$current, $child)) {
            return '';
        }
    }
    return str_starts_with((string)$current, $prefix) ? 'is-active' : '';
}
?>

<a href="/dashboard" class="sidebar__brand">
    <div class="sidebar__logo-wrap">
        <span class="sidebar__logo-text">BOS</span>
    </div>
    <div class="sidebar__brand-info">
        <span class="sidebar__brand-name"><?= e(\App\Core\Config::get('app.name', 'USSCOS')) ?></span>
        <span class="sidebar__brand-sub">US Specialty Coatings</span>
    </div>
</a>

<div class="sidebar__scroll">

<?php if (\App\Services\DistributorScope::isDistributor()): ?>

    <!--
        A distributor login belongs to another company. Two links, and the routes refuse
        everything else (DistributorOnlyMiddleware) - hiding alone would leave a typed
        URL or a bookmarked tab wide open.
    -->
    <div class="sidebar__section-label">My Account</div>

    <a href="/portal" class="sidebar__link <?= isActiveExcept('/portal', ['/portal/invoices']) ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
        </svg>
        <span class="sidebar__link-text">My Orders</span>
    </a>

    <a href="/portal/invoices" class="sidebar__link <?= isActive('/portal/invoices') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
        </svg>
        <span class="sidebar__link-text">My Invoices</span>
    </a>

    <a href="/settings/profile" class="sidebar__link <?= isActive('/settings/profile') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
        </svg>
        <span class="sidebar__link-text">My Password</span>
    </a>

<?php elseif (\App\Services\WarehouseScope::isWarehouse()): ?>

    <!--
        Warehouse logins get their three screens and nothing else. The links are hidden
        here and the routes are refused by WarehouseOnlyMiddleware - hiding alone would
        leave a typed URL or a bookmarked tab wide open.
    -->
    <div class="sidebar__section-label">Warehouse</div>

    <a href="/shipping/pull" class="sidebar__link <?= isActive('/shipping/pull') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
        </svg>
        <span class="sidebar__link-text">Pull List</span>
    </a>

    <a href="/shipping" class="sidebar__link <?= isActiveExcept('/shipping', ['/shipping/pull']) ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0z"/>
            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1m-6-1a1 1 0 001 1h1"/>
        </svg>
        <span class="sidebar__link-text">Shipping</span>
    </a>

    <a href="/receiving" class="sidebar__link <?= isActive('/receiving') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v9m0 0l-3.5-3.5M12 12l3.5-3.5M4 14v4a2 2 0 002 2h12a2 2 0 002-2v-4"/>
        </svg>
        <span class="sidebar__link-text">Receiving</span>
    </a>

    <div class="sidebar__section-label">My Account</div>

    <a href="/settings/profile" class="sidebar__link <?= isActive('/settings/profile') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
        </svg>
        <span class="sidebar__link-text">My Password</span>
    </a>

<?php else: ?>

    <!-- Main -->
    <?php /* First in the menu: it is the question somebody opens the system to ask. */ ?>
    <a href="/today" class="sidebar__link <?= isActive('/today') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-6 0h.01M12 16h3m-6 0h.01"/>
        </svg>
        <span class="sidebar__link-text">My day</span>
    </a>

    <a href="/dashboard" class="sidebar__link <?= isActive('/dashboard') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
        </svg>
        <span class="sidebar__link-text">Dashboard</span>
    </a>

    <!-- Sales & CRM -->
    <div class="sidebar__section-label">Sales</div>

    <a href="/sales-orders" class="sidebar__link <?= isActive('/sales-orders') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
        </svg>
        <span class="sidebar__link-text">Sales Orders</span>
    </a>

    <?php
    /*
     * The warehouse floor is not a rep's to watch.
     *
     * Hidden here and refused by InternalOnlyMiddleware — hiding alone would leave a
     * typed URL or a bookmarked tab wide open, and the pull list is every open order
     * across every rep's accounts, which is the opposite of scoping them to their own.
     */
    ?>
    <?php if (!$restricted): ?>
    <a href="/shipping" class="sidebar__link <?= isActiveExcept('/shipping', ['/shipping/pull']) ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
        </svg>
        <span class="sidebar__link-text">Shipping</span>
    </a>

    <!--
        The pull list gets its own entry rather than living behind the shipping queue.
        For the warehouse it is not a sub-screen of anything - it is the whole job, and
        making them click through a queue meant for the shipping clerk first is one click
        too many on every trip.
    -->
    <a href="/shipping/pull" class="sidebar__link <?= isActive('/shipping/pull') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
        </svg>
        <span class="sidebar__link-text">Pull List</span>
    </a>

    <a href="/receiving" class="sidebar__link <?= isActive('/receiving') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v9m0 0l-3.5-3.5M12 12l3.5-3.5M4 14v4a2 2 0 002 2h12a2 2 0 002-2v-4"/>
        </svg>
        <span class="sidebar__link-text">Receiving</span>
    </a>
    <?php endif; ?>

    <a href="/invoices" class="sidebar__link <?= isActive('/invoices') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
        </svg>
        <span class="sidebar__link-text">Invoices</span>
    </a>

    <a href="/customers" class="sidebar__link <?= isActive('/customers') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
        </svg>
        <span class="sidebar__link-text">Customers</span>
    </a>

    <?php if (!\App\Services\AccessScope::isRestricted()): ?>
    <a href="/website-accounts" class="sidebar__link <?= isActive('/website-accounts') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/>
        </svg>
        <span class="sidebar__link-text">Website logins</span>
    </a>
    <?php endif; ?>

    <a href="/leads" class="sidebar__link <?= isActive('/leads') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
        </svg>
        <span class="sidebar__link-text">Leads</span>
    </a>

    <a href="/quotes" class="sidebar__link <?= isActive('/quotes') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
        </svg>
        <span class="sidebar__link-text">Quotes</span>
    </a>

    <?php /* Shown to reps too: the list scopes itself to the quotes they wrote, and a
             proof nobody chases is the one that makes a job late. */ ?>
    <a href="/proofs" class="sidebar__link <?= isActive('/proofs') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
        </svg>
        <span class="sidebar__link-text">Proofs</span>
    </a>

    <a href="/pipeline" class="sidebar__link <?= isActive('/pipeline') ?> <?= isActive('/opportunities') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
        </svg>
        <span class="sidebar__link-text">Pipeline</span>
    </a>

    <a href="/tasks" class="sidebar__link <?= isActive('/tasks') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
        </svg>
        <span class="sidebar__link-text">Tasks</span>
    </a>

    <a href="/at-risk" class="sidebar__link <?= isActive('/at-risk') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"/>
        </svg>
        <span class="sidebar__link-text">At risk</span>
    </a>

    <a href="/reorders" class="sidebar__link <?= isActive('/reorders') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
        </svg>
        <span class="sidebar__link-text">Reorders</span>
    </a>

    <a href="/issues" class="sidebar__link <?= isActive('/issues') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5 19h14a2 2 0 001.84-2.75L13.74 4a2 2 0 00-3.48 0l-7.1 12.25A2 2 0 004.99 19z"/>
        </svg>
        <span class="sidebar__link-text">Issues</span>
    </a>

    <?php /* Shown to restricted users too - a rep's own statement is the point of it. */ ?>
    <a href="/commission" class="sidebar__link <?= isActive('/commission') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <span class="sidebar__link-text">Commission</span>
    </a>

    <!-- Operations -->
    <?php if (!$restricted): ?>
    <div class="sidebar__section-label">Operations</div>

    <a href="/products" class="sidebar__link <?= isActive('/products') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
        </svg>
        <span class="sidebar__link-text">Products</span>
    </a>

    <a href="/categories" class="sidebar__link <?= isActive('/categories') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/>
        </svg>
        <span class="sidebar__link-text">Categories</span>
    </a>

    <a href="/raw-materials" class="sidebar__link <?= isActive('/raw-materials') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
        </svg>
        <span class="sidebar__link-text">Raw Materials</span>
    </a>

    <a href="/inventory" class="sidebar__link <?= isActive('/inventory') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
        </svg>
        <span class="sidebar__link-text">Inventory</span>
    </a>

    <a href="/purchasing" class="sidebar__link <?= isActive('/purchasing') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
        </svg>
        <span class="sidebar__link-text">Purchasing</span>
    </a>

    <a href="/vendors" class="sidebar__link <?= isActive('/vendors') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
        </svg>
        <span class="sidebar__link-text">Vendors</span>
    </a>

    <?php if ($showUnbuilt): /* Production — no route yet */ ?>
    <a href="/production" class="sidebar__link <?= isActive('/production') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
        </svg>
        <span class="sidebar__link-text">Production</span>
    </a>
    <?php endif; ?>

    <!-- Finance -->
    <div class="sidebar__section-label">Finance</div>

    <a href="/accounting" class="sidebar__link <?= isActive('/accounting') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
        </svg>
        <span class="sidebar__link-text">Accounting</span>
    </a>

    <?php if ($showUnbuilt): /* Banking — no route yet */ ?>
    <a href="/banking" class="sidebar__link <?= isActive('/banking') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
        </svg>
        <span class="sidebar__link-text">Banking</span>
    </a>
    <?php endif; ?>

    <?php if ($showUnbuilt): /* Payroll — no route yet */ ?>
    <a href="/payroll" class="sidebar__link <?= isActive('/payroll') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
        </svg>
        <span class="sidebar__link-text">Payroll</span>
    </a>
    <?php endif; ?>

    <?php endif; // end Operations + Finance, internal roles only ?>

    <!-- Tools -->
    <?php if (!$restricted): ?>
    <div class="sidebar__section-label">Tools</div>

    <?php if ($showUnbuilt): /* Reports — no route yet */ ?>
    <a href="/reports" class="sidebar__link <?= isActive('/reports') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
        </svg>
        <span class="sidebar__link-text">Reports</span>
    </a>
    <?php endif; ?>

    <a href="/documents" class="sidebar__link <?= isActive('/documents') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
        </svg>
        <span class="sidebar__link-text">Documents</span>
    </a>

    <?php if ($showUnbuilt): /* AI Assistant — no route yet */ ?>
    <a href="/ai" class="sidebar__link <?= isActive('/ai') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
        </svg>
        <span class="sidebar__link-text">AI Assistant</span>
    </a>
    <?php endif; ?>

    <!--
        The storefront, which lives at /shop on this host. The old href was /website,
        a route that has never existed - the link 404'd for everyone who tried it.

        Opens in a new tab: it is the customer-facing view, and somebody checking how
        a product looks should not lose the screen they were working on. No isActive
        either, since it is never the page you are on.
    -->
    <a href="/shop" target="_blank" rel="noopener" class="sidebar__link">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 01-9 9m9-9a9 9 0 00-9-9m9 9H3m9 9a9 9 0 01-9-9m9 9c1.657 0 3-4.03 3-9s-1.343-9-3-9m0 18c-1.657 0-3-4.03-3-9s1.343-9 3-9m-9 9a9 9 0 019-9"/>
        </svg>
        <span class="sidebar__link-text">Website</span>
        <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="color:var(--color-text-tertiary);flex-shrink:0">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
        </svg>
    </a>

    <a href="/admin/users" class="sidebar__link <?= isActive('/admin/users') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
        </svg>
        <span class="sidebar__link-text">Users</span>
    </a>

    <?php /* Mail that did not arrive. Owners, admins and the bookkeeper — a rep sees
             their own failed proofs on /proofs. */ ?>
    <a href="/admin/email-failures" class="sidebar__link <?= isActive('/admin/email-failures') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4l16 16"/>
        </svg>
        <span class="sidebar__link-text">Undelivered mail</span>
    </a>

    <a href="/admin" class="sidebar__link <?= isActiveExcept('/admin', ['/admin/users', '/admin/email-failures']) ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
        </svg>
        <span class="sidebar__link-text">Admin</span>
    </a>

    <?php if ($showUnbuilt): /* Settings — no route yet */ ?>
    <a href="/settings" class="sidebar__link <?= isActive('/settings') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
        </svg>
        <span class="sidebar__link-text">Settings</span>
    </a>
    <?php endif; ?>
    <?php endif; // end Tools ?>

    <?php if ($restricted): ?>
    <div class="sidebar__section-label">My Account</div>
    <a href="/settings/profile" class="sidebar__link <?= isActive('/settings/profile') ?>">
        <svg class="sidebar__icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
        </svg>
        <span class="sidebar__link-text">My Profile</span>
    </a>
    <?php endif; ?>

<?php endif; // end warehouse / everyone-else ?>

</div>

<div class="sidebar__footer">
    <div class="sidebar__user" id="sidebarUser">
        <div class="avatar avatar--sm" style="background:#0A3D91">
            <?= e(strtoupper(substr($user['first_name'] ?? 'U', 0, 1) . substr($user['last_name'] ?? '', 0, 1))) ?>
        </div>
        <div class="sidebar__user-info">
            <div class="sidebar__user-name"><?= e(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?></div>
            <div class="sidebar__user-role"><?= e(ucfirst($user['role'] ?? 'staff')) ?></div>
        </div>
        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="color:var(--color-text-tertiary);flex-shrink:0">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 9l4-4 4 4m0 6l-4 4-4-4"/>
        </svg>
    </div>
</div>
