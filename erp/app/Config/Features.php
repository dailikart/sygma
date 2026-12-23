<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Modules and options that can be switched on / off per company.
 *
 * Level 1 = module (a whole area: menu, screens, permissions, settings).
 * Level 2 = option inside a module (one feature, e.g. bank-loan tracking).
 *
 * What is switched off is saved in the `settings` table (setting('Features.off')),
 * so each company database keeps its own choice. It is changed from
 * Administration → Modules & Options (only on installs with features.manage = true
 * in .env, i.e. by you, not by the customer) or with `php spark features`.
 *
 * Keys of each module:
 *   title, description
 *   core        true = cannot be switched off (its options still can)
 *   requires    modules / options that must be on for this one to work
 *   permissions permission prefixes ("quotations" → quotations.view, quotations.manage)
 *   routes      URL prefixes blocked when off; "*" = any one segment
 *   settings    Settings-screen sections hidden when off
 *   options     [key => [title, description, requires, permissions, routes, settings]]
 */
class Features extends BaseConfig
{
    /** Saved per company in the settings table: keys that are OFF ("amc", "invoices.loan"). */
    public array $off = [];

    /**
     * Plans: presets for the owner control panel. Choosing a plan sets the company's
     * switches to everything except `off`, and the user limit (null = no limit).
     * Single modules can still be changed afterwards for one company.
     */
    public array $plans = [
        'basic' => [
            'title' => 'Basic', 'users' => 10,
            'description' => 'Leads (incl. Facebook / Instagram and Google ad leads), quotations, invoices and receipts, project workflow, inventory with purchase bills, income and expenses.',
            'off' => ['leads.indiamart', 'design', 'invoices.loan', 'invoices.einvoice', 'projects.status_page', 'projects.completion',
                'purchase.orders', 'purchase.returns', 'purchase.payments', 'accounts.full', 'tally', 'payroll', 'amc', 'automation', 'whatsapp', 'map'],
        ],
        'business' => [
            'title' => 'Business', 'users' => 25,
            'description' => 'Basic plus IndiaMART leads, bank loans, GST e-invoice, status link, completion certificate, purchase orders / returns / supplier payments, AMC & service, map.',
            'off' => ['design', 'automation', 'whatsapp', 'accounts.full', 'tally', 'payroll'],
        ],
        'pro' => [
            'title' => 'Pro', 'users' => null,
            'description' => 'Everything: full accounts and Tally, payroll, automatic messages, WhatsApp inbox and auto-replies, hot-lead alerts, 3D roof design.',
            'off' => [],
        ],
    ];

