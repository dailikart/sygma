<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->addRedirect('/', 'admin');

service('auth')->routes($routes);

// Multi-company mode: owner control panel (owner address only) and the owner's support login into a company.
$routes->group('owner', static function ($routes): void {
    $routes->get('/', 'Owner::index');
    $routes->get('login', 'Owner::login');
    $routes->post('login', 'Owner::doLogin');
    $routes->get('logout', 'Owner::logout');
    $routes->get('companies/new', 'Owner::create');
    $routes->post('companies', 'Owner::store');
    $routes->get('companies/(:num)', 'Owner::show/$1');
    $routes->post('companies/(:num)', 'Owner::update/$1');
    $routes->post('companies/(:num)/migrate', 'Owner::migrate/$1');
    $routes->post('companies/(:num)/admin', 'Owner::admin/$1');
    $routes->post('companies/(:num)/support', 'Owner::support/$1');
    $routes->post('companies/(:num)/delete', 'Owner::delete/$1');
    $routes->post('companies/(:num)/demo-reset', 'Owner::demoReset/$1');
    $routes->post('migrate-all', 'Owner::migrateAll');
    $routes->get('leads', 'OwnerLeads::index');
    $routes->get('leads/poll', 'OwnerLeads::poll');
    $routes->get('leads/new', 'OwnerLeads::create');
    $routes->post('leads', 'OwnerLeads::store');
    $routes->match(['GET', 'POST'], 'leads/settings', 'OwnerLeads::settings');
    $routes->post('leads/meta-pull', 'OwnerLeads::metaPull');
    $routes->get('leads/(:num)', 'OwnerLeads::show/$1');
    $routes->post('leads/(:num)', 'OwnerLeads::update/$1');
    $routes->post('leads/(:num)/note', 'OwnerLeads::note/$1');
    $routes->post('leads/(:num)/demo-details', 'OwnerLeads::demoDetails/$1');
    $routes->post('leads/(:num)/delete', 'OwnerLeads::delete/$1');
    $routes->get('meta/connect', 'OwnerMeta::connect');
    $routes->get('meta/callback', 'OwnerMeta::callback');
    $routes->post('meta/choose', 'OwnerMeta::choose');
    $routes->post('meta/(:num)/disconnect', 'OwnerMeta::disconnect/$1');
    $routes->get('webhooks/meta', 'OwnerLeads::metaVerify');
    $routes->post('webhooks/meta', 'OwnerLeads::meta');
    $routes->get('quotes', 'OwnerQuotes::index');
    $routes->get('quotes/new', 'OwnerQuotes::create');
    $routes->post('quotes', 'OwnerQuotes::store');
    $routes->get('quotes/(:num)', 'OwnerQuotes::show/$1');
    $routes->get('quotes/(:num)/edit', 'OwnerQuotes::edit/$1');
    $routes->post('quotes/(:num)', 'OwnerQuotes::update/$1');
    $routes->get('quotes/(:num)/pdf', 'OwnerQuotes::pdf/$1');
    $routes->post('quotes/(:num)/whatsapp', 'OwnerQuotes::whatsapp/$1');
    $routes->post('quotes/(:num)/email', 'OwnerQuotes::email/$1');
    $routes->post('quotes/(:num)/status', 'OwnerQuotes::status/$1');
    $routes->post('quotes/(:num)/delete', 'OwnerQuotes::delete/$1');
    $routes->get('q/(:segment)', 'OwnerQuotes::publicView/$1');
    $routes->get('q/(:segment)/pdf', 'OwnerQuotes::publicPdf/$1');
    $routes->post('q/(:segment)/accept', 'OwnerQuotes::publicAccept/$1');
    $routes->post('quotes/(:num)/invoice', 'OwnerSales::fromQuote/$1');
    $routes->get('invoices', 'OwnerSales::index');
    $routes->get('invoices/(:num)', 'OwnerSales::show/$1');
    $routes->get('invoices/(:num)/pdf', 'OwnerSales::pdf/$1');
    $routes->post('invoices/(:num)/receive', 'OwnerSales::receive/$1');
    $routes->post('invoices/(:num)/email', 'OwnerSales::email/$1');
    $routes->post('invoices/(:num)/cancel', 'OwnerSales::cancel/$1');
    $routes->get('inv/(:segment)', 'OwnerSales::publicPdf/$1');
    $routes->get('renewals', 'OwnerRenewals::index');
    $routes->post('companies/(:num)/payments', 'OwnerRenewals::pay/$1');
    $routes->post('companies/(:num)/remind', 'OwnerRenewals::remind/$1');
    $routes->get('payments/(:num)/invoice', 'OwnerRenewals::invoice/$1');
    $routes->get('i/(:num)/(:segment)', 'OwnerRenewals::publicInvoice/$1/$2');
    $routes->post('payments/(:num)/email', 'OwnerRenewals::emailInvoice/$1');
    $routes->post('payments/(:num)/delete', 'OwnerRenewals::deletePayment/$1');
    $routes->match(['GET', 'POST'], 'business', 'OwnerRenewals::business');
    $routes->match(['GET', 'POST'], 'trial', 'OwnerTrial::signup');
    $routes->match(['GET', 'POST'], 'trial/settings', 'OwnerTrial::settings');
    $routes->get('log', 'Owner::log');
    $routes->get('account', 'Owner::account');
    $routes->post('account', 'Owner::saveAccount');
});
$routes->get('saas/support/(:segment)', 'SaasSupport::login/$1');
$routes->get('branding/(:segment)', 'Admin\Settings::branding/$1');
// Install on phone (PWA): manifest and home-screen icons.
$routes->get('manifest.webmanifest', 'AppManifest::manifest');
// Sygma Field Android app (token login; GPS tracking with the screen locked)
$routes->post('api/field/login', 'FieldApp::login');
$routes->post('api/field/logout', 'FieldApp::logout');
$routes->get('api/field/status', 'FieldApp::status');
$routes->post('api/field/start', 'FieldApp::start');
$routes->post('api/field/points', 'FieldApp::points');
$routes->post('api/field/end', 'FieldApp::end');
$routes->post('api/field/pick', 'FieldApp::pick');
$routes->get('field-app', 'AppManifest::fieldApp');
$routes->get('field-app/download', 'AppManifest::fieldAppDownload');
$routes->get('app-icon/(:segment)', 'AppManifest::icon/$1');
// Quotation link sent to the customer (no login; long random token).
$routes->get('quote/(:segment)', 'PublicQuote::show/$1');
// Customer's 3D roof design link (no login; long random token; ends on its date).
$routes->get('design/(:segment)', 'PublicDesign::show/$1');
$routes->get('design/(:segment)/yield', 'PublicDesign::yield/$1');
$routes->get('design/(:segment)/photo/(:num)', 'PublicDesign::photo/$1/$2');
// Customer's project status page (no login; long random token).
$routes->get('track/(:segment)', 'PublicStatus::show/$1');
$routes->post('track/(:segment)/complaint', 'PublicStatus::complaint/$1');
// IndiaMART Push API (IndiaMART posts each new enquiry here; secret token in the address).
$routes->post('indiamart/push/(:segment)', 'IndiaMartPush::receive/$1');
// Meta Lead Ads and Google Ads lead-form webhooks.
$routes->get('webhooks/meta', 'LeadWebhooks::metaVerify');
$routes->post('webhooks/meta', 'LeadWebhooks::meta');
$routes->post('webhooks/google', 'LeadWebhooks::google');
$routes->post('webhooks/website', 'LeadWebhooks::website');

