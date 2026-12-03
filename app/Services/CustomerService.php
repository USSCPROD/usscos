<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Service;
use App\Repositories\AdminRepository;
use App\Repositories\CustomerRepository;

class CustomerService extends Service
{
    private CustomerRepository $customers;
    private AdminRepository $admin;

    public function __construct()
    {
        $this->customers = new CustomerRepository();
        $this->admin     = new AdminRepository();
    }

    /** Reps for the assignment dropdown. Empty for restricted users — theirs is forced. */
    public function repOptions(): array
    {
        if (\App\Services\AccessScope::isRestricted()) {
            return [];
        }

        return (new \App\Repositories\AccountingRepository())->repOptions();
    }

    /**
     * Customers that look like the one being entered.
     *
     * The search itself is unscoped — a rep must be stopped from re-adding a company
     * that already belongs to another rep, and they cannot see that record. What comes
     * back is therefore redacted per match: a rep learns that the company exists and
     * who to ask, but not its contact details, and gets no link to open it.
     */
    public function possibleDuplicates(string $companyName, string $email = '', string $phone = '', ?int $excludeId = null): array
    {
        $matches   = $this->customers->findPossibleDuplicates($companyName, $email, $phone, $excludeId);
        $restricted = \App\Services\AccessScope::isRestricted();
        $ownRepId   = \App\Services\AccessScope::repId();

        return array_map(function (array $m) use ($restricted, $ownRepId) {
            $visible = !$restricted || (int)$m['sales_rep_id'] === $ownRepId;

            return [
                'id'            => $visible ? (int)$m['id'] : null,
                'company_name'  => $m['company_name'],
                'email'         => $visible ? ($m['email'] ?? '') : '',
                'phone'         => $visible ? ($m['phone'] ?? '') : '',
                'is_active'     => (bool)$m['is_active'],
                'sales_rep_name'=> $m['sales_rep_name'] ?? null,
                'visible'       => $visible,
            ];
        }, $matches);
    }

    /**
     * Create a customer, refusing a likely duplicate unless it is explicitly confirmed.
     *
     * @param bool $force the user has seen the matches and said create anyway
     * @return array{id:?int, duplicates:array}  id is null when duplicates blocked the save
     *
     * @throws \RuntimeException on validation failure
     */
    public function create(array $input, bool $force = false): array
    {
        $data = [
            'company_name'    => trim((string)($input['company_name'] ?? '')),
            'quickbooks_name' => trim((string)($input['quickbooks_name'] ?? '')),
            'email'           => trim((string)($input['email'] ?? '')),
            'phone'           => trim((string)($input['phone'] ?? '')),
            // Retail unless somebody says otherwise. A blank type priced at retail by
            // accident and a Retail type priced at retail on purpose look identical on
            // the order and are not the same thing — the first is a customer nobody
            // classified, and that is worth being able to see.
            'customer_type'   => trim((string)($input['customer_type'] ?? '')) ?: \App\Services\CustomerPricing::RETAIL,
            'bill_address_1'  => trim((string)($input['bill_address_1'] ?? '')),
            'bill_city'       => trim((string)($input['bill_city'] ?? '')),
            'bill_state'      => trim((string)($input['bill_state'] ?? '')),
            'bill_zip'        => trim((string)($input['bill_zip'] ?? '')),
            'sales_rep_id'    => ($input['sales_rep_id'] ?? '') !== '' ? (int)$input['sales_rep_id'] : null,
        ];

        if ($data['company_name'] === '') {
            throw new \RuntimeException('A customer needs a company name.');
        }

        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('That email address doesn\'t look valid.');
        }

        // A rep's new customers are theirs, whatever the form said.
        if (\App\Services\AccessScope::isRestricted()) {
            $data['sales_rep_id'] = \App\Services\AccessScope::repId();
        }

        $duplicates = $this->possibleDuplicates($data['company_name'], $data['email'], $data['phone']);

        if ($duplicates !== [] && !$force) {
            return ['id' => null, 'duplicates' => $duplicates];
        }

        $id = $this->customers->insertCustomer($data);

        Activity::log(
            'customer.created',
            'Customer created: ' . $data['company_name'] . ' (' . $data['customer_type'] . ').'
                . ($duplicates !== [] ? ' Created despite ' . count($duplicates)
                    . ' possible duplicate' . (count($duplicates) === 1 ? '' : 's') . '.' : ''),
            ['subject_type' => 'Customer', 'subject_id' => $id, 'customer_id' => $id]
        );