    public array $catalogue = [
        'leads' => [
            'title'       => 'Leads & Customers',
            'description' => 'Leads, follow-ups, customers and their documents.',
            'core'        => true,
            'options'     => [
                'indiamart' => ['title' => 'IndiaMART lead import', 'description' => 'Pull / Push API from IndiaMART Lead Manager.',
                    'routes' => ['indiamart', 'admin/indiamart'], 'settings' => ['IndiaMART leads']],
                'meta'      => ['title' => 'Facebook / Instagram Lead Ads', 'description' => 'Leads from Meta Lead Ads forms.',
                    'routes' => ['webhooks/meta'], 'settings' => ['Meta (Facebook / Instagram) leads']],
                'google'    => ['title' => 'Google Ads lead forms', 'description' => 'Leads from Google Ads lead-form webhooks.',
                    'routes' => ['webhooks/google'], 'settings' => ['Google Ads leads']],
                'website'   => ['title' => 'Website form leads', 'description' => 'Leads from the company website / landing page form (webhook with an API key).',
                    'routes' => ['webhooks/website'], 'settings' => ['Website form leads']],
                'b2b'       => ['title' => 'B2B customers', 'description' => 'Business customers with GSTIN, B2B quotations, item-wise invoices and product sales. Off = B2C (home owners) only.'],
            ],
        ],
        'quotations' => [
            'title'       => 'Quotations / Proposals',
            'description' => 'Quotations with savings, share link to the customer, convert to invoice.',
            'permissions' => ['quotations'],
            'routes'      => ['admin/quotations', 'quote'],
            'settings'    => ['Quotation'],
        ],
        'design' => [
            'title'       => '3D roof design',
            'description' => 'Draw the roof, place panels automatically, 3D view with sun and shadows, shading loss and generation; quotation from the design.',
            'permissions' => ['designs'],
            'routes'      => ['admin/designs'],
            'settings'    => ['Google Maps (3D roof design)'],
        ],
        'invoices' => [
            'title'       => 'Invoices & Payments',
            'description' => 'GST invoices, receipts and part payments.',
            'core'        => true,
            'options'     => [
                'proforma' => ['title' => 'Proforma invoices', 'description' => 'Proforma before the tax invoice, advance against it, converted to the invoice with the advance.', 'routes' => ['admin/proformas']],
                'loan' => ['title' => 'Bank-loan finance tracking', 'description' => 'Cash / loan payment mode, lender, loan disbursements.'],
                'einvoice' => ['title' => 'GST e-invoice (IRN) & e-way bill', 'description' => 'Ready-to-upload JSON for the e-invoice and e-way bill portals; IRN, QR code and e-way bill no. on the invoice.', 'routes' => ['admin/einvoice', 'admin/ewaybill']],
            ],
        ],
        'projects' => [
            'title'       => 'Projects workflow',
            'description' => 'Survey → dispatch → delivery → installation, with tasks and stage photos.',
            'requires'    => ['inventory'],
            'permissions' => ['projects', 'survey', 'dispatch', 'delivery', 'installation', 'eb', 'subsidy'],
            'routes'      => ['admin/projects', 'admin/dispatches', 'admin/tasks', 'admin/reports/projects', 'admin/reports/project-profit', 'track'],
            'options'     => [
                'payment'     => ['title' => 'Payment / loan sanction stage', 'description' => 'Before dispatch: full payment received (cash) or the loan sanctioned. Delivery and installation wait for it.'],
                'eb'          => ['title' => 'EB / net-meter stage', 'description' => 'EB application, net meter and PCR stage after installation.'],
                'subsidy'     => ['title' => 'PM Surya Ghar subsidy (DCR + subsidy stages)', 'description' => 'Subsidy customers, DCR submission and subsidy tracking.',
                    'requires' => ['projects.eb'], 'permissions' => ['subsidy'], 'routes' => ['admin/reports/subsidy']],
                'status_page' => ['title' => 'Customer status page', 'description' => 'Private no-login link for the customer to follow the project.',
                    'routes' => ['track', 'admin/projects/*/status-link']],
                'completion'  => ['title' => 'Work completion certificate', 'description' => 'Completion certificate for bank-loan customers, portrait or landscape.',
                    'routes' => ['admin/projects/*/completion']],
            ],
        ],
        'inventory' => [
            'title'       => 'Inventory / Store',
            'description' => 'Items, kits by kW, stock by location, adjustments.',
            'permissions' => ['inventory'],
            'routes'      => ['admin/stock', 'admin/items', 'admin/kits', 'admin/installation-types', 'admin/item-categories', 'admin/locations', 'admin/reports/usage'],
        ],
        'purchase' => [
            'title'       => 'Purchase & Suppliers',
            'description' => 'Suppliers, purchase orders, goods received, returns, supplier payments.',
            'requires'    => ['inventory'],
            'permissions' => ['suppliers', 'purchases'],
            'routes'      => ['admin/suppliers', 'admin/purchase-orders', 'admin/purchases', 'admin/purchase-returns', 'admin/supplier-payments', 'admin/reports/suppliers'],
            'options'     => [
                'orders'   => ['title' => 'Purchase orders', 'description' => 'PO to the supplier, then goods received against it.', 'routes' => ['admin/purchase-orders']],
                'returns'  => ['title' => 'Purchase returns', 'description' => 'Return goods to the supplier (stock out, debit note).', 'routes' => ['admin/purchase-returns']],
                'payments' => ['title' => 'Supplier payments', 'description' => 'Payments to suppliers against purchase bills, supplier summary.', 'routes' => ['admin/supplier-payments', 'admin/reports/suppliers']],
            ],
        ],
        'accounts' => [
            'title'       => 'Accounts',
            'description' => 'Income, expenses, journal, ledgers, day book, trial balance, P&L.',
            'permissions' => ['accounts'],
            'routes'      => ['admin/incomes', 'admin/expenses', 'admin/accounts', 'admin/ledgers', 'admin/income-heads', 'admin/expense-heads', 'admin/reports/income-expense'],
            'options'     => [
                'full' => ['title' => 'Full accounts', 'description' => 'Journal / contra, day book, ledgers, trial balance and profit & loss. Off = income and expenses only.',
                    'routes' => ['admin/accounts', 'admin/ledgers']],
            ],
        ],
        'tally' => [
            'title'       => 'Tally export',
            'description' => 'Ledger masters and vouchers as Tally XML.',
            'requires'    => ['accounts.full'],
            'permissions' => ['tally'],
            'routes'      => ['admin/tally'],
            'settings'    => ['Tally ledger names'],
        ],
        'payroll' => [
            'title'       => 'Payroll',
            'description' => 'Employees, monthly attendance, salary with PF / ESI / PT / TDS, payslips, advances, salary accounts.',
            'permissions' => ['payroll'],
            'routes'      => ['admin/employees', 'admin/attendance', 'admin/payroll', 'admin/my-payslips'],
            'settings'    => ['Payroll'],
        ],
        'amc' => [
            'title'       => 'AMC & Service',
            'description' => 'AMC plans and visits, service complaints, reminders.',
            'permissions' => ['amc'],
            'routes'      => ['admin/amc', 'admin/amc-plans', 'admin/service', 'track/*/complaint'],
            'settings'    => ['AMC'],
        ],
        'whatsapp' => [
            'title'       => 'WhatsApp messages',
            'description' => 'Automatic WhatsApp messages to customers (WeBase Cloud API).',
            'routes'      => ['admin/whatsapp-templates', 'admin/whatsapp'],
            'settings'    => ['WhatsApp (WeBase Cloud API)', 'WhatsApp Cloud API (Meta)', 'WhatsApp auto-replies'],
        ],
        'automation' => [
            'title'       => 'Automatic messages',
            'description' => 'Messages sent by themselves: project stage updates, service tickets, AMC visit and payment-due reminders. Without it staff still send quotations, invoices and receipts with a click.',
            'settings'    => ['Payment reminders'],
            'options'     => [
                'hot_leads' => ['title' => 'Hot-lead alerts', 'description' => 'Pop-up to the salesperson when a customer opens the quotation or status link.'],
            ],
        ],
        'map' => [
            'title'       => 'Map & routes',
            'description' => 'Leads, projects and service jobs on a map, day route for field staff, GPS check-in at visits, travel (petrol) allowance from check-ins.',
            'permissions' => ['map'],
            'routes'      => ['admin/map', 'admin/checkins', 'admin/travel', 'admin/places', 'admin/track', 'api/field', 'field-app'],
            'settings'    => ['Map & routes', 'Travel allowance'],
        ],
    ];
}
