<?php
/**
 * Sidebar menu. Each entry shows only when the user has one of its permissions.
 * [label, url, icon, permissions (any), children]
 */
$menu = [
    ['Dashboard', 'admin', 'bi-speedometer2', []],
    ['My Tasks', 'admin/tasks', 'bi-list-check', []],
    ['Marketing', null, 'bi-megaphone', ['leads.view', 'leads.manage', 'quotations.view', 'quotations.manage', 'designs.view', 'designs.manage'], [
        ['Lead Follow-up Report', 'admin/leads/team', ['leads.manage']],
        ['Leads', 'admin/leads', ['leads.view']],
        ['3D Roof Designs', 'admin/designs', ['designs.view', 'designs.manage']],
        ['Quick Quote', 'admin/quotations/quick', ['quotations.manage']],
        ['Quotations', 'admin/quotations', ['quotations.view', 'quotations.manage']],
        ['Chat Inbox', 'admin/whatsapp', ['leads.view']],
        ['Lead Messages to Send', 'admin/leads/messages', ['leads.view']],
    ]],
    ['Sales', null, 'bi-receipt', ['customers.view', 'invoices.view', 'payments.manage', 'quotations.view', 'quotations.manage'], [
        ['Customers', 'admin/customers', ['customers.view']],
        ['Proforma Invoices', 'admin/proformas', ['invoices.view']],
        ['Invoices', 'admin/invoices', ['invoices.view']],
        ['GST e-Invoice', 'admin/einvoice', ['invoices.view']],
        ['Payments', 'admin/payments', ['invoices.view', 'payments.manage']],
        ['Payments Due', 'admin/payments-due', ['invoices.view', 'payments.manage']],
        ['Sales Team Progress', 'admin/quotations/team', ['quotations.view', 'quotations.manage']],
    ]],
    ['Projects', 'admin/projects', 'bi-kanban', ['projects.view', 'survey.update', 'dispatch.manage', 'delivery.update', 'installation.update', 'eb.update', 'subsidy.update']],
    ['Dispatch', 'admin/dispatches', 'bi-truck', ['dispatch.manage', 'delivery.update']],
    ['Map & Routes', null, 'bi-geo-alt', ['map.view', 'map.all'], [
        ['My Day (start / end)', 'admin/track', ['map.view', 'map.all']],
        ["Today's Visits", 'admin/map/route', ['map.view', 'map.all']],
        ['My Team (travel today)', 'admin/track/team', ['map.all']],
        ['Travel Report', 'admin/track/day', ['map.all']],
        ['Travel allowance', 'admin/travel', ['map.view', 'map.all']],
        ['Map', 'admin/map', ['map.all']],
        ['Places', 'admin/places', ['map.all']],
    ]],
    ['AMC / Service', null, 'bi-wrench-adjustable', ['amc.view', 'amc.manage', 'customers.manage'], [
        ['Complaints', 'admin/service', ['amc.view', 'amc.manage', 'customers.manage']],
        ['Service Visits', 'admin/amc', ['amc.view', 'amc.manage']],
        ['AMC Plans', 'admin/amc-plans', ['amc.manage']],
    ]],
    ['Inventory', null, 'bi-box-seam', ['inventory.view', 'inventory.manage'], [
        ['Stock Balance', 'admin/stock', ['inventory.view']],
        ['Items', 'admin/items', ['inventory.view']],
        ['Item Groups / Kits (kW)', 'admin/kits', ['inventory.manage']],
        ['Installation Types', 'admin/installation-types', ['inventory.manage']],
        ['Item Categories', 'admin/item-categories', ['inventory.manage']],
        ['Stock Adjustment', 'admin/stock/adjust', ['inventory.manage']],
        ['Locations', 'admin/locations', ['inventory.manage']],
    ]],
    ['Purchase', null, 'bi-cart', ['purchases.view', 'suppliers.manage'], [
        ['Suppliers', 'admin/suppliers', ['suppliers.manage']],
        ['Purchase Orders', 'admin/purchase-orders', ['purchases.view']],
        ['Purchases', 'admin/purchases', ['purchases.view']],
        ['Purchase Returns', 'admin/purchase-returns', ['purchases.view']],
    ]],
    ['Payroll', null, 'bi-person-vcard', ['payroll.view', 'payroll.manage'], [
        ['Employees', 'admin/employees', ['payroll.view', 'payroll.manage']],
        ['Attendance', 'admin/attendance', ['payroll.view', 'payroll.manage']],
        ['Salary Runs', 'admin/payroll', ['payroll.view', 'payroll.manage']],
    ]],
    ['Accounts', null, 'bi-cash-coin', ['accounts.view'], [
        ['Income', 'admin/incomes', ['accounts.view']],
        ['Expenses', 'admin/expenses', ['accounts.view']],
        ['Supplier Payments', 'admin/supplier-payments', ['accounts.view']],
        ['Journal / Contra', 'admin/accounts/journal', ['accounts.manage']],
        ['Day Book', 'admin/accounts/day-book', ['accounts.view']],
        ['Ledgers', 'admin/ledgers', ['accounts.view']],
        ['Trial Balance', 'admin/accounts/trial-balance', ['accounts.view']],
        ['Profit & Loss', 'admin/accounts/profit-loss', ['accounts.view']],
        ['Income Heads', 'admin/income-heads', ['accounts.manage']],
        ['Expense Heads', 'admin/expense-heads', ['accounts.manage']],
        ['Bank / Cash Accounts', 'admin/bank-accounts', ['accounts.manage']],
    ]],
    ['Reports', null, 'bi-bar-chart', ['reports.view', 'tally.export'], [
        ['Lead Sources & Ads', 'admin/reports/sources', ['reports.view']],
        ['Income vs Expense', 'admin/reports/income-expense', ['reports.view']],
        ['Inventory Usage (B2B/B2C)', 'admin/reports/usage', ['reports.view']],
        ['Supplier Summary', 'admin/reports/suppliers', ['reports.view']],
        ['Project Status', 'admin/reports/projects', ['reports.view']],
        ['Project Profit', 'admin/reports/project-profit', ['reports.view']],
        ['Subsidy Status', 'admin/reports/subsidy', ['reports.view']],
        ['Customers: Cash / Loan', 'admin/reports/finance', ['reports.view']],
        ['Profit & Loss', 'admin/accounts/profit-loss', ['reports.view']],
        ['Tally Export', 'admin/tally', ['tally.export']],
    ]],
    ['Administration', null, 'bi-shield-lock', ['users.manage', 'roles.manage', 'settings.manage'], [
        ['Users', 'admin/users', ['users.manage']],
        ['User Log', 'admin/user-log', ['users.manage']],
        ['Roles & Access', 'admin/roles', ['roles.manage']],
        ['Settings', 'admin/settings', ['settings.manage']],
        ['Quick Quote Prices', 'admin/quotations/quick-settings', ['settings.manage']],
        ['Document Types', 'admin/document-types', ['settings.manage']],
        ['WhatsApp Templates', 'admin/whatsapp-templates', ['settings.manage']],
        ['Message Log', 'admin/message-log', ['settings.manage']],
        ['Database Updates', 'admin/maintenance', ['settings.manage']],
        ['Modules & Options', 'admin/features', ['settings.manage']],
        ['Your Plan', 'admin/plan', ['settings.manage']],
    ]],
    ['User Manual', 'admin/manual', 'bi-book', []],
];

