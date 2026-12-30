<?php

namespace App\Controllers\Admin;

class Settings extends AdminController
{
    /** group => [key => label | [label, type]] ; type: text | password | bool | number */
    private array $fields = [
        'Company' => [
            'companyName' => 'Company name', 'companyAddress' => 'Address', 'companyPhone' => 'Phone',
            'companyEmail' => 'Email', 'companyGstin' => 'GSTIN', 'companyTagline' => 'Tagline (shown on the login page)', 'companyState' => 'State (for GST: same state = CGST+SGST, other = IGST)',
            'companyCity' => 'City / place (for GST e-invoice)', 'companyPincode' => 'PIN code (for GST e-invoice)',
        ],
        'Appearance' => [
            'theme' => ['Theme colour', 'select', ['' => 'Slate (default)', 'ocean' => 'Ocean blue', 'forest' => 'Forest green', 'sunset' => 'Sunset orange',
                'purple' => 'Royal purple', 'crimson' => 'Crimson', 'teal' => 'Teal', 'solar' => 'Solar amber']],
        ],
        'Numbering' => [
            'quotePrefix' => 'Quotation', 'invoicePrefix' => 'Invoice', 'proformaPrefix' => 'Proforma invoice', 'receiptPrefix' => 'Receipt', 'projectPrefix' => 'Project',
            'poPrefix' => 'Purchase order', 'purchasePrefix' => 'Purchase', 'returnPrefix' => 'Purchase return',
            'dispatchPrefix' => 'Dispatch', 'supplierPayPrefix' => 'Supplier payment', 'incomePrefix' => 'Income',
            'expensePrefix' => 'Expense', 'journalPrefix' => 'Journal / contra', 'amcPrefix' => 'AMC contract', 'servicePrefix' => 'Service complaint',
        ],
        'Email (SMTP)' => [
            'smtpEnabled' => ['Send email through this SMTP server', 'bool'],
            'smtpHost' => 'SMTP host (Hostinger: smtp.hostinger.com · Gmail: smtp.gmail.com)', 'smtpPort' => ['Port (465 for SSL, 587 for TLS)', 'number'],
            'smtpCrypto' => ['Encryption (set automatically for ports 465 / 587)', 'select', ['ssl' => 'SSL (port 465)', 'tls' => 'TLS / STARTTLS (port 587)', '' => 'None']],
            'smtpUser' => 'SMTP username (full email address)',
            'smtpPass' => ['SMTP password (Gmail: an App Password, not your Gmail password)', 'password'], 'mailFromEmail' => 'From email (usually same as username)',
            'mailFromName' => 'From name (e.g. your company name)',
            'emailUseQueue' => ['Send staff notification emails through the queue (needs the cron job)', 'bool'],
        ],
        'Quotation' => [
            'quoteValidDays' => ['Quotation valid for (days)', 'number'],
            'quoteUnitsPerKw' => 'Units generated per kW per day (for savings)',
            'quoteTariff' => 'Electricity tariff ₹ per unit (for savings)',
            'quoteTerms' => ['Default terms printed on quotations', 'textarea'],
        ],
        'Quotation PDF template' => [
            'quoteTemplate'      => ['Template used for quotation PDFs (can be changed per quotation when printing)', 'select', \App\Controllers\Admin\Quotations::TEMPLATES],
            'techTitle' => 'Template 2: proposal title (cover page)',
            'techCustomerScope' => 'Template 2: customer scope line (under the price)',
            'techFooter'         => ['Template 2: footer on every page (head office, branches, service area)', 'textarea'],
            'techIncludes'       => ['Template 2: price schedule: what the price includes (one per line)', 'textarea'],
            'techScope'          => ['Template 2: scope of work: one per line as  activity | responsibility  ({company} = your company)', 'textarea'],
            'techOurDuties'      => ['Template 2: our responsibilities: one per line as  heading: text', 'textarea'],
            'techCustomerDuties' => ['Template 2: customer responsibilities: one per line as  heading: text', 'textarea'],
            'techWarranty'       => ['Template 2: guarantee and warranty (one per line)', 'textarea'],
            'techWarrantyTerms'  => ['Template 2: warranty terms (one per line)', 'textarea'],
            'techTerms'          => ['Template 2: terms & conditions: "1. Heading" lines, then "a. point" lines', 'textarea'],
            'techClosing'        => ['Template 2: closing note', 'textarea'],
            'optTagline'         => 'Template 3: tagline under the company name',
            'optAdvisorTitle'    => 'Template 3: title of the sales person ("Your energy advisor")',
            'optMilestones'      => ['Template 3: payment milestones, one per line as  name | when | amount or %  (the last line takes the balance)', 'textarea'],
            'optPaymentNote'     => 'Template 3: note under the payment milestones',
            'optMaintenance'     => 'Template 3: maintenance note under the bill of materials',
            'optGreenNote'       => 'Template 3: note under environmental benefits (optional)',
        ],
        'Meta (Facebook / Instagram) leads' => [
            'metaEnabled'   => ['Import Facebook / Instagram Lead Ads as leads', 'bool'],
            'metaPageToken' => ['Page access token (long-lived)', 'password'],
            'metaPageId'    => 'Facebook Page ID (for Messenger / Instagram chats in the Inbox)',
            'metaAppSecret' => ['App secret (to verify calls from Meta)', 'password'],
        ],
        'Map & routes' => [
            'officeLat'      => 'Office latitude (start of the day route)',
            'officeLng'      => 'Office longitude',
            'checkinRadiusM' => ['Check-in counts as "at the site" within (metres)', 'number'],
        ],
        'Travel allowance' => [], // rates per km: own block in the view
        'Project stage staff' => [], // default person per stage: own block in the view

        'Website form leads' => [
            'websiteEnabled' => ['Import leads from our website form', 'bool'],
        ],
        'Google Ads leads' => [
            'googleEnabled' => ['Import Google Ads lead-form leads', 'bool'],
        ],
        'IndiaMART leads' => [
            'indiamartEnabled' => ['Import IndiaMART enquiries as leads', 'bool'],
            'indiamartKey'     => ['IndiaMART CRM key (Lead Manager → CRM integration)', 'password'],
        ],
        'Projects' => [
            'projectWhen' => ['Create the project when', 'select', ['invoice' => 'The invoice is made', 'customer' => 'The lead is converted to a customer (the invoice made later joins that project)']],
        ],
        'Material dispatch' => [
            'dispatchPayment'    => ['Material can be dispatched when', 'select', ['full' => 'The full invoice amount is received', 'advance' => 'An advance is received (part payment)']],
            'dispatchAdvancePct' => ['Advance needed before dispatch (% of the invoice total)', 'number'],
        ],
        'Payment reminders' => [
            'payReminderEnabled' => ['Remind customers about invoice balances (WhatsApp template "payment_due" + email)', 'bool'],
            'payReminderDays'    => 'Days around the due date: e.g. 3,0,-3,-7 = 3 days before, on the day, 3 and 7 days after',
            'payReminderEmail'   => ['Also send the reminder by email', 'bool'],
        ],
        'WhatsApp Cloud API (Meta)' => [],
        'WhatsApp auto-replies' => [
            'waAutoReply'  => ['Reply automatically to WhatsApp messages (Meta Cloud API number)', 'bool'],
            'waWelcome'    => ['Welcome message for a new chat ({name}, {company}); the menu is added below it', 'textarea'],
            'waMenu'       => ['Menu: one option per line as  number | title | reply', 'textarea'],
            'waBillThanks' => ['Reply when they send a photo / document after choosing an option', 'textarea'],
            'waHours'      => 'Office hours (e.g. 09:00-19:00; outside them the away message is sent once a day)',
            'waAwayText'   => ['Away message ({hours})', 'textarea'],
        ],
        'Google Maps (3D roof design)' => [
            'googleMapsKey' => 'Google Maps API key: browser key restricted to this website; enable Maps JavaScript, Places, Maps Static and Solar APIs',
        ],
        'Invoice' => [
            'invoiceBank' => ['Bank details printed on invoices (account holder, bank, A/c no, IFSC, branch; one per line)', 'textarea'],
            'epcSac' => 'EPC invoice: SAC code (995461 = solar EPC works contract)',
            'epcNature' => 'EPC invoice: nature of supply',
            'epcLegalNote' => ['EPC invoice: legal basis note', 'textarea'],
        ],
        'Payroll' => [
            'pfEmployeeRate' => ['PF: employee % (of basic, up to the ceiling)', 'number'], 'pfEmployerRate' => ['PF: employer %', 'number'],
            'pfWageCeiling' => ['PF wage ceiling ₹ per month', 'number'],
            'esiEmployeeRate' => ['ESI: employee %', 'number'], 'esiEmployerRate' => ['ESI: employer %', 'number'],
            'esiWageLimit' => ['ESI applies up to monthly gross ₹', 'number'],
            'ptSlabs' => 'Professional tax: half-yearly slabs "income up to:tax", last "0:tax" for above (Tamil Nadu: 21000:0, 30000:180, 45000:425, 60000:930, 75000:1025, 0:1250)',
            'otRate' => ['Overtime: times the hourly rate', 'number'],
            'weekOffDay' => ['Weekly off day', 'select', ['Sun' => 'Sunday', 'Mon' => 'Monday', 'Tue' => 'Tuesday', 'Wed' => 'Wednesday', 'Thu' => 'Thursday', 'Fri' => 'Friday', 'Sat' => 'Saturday']],
        ],
        'AMC' => [
            'amcReminderDays' => ['Remind this many days before a service visit', 'number'],
        ],
        'WhatsApp (WeBase Cloud API)' => [
            'whatsappEnabled' => ['Send WhatsApp messages', 'bool'],
            'whatsappBaseUrl' => 'API base URL', 'whatsappVendorUid' => 'Vendor UID',
            'whatsappApiToken' => ['API token', 'password'], 'whatsappFromPhoneId' => 'From phone number ID (optional)',
        ],
        'Tally ledger names' => [
            'tallySalesLedger' => 'Sales ledger', 'tallyPurchaseLedger' => 'Purchase ledger',
            'tallyOutputCgst' => 'Output CGST ledger ({rate} = half rate)', 'tallyOutputSgst' => 'Output SGST ledger',
            'tallyOutputIgst' => 'Output IGST ledger ({rate} = full rate)', 'tallyInputCgst' => 'Input CGST ledger',
            'tallyInputSgst' => 'Input SGST ledger', 'tallyInputIgst' => 'Input IGST ledger',
        ],
    ];