// Admin area: every route here requires login. Module permissions are checked
// inside each controller (see AdminController::requirePermission).
$routes->group('admin', ['filter' => 'session', 'namespace' => 'App\Controllers\Admin'], static function ($routes) {
    $routes->get('/', 'Dashboard::index', ['as' => 'admin.dashboard']);
    $routes->get('tasks', 'Tasks::index');
    $routes->get('notifications', 'Notifications::index');
    $routes->get('notifications/poll', 'Notifications::poll');
    $routes->get('notifications/(:num)', 'Notifications::open/$1');
    $routes->post('notifications/read-all', 'Notifications::readAll');
    $routes->post('notifications/push-subscribe', 'Notifications::pushSubscribe');
    $routes->post('notifications/push-unsubscribe', 'Notifications::pushUnsubscribe');
    $routes->post('notifications/push-test', 'Notifications::pushTest');
    $routes->get('profile', 'Profile::index');
    $routes->post('profile', 'Profile::update');
    $routes->get('files/(:num)', 'Files::show/$1');
    $routes->post('files/(:num)/delete', 'Files::delete/$1');

    // Administration
    $routes->get('users', 'Users::index');
    $routes->get('users/new', 'Users::form');
    $routes->get('users/(:num)/edit', 'Users::form/$1');
    $routes->post('users/save', 'Users::save');
    $routes->post('users/save/(:num)', 'Users::save/$1');
    $routes->post('users/(:num)/toggle', 'Users::toggle/$1');
    $routes->get('roles', 'Roles::index');
    $routes->post('roles', 'Roles::save');
    $routes->post('roles/reset', 'Roles::reset');
    $routes->get('settings', 'Settings::index');
    $routes->get('meta/connect', 'MetaConnect::connect');
    $routes->post('meta/(:num)/disconnect', 'MetaConnect::disconnect/$1');
    $routes->post('settings', 'Settings::save');
    $routes->post('settings/test-email', 'Settings::testEmail');
    $routes->get('settings/quote-sample/(:segment)', 'Settings::quoteSample/$1');
    $routes->get('message-log', 'MessageLog::index');
    $routes->get('user-log', 'UserLog::index');
    $routes->get('maintenance', 'Maintenance::index');
    $routes->post('maintenance/migrate', 'Maintenance::migrate');
    $routes->post('demo-data/reset', 'Maintenance::resetDemo');
    $routes->get('plan', 'Plan::index');
    $routes->get('features', 'Features::index');
    $routes->post('features', 'Features::save');
    $routes->post('indiamart/pull', 'IndiaMartAdmin::pull');

    // User manual (every logged-in user).
    $routes->get('manual', 'Manual::index');
    $routes->get('manual/(:segment)', 'Manual::index/$1');

    // Bulk upload (Excel / CSV) for items, customers, suppliers, income / expense heads.
    $routes->get('import/(:segment)', 'Import::form/$1');
    $routes->post('import/(:segment)', 'Import::upload/$1');

    // Simple masters (list / add / edit) share one controller pattern.
    foreach (['items' => 'Items', 'locations' => 'Locations', 'suppliers' => 'Suppliers',
        'installation-types' => 'InstallationTypes', 'item-categories' => 'ItemCategories',
        'amc-plans' => 'AmcPlans', 'whatsapp-templates' => 'WhatsappTemplates', 'document-types' => 'DocumentTypes',
        'income-heads' => 'IncomeHeads', 'expense-heads' => 'ExpenseHeads', 'bank-accounts' => 'BankAccounts'] as $uri => $ctl) {
        $routes->get($uri, "{$ctl}::index");
        $routes->get("{$uri}/new", "{$ctl}::form");
        $routes->get("{$uri}/(:num)/edit", "{$ctl}::form/$1");
        $routes->post("{$uri}/save", "{$ctl}::save");
        $routes->post("{$uri}/save/(:num)", "{$ctl}::save/$1");
    }

    // Marketing
    $routes->get('leads', 'Leads::index');
    $routes->get('leads/new', 'Leads::form');
    $routes->get('leads/team', 'Leads::team');
    $routes->get('leads/messages', 'LeadMessages::index');
    $routes->get('leads/messages/setup', 'LeadMessages::setup');
    $routes->post('leads/messages/toggle', 'LeadMessages::toggle');
    $routes->post('leads/messages/save', 'LeadMessages::save');
    $routes->post('leads/messages/save/(:num)', 'LeadMessages::save/$1');
    $routes->post('leads/messages/(:num)/delete', 'LeadMessages::delete/$1');
    $routes->get('leads/messages/(:num)/image', 'LeadMessages::image/$1');
    $routes->post('leads/messages/mark', 'LeadMessages::mark');
    $routes->post('leads/(:num)/messages-stop', 'LeadMessages::stop/$1');
    $routes->get('leads/(:num)/edit', 'Leads::form/$1');
    $routes->post('leads/save', 'Leads::save');
    $routes->post('leads/assign', 'Leads::assign');
    $routes->post('leads/save/(:num)', 'Leads::save/$1');
    $routes->get('leads/(:num)', 'Leads::show/$1');
    $routes->post('leads/(:num)/followup', 'Leads::followup/$1');
    $routes->post('leads/(:num)/convert', 'Leads::convert/$1');
    $routes->post('leads/(:num)/delete', 'Leads::delete/$1');
    $routes->get('customers', 'Customers::index');
    $routes->get('customers/new', 'Customers::form');
    $routes->get('customers/(:num)/edit', 'Customers::form/$1');
    $routes->post('customers/save', 'Customers::save');
    $routes->post('customers/save/(:num)', 'Customers::save/$1');
    $routes->get('customers/(:num)', 'Customers::show/$1');
    $routes->post('customers/(:num)/documents', 'Documents::upload/$1');
    $routes->post('leads/(:num)/documents', 'Documents::uploadLead/$1');
    $routes->post('leads/(:num)/payment-mode', 'Leads::paymentMode/$1');
    $routes->post('customers/(:num)/revert', 'Customers::revert/$1');
    $routes->post('customers/(:num)/start-project', 'Customers::startProject/$1');
    $routes->get('documents/(:num)', 'Documents::show/$1');
    $routes->post('documents/(:num)/delete', 'Documents::delete/$1');

    // Sales
    $routes->get('quotations', 'Quotations::index');
    $routes->get('designs', 'RoofDesigns::index');
    $routes->get('designs/new', 'RoofDesigns::create');
    $routes->get('designs/yield', 'RoofDesigns::yield');
    $routes->post('designs/save', 'RoofDesigns::save');
    $routes->post('designs/save/(:num)', 'RoofDesigns::save/$1');
    $routes->post('designs/photos', 'RoofDesigns::photoUpload');
    $routes->get('designs/photos/(:num)', 'RoofDesigns::photo/$1');
    $routes->post('designs/photos/(:num)/delete', 'RoofDesigns::photoDelete/$1');
    $routes->get('designs/(:num)', 'RoofDesigns::edit/$1');
    $routes->post('designs/(:num)/delete', 'RoofDesigns::delete/$1');
    $routes->post('designs/(:num)/share', 'RoofDesigns::share/$1');
    $routes->post('designs/(:num)/unshare', 'RoofDesigns::unshare/$1');
    $routes->get('designs/(:num)/snapshot', 'RoofDesigns::snapshot/$1');
    $routes->get('designs/(:num)/quotation', 'RoofDesigns::quotation/$1');
    $routes->get('quotations/quick', 'QuickQuotes::create');
    $routes->post('quotations/quick', 'QuickQuotes::store');
    $routes->post('quotations/quick/preview', 'QuickQuotes::preview');
    $routes->post('quotations/quick/templates', 'QuickQuotes::saveTemplate');
    $routes->post('quotations/quick/templates/(:num)/delete', 'QuickQuotes::deleteTemplate/$1');
    $routes->get('quotations/quick-settings', 'QuickQuotes::settings');
    $routes->post('quotations/quick-settings', 'QuickQuotes::saveSettings');
    $routes->get('quotations/team', 'QuickQuotes::team');
    $routes->get('quotations/(:num)/quick', 'QuickQuotes::edit/$1');
    $routes->post('quotations/(:num)/quick', 'QuickQuotes::update/$1');
    $routes->get('quotations/(:num)/agreement', 'QuoteAgreements::form/$1');
    $routes->post('quotations/(:num)/agreement', 'QuoteAgreements::save/$1');
    $routes->get('quotations/(:num)/agreement/pdf', 'QuoteAgreements::pdf/$1');
    $routes->get('quotations/new', 'Quotations::create');
    $routes->post('quotations', 'Quotations::store');
    $routes->get('quotations/(:num)', 'Quotations::show/$1');
    $routes->get('quotations/(:num)/edit', 'Quotations::edit/$1');
    $routes->post('quotations/(:num)/update', 'Quotations::update/$1');
    $routes->post('quotations/(:num)/delete', 'Quotations::delete/$1');
    $routes->post('quotations/(:num)/status', 'Quotations::status/$1');
    $routes->get('quotations/(:num)/pdf', 'Quotations::pdf/$1');
    $routes->get('quotations/(:num)/design', 'Quotations::design/$1');
    $routes->post('quotations/(:num)/email', 'Quotations::email/$1');
    $routes->get('quotations/(:num)/whatsapp', 'Quotations::whatsapp/$1');
    $routes->post('quotations/(:num)/convert', 'Quotations::convert/$1');
    // Payroll
    $routes->get('employees', 'Employees::index');
    $routes->get('employees/new', 'Employees::form');
    $routes->post('employees/save', 'Employees::save');
    $routes->get('employees/(:num)', 'Employees::show/$1');
    $routes->get('employees/(:num)/edit', 'Employees::form/$1');
    $routes->post('employees/(:num)/save', 'Employees::save/$1');
    $routes->post('employees/(:num)/delete', 'Employees::delete/$1');
    $routes->post('employees/(:num)/advance', 'Employees::advance/$1');
    $routes->post('employees/advances/(:num)/delete', 'Employees::deleteAdvance/$1');
    $routes->get('attendance', 'Attendance::index');
    $routes->post('attendance', 'Attendance::save');
    $routes->get('payroll', 'PayrollRuns::index');
    $routes->post('payroll/create', 'PayrollRuns::create');
    $routes->get('payroll/(:num)', 'PayrollRuns::show/$1');
    $routes->post('payroll/(:num)', 'PayrollRuns::update/$1');
    $routes->post('payroll/(:num)/recalc', 'PayrollRuns::recalc/$1');
    $routes->post('payroll/(:num)/approve', 'PayrollRuns::approve/$1');
    $routes->post('payroll/(:num)/unapprove', 'PayrollRuns::unapprove/$1');
    $routes->post('payroll/(:num)/pay', 'PayrollRuns::pay/$1');
    $routes->post('payroll/(:num)/unpay', 'PayrollRuns::unpay/$1');
    $routes->post('payroll/(:num)/delete', 'PayrollRuns::delete/$1');
    $routes->post('payroll/(:num)/email', 'PayrollRuns::email/$1');
    $routes->get('payroll/(:num)/payslips', 'PayrollRuns::payslip/$1');
    $routes->get('payroll/(:num)/payslip/(:num)', 'PayrollRuns::payslip/$1/$2');
    $routes->get('payroll/(:num)/export/(:segment)', 'PayrollRuns::export/$1/$2');
    $routes->get('my-payslips', 'PayrollRuns::mine');
    $routes->get('einvoice', 'EInvoices::index');
    $routes->post('einvoice/download', 'EInvoices::download');
    $routes->get('einvoice/(:num)/json', 'EInvoices::download/$1');
    $routes->post('einvoice/(:num)/irn', 'EInvoices::saveIrn/$1');
    $routes->post('ewaybill/(:num)/transport', 'EWayBills::saveTransport/$1');
    $routes->get('ewaybill/(:num)/json', 'EWayBills::download/$1');
    $routes->post('ewaybill/(:num)/no', 'EWayBills::saveNo/$1');
    $routes->get('proformas', 'Proformas::index');
    $routes->get('proformas/new', 'Proformas::create');
    $routes->post('proformas', 'Proformas::store');
    $routes->get('proformas/(:num)', 'Proformas::show/$1');
    $routes->get('proformas/(:num)/edit', 'Proformas::edit/$1');
    $routes->post('proformas/(:num)/update', 'Proformas::update/$1');
    $routes->get('proformas/(:num)/pdf', 'Proformas::pdf/$1');
    $routes->post('proformas/(:num)/email', 'Proformas::email/$1');
    $routes->post('proformas/(:num)/cancel', 'Proformas::cancel/$1');
    $routes->post('proformas/(:num)/delete', 'Proformas::delete/$1');
    $routes->post('proformas/(:num)/payments', 'Proformas::payment/$1');
    $routes->get('invoices', 'Invoices::index');
    $routes->get('invoices/new', 'Invoices::create');
    $routes->post('invoices', 'Invoices::store');
    $routes->get('invoices/(:num)', 'Invoices::show/$1');
    $routes->get('invoices/(:num)/pdf', 'Invoices::pdf/$1');
    $routes->post('invoices/(:num)/email', 'Invoices::email/$1');
    $routes->post('invoices/(:num)/cancel', 'Invoices::cancel/$1');
    $routes->get('invoices/(:num)/edit', 'Invoices::edit/$1');
    $routes->post('invoices/(:num)/update', 'Invoices::update/$1');
    $routes->post('invoices/(:num)/delete', 'Invoices::delete/$1');
    $routes->get('payments/(:num)/edit', 'Payments::edit/$1');
    $routes->post('payments/(:num)/update', 'Payments::update/$1');
    $routes->post('payments/(:num)/delete', 'Payments::delete/$1');
    $routes->post('customers/(:num)/delete', 'Customers::delete/$1');
    $routes->post('items/(:num)/delete', 'Items::delete/$1');
    $routes->post('projects/(:num)/delete', 'Projects::delete/$1');
    $routes->get('projects/(:num)/status-link/whatsapp', 'Projects::statusWhatsapp/$1');
    $routes->post('projects/(:num)/status-link/reset', 'Projects::statusReset/$1');
    $routes->post('invoices/(:num)/finance', 'Invoices::finance/$1');
    $routes->post('invoices/(:num)/format', 'Invoices::format/$1');
    $routes->post('invoices/(:num)/eb-charges', 'Invoices::ebCharges/$1');
    $routes->post('invoices/(:num)/tranches', 'Invoices::tranches/$1');
    $routes->get('payments', 'Payments::index');
    $routes->get('payments-due', 'PaymentsDue::index');
    $routes->get('map', 'FieldMaps::index');
    $routes->get('map/data', 'FieldMaps::data');
    $routes->get('map/missing', 'FieldMaps::missing');
    $routes->post('map/locate', 'FieldMaps::locate');
    $routes->get('map/route', 'FieldMaps::route');
    $routes->post('map/pick', 'FieldMaps::pick');
    $routes->get('checkins', 'FieldMaps::checkins');
    $routes->post('checkins', 'FieldMaps::checkin');
    $routes->post('checkins/(:num)/undo', 'FieldMaps::undo/$1');
    $routes->get('places', 'Places::index');
    $routes->post('places', 'Places::save');
    $routes->post('places/(:num)/delete', 'Places::delete/$1');
    $routes->get('track', 'Track::index');
    $routes->post('track/start', 'Track::start');
    $routes->post('track/points', 'Track::points');
    $routes->post('track/end', 'Track::end');
    $routes->get('track/team', 'Track::team');
    $routes->get('track/day', 'Track::day');
    $routes->post('track/settings', 'Track::settings');
    $routes->get('travel', 'Travel::index');
    $routes->post('travel/approve', 'Travel::approve');
    $routes->post('travel/rates', 'Travel::rates');
    $routes->post('travel/(:num)/paid', 'Travel::paid/$1');
    $routes->post('travel/(:num)/delete', 'Travel::delete/$1');
    $routes->get('whatsapp', 'WhatsappInbox::index');
    $routes->get('whatsapp/poll', 'WhatsappInbox::poll');
    $routes->get('whatsapp/media/(:num)', 'WhatsappInbox::media/$1');
    $routes->post('whatsapp/(:num)/send', 'WhatsappInbox::send/$1');
    $routes->post('whatsapp/connect', 'WhatsappInbox::connect');
    $routes->post('whatsapp/disconnect', 'WhatsappInbox::disconnect');
    $routes->post('payments-due/(:num)/remind', 'PaymentsDue::remind/$1');
    $routes->post('invoices/(:num)/payments', 'Payments::store/$1');
    $routes->get('payments/(:num)/receipt', 'Payments::receipt/$1');

    // Projects & workflow
    $routes->get('projects', 'Projects::index');
    $routes->get('projects/(:num)', 'Projects::show/$1');
    $routes->post('projects/(:num)/assign', 'Projects::assign/$1');
    $routes->post('projects/(:num)/stage/(:segment)', 'Projects::stage/$1/$2');
    $routes->post('projects/(:num)/upload', 'Projects::upload/$1');
    $routes->post('projects/(:num)/survey/reopen', 'Projects::reopenSurvey/$1');
    $routes->post('projects/(:num)/status', 'Projects::status/$1');
    $routes->match(['GET', 'POST'], 'projects/(:num)/completion', 'Projects::completion/$1');
    $routes->get('projects/(:num)/completion/pdf', 'Projects::completionPdf/$1');
    $routes->post('projects/(:num)/product-sale', 'Projects::productSale/$1');
    $routes->post('projects/(:num)/installation', 'Projects::installation/$1');

    // Dispatch
    $routes->get('dispatches', 'Dispatches::index');
    $routes->get('projects/(:num)/dispatch', 'Dispatches::create/$1');
    $routes->post('projects/(:num)/dispatch', 'Dispatches::store/$1');
    $routes->get('dispatches/(:num)', 'Dispatches::show/$1');
    $routes->get('dispatches/(:num)/print', 'Dispatches::printList/$1');
    $routes->get('dispatches/(:num)/delivery-note', 'Dispatches::deliveryNote/$1');
    $routes->post('dispatches/(:num)/dispatch', 'Dispatches::dispatch/$1');
    $routes->post('dispatches/(:num)/deliver', 'Dispatches::deliver/$1');
    $routes->post('dispatches/(:num)/delete', 'Dispatches::delete/$1');
    $routes->post('dispatches/(:num)/serials', 'Dispatches::serials/$1');

    // AMC
    $routes->get('amc', 'Amc::index');
    $routes->get('amc/contracts/(:num)', 'Amc::contract/$1');
    $routes->post('amc/visits/(:num)/assign', 'Amc::assign/$1');
    $routes->post('amc/visits/(:num)/complete', 'Amc::complete/$1');
    $routes->get('service', 'ServiceTickets::index');
    $routes->get('service/new', 'ServiceTickets::create');
    $routes->post('service', 'ServiceTickets::store');
    $routes->get('service/(:num)', 'ServiceTickets::show/$1');
    $routes->post('service/(:num)/assign', 'ServiceTickets::assign/$1');
    $routes->post('service/(:num)/update', 'ServiceTickets::update/$1');
    $routes->post('service/(:num)/resolve', 'ServiceTickets::resolve/$1');
    $routes->post('service/(:num)/close', 'ServiceTickets::close/$1');
    $routes->post('service/(:num)/delete', 'ServiceTickets::delete/$1');
    $routes->get('service/photo/(:num)', 'ServiceTickets::photo/$1');
    $routes->get('amc/visits/(:num)/photo', 'Amc::photo/$1');

    // Inventory
    $routes->get('stock', 'Stock::index');
    $routes->get('stock/item/(:num)', 'Stock::ledger/$1');
    $routes->get('stock/item/(:num)/lots', 'Stock::lots/$1');
    $routes->get('stock/lots', 'Stock::lotReport');
    $routes->post('stock/movements/(:num)/delete', 'Stock::deleteMovement/$1');
    $routes->get('stock/adjust', 'Stock::adjust');
    $routes->post('stock/adjust', 'Stock::saveAdjust');
    $routes->get('kits', 'Kits::index');
    $routes->get('kits/new', 'Kits::form');
    $routes->get('kits/(:num)/edit', 'Kits::form/$1');
    $routes->post('kits/save', 'Kits::save');
    $routes->post('kits/save/(:num)', 'Kits::save/$1');

    // Purchase
    foreach (['purchase-orders' => 'PurchaseOrders', 'purchases' => 'Purchases', 'purchase-returns' => 'PurchaseReturns'] as $uri => $ctl) {
        $routes->get($uri, "{$ctl}::index");
        $routes->get("{$uri}/new", "{$ctl}::create");
        $routes->post($uri, "{$ctl}::store");
        $routes->get("{$uri}/(:num)", "{$ctl}::show/$1");
        $routes->get("{$uri}/(:num)/pdf", "{$ctl}::pdf/$1");
        $routes->post("{$uri}/(:num)/delete", "{$ctl}::delete/$1");
    }
    $routes->post('purchase-orders/(:num)/cancel', 'PurchaseOrders::cancel/$1');

    // Accounts vouchers
    foreach (['incomes' => 'Incomes', 'expenses' => 'Expenses', 'supplier-payments' => 'SupplierPayments'] as $uri => $ctl) {
        $routes->get($uri, "{$ctl}::index");
        $routes->get("{$uri}/new", "{$ctl}::form");
        $routes->post($uri, "{$ctl}::store");
        $routes->get("{$uri}/(:num)/edit", "{$ctl}::form/$1");
        $routes->post("{$uri}/(:num)", "{$ctl}::update/$1");
        $routes->post("{$uri}/(:num)/delete", "{$ctl}::delete/$1");
    }

    // Voucher printing (Tally-style)
    $routes->get('vouchers/(:num)/print', 'VoucherPrint::show/$1');
    $routes->get('vouchers/print/(:segment)/(:num)', 'VoucherPrint::byRef/$1/$2');

    // Ledger accounts
    $routes->get('ledgers', 'Ledgers::index');
    $routes->post('ledgers', 'Ledgers::store');
    $routes->get('ledgers/(:num)', 'Ledgers::show/$1');
    $routes->get('accounts/day-book', 'Ledgers::dayBook');
    $routes->get('accounts/trial-balance', 'Ledgers::trialBalance');
    $routes->get('accounts/journal', 'Ledgers::journal');
    $routes->post('accounts/journal', 'Ledgers::storeJournal');
    $routes->post('accounts/journal/(:num)/delete', 'Ledgers::deleteJournal/$1');
    $routes->get('accounts/journal/(:num)/edit', 'Ledgers::journal/$1');
    $routes->post('accounts/journal/(:num)', 'Ledgers::updateJournal/$1');
    $routes->get('ledgers/(:num)/edit', 'Ledgers::edit/$1');
    $routes->post('ledgers/(:num)/edit', 'Ledgers::update/$1');

    // Reports & Tally
    $routes->get('reports/income-expense', 'Reports::incomeExpense');
    $routes->get('reports/usage', 'Reports::usage');
    $routes->get('reports/suppliers', 'Reports::suppliers');
    $routes->get('reports/suppliers/(:num)', 'Reports::supplierLedger/$1');
    $routes->get('reports/projects', 'Reports::projects');
    $routes->get('reports/sources', 'Reports::sources');
    $routes->get('reports/project-profit', 'Reports::projectProfit');
    $routes->get('reports/subsidy', 'Reports::subsidy');
    $routes->get('reports/finance', 'Reports::finance');
    $routes->get('accounts/profit-loss', 'Reports::profitLoss');
    $routes->get('tally', 'Tally::index');
});