$allowed = static function (array $perms, ?string $url = null): bool {
    if ($url !== null && \App\Libraries\Features::blockedBy($url) !== null) {
        return false; // module / option switched off for this company
    }
    if ($url === 'admin/features' && ! \App\Libraries\Features::manageable()) {
        return false;
    }
    if ($url === 'admin/plan' && ! \App\Libraries\Saas::enabled()) {
        return false;
    }
    if ($perms === []) {
        return true;
    }
    foreach ($perms as $p) {
        if (can($p)) {
            return true;
        }
    }

    return false;
};
// Multi-company: admins also see what their plan does not include, with a lock (opens Your Plan).
$showLocked = \App\Libraries\Saas::enabled() && can('settings.manage');
$lockedKey  = static fn (?string $url): ?string => $showLocked && $url !== null ? \App\Libraries\Features::blockedKey($url) : null;
$lockLink   = static fn (string $key): string => site_url('admin/plan?f=' . rawurlencode($key));
$current = trim(uri_string(), '/');
$isActive = static fn (string $url) => $current === $url || ($url !== 'admin' && $url !== 'admin/track' && str_starts_with($current . '/', $url . '/'));
?>
<ul class="nav flex-column sidebar-nav">
<?php foreach ($menu as $i => $m): ?>
    <?php if (empty($m[4]) && ! $allowed($m[3], $m[1]) && ($lk = $lockedKey($m[1]))): ?>
        <li class="nav-item"><a class="nav-link text-muted" href="<?= $lockLink($lk) ?>" title="Not in your plan"><i class="bi <?= $m[2] ?>"></i> <?= esc($m[0]) ?> <i class="bi bi-lock-fill small ms-auto"></i></a></li>
        <?php continue; ?>
    <?php endif ?>
    <?php if (! empty($m[4]) && ! $allowed($m[3], $m[1]) && $showLocked) { $m[3] = []; } // group: decided by its children below ?>
    <?php if (! $allowed($m[3], $m[1])) continue; ?>
    <?php if (empty($m[4])): ?>
        <li class="nav-item">
            <a class="nav-link <?= $isActive($m[1]) ? 'active' : '' ?>" href="<?= site_url($m[1]) ?>"><i class="bi <?= $m[2] ?>"></i> <?= esc($m[0]) ?></a>
        </li>
    <?php else: ?>
        <?php
        $children = array_filter($m[4], static fn ($c) => $allowed($c[2], $c[1]) || $lockedKey($c[1]) !== null);
        if ($children === []) continue;
        $open = (bool) array_filter($children, static fn ($c) => $isActive($c[1]));
        ?>
        <li class="nav-item">
            <a class="nav-link <?= $open ? '' : 'collapsed' ?>" data-bs-toggle="collapse" href="#menu<?= $i ?>" role="button" aria-expanded="<?= $open ? 'true' : 'false' ?>">
                <i class="bi <?= $m[2] ?>"></i> <?= esc($m[0]) ?> <i class="bi bi-chevron-down ms-auto small chev"></i>
            </a>
            <div class="collapse <?= $open ? 'show' : '' ?>" id="menu<?= $i ?>">
                <ul class="nav flex-column ms-4">
                    <?php foreach ($children as $c): ?>
                        <?php if (! $allowed($c[2], $c[1]) && ($lk = $lockedKey($c[1]))): ?>
                            <li class="nav-item"><a class="nav-link py-1 text-muted" href="<?= $lockLink($lk) ?>" title="Not in your plan"><?= esc($c[0]) ?> <i class="bi bi-lock-fill small"></i></a></li>
                        <?php else: ?>
                        <li class="nav-item"><a class="nav-link py-1 <?= $isActive($c[1]) ? 'active' : '' ?>" href="<?= site_url($c[1]) ?>"><?= esc($c[0]) ?></a></li>
                        <?php endif ?>
                    <?php endforeach ?>
                </ul>
            </div>
        </li>
    <?php endif ?>
<?php endforeach ?>
</ul>