    public function index()
    {
        $this->requirePermission('settings.manage');

        $fields = array_diff_key($this->fields, array_flip(\App\Libraries\Features::hiddenSettings()));
        if (isset($fields['Meta (Facebook / Instagram) leads']) && \App\Libraries\Saas::current() && \App\Libraries\MetaConnect::ready()) {
            $fields['Meta (Facebook / Instagram) leads'] = []; // "Connect Facebook" instead of tokens
        }

        if (! \App\Libraries\Saas::current()) {
            unset($fields['WhatsApp Cloud API (Meta)'], $fields['WhatsApp auto-replies']); // multi-company install only (owner's Meta app)
        }

        return $this->render('settings/index', ['fields' => $fields]);
    }

    public function save()
    {
        $this->requirePermission('settings.manage');
        foreach ($this->fields as $group) {
            foreach ($group as $key => $def) {
                $type  = is_array($def) ? $def[1] : 'text';
                $value = $this->request->getPost($key);
                if ($value === null) {
                    continue; // not on the form: keep the saved value
                }
                if ($type === 'password' && trim((string) $value) === '') {
                    continue; // keep the saved token when the box is left empty
                }
                if ($type === 'select' && ! array_key_exists((string) $value, $def[2])) {
                    continue;
                }
                $value = match ($type) {
                    'bool'   => (bool) $value,
                    'number' => (int) $value,
                    'textarea' => trim(str_replace("\r\n", "\n", (string) $value)),
                    default  => trim((string) $value),
                };
                if ($value !== setting('Solar.' . $key)) {
                    setting('Solar.' . $key, $value);
                }
            }
        }

        if (is_array($st = $this->request->getPost('stagestaff'))) {
            $staff = staff_options();
            $map   = [];
            foreach ($st as $stage => $uid) {
                if (isset(config('Workflow')->stages[$stage], $staff[(int) $uid])) {
                    $map[$stage] = (int) $uid;
                }
            }
            setting()->set('Solar.stageStaff', json_encode($map));
        }
        if (($t = $this->request->getPost('travel')) && is_array($t)) {
            \App\Libraries\TravelAllowance::saveRates($t);
        }

        // Encryption always matches the standard ports (465 = SSL, 587 = TLS).
        $port = (int) setting('Solar.smtpPort');
        if (isset([465 => 1, 587 => 1][$port])) {
            setting('Solar.smtpCrypto', $port === 465 ? 'ssl' : 'tls');
        }

        // Logo / authorised signature images.
        foreach (['logo' => 'logoPath', 'signature' => 'signaturePath', 'seal' => 'sealPath', 'quote_cover' => 'quoteCoverPath'] as $field => $key) {
            if ($this->request->getPost('remove_' . $field)) {
                @unlink(upload_path() . setting('Solar.' . $key));
                setting('Solar.' . $key, '');
                continue;
            }
            $file = $this->request->getFile($field);
            if ($error = \App\Libraries\UploadLimits::error($file, ucfirst($field))) {
                return $this->back($error);
            }
            if ($file && $file->isValid() && ! $file->hasMoved()) {
                $ext = \App\Libraries\UploadLimits::extension($file);
                if (! in_array($ext, ['png', 'jpg', 'jpeg'], true) || $file->getSizeByUnit('mb') > 2) {
                    return $this->back(ucfirst(str_replace('_', ' ', $field)) . ': use a PNG or JPG image up to 2 MB.');
                }
                $name = $field . '-' . time() . '.' . $ext;
                $file->move(upload_path() . 'branding', $name);
                if (setting('Solar.' . $key)) {
                    @unlink(upload_path() . setting('Solar.' . $key));
                }
                setting('Solar.' . $key, 'branding/' . $name);
            }
        }

        return redirect()->to('admin/settings')->with('message', 'Settings saved.');
    }

