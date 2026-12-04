<?php

declare(strict_types=1);

use App\Core\Router;
use App\Controllers\AdminController;
use App\Controllers\MailFailureController;
use App\Controllers\ProofDeskController;
use App\Controllers\AccountingController;
use App\Controllers\QbSyncController;
use App\Controllers\CategoryController;
use App\Controllers\TaskController;
use App\Controllers\TodayController;
use App\Controllers\DocumentController;
use App\Controllers\AuthController;
use App\Controllers\CustomerController;
use App\Controllers\CommissionController;
use App\Controllers\DashboardController;
use App\Controllers\EmailIntakeController;
use App\Controllers\InvoiceController;
use App\Controllers\IssueController;
use App\Controllers\LeadController;
use App\Controllers\OpportunityController;
use App\Controllers\ProofController;
use App\Controllers\QuoteController;
use App\Controllers\RiskController;
use App\Controllers\ReorderController;
use App\Controllers\PaymentController;
use App\Controllers\ProductController;
use App\Controllers\JobBinderController;
use App\Controllers\ProfileController;
use App\Controllers\TwoFactorController;
use App\Controllers\InventoryController;
use App\Controllers\AdjustmentController;
use App\Controllers\TransferController;
use App\Controllers\ReturnController;
use App\Controllers\CountController;
use App\Controllers\PurchaseOrderController;
use App\Controllers\SalesOrderController;
use App\Controllers\WebhookController;
use App\Controllers\ShippingController;
use App\Controllers\SiteController;
use App\Controllers\DesignerController;
use App\Controllers\CheckoutController;
use App\Controllers\AccountController;
use App\Controllers\CustomerLoginController;
use App\Controllers\ReceivingController;
use App\Controllers\VendorController;

// -------------------------------------------------------------------------
// Guest routes (unauthenticated only)
// -------------------------------------------------------------------------

Router::group(['middleware' => ['guest', 'csrf']], function () {
    Router::get('/login',              [AuthController::class, 'showLogin'])->name('login');
    Router::post('/login',             [AuthController::class, 'login'])->name('login.post');
    // The second factor. In the guest group because the person is deliberately NOT
    // signed in yet — the session is only created once the code checks out.
    Router::get('/login/verify',       [AuthController::class, 'showVerify'])->name('login.verify');
    Router::post('/login/verify',      [AuthController::class, 'verify'])->name('login.verify.post');
    Router::get('/forgot-password',    [AuthController::class, 'showForgotPassword'])->name('password.forgot');
    Router::post('/forgot-password',   [AuthController::class, 'sendResetLink'])->name('password.forgot.post');
    Router::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Router::post('/reset-password',    [AuthController::class, 'resetPassword'])->name('password.reset.post');
});

// -------------------------------------------------------------------------
// Authenticated routes
// -------------------------------------------------------------------------