        return ['id' => $id, 'duplicates' => []];
    }

    public function list(int $page, int $perPage, string $search, string $filter, string $rep = ''): array
    {
        $paginated = $this->customers->paginateWithBalance($page, $perPage, $search, $filter, $rep);
        $totalAR   = $this->customers->getTotalAR();
        $repOptions = (new \App\Repositories\AccountingRepository())->repOptions();

        return [
            'paginated'   => $paginated,
            'total_ar'    => $totalAR,
            'search'      => $search,
            'filter'      => $filter,
            'rep'         => $rep,
            'rep_options' => $repOptions,
        ];
    }

    public function edit(int|string $id): array
    {
        $customer = $this->customers->findWithDetails((int)$id);
        if (!$customer) {
            throw new \RuntimeException('Customer not found.');
        }
        return [
            'customer'       => $customer,
            'payment_terms'  => $this->customers->getAllPaymentTerms(),
            'customer_types' => $this->admin->activeCustomerTypes(),
            'tax_rates'      => $this->admin->allTaxRates(),
            'users'          => $this->admin->allUsers(),

            // The rep list proper. customers.rep_id -> users was never the link that
            // meant anything: AccessScope decides what a rep sees from sales_rep_id,
            // and the QuickBooks import populates that one.
            'sales_reps'     => \App\Core\Database::select(
                'SELECT id, name FROM sales_reps WHERE is_active = 1 ORDER BY name'
            ),
        ];
    }

    public function update(int|string $id, array $post): void
    {
        $customer = $this->customers->findWithDetails((int)$id);
        if (!$customer) {
            throw new \RuntimeException('Customer not found.');
        }

        $this->customers->update((int)$id, [
            'company_name'              => trim($post['company_name']    ?? $customer['company_name']),
            'first_name'                => trim($post['first_name']      ?? ''),
            'last_name'                 => trim($post['last_name']       ?? ''),
            'email'                     => trim($post['email']           ?? ''),
            'cc_email'                  => trim($post['cc_email']        ?? ''),
            'phone'                     => trim($post['phone']           ?? ''),
            'work_phone'                => trim($post['work_phone']      ?? ''),
            'mobile'                    => trim($post['mobile']          ?? ''),
            'fax'                       => trim($post['fax']             ?? ''),
            'account_number'            => trim($post['account_number']  ?? ''),
            'payment_term_id'           => (int)($post['payment_term_id'] ?? 0) ?: null,
            'credit_limit'              => ($post['credit_limit'] ?? '') !== '' ? (float)$post['credit_limit'] : null,
            'preferred_delivery_method' => ($post['preferred_delivery_method'] ?? '') ?: null,
            'preferred_payment_method'  => ($post['preferred_payment_method']  ?? '') ?: null,
            'cc_number'                 => trim($post['cc_number']         ?? ''),
            'cc_exp_date'               => trim($post['cc_exp_date']       ?? ''),
            'cc_name'                   => trim($post['cc_name']           ?? ''),
            'cc_billing_address'        => trim($post['cc_billing_address'] ?? ''),
            'cc_billing_zip'            => trim($post['cc_billing_zip']    ?? ''),
            'tax_exempt'                => isset($post['tax_exempt']) ? 1 : 0,
            'sales_tax_code'            => trim($post['sales_tax_code']  ?? ''),
            'tax_rate_id'               => (int)($post['tax_rate_id'] ?? 0) ?: null,
            'resale_number'             => trim($post['resale_number']   ?? ''),
            'bill_address_1'            => trim($post['bill_address_1']  ?? ''),
            'bill_address_2'            => trim($post['bill_address_2']  ?? ''),
            'bill_city'                 => trim($post['bill_city']       ?? ''),
            'bill_state'                => strtoupper(trim($post['bill_state'] ?? '')),
            'bill_zip'                  => trim($post['bill_zip']        ?? ''),
            'ship_company'              => trim($post['ship_company']    ?? ''),
            'ship_contact'              => trim($post['ship_contact']    ?? ''),
            'ship_phone'                => trim($post['ship_phone']      ?? ''),
            'ship_address_1'            => trim($post['ship_address_1']  ?? ''),
            'ship_address_2'            => trim($post['ship_address_2']  ?? ''),
            'ship_city'                 => trim($post['ship_city']       ?? ''),
            'ship_state'                => strtoupper(trim($post['ship_state'] ?? '')),
            'ship_zip'                  => trim($post['ship_zip']        ?? ''),
            'notes'                     => trim($post['notes']           ?? ''),
            'is_active'                 => isset($post['is_active']) ? 1 : 0,
            'customer_type'             => ($post['customer_type'] ?? '') ?: \App\Services\CustomerPricing::RETAIL,
            // rep_id is the dead column from the migration collision. The form no
            // longer offers it; this keeps whatever a row already had rather than
            // quietly clearing it.
            'rep_id'                    => $customer['rep_id'] ?? null,
            'sales_rep_id'              => (int)($post['sales_rep_id'] ?? 0) ?: null,
        ]);

        $this->logCustomerEdit($customer, $post);
    }

    /**
     * What the edit changed, in the words the person reading the timeline needs.
     *
     * Rep, terms, credit limit and active each get their own sentence: those four are the
     * ones that change what the business does, and burying them in a list of field names
     * is how an unexplained price or a stopped account becomes an argument.
     *
     * Credit-card fields are watched by nobody here on purpose - the log must not become
     * a second copy of them.
     */
    private function logCustomerEdit(array $before, array $post): void
    {
        $id    = (int)$before['id'];
        $party = ['subject_type' => 'Customer', 'subject_id' => $id, 'customer_id' => $id];

        $watch = [
            'company_name', 'email', 'phone', 'customer_type', 'sales_rep_id',
            'payment_term_id', 'credit_limit', 'is_active', 'tax_exempt',
            'bill_address_1', 'bill_city', 'bill_state', 'bill_zip',
        ];

        $new = [];
        foreach ($watch as $key) {
            if ($key === 'is_active' || $key === 'tax_exempt') {
                $new[$key] = isset($post[$key]) ? 1 : 0;
            } elseif (array_key_exists($key, $post)) {
                $new[$key] = trim((string)$post[$key]);
            }
        }

        $diff = Activity::changes($before, $new, $watch);
        if ($diff['new'] === []) {
            return;
        }

        $spoken = [];

        if (isset($diff['new']['sales_rep_id'])) {
            $spoken[] = 'sales_rep_id';
            Activity::log('customer.rep_changed',
                'Sales rep changed to ' . $this->repLabel($diff['new']['sales_rep_id']) . '.', $party);
        }
        if (isset($diff['new']['customer_type'])) {
            $spoken[] = 'customer_type';
            Activity::log('customer.type_changed',
                'Customer type changed from '
                    . (($diff['old']['customer_type'] ?? '') !== '' ? $diff['old']['customer_type'] : 'not set')
                    . ' to ' . $diff['new']['customer_type'] . ' - this changes their pricing.', $party);
        }
        if (isset($diff['new']['credit_limit'])) {
            $spoken[] = 'credit_limit';
            Activity::log('customer.credit_limit_changed',
                'Credit limit changed from ' . money((float)($diff['old']['credit_limit'] ?? 0))
                    . ' to ' . money((float)$diff['new']['credit_limit']) . '.', $party);
        }
        if (isset($diff['new']['is_active'])) {
            $spoken[] = 'is_active';
            Activity::log(
                (int)$diff['new']['is_active'] === 1 ? 'customer.reactivated' : 'customer.deactivated',
                (int)$diff['new']['is_active'] === 1
                    ? 'Customer reactivated.'
                    : 'Customer deactivated - they will stop appearing on new orders.',
                $party
            );
        }

        $rest = array_diff(array_keys($diff['new']), $spoken);
        if ($rest !== []) {
            Activity::log(
                'customer.updated',
                'Details changed: ' . implode(', ', str_replace('_', ' ', $rest)) . '.',
                $party + [
                    'old' => array_intersect_key($diff['old'], array_flip($rest)),
                    'new' => array_intersect_key($diff['new'], array_flip($rest)),
                ]
            );
        }
    }

    private function repLabel(string $repId): string
    {
        if ($repId === '' || $repId === '0') {
            return 'nobody';
        }
        foreach ($this->repOptions() as $rep) {
            if ((int)($rep['id'] ?? 0) === (int)$repId) {
                return trim(($rep['first_name'] ?? '') . ' ' . ($rep['last_name'] ?? ''))
                    ?: ($rep['name'] ?? ('user #' . (int)$repId));
            }
        }
        return 'user #' . (int)$repId;
    }

    public function show(int|string $id): array
    {
        $customer = $this->customers->findWithDetails($id);
        if (!$customer) {
            throw new \RuntimeException('Customer not found.');
        }

        $invoices     = $this->customers->getInvoices($id);
        $salesOrders  = $this->customers->getSalesOrders($id);
        $attachedJobs = $this->customers->getAttachedJobs((int)$id);
        $subCustomers = $this->customers->getSubCustomers($id);
        $payments     = $this->customers->getPayments($id);

        // Customer Intelligence — aggregates over data already in the system.
        // Named `profile` because a `stats` key already exists below.
        $profile        = $this->customers->getProfileStats((int)$id);
        $topProducts    = $this->customers->getTopProducts((int)$id);
        $revenueByMonth = $this->customers->getRevenueByMonth((int)$id);
        $alerts         = $this->customers->getAlerts((int)$id, $profile);
        $timeline       = $this->customers->getActivityTimeline((int)$id);
        $timelineTotal  = $this->customers->countActivity((int)$id);
        $quotes       = \App\Core\Database::select(
            'SELECT q.id, q.quote_number, q.quote_date, q.expiry_date, q.status,
                    q.po_number, q.total_amount,
                    u.first_name AS rep_first, u.last_name AS rep_last,
                    -- A quote\'s own files, or its converted order\'s. Never both: they move.
                    (SELECT COUNT(*) FROM job_documents d
                      WHERE (d.quote_id = q.id OR d.sales_order_id = q.sales_order_id)
                        AND d.is_active = 1) AS doc_count,
                    (SELECT COUNT(*) FROM job_artwork a
                      WHERE (a.quote_id = q.id OR a.sales_order_id = q.sales_order_id)
                        AND a.is_active = 1) AS art_count
             FROM quotes q
             LEFT JOIN users u ON u.id = q.rep_id
             WHERE q.customer_id = ?
             ORDER BY q.quote_date DESC, q.id DESC',
            [(int)$id]
        );

        $tasks = (new \App\Repositories\TaskRepository())->getForRecord('customer', (int)$id);

        // The other people at this account. The account's own contact is on $customer.
        $contacts = (new \App\Repositories\CustomerContactRepository())->forCustomer((int)$id);

        // What they mark, with what, and when they buy. null when nobody has filled
        // one in, which the view shows as unknown rather than as empty answers.
        $profile_app = (new \App\Repositories\CustomerProfileRepository())->forCustomer((int)$id);

        // What else to ask them about: what similar customers buy, and gaps between
        // their profile and their orders.
        $crossSell = (new \App\Services\CrossSellService())->forCustomer((int)$id);

        // Other delivery addresses. The account's own ship-to is on $customer.
        $locations = (new \App\Repositories\CustomerLocationRepository())->forCustomer((int)$id);

        // Complaints and shipping problems, open ones first.
        $issues = (new \App\Repositories\CustomerIssueRepository())->forCustomer((int)$id);

        return [
            'customer'     => $customer,
            'contacts'     => $contacts,
            // `profile` is already taken by the buying-pattern aggregates above.
            'app_profile'  => $profile_app,
            'issues'       => $issues,
            'locations'    => $locations,
            'cross_sell'   => $crossSell,
            'invoices'     => $invoices,
            'sales_orders' => $salesOrders,
            'attachedJobs' => $attachedJobs,
            'payments'     => $payments,
            'quotes'       => $quotes,
            'tasks'        => $tasks,
            'sub_customers'=> $subCustomers,
            'profile'         => $profile,
            'top_products'    => $topProducts,
            'revenue_by_month'=> $revenueByMonth,
            'alerts'          => $alerts,
            'timeline'        => $timeline,
            'timeline_total'  => $timelineTotal,
            'stats'        => $this->customers->getStats((int)$id),
            'notes'        => $this->customers->getNotes((int)$id),
            'open_balance' => array_sum(array_column(
                array_filter($invoices, fn($i) => $i['status'] !== 'paid'),
                'balance_due'
            )),
        ];
    }

    public function autocomplete(string $term): array
    {
        return $this->customers->search($term, [], 20);
    }
}