    /**
     * Sample PDF of a quotation template, filled with dummy data and the company's own
     * name, logo and texts, so a template can be chosen before using it.
     */
    public function quoteSample($tpl)
    {
        if (! can('settings.manage') && ! can('quotations.view')) {
            return $this->requirePermission('settings.manage');
        }
        $tpl = isset(\App\Controllers\Admin\Quotations::TEMPLATES[$tpl]) ? $tpl : 'auto';
        $opts = self::sampleOptions();
        $d    = $opts[0] + ['options' => $opts];
        \App\Libraries\Pdf::stream($tpl === 'auto' ? 'pdf/quotation' : 'pdf/quotation_' . $tpl, $d, 'Sample-' . $tpl);
    }

    /** Two dummy quotations (DCR with subsidy, non-DCR without) in the shape Quotations::dataFor() returns. */
    public static function sampleOptions(): array
    {
        $blank = array_fill_keys(db_connect()->getFieldNames('quotations'), null);
        $bom   = static fn (bool $dcr) => [
            ['item' => 'Solar Panels', 'desc' => '600Wp ' . ($dcr ? 'DCR' : 'Non-DCR') . ' bifacial, 12 year product / 30 year performance warranty', 'make' => 'Sample Solar', 'qty' => 5, 'uom' => 'Nos'],
            ['item' => 'Inverter', 'desc' => '3 kW string inverter, single phase, 10 year warranty', 'make' => 'Sample Power', 'qty' => 1, 'uom' => 'Nos'],
            ['item' => 'Structure', 'desc' => 'Hot-dip galvanised, mid raise', 'make' => 'Sample Steel', 'qty' => 1, 'uom' => 'Set'],
            ['item' => 'ACDB', 'desc' => 'Protection', 'make' => '', 'qty' => 1, 'uom' => 'Nos'],
            ['item' => 'DCDB', 'desc' => 'Protection', 'make' => '', 'qty' => 1, 'uom' => 'Nos'],
            ['item' => 'DC Cable 4 sq.mm', 'desc' => 'Cable', 'make' => 'Sample Cables', 'qty' => 20, 'uom' => 'M'],
            ['item' => 'AC Cable 4 sq.mm', 'desc' => 'Cable', 'make' => 'Sample Cables', 'qty' => 25, 'uom' => 'M'],
            ['item' => 'Earthing Rod', 'desc' => 'Earthing with chemical bag', 'make' => '', 'qty' => 3, 'uom' => 'Nos'],
            ['item' => 'Lightning Arrester', 'desc' => 'Lightning arrester', 'make' => '', 'qty' => 1, 'uom' => 'Nos'],
            ['item' => 'MC4 Connectors (Pair)', 'desc' => 'Connectors', 'make' => '', 'qty' => 4, 'uom' => 'Nos'],
            ['item' => 'PVC Pipes, clamps, elbows', 'desc' => 'Conduit', 'make' => '', 'qty' => 1, 'uom' => 'Set'],
            ['item' => 'Installation & commissioning', 'desc' => 'Transport, installation, net meter documents', 'make' => '', 'qty' => 1, 'uom' => 'Lot'],
        ];
        $out = [];
        foreach ([[1, true, 220000, 100000], [2, false, 180000, 0]] as [$n, $dcr, $total, $sub]) {
            $sub0 = round($total / 1.089, 2);
            $q = array_merge($blank, [
                'id' => 0, 'quote_no' => 'SAMPLE-000' . $n, 'party_name' => 'Sample Customer', 'party_phone' => '9800000000', 'party_email' => '',
                'party_address' => '12, Sample Street', 'party_city' => 'Coimbatore', 'party_state' => 'Tamil Nadu', 'customer_type' => 'residential',
                'quote_date' => date('Y-m-d'), 'valid_until' => date('Y-m-d', strtotime('+30 days')), 'subsidy_type' => $sub > 0 ? 'subsidy' : 'non_subsidy',
                'capacity_kw' => 3, 'gst_type' => 'intra', 'print_format' => 'itemwise', 'subtotal' => $sub0, 'tax_total' => round($total - $sub0, 2), 'total' => $total,
                'subsidy_amount' => $sub, 'eb_charges_by' => 'customer', 'eb_charges_amount' => 0, 'units_per_kw_day' => 4, 'tariff' => 6.5,
                'notes' => (string) setting('Solar.quoteTerms'), 'status' => 'draft', 'share_token' => 'sample',
            ]);
            $lines = array_map(static fn ($b) => ['item_id' => null, 'description' => $b['item'] . ' – ' . $b['desc'], 'hsn' => '8541', 'qty' => $b['qty'],
                'rate' => round($sub0 / 12 / max(1, $b['qty']), 2), 'tax_percent' => 8.9, 'tax_amount' => 0, 'amount' => round($sub0 / 12, 2)], $bom($dcr));
            $out[] = [
                'q' => $q, 'lines' => $lines, 'roi' => \App\Libraries\Quote::roi($q), 'type' => 'On-grid', 'kit' => null, 'sample' => true,
                'qq' => ['bom' => $bom($dcr), 'size' => ['panels' => 5, 'watt' => 600, 'kw' => 3, 'phase' => 1, 'inverter_kw' => 3, 'dcr' => $dcr],
                    'title' => '3 kW On-Grid ' . ($dcr ? 'DCR' : 'Non-DCR'), 'system_name' => 'On-Grid ' . ($dcr ? 'DCR' : 'Non-DCR'), 'structure_name' => 'RCC roof · mid raise structure',
                    'subsidy' => ['central' => $sub ? 78000 : 0, 'state' => $sub ? 22000 : 0, 'state_label' => 'Tamil Nadu', 'total' => $sub]],
            ];
        }

        return $out;
    }