Router::group(['middleware' => ['auth', 'company', 'internal', 'warehouse', 'distributor', 'twofactor', 'csrf']], function () {

    Router::get('/companies', [\App\Controllers\CompanyController::class, 'index']);
    Router::post('/companies/switch', [\App\Controllers\CompanyController::class, 'switchCompany']);

    // Root redirect
    Router::get('/', [DashboardController::class, 'index'])->name('home');

    // Dashboard
    Router::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Leads
    Router::get('/leads',                  [LeadController::class, 'index'])->name('leads');
    Router::get('/leads/create',           [LeadController::class, 'create'])->name('leads.create');
    Router::post('/leads',                 [LeadController::class, 'store'])->name('leads.store');
    // Artwork a customer attached on the website. Stored outside the web root, so this
    // signed-in route is the only way to it. The file name is a query parameter, not
    // part of the path: nginx serves any path ending .png/.jpg/.svg as a static file,
    // so /leads/files/x.png never reached PHP and every staff member got a 404.
    Router::get('/leads/artwork',          [LeadController::class, 'file'])->name('leads.file');

    // Website customer accounts: link each to its customer, set its price tier, or block it.
    Router::get('/website-accounts',                [CustomerLoginController::class, 'index'])->name('website-accounts');
    Router::post('/website-accounts/{id}/link',     [CustomerLoginController::class, 'link'])->name('website-accounts.link');
    Router::post('/website-accounts/{id}/unlink',   [CustomerLoginController::class, 'unlink'])->name('website-accounts.unlink');
    Router::post('/website-accounts/{id}/status',   [CustomerLoginController::class, 'status'])->name('website-accounts.status');
    Router::get('/leads/{id}',             [LeadController::class, 'show'])->name('leads.show');
    Router::get('/leads/{id}/edit',        [LeadController::class, 'edit'])->name('leads.edit');
    Router::post('/leads/{id}/qualify', [LeadController::class, 'qualify'])->name('leads.qualify');
    Router::post('/leads/{id}/edit',       [LeadController::class, 'update'])->name('leads.update');
    Router::post('/leads/{id}/convert',    [LeadController::class, 'convert'])->name('leads.convert');

    // Pipeline / Opportunities
    // Quotes
    Router::get('/quotes',                    [QuoteController::class, 'index'])->name('quotes');
    Router::get('/quotes/create',             [QuoteController::class, 'create'])->name('quotes.create');
    Router::post('/quotes',                   [QuoteController::class, 'store'])->name('quotes.store');
    Router::get('/quotes/{id}',               [QuoteController::class, 'show'])->name('quotes.show');
    Router::get('/quotes/{id}/revisions/{revisionNumber}', [QuoteController::class, 'revision'])->name('quotes.revision');
    Router::get('/quotes/{id}/edit',          [QuoteController::class, 'edit'])->name('quotes.edit');
    Router::post('/quotes/{id}/edit',         [QuoteController::class, 'update'])->name('quotes.update');
    Router::post('/quotes/{id}/status',          [QuoteController::class, 'updateStatus'])->name('quotes.status');
    Router::post('/quotes/{id}/link-opportunity',[QuoteController::class, 'linkOpportunity'])->name('quotes.link_opp');
    Router::post('/quotes/{id}/convert',      [QuoteController::class, 'convertToSO'])->name('quotes.convert');
    Router::post('/quotes/{id}/email',        [QuoteController::class, 'email'])->name('quotes.email');
    Router::post('/quotes/{id}/proof-link',   [QuoteController::class, 'sendProofLink'])->name('quotes.proof.send');
    Router::post('/quotes/{id}/proof-link/revoke', [QuoteController::class, 'revokeProofLink'])->name('quotes.proof.revoke');

    // The staff side of proof approval: the chase list, and the printable approval that
    // goes in the job binder. The customer's own page is public and lives further down.
    Router::get('/proofs',              [ProofDeskController::class, 'index'])->name('proofs.index');
    Router::get('/proofs/{id}/sheet',   [ProofDeskController::class, 'sheet'])->name('proofs.sheet');

    // The quote's binder. Same controller as the job binder, same tables, same upload
    // path — a proof usually arrives before anybody has accepted anything, and when the
    // quote converts these files move onto the order.
    Router::post('/quotes/{id}/documents',                        [JobBinderController::class, 'storeQuoteDocument'])->name('quote.binder.document.store');
    Router::post('/quotes/{id}/documents/{documentId}/remove',    [JobBinderController::class, 'removeQuoteDocument'])->name('quote.binder.document.remove');
    Router::post('/quotes/{id}/artwork',                          [JobBinderController::class, 'storeQuoteArtwork'])->name('quote.binder.artwork.store');
    Router::post('/quotes/{id}/artwork/{artworkId}/revision',     [JobBinderController::class, 'storeQuoteRevision'])->name('quote.binder.artwork.revision');
    Router::post('/quotes/{id}/artwork/{artworkId}/remove',       [JobBinderController::class, 'removeQuoteArtwork'])->name('quote.binder.artwork.remove');
    Router::post('/quotes/{id}/revision/{revisionId}/decision',   [JobBinderController::class, 'decideOnQuote'])->name('quote.binder.artwork.decision');

    Router::get('/pipeline',               [OpportunityController::class, 'index'])->name('pipeline');
    Router::get('/opportunities',          [OpportunityController::class, 'index'])->name('opportunities.index');
    Router::get('/opportunities/create',   [OpportunityController::class, 'create'])->name('opportunities.create');
    // Before /opportunities/{id}, or 'win-loss' is matched as an id.
    Router::get('/opportunities/win-loss', [OpportunityController::class, 'analysis'])->name('opportunities.analysis');
    Router::post('/opportunities',         [OpportunityController::class, 'store'])->name('opportunities.store');
    Router::get('/opportunities/{id}',           [OpportunityController::class, 'show'])->name('opportunities.show');
    Router::get('/opportunities/{id}/edit',      [OpportunityController::class, 'edit'])->name('opportunities.edit');
    Router::post('/opportunities/{id}/edit',     [OpportunityController::class, 'update'])->name('opportunities.update');
    Router::post('/opportunities/{id}/stage',    [OpportunityController::class, 'updateStage'])->name('opportunities.stage');
    Router::get('/customers/{id}/opportunities', [OpportunityController::class, 'byCustomer'])->name('customers.opportunities');

    // Tasks
    Router::get('/tasks',                [TaskController::class, 'index'])->name('tasks');
    Router::get('/tasks/create',         [TaskController::class, 'create'])->name('tasks.create');
    Router::post('/tasks',               [TaskController::class, 'store'])->name('tasks.store');
    Router::get('/tasks/{id}/edit',      [TaskController::class, 'edit'])->name('tasks.edit');
    Router::post('/tasks/{id}/edit',     [TaskController::class, 'update'])->name('tasks.update');
    Router::post('/tasks/{id}/status',   [TaskController::class, 'updateStatus'])->name('tasks.status');

    // Customers
    // Payments
    Router::get('/payments/{id}/edit',      [PaymentController::class,  'edit'])->name('payments.edit');
    Router::post('/payments/{id}/edit',     [PaymentController::class,  'update'])->name('payments.update');

    // Customer payments
    Router::get('/customers/{id}/payment',  [PaymentController::class,  'create'])->name('customers.payment');
    Router::post('/customers/{id}/payment', [PaymentController::class,  'store'])->name('customers.payment.store');

    Router::get('/customers',                [CustomerController::class, 'index'])->name('customers');
    Router::get('/customers/create',         [CustomerController::class, 'create'])->name('customers.create');
    Router::post('/customers',               [CustomerController::class, 'store'])->name('customers.store');
    Router::get('/customers/autocomplete',   [CustomerController::class, 'autocomplete'])->name('customers.autocomplete');
    Router::get('/customers/{id}/json',      [CustomerController::class, 'apiShow'])->name('customers.json');
    Router::get('/customers/{id}',           [CustomerController::class, 'show'])->name('customers.show');
    Router::get('/customers/{id}/edit',      [CustomerController::class, 'edit'])->name('customers.edit');
    Router::post('/customers/{id}/edit',     [CustomerController::class, 'update'])->name('customers.update');
    Router::post('/customers/{id}/note',     [CustomerController::class, 'storeNote'])->name('customers.note');

    // Contacts: the other people at a customer. The method's parameter names must match
    // the placeholders exactly - they are spread as named arguments.
    // Accounts at risk: gone quiet, slowing down, or spending less.
    // One list of what the signed-in person has to deal with today.
    Router::get('/today', [TodayController::class, 'index'])->name('today');

    Router::get('/at-risk', [RiskController::class, 'index'])->name('risk.index');

    // Reorder reminders: who is due to buy again.
    Router::get('/reorders',                     [ReorderController::class, 'index'])->name('reorders.index');
    Router::post('/reorders/{id}',               [ReorderController::class, 'save'])->name('reorders.save');
    Router::post('/reorders/{id}/snooze',        [ReorderController::class, 'snooze'])->name('reorders.snooze');
    Router::post('/reorders/{id}/mute',          [ReorderController::class, 'mute'])->name('reorders.mute');

    // Customer issues: something went wrong and somebody here owns putting it right.
    Router::get('/issues',                       [IssueController::class, 'index'])->name('issues.index');
    Router::post('/issues',                      [IssueController::class, 'store'])->name('issues.store');
    Router::get('/issues/{id}/photo',            [IssueController::class, 'photo'])->name('issues.photo');
    Router::get('/issues/{id}',                  [IssueController::class, 'show'])->name('issues.show');
    Router::post('/issues/{id}/edit',            [IssueController::class, 'update'])->name('issues.update');
    Router::post('/issues/{id}/update',          [IssueController::class, 'addUpdate'])->name('issues.addupdate');

    Router::post('/customers/{id}/locations',                     [CustomerController::class, 'storeLocation'])->name('customers.locations.store');
    Router::post('/customers/{id}/locations/{locationId}/edit',   [CustomerController::class, 'updateLocation'])->name('customers.locations.update');
    Router::post('/customers/{id}/locations/{locationId}/toggle', [CustomerController::class, 'toggleLocation'])->name('customers.locations.toggle');
    Router::post('/customers/{id}/profile',                       [CustomerController::class, 'saveProfile'])->name('customers.profile.save');
    Router::post('/customers/{id}/contacts',                      [CustomerController::class, 'storeContact'])->name('customers.contacts.store');
    Router::post('/customers/{id}/contacts/{contactId}/edit',     [CustomerController::class, 'updateContact'])->name('customers.contacts.update');
    Router::post('/customers/{id}/contacts/{contactId}/toggle',   [CustomerController::class, 'toggleContact'])->name('customers.contacts.toggle');
    Router::get('/customers/{id}/pricing',   [CustomerController::class, 'pricing'])->name('customers.pricing');
    Router::post('/customers/{id}/pricing',  [CustomerController::class, 'storePrice'])->name('customers.pricing.store');
    Router::post('/customers/{id}/pricing/account', [CustomerController::class, 'storeAccountDiscount'])->name('customers.pricing.account');
    Router::post('/customers/{id}/pricing/{priceId}/delete', [CustomerController::class, 'deletePrice'])->name('customers.pricing.delete');
    Router::post('/leads/{id}/log',           [LeadController::class, 'log'])->name('leads.log');
    Router::post('/opportunities/{id}/log',   [OpportunityController::class, 'log'])->name('opportunities.log');

    // Products
    // Own account — every signed-in user, whatever their role
    Router::get('/settings/profile',           [ProfileController::class, 'show'])->name('profile');
    Router::post('/settings/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Router::get('/settings/two-factor',          [TwoFactorController::class, 'show'])->name('twofactor');
    Router::post('/settings/two-factor/begin',   [TwoFactorController::class, 'begin'])->name('twofactor.begin');
    Router::post('/settings/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('twofactor.confirm');
    Router::post('/settings/two-factor/codes',   [TwoFactorController::class, 'codes'])->name('twofactor.codes');
    Router::post('/settings/two-factor/disable', [TwoFactorController::class, 'disable'])->name('twofactor.disable');

    // Accounting
    Router::get('/accounting',                [AccountingController::class, 'index'])->name('accounting');
    Router::get('/accounting/accounts',       [AccountingController::class, 'accounts'])->name('accounting.accounts');
    Router::get('/accounting/ar-aging',       [AccountingController::class, 'arAging'])->name('accounting.ar_aging');
    Router::get('/accounting/tax',            [AccountingController::class, 'tax'])->name('accounting.tax');
    Router::get('/accounting/reps',           [AccountingController::class, 'reps'])->name('accounting.reps');
    Router::get('/accounting/employees',      [AccountingController::class, 'employees'])->name('accounting.employees');

    // Categories — literal routes must precede /categories/{id}
    Router::get('/categories',                [CategoryController::class, 'index'])->name('categories');
    Router::get('/categories/create',         [CategoryController::class, 'create'])->name('categories.create');
    Router::post('/categories',               [CategoryController::class, 'store'])->name('categories.store');
    Router::post('/categories/bulk-assign',   [CategoryController::class, 'bulkAssign'])->name('categories.bulk_assign');
    Router::get('/categories/{id}/edit',      [CategoryController::class, 'edit'])->name('categories.edit');
    Router::post('/categories/{id}/edit',     [CategoryController::class, 'update'])->name('categories.update');
    Router::post('/categories/{id}/delete',   [CategoryController::class, 'destroy'])->name('categories.delete');

    Router::get('/products',                  [ProductController::class, 'index'])->name('products');
    Router::get('/products/autocomplete',     [ProductController::class, 'autocomplete'])->name('products.autocomplete');
    Router::get('/products/autocomplete-all', [ProductController::class, 'autocompleteAll'])->name('products.autocomplete_all');
    // Before /products/{id} — otherwise 'labels' is read as an id and 404s.
    Router::get('/products/labels',           [ProductController::class, 'labels'])->name('products.labels');
    Router::get('/products/{id}',             [ProductController::class, 'show'])->name('products.show');
    Router::get('/products/{id}/edit',        [ProductController::class, 'edit'])->name('products.edit');
    Router::post('/products/{id}/edit',       [ProductController::class, 'update'])->name('products.update');

    // Product images
    Router::post('/products/{id}/images',                       [ProductController::class, 'uploadImage'])->name('products.images.upload');
    Router::post('/products/{id}/images/{imageId}/delete',      [ProductController::class, 'deleteImage'])->name('products.images.delete');
    Router::post('/products/{id}/images/{imageId}/primary',     [ProductController::class, 'setPrimaryImage'])->name('products.images.primary');
    Router::post('/products/{id}/images/{imageId}/listing',     [ProductController::class, 'setListingImage'])->name('products.images.listing');

    // Product documents (SDS, TDS, flyers, catalogs...)
    Router::post('/products/{id}/documents',                    [ProductController::class, 'uploadDocument'])->name('products.documents.upload');
    Router::post('/products/{id}/documents/{docId}/delete',     [ProductController::class, 'deleteDocument'])->name('products.documents.delete');

    // Raw Materials
    Router::get('/raw-materials',                [ProductController::class, 'rawMaterials'])->name('raw_materials');
    Router::get('/raw-materials/create',         [ProductController::class, 'rawMaterialsCreate'])->name('raw_materials.create');
    Router::post('/raw-materials',               [ProductController::class, 'rawMaterialsStore'])->name('raw_materials.store');
    Router::get('/raw-materials/{id}/edit',      [ProductController::class, 'rawMaterialsEdit'])->name('raw_materials.edit');
    Router::post('/raw-materials/{id}/edit',     [ProductController::class, 'rawMaterialsUpdate'])->name('raw_materials.update');

    // Shipping
    // Digital Job Binder — artwork, hung off the sales order
    Router::post('/sales-orders/{id}/documents',                      [JobBinderController::class, 'storeDocument'])->name('binder.document.store');
    Router::post('/sales-orders/{id}/qa',                             [JobBinderController::class, 'storeQa'])->name('binder.qa.store');
    Router::post('/sales-orders/{id}/documents/{documentId}/remove',  [JobBinderController::class, 'removeDocument'])->name('binder.document.remove');
    Router::post('/sales-orders/{id}/artwork',                        [JobBinderController::class, 'storeArtwork'])->name('binder.artwork.store');
    Router::post('/sales-orders/{id}/artwork/{artworkId}/revision',   [JobBinderController::class, 'storeRevision'])->name('binder.artwork.revision');
    Router::post('/sales-orders/{id}/artwork/{artworkId}/remove',     [JobBinderController::class, 'removeArtwork'])->name('binder.artwork.remove');
    Router::post('/sales-orders/{id}/revision/{revisionId}/decision', [JobBinderController::class, 'decide'])->name('binder.artwork.decision');

    Router::get('/shipping/fulfillments', [\App\Controllers\FulfillmentController::class, 'index']);
    Router::get('/shipping/fulfillments/order/{id}', [\App\Controllers\FulfillmentController::class, 'order']);
    Router::post('/shipping/fulfillments/order/{id}', [\App\Controllers\FulfillmentController::class, 'save']);

    /*
     * The distributor portal. Their own orders and a search over where those orders
     * went - nothing else in the application is open to these logins, enforced by
     * DistributorOnlyMiddleware rather than by which links get drawn.
     */
    Router::get('/portal', [\App\Controllers\PortalController::class, 'index'])->name('portal');
    Router::get('/portal/orders/{id}', [\App\Controllers\PortalController::class, 'show']);
    Router::get('/portal/invoices', [\App\Controllers\PortalController::class, 'invoices']);
    Router::get('/portal/invoices/{id}', [\App\Controllers\PortalController::class, 'invoice']);

    Router::get('/shipping', [ShippingController::class, 'index'])->name('shipping');
    Router::get('/shipping/pull',       [ShippingController::class, 'pull'])->name('shipping.pull');
    Router::get('/shipping/approve',        [ShippingController::class, 'approve'])->name('shipping.approve');
    Router::post('/shipping/{id}/approve',  [ShippingController::class, 'approveOrder'])->name('shipping.approve.go');
    Router::post('/shipping/{id}/unapprove',[ShippingController::class, 'unapproveOrder'])->name('shipping.unapprove');
    Router::post('/shipping/packing-slips', [ShippingController::class, 'packingSlips'])->name('shipping.packing_slips');
    Router::get('/shipping/release',    [ShippingController::class, 'release'])->name('shipping.release');
    Router::post('/shipping/{id}/release', [ShippingController::class, 'releaseOrder'])->name('shipping.release.go');
    Router::post('/shipping/{id}/hold',    [ShippingController::class, 'holdOrder'])->name('shipping.hold');
    // Priority has been read by three queues and settable from nowhere since it was
    // added. The person who finds out an order is urgent is standing at the queue.
    Router::post('/shipping/{id}/priority',[ShippingController::class, 'setPriority'])->name('shipping.priority');
    Router::post('/shipping/pull/pick', [ShippingController::class, 'pullPick'])->name('shipping.pull.pick');
    Router::post('/shipping/{id}/ack-change', [ShippingController::class, 'ackChange'])->name('shipping.ack_change');
    Router::get('/shipping/{id}/pick',       [ShippingController::class, 'pick'])->name('shipping.pick');
    Router::post('/shipping/{id}/pick/scan', [ShippingController::class, 'scan'])->name('shipping.scan');
    Router::post('/shipping/{id}/pick/line', [ShippingController::class, 'setLine'])->name('shipping.pick.line');
    Router::get('/shipping/{id}/pack',        [ShippingController::class, 'pack'])->name('shipping.pack');
    Router::post('/shipping/{id}/pack/scan',  [ShippingController::class, 'packScan'])->name('shipping.pack.scan');
    Router::post('/shipping/{id}/pack/line',  [ShippingController::class, 'packSetLine'])->name('shipping.pack.line');
    Router::post('/shipping/{id}/pack/mismatch',[ShippingController::class, 'packMismatch'])->name('shipping.pack.mismatch');
    Router::post('/shipping/{id}/pack/confirm', [ShippingController::class, 'packConfirmAll'])->name('shipping.pack.confirm');
    Router::post('/shipping/{id}/short',     [ShippingController::class, 'short'])->name('shipping.short');
    Router::get('/shipping/{id}/label',       [ShippingController::class, 'label'])->name('shipping.label');
    Router::post('/shipping/{id}/label',      [ShippingController::class, 'createLabel'])->name('shipping.label.create');
    Router::get('/shipping/{id}/labels.pdf',  [ShippingController::class, 'labelSheet'])->name('shipping.label.sheet');
    Router::post('/shipping/{id}/freight',    [ShippingController::class, 'recordFreight'])->name('shipping.freight');

    // The CPU counter: what is waiting, what is owed, who is taking it, one button.
    Router::get('/shipping/{id}/collect',  [ShippingController::class, 'collect'])->name('shipping.collect');
    Router::post('/shipping/{id}/collect', [ShippingController::class, 'collectOrder'])->name('shipping.collect.go');
    Router::post('/shipping/{id}/unpull',  [ShippingController::class, 'unpull'])->name('shipping.unpull');

    // Receiving — where stock first enters USSCOS
    Router::get('/receiving',         [ReceivingController::class, 'index'])->name('receiving');
    Router::post('/receiving/lookup', [ReceivingController::class, 'lookup'])->name('receiving.lookup');
    Router::post('/receiving',        [ReceivingController::class, 'store'])->name('receiving.store');
    Router::get('/receiving/po/{id}',        [ReceivingController::class, 'purchaseOrder'])->name('receiving.po');
    Router::post('/receiving/po/{id}',       [ReceivingController::class, 'storePurchaseOrder'])->name('receiving.po.store');
    Router::post('/receiving/po/{id}/lookup',[ReceivingController::class, 'purchaseOrderLookup'])->name('receiving.po.lookup');

    // Sales Orders
    Router::get('/sales-orders',                 [SalesOrderController::class, 'index'])->name('sales_orders');
    Router::get('/sales-orders/create',          [SalesOrderController::class, 'create'])->name('sales_orders.create');
    Router::post('/sales-orders/quote-shipping', [SalesOrderController::class, 'quoteShipping'])->name('sales_orders.quote_shipping');
    // Live stock for the lines being typed, so a shortage surfaces while the customer
    // is still on the phone.
    Router::post('/sales-orders/stock-check', [SalesOrderController::class, 'stockCheck'])->name('sales_orders.stock_check');
    Router::post('/sales-orders',                [SalesOrderController::class, 'store'])->name('sales_orders.store');
    Router::get('/sales-orders/{id}',            [SalesOrderController::class, 'show'])->name('sales_orders.show');
    Router::get('/sales-orders/{id}/edit',       [SalesOrderController::class, 'edit'])->name('sales_orders.edit');
    Router::post('/sales-orders/{id}/edit',      [SalesOrderController::class, 'update'])->name('sales_orders.update');
    Router::post('/sales-orders/{id}/delete',    [SalesOrderController::class, 'destroy'])->name('sales_orders.delete');
    Router::get('/sales-orders/{id}/print',      [SalesOrderController::class, 'printView'])->name('sales_orders.print');
    Router::get('/sales-orders/{id}/packing-slip', [SalesOrderController::class, 'packingSlip'])->name('sales_orders.packing_slip');
    Router::post('/sales-orders/{id}/email',     [SalesOrderController::class, 'email'])->name('sales_orders.email');
    Router::post('/sales-orders/{id}/payment',   [SalesOrderController::class, 'collectPayment'])->name('sales_orders.payment');
    Router::post('/sales-orders/{id}/submit',    [SalesOrderController::class, 'submit'])->name('sales_orders.submit');
    Router::post('/sales-orders/{id}/ship',      [SalesOrderController::class, 'ship'])->name('sales_orders.ship');

    // Invoices
    Router::get('/invoices',             [InvoiceController::class, 'index'])->name('invoices');
    Router::get('/invoices/create',      [InvoiceController::class, 'create'])->name('invoices.create');
    Router::post('/invoices',            [InvoiceController::class, 'store'])->name('invoices.store');
    Router::get('/invoices/review',      [InvoiceController::class, 'reviewQueue'])->name('invoices.review');
    Router::get('/invoices/{id}',        [InvoiceController::class, 'show'])->name('invoices.show');
    Router::post('/invoices/{id}/approve',[InvoiceController::class, 'approve'])->name('invoices.approve');
    Router::get('/invoices/{id}/edit',    [InvoiceController::class,  'edit'])->name('invoices.edit');
    Router::post('/invoices/{id}/edit',   [InvoiceController::class,  'update'])->name('invoices.update');
    Router::get('/invoices/{id}/print',        [InvoiceController::class, 'printView'])->name('invoices.print');
    Router::get('/invoices/{id}/packing-slip', [InvoiceController::class, 'packingSlip'])->name('invoices.packing_slip');
    Router::post('/invoices/{id}/email',       [InvoiceController::class, 'email'])->name('invoices.email');
    // Retry the shipment email. Approval sends it once; if it could not go at that
    // moment - no tracking yet, no address - the invoice leaves the review queue and
    // nothing brings it back, so there has to be a way to send it afterwards.
    Router::post('/invoices/{id}/shipment-email', [InvoiceController::class, 'sendShipmentEmail'])->name('invoices.shipment-email');
    Router::post('/invoices/{id}/tracking',    [InvoiceController::class, 'addTracking'])->name('invoices.tracking.add');
    Router::post('/invoices/{id}/tracking/send',[InvoiceController::class, 'sendTracking'])->name('invoices.tracking.send');
    Router::post('/invoices/{id}/tracking/{trackingId}/remove',[InvoiceController::class, 'removeTracking'])->name('invoices.tracking.remove');

    // Vendors
    Router::get('/vendors',                [VendorController::class, 'index'])->name('vendors');
    Router::get('/vendors/create',         [VendorController::class, 'create'])->name('vendors.create');
    Router::post('/vendors',               [VendorController::class, 'store'])->name('vendors.store');
    Router::get('/vendors/{id}/edit',      [VendorController::class, 'edit'])->name('vendors.edit');
    Router::post('/vendors/{id}/edit',     [VendorController::class, 'update'])->name('vendors.update');

    // Purchase Orders
    Router::get('/purchasing',                       [PurchaseOrderController::class, 'index'])->name('purchasing');
    Router::get('/purchasing/create',                [PurchaseOrderController::class, 'create'])->name('purchasing.create');
    Router::post('/purchasing',                      [PurchaseOrderController::class, 'store'])->name('purchasing.store');
    Router::get('/purchasing/variances',             [PurchaseOrderController::class, 'variances'])->name('purchasing.variances');
    Router::get('/purchasing/{id}',                  [PurchaseOrderController::class, 'show'])->name('purchasing.show');
    Router::get('/purchasing/{id}/edit',             [PurchaseOrderController::class, 'edit'])->name('purchasing.edit');
    Router::post('/purchasing/{id}/edit',            [PurchaseOrderController::class, 'update'])->name('purchasing.update');
    Router::post('/purchasing/variance/{lineId}',    [PurchaseOrderController::class, 'resolveVariance'])->name('purchasing.variance.resolve');
    Router::post('/purchasing/{id}/receive',         [PurchaseOrderController::class, 'receive'])->name('purchasing.receive');
    Router::post('/purchasing/{id}/status',          [PurchaseOrderController::class, 'updateStatus'])->name('purchasing.status');
    Router::get('/purchasing/{id}/print',            [PurchaseOrderController::class, 'printView'])->name('purchasing.print');
    Router::post('/purchasing/{id}/email',           [PurchaseOrderController::class, 'email'])->name('purchasing.email');

    // Inventory
    Router::get('/inventory',                    [InventoryController::class, 'index'])->name('inventory');
    // Literal paths before /inventory/{id}, or the id route swallows them.
    Router::get('/inventory/adjustments',        [AdjustmentController::class, 'index'])->name('inventory.adjustments');
    Router::post('/inventory/adjustments',       [AdjustmentController::class, 'store'])->name('inventory.adjustments.store');
    Router::post('/inventory/adjustments/lookup',[AdjustmentController::class, 'lookup'])->name('inventory.adjustments.lookup');
    Router::get('/inventory/transfers',           [TransferController::class, 'index'])->name('inventory.transfers');
    Router::post('/inventory/transfers',          [TransferController::class, 'store'])->name('inventory.transfers.store');
    Router::get('/inventory/transfers/{id}',      [TransferController::class, 'show'])->name('inventory.transfers.show');
    Router::post('/inventory/transfers/{id}/scan',[TransferController::class, 'scan'])->name('inventory.transfers.scan');
    Router::post('/inventory/transfers/{id}/send',[TransferController::class, 'send'])->name('inventory.transfers.send');
    Router::post('/inventory/transfers/{id}/close',[TransferController::class, 'close'])->name('inventory.transfers.close');
    Router::post('/inventory/transfers/{id}/cancel',[TransferController::class, 'cancel'])->name('inventory.transfers.cancel');
    Router::post('/inventory/transfers/{id}/line/{lineId}/remove',[TransferController::class, 'removeLine'])->name('inventory.transfers.line.remove');
    Router::get('/inventory/returns',             [ReturnController::class, 'index'])->name('inventory.returns');
    Router::post('/inventory/returns',            [ReturnController::class, 'store'])->name('inventory.returns.store');
    Router::get('/inventory/returns/{id}',        [ReturnController::class, 'show'])->name('inventory.returns.show');
    Router::post('/inventory/returns/{id}/line',  [ReturnController::class, 'addLine'])->name('inventory.returns.line');
    Router::post('/inventory/returns/{id}/receive',[ReturnController::class, 'receive'])->name('inventory.returns.receive');
    Router::post('/inventory/returns/{id}/credited',[ReturnController::class, 'creditIssued'])->name('inventory.returns.credited');
    Router::post('/inventory/returns/{id}/credit', [ReturnController::class, 'raiseCredit'])->name('inventory.returns.credit');
    Router::post('/inventory/returns/{id}/cancel',[ReturnController::class, 'cancel'])->name('inventory.returns.cancel');
    Router::post('/inventory/returns/{id}/line/{lineId}/remove',[ReturnController::class, 'removeLine'])->name('inventory.returns.line.remove');
    Router::get('/inventory/counts',              [CountController::class, 'index'])->name('inventory.counts');
    Router::post('/inventory/counts',             [CountController::class, 'store'])->name('inventory.counts.store');
    Router::get('/inventory/counts/{id}',         [CountController::class, 'show'])->name('inventory.counts.show');
    Router::post('/inventory/counts/{id}/record', [CountController::class, 'record'])->name('inventory.counts.record');
    Router::post('/inventory/counts/{id}/submit', [CountController::class, 'submit'])->name('inventory.counts.submit');
    Router::post('/inventory/counts/{id}/reopen', [CountController::class, 'reopen'])->name('inventory.counts.reopen');
    Router::post('/inventory/counts/{id}/apply',  [CountController::class, 'apply'])->name('inventory.counts.apply');
    Router::post('/inventory/counts/{id}/cancel', [CountController::class, 'cancel'])->name('inventory.counts.cancel');
    Router::get('/inventory/{id}',               [InventoryController::class, 'show'])->name('inventory.show');
    Router::post('/inventory/{id}/adjust',       [InventoryController::class, 'adjust'])->name('inventory.adjust');

    // Documents
    Router::get('/documents',                        [DocumentController::class, 'index'])->name('documents');
    Router::post('/documents',                       [DocumentController::class, 'store'])->name('documents.store');
    Router::get('/documents/{id}/download',          [DocumentController::class, 'download'])->name('documents.download');
    Router::get('/documents/{id}/edit',              [DocumentController::class, 'edit'])->name('documents.edit');
    Router::post('/documents/{id}/edit',             [DocumentController::class, 'update'])->name('documents.update');
    Router::post('/documents/{id}/delete',           [DocumentController::class, 'destroy'])->name('documents.delete');

    // Admin
    Router::get('/admin',                                    [AdminController::class, 'index'])->name('admin');
    Router::get('/admin/activity',                           [AdminController::class, 'activity'])->name('admin.activity');
    Router::get('/admin/email-intake',                       [EmailIntakeController::class, 'index'])->name('admin.email_intake');
    // Mail that did not arrive, across everything USSCOS sends. /proofs answers this for
    // one proof link; this is the whole-account question nobody could ask before.
    Router::get('/admin/email-failures',                     [MailFailureController::class, 'index'])->name('admin.email_failures');
    Router::post('/admin/email-intake/{id}/attach',          [EmailIntakeController::class, 'attach'])->name('admin.email_intake.attach');
    Router::post('/admin/email-intake/{id}/ignore',          [EmailIntakeController::class, 'ignore'])->name('admin.email_intake.ignore');
    // Commission is not an admin screen: a rep opens their own statement here, scoped to
    // themselves by AccessScope. Owners and admins can select any rep.
    Router::get('/commission',                               [CommissionController::class, 'index'])->name('commission');

    Router::get('/admin/sales-goals',                        [AdminController::class, 'salesGoals'])->name('admin.sales_goals');
    Router::post('/admin/sales-goals',                       [AdminController::class, 'storeSalesGoals'])->name('admin.sales_goals.store');
    Router::get('/admin/sales-reps',                         [AdminController::class, 'salesReps'])->name('admin.sales_reps');
    Router::get('/admin/sales-reps/create',                  [AdminController::class, 'salesRepsCreate'])->name('admin.sales_reps.create');
    Router::post('/admin/sales-reps',                        [AdminController::class, 'salesRepsStore'])->name('admin.sales_reps.store');
    Router::get('/admin/sales-reps/{id}/edit',               [AdminController::class, 'salesRepsEdit'])->name('admin.sales_reps.edit');
    Router::post('/admin/sales-reps/{id}/edit',              [AdminController::class, 'salesRepsUpdate'])->name('admin.sales_reps.update');

    Router::get('/admin/locations',                          [AdminController::class, 'locations'])->name('admin.locations');
    Router::get('/admin/locations/create',                   [AdminController::class, 'locationsCreate'])->name('admin.locations.create');
    Router::post('/admin/locations',                         [AdminController::class, 'locationsStore'])->name('admin.locations.store');
    Router::get('/admin/locations/{id}/edit',                [AdminController::class, 'locationsEdit'])->name('admin.locations.edit');
    Router::post('/admin/locations/{id}/edit',               [AdminController::class, 'locationsUpdate'])->name('admin.locations.update');

    Router::get('/admin/ship-via',                           [AdminController::class, 'shipVia'])->name('admin.ship_via');
    Router::get('/admin/ship-via/create',                    [AdminController::class, 'shipViaCreate'])->name('admin.ship_via.create');
    Router::post('/admin/ship-via',                          [AdminController::class, 'shipViaStore'])->name('admin.ship_via.store');
    Router::get('/admin/ship-via/{id}/edit',                 [AdminController::class, 'shipViaEdit'])->name('admin.ship_via.edit');
    Router::post('/admin/ship-via/{id}/edit',                [AdminController::class, 'shipViaUpdate'])->name('admin.ship_via.update');

    Router::get('/admin/payment-terms',                      [AdminController::class, 'paymentTerms'])->name('admin.payment_terms');
    Router::get('/admin/payment-terms/create',               [AdminController::class, 'paymentTermsCreate'])->name('admin.payment_terms.create');
    Router::post('/admin/payment-terms',                     [AdminController::class, 'paymentTermsStore'])->name('admin.payment_terms.store');
    Router::get('/admin/payment-terms/{id}/edit',            [AdminController::class, 'paymentTermsEdit'])->name('admin.payment_terms.edit');
    Router::post('/admin/payment-terms/{id}/edit',           [AdminController::class, 'paymentTermsUpdate'])->name('admin.payment_terms.update');

    Router::get('/admin/qa-checks',            [AdminController::class, 'qaChecks'])->name('admin.qa_checks');
    Router::post('/admin/qa-checks',           [AdminController::class, 'storeQaCheck'])->name('admin.qa_checks.store');
    Router::post('/admin/qa-checks/{id}/retire',[AdminController::class, 'retireQaCheck'])->name('admin.qa_checks.retire');
    Router::get('/admin/tax-rates',                          [AdminController::class, 'taxRates'])->name('admin.tax_rates');
    Router::get('/admin/tax-rates/create',                   [AdminController::class, 'taxRatesCreate'])->name('admin.tax_rates.create');
    Router::post('/admin/tax-rates',                         [AdminController::class, 'taxRatesStore'])->name('admin.tax_rates.store');
    Router::get('/admin/tax-rates/{id}/edit',                [AdminController::class, 'taxRatesEdit'])->name('admin.tax_rates.edit');
    Router::post('/admin/tax-rates/{id}/edit',               [AdminController::class, 'taxRatesUpdate'])->name('admin.tax_rates.update');

    Router::get('/admin/customer-messages',                  [AdminController::class, 'customerMessages'])->name('admin.customer_messages');
    Router::get('/admin/customer-messages/create',           [AdminController::class, 'customerMessagesCreate'])->name('admin.customer_messages.create');
    Router::post('/admin/customer-messages',                 [AdminController::class, 'customerMessagesStore'])->name('admin.customer_messages.store');
    Router::get('/admin/customer-messages/{id}/edit',        [AdminController::class, 'customerMessagesEdit'])->name('admin.customer_messages.edit');
    Router::post('/admin/customer-messages/{id}/edit',       [AdminController::class, 'customerMessagesUpdate'])->name('admin.customer_messages.update');

    Router::get('/admin/users',                              [AdminController::class, 'users'])->name('admin.users');
    Router::get('/admin/users/create',                       [AdminController::class, 'usersCreate'])->name('admin.users.create');
    Router::post('/admin/users',                             [AdminController::class, 'usersStore'])->name('admin.users.store');
    Router::get('/admin/users/{id}/edit',                    [AdminController::class, 'usersEdit'])->name('admin.users.edit');
    Router::post('/admin/users/{id}/edit',                   [AdminController::class, 'usersUpdate'])->name('admin.users.update');
    // The way back in for a lost phone. Owner/admin only and never on yourself, both
    // already enforced for every /admin/users route in CompanyMiddleware.
    Router::post('/admin/users/{id}/two-factor/off',         [AdminController::class, 'usersTwoFactorOff'])->name('admin.users.twofactor.off');

    Router::get('/admin/departments',                        [AdminController::class, 'departments'])->name('admin.departments');
    Router::get('/admin/departments/create',                 [AdminController::class, 'departmentsCreate'])->name('admin.departments.create');
    Router::post('/admin/departments',                       [AdminController::class, 'departmentsStore'])->name('admin.departments.store');
    Router::get('/admin/departments/{id}/edit',              [AdminController::class, 'departmentsEdit'])->name('admin.departments.edit');
    Router::post('/admin/departments/{id}/edit',             [AdminController::class, 'departmentsUpdate'])->name('admin.departments.update');

    Router::get('/admin/freight-carriers',                   [AdminController::class, 'freightCarriers'])->name('admin.freight_carriers');
    Router::get('/admin/freight-carriers/create',            [AdminController::class, 'freightCarriersCreate'])->name('admin.freight_carriers.create');
    Router::post('/admin/freight-carriers',                  [AdminController::class, 'freightCarriersStore'])->name('admin.freight_carriers.store');
    Router::get('/admin/freight-carriers/{id}/edit',         [AdminController::class, 'freightCarriersEdit'])->name('admin.freight_carriers.edit');
    Router::post('/admin/freight-carriers/{id}/edit',        [AdminController::class, 'freightCarriersUpdate'])->name('admin.freight_carriers.update');
    Router::get('/admin/customer-types',                     [AdminController::class, 'customerTypes'])->name('admin.customer_types');
    Router::get('/admin/customer-types/create',              [AdminController::class, 'customerTypesCreate'])->name('admin.customer_types.create');
    Router::post('/admin/customer-types',                    [AdminController::class, 'customerTypesStore'])->name('admin.customer_types.store');
    Router::get('/admin/customer-types/{id}/edit',           [AdminController::class, 'customerTypesEdit'])->name('admin.customer_types.edit');
    Router::post('/admin/customer-types/{id}/edit',          [AdminController::class, 'customerTypesUpdate'])->name('admin.customer_types.update');

    Router::get('/admin/lead-routing',                       [AdminController::class, 'leadRouting'])->name('admin.lead_routing');
    Router::post('/admin/lead-routing',                      [AdminController::class, 'leadRoutingUpdate'])->name('admin.lead_routing.update');
    Router::get('/admin/lead-routing/reset-paint',           [AdminController::class, 'leadRoutingResetPaint'])->name('admin.lead_routing.reset_paint');
    // Territories: a state with an owner never reaches the round robin.
    Router::post('/admin/lead-routing/territory',            [AdminController::class, 'leadTerritoryAdd'])->name('admin.lead_territory.add');
    Router::post('/admin/lead-routing/territory/{id}/delete',[AdminController::class, 'leadTerritoryDelete'])->name('admin.lead_territory.delete');

    // Shared deactivate/delete for every admin lookup list. {entity} is a slug validated
    // against AdminRepository::ENTITIES — it never reaches a query. Declared after the
    // specific /admin/* routes above so those win.
    Router::post('/admin/{entity}/{id}/toggle-active',        [AdminController::class, 'toggleActive'])->name('admin.toggle_active');
    Router::post('/admin/{entity}/{id}/delete',               [AdminController::class, 'destroy'])->name('admin.destroy');

    Router::get('/admin/company',                            [AdminController::class, 'company'])->name('admin.company');
    Router::post('/admin/company',                           [AdminController::class, 'companyUpdate'])->name('admin.company.update');

    // Logout
    Router::post('/logout', [AuthController::class, 'logout'])->name('logout');

});

// -------------------------------------------------------------------------
// Public storefront — no auth at all. Served to anyone.
//
// Mounted under /shop rather than / because / is the staff dashboard on this
// host. When the site moves to its own vhost these become the root paths and
// nothing else about them changes.
// -------------------------------------------------------------------------

Router::get('/shop',            [SiteController::class, 'home'])->name('site.home');
Router::get('/search',          [SiteController::class, 'search'])->name('site.search');
Router::get('/product/{sku}',   [SiteController::class, 'product'])->name('site.product');
Router::get('/shop/{slug}',     [SiteController::class, 'section'])->name('site.section');
Router::get('/shop/{slug}/{child}', [SiteController::class, 'section'])->name('site.subsection');
Router::get('/page/{slug}',     [SiteController::class, 'page'])->name('site.page');

// Stencils by listing address, as the stencil shop had them: /stencils/no-parking and
// /stencils/no-parking/4-inch-letters. ?material=3-32 picks the thickness.
Router::get('/stencils/{slug}',        [SiteController::class, 'stencil'])->name('site.stencil');
Router::get('/stencils/{slug}/{size}', [SiteController::class, 'stencil'])->name('site.stencil.size');

// The online stencil designers, at the stencil shop's addresses. Public. The logo is
// served by query (?id=) because nginx answers any path ending .png from disk.
Router::get('/custom',                  [DesignerController::class, 'textPage'])->name('designer.text');
Router::post('/custom/text/quote',      [DesignerController::class, 'textQuote'])->name('designer.text.quote');
Router::get('/custom/endzone',          [DesignerController::class, 'endzonePage'])->name('designer.endzone');
Router::post('/custom/endzone/quote',   [DesignerController::class, 'endzoneQuote'])->name('designer.endzone.quote');
Router::get('/custom/midfield',         [DesignerController::class, 'midfieldPage'])->name('designer.midfield');
Router::post('/custom/midfield/upload', [DesignerController::class, 'midfieldUpload'])->name('designer.midfield.upload');
Router::post('/custom/midfield/quote',  [DesignerController::class, 'midfieldQuote'])->name('designer.midfield.quote');
Router::get('/custom/midfield/logo',    [DesignerController::class, 'midfieldLogo'])->name('designer.midfield.logo');
Router::get('/custom/proof.pdf',        [DesignerController::class, 'proofPdf'])->name('designer.proof_pdf');
Router::get('/custom/proof',            [DesignerController::class, 'proof'])->name('designer.proof');
Router::post('/custom/request',         [DesignerController::class, 'request'])->name('designer.request');

// The cart and checkout. Public. The cart lives in the browser; prices, shipping and the
// amount handed to Square are all decided on the server (CheckoutController).
Router::get('/cart',              [CheckoutController::class, 'cart'])->name('cart');
Router::post('/cart/price',       [CheckoutController::class, 'price'])->name('cart.price');
Router::post('/cart/shipping',    [CheckoutController::class, 'shipping'])->name('cart.shipping');
Router::post('/checkout',         [CheckoutController::class, 'start'])->name('checkout.start');
Router::get('/checkout/thanks',   [CheckoutController::class, 'thanks'])->name('checkout.thanks');
Router::post('/checkout/terms',   [CheckoutController::class, 'terms'])->name('checkout.terms');

// Customer accounts on the website. Public routes: customers are not staff and never go
// through the staff auth middleware. Each action checks for a customer itself, and every
// POST must come from this site (CustomerAccounts::sameOrigin) instead of a CSRF session.
Router::get('/account',                       [AccountController::class, 'show'])->name('account');
Router::get('/account/status',                [AccountController::class, 'status'])->name('account.status');
Router::get('/account/sign-in',               [AccountController::class, 'signInPage'])->name('account.signin');
Router::post('/account/sign-in',              [AccountController::class, 'signIn'])->name('account.signin.post');
Router::get('/account/sign-up',               [AccountController::class, 'signUpPage'])->name('account.signup');
Router::post('/account/sign-up',              [AccountController::class, 'signUp'])->name('account.signup.post');
Router::post('/account/sign-out',             [AccountController::class, 'signOut'])->name('account.signout');
Router::get('/account/forgot',                [AccountController::class, 'forgotPage'])->name('account.forgot');
Router::post('/account/forgot',               [AccountController::class, 'forgot'])->name('account.forgot.post');
Router::get('/account/reset',                 [AccountController::class, 'resetPage'])->name('account.reset');
Router::post('/account/reset',                [AccountController::class, 'reset'])->name('account.reset.post');
Router::get('/account/problem',                [AccountController::class, 'problemPage'])->name('account.problem');
Router::post('/account/problem',               [AccountController::class, 'reportProblem'])->name('account.problem.post');
Router::post('/account/password',             [AccountController::class, 'password'])->name('account.password');
Router::post('/account/designs',              [AccountController::class, 'saveDesign'])->name('account.designs.save');
Router::post('/account/designs/{id}/delete',  [AccountController::class, 'deleteDesign'])->name('account.designs.delete');
Router::post('/account/quotes',               [AccountController::class, 'saveQuote'])->name('account.quotes.save');
Router::get('/account/quotes/{id}',           [AccountController::class, 'showQuote'])->name('account.quotes.show');
Router::post('/account/quotes/{id}/delete',   [AccountController::class, 'deleteQuote'])->name('account.quotes.delete');

// The customer's proof page. Public and deliberately login-free: the customers this is
// for are the ones with no way to send a signed proof back. The token in the URL is the
// only credential, and it says which quote you may answer for and nothing else.
// See docs/PROOF_APPROVAL.md.
Router::get('/proof/{token}',          [ProofController::class, 'show'])->name('proof.show');
Router::post('/proof/{token}/respond', [ProofController::class, 'respond'])->name('proof.respond');

// Square's payment notifications. Public, like the lead webhook; verified by signature.
Router::post('/webhook/square',   [CheckoutController::class, 'webhook'])->name('webhook.square');

// The contact and quote form. Public, like the webhook: no session, so no CSRF token;
// a honeypot and a minimum time on the page instead (SiteController::inquire).
Router::post('/inquire', [SiteController::class, 'inquire'])->name('site.inquire');
/*
 * The old spelling, kept working.
 *
 * This endpoint was /enquire until 2 Dec 2026. Our own forms post to /inquire now, but
 * this is a public URL and anything out there still posting to the old one would fail
 * silently — a lost lead looks exactly like no lead. One line is cheaper than finding
 * that out from a customer.
 */
Router::post('/enquire', [SiteController::class, 'inquire'])->name('site.enquire_legacy');

// Flat pages the shell links to directly.
foreach (['about', 'contact', 'quote', 'paint-quote', 'stencil-quote', 'catalogs', 'privacy', 'terms', 'returns', 'stencil-materials'] as $siteSlug) {
    Router::get('/' . $siteSlug, [SiteController::class, 'page'])->name('site.page.' . $siteSlug);
}

// What the mail provider says happened to the mail we sent: bounces above all, so a
// proof that never arrived stops looking like a customer taking their time. Public like
// the others, and the only one that fails closed — see MailEventController.
Router::post('/webhook/smtp2go', [App\Controllers\MailEventController::class, 'smtp2go'])->name('webhook.smtp2go');

// Public webhook — website lead intake (no CSRF, no auth)
Router::post('/webhook/lead', [WebhookController::class, 'lead'])->name('webhook.lead');

// ---------------------------------------------------------------------------
// QuickBooks bridge API — outside the session auth group because it is called
// unattended by the Windows machine running QuickBooks. Guarded by an API key
// (X-API-Key header, set as API_KEY in .env). See docs/QUICKBOOKS_SYNC.md.
// ---------------------------------------------------------------------------
Router::group(['middleware' => ['apikey']], function () {
    Router::get('/api/qb/status',   [QbSyncController::class, 'status'])->name('api.qb.status');
    Router::get('/api/qb/pending',  [QbSyncController::class, 'pending'])->name('api.qb.pending');
    Router::post('/api/qb/ack',     [QbSyncController::class, 'ack'])->name('api.qb.ack');

    // The BCC mailbox posts each message here. See docs/EMAIL_INTAKE.md.
    Router::post('/api/email/inbound', [EmailIntakeController::class, 'inbound'])->name('api.email.inbound');
});