    /** Public: company logo / signature image (logo is shown on the login page). */
    public function branding($which)
    {
        $key  = ['signature' => 'signaturePath', 'seal' => 'sealPath', 'quote_cover' => 'quoteCoverPath'][$which] ?? 'logoPath';
        if ($which !== 'logo' && ! auth()->loggedIn()) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $rel  = (string) setting('Solar.' . $key);
        $path = $rel ? realpath(upload_path() . $rel) : false;
        if (! $path || ! str_starts_with($path, realpath(upload_path()))) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->response->setHeader('Content-Type', mime_content_type($path))->setHeader('Cache-Control', 'max-age=3600')->setBody(file_get_contents($path));
    }

    /** Sends a test email with the saved SMTP settings. */
    public function testEmail()
    {
        $this->requirePermission('settings.manage');
        $to = trim((string) $this->request->getPost('test_to'));
        $r  = \App\Libraries\Mailer::send($to, 'Test email – ' . setting('Solar.companyName'), "This is a test email from Sygma Solar Suite.\n\nIf you can read this, email sending works.");

        return redirect()->to('admin/settings#email')->with($r['ok'] ? 'message' : 'error', $r['ok'] ? 'Test email sent to ' . $to . '. Check the inbox (and spam folder).' : 'Test email failed: ' . mb_strimwidth((string) $r['error'], 0, 400, '…'));
    }
}
