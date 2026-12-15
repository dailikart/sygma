<?php

namespace App\Controllers;

use App\Libraries\Features;
use App\Libraries\OwnerBilling;
use App\Libraries\OwnerLeads;
use App\Libraries\Saas;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Owner control panel (multi-company mode, owner address only):
 * companies, modules, plan / expiry / suspend, database updates, support login.
 * Owner logins are separate from company logins (table saas_owners).
 */
class Owner extends BaseController
{
    protected $helpers = ['form', 'url', 'app', 'setting'];

    protected ?array $me = null;

    // ---- login ---------------------------------------------------------------

    public function login()
    {
        $this->ready();
        if ($this->owner()) {
            return redirect()->to(site_url('owner'));
        }

        return view('owner/login', ['error' => session()->getFlashdata('error')]);
    }

    public function doLogin()
    {
        $this->ready();
        $db    = Saas::db();
        $ip    = $this->request->getIPAddress();
        $email = strtolower(trim((string) $this->request->getPost('email')));
        $pass  = (string) $this->request->getPost('password');
        $fails = $db->table(Saas::T_LOG)->where(['action' => 'owner_login_failed', 'ip' => $ip])->where('created_at >', date('Y-m-d H:i:s', time() - 900))->countAllResults();
        if ($fails >= 5) {
            return redirect()->to(site_url('owner/login'))->with('error', 'Too many wrong attempts. Try again in 15 minutes.');
        }
        // First sign-in: the owner from .env is created (saas.ownerEmail with saas.ownerPasswordHash
        // written by the setup page, or a plain saas.ownerPassword typed by hand).
        if (! $db->table(Saas::T_OWNERS)->countAllResults()) {
            $envEmail = strtolower(trim((string) env('saas.ownerEmail', '')));
            $envPass  = (string) env('saas.ownerPassword', '');
            $envHash  = (string) env('saas.ownerPasswordHash', '');
            $ok       = $envEmail !== '' && hash_equals($envEmail, $email)
                && (($envHash !== '' && password_verify($pass, $envHash)) || (strlen($envPass) >= 10 && hash_equals($envPass, $pass)));
            if ($ok) {
                $db->table(Saas::T_OWNERS)->insert(['name' => (string) (env('saas.ownerName') ?: 'Owner'), 'email' => $envEmail,
                    'password_hash' => $envHash !== '' ? $envHash : password_hash($envPass, PASSWORD_DEFAULT), 'created_at' => date('Y-m-d H:i:s')]);
            }
        }
        $row = $db->table(Saas::T_OWNERS)->where('email', $email)->get()->getRowArray();
        if (! $row || ! password_verify($pass, $row['password_hash'])) {
            Saas::log('owner_login_failed', null, $email, 0);

            return redirect()->to(site_url('owner/login'))->with('error', 'Wrong email or password.');
        }
        session()->regenerate(true);
        session()->set('owner_id', (int) $row['id']);
        $db->table(Saas::T_OWNERS)->where('id', $row['id'])->update(['last_login_at' => date('Y-m-d H:i:s')]);
        Saas::log('owner_login', null, $email, (int) $row['id']);

        return redirect()->to(site_url('owner'));
    }

    public function logout()
    {
        session()->remove('owner_id');
        session()->regenerate(true);

        return redirect()->to(site_url('owner/login'));
    }

    // ---- dashboard -----------------------------------------------------------

    public function index()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        try {
            OwnerBilling::runReminders(); // once a day, on the first visit (the saas:remind cron does the same)
        } catch (\Throwable $e) {
            log_message('error', 'Renewal reminders: ' . $e->getMessage());
        }
        $list   = Saas::companies();
        $today  = date('Y-m-d');
        $soon   = date('Y-m-d', strtotime('+15 days'));
        $counts = ['all' => count($list), 'active' => 0, 'trial' => 0, 'suspended' => 0, 'expired' => 0, 'expiring' => 0, 'setup' => 0];
        foreach ($list as &$c) {
            $c['state_label'] = self::stateOf($c);
            $counts[$c['state_label']] = ($counts[$c['state_label']] ?? 0) + 1;
            if ($c['expires_on'] && $c['expires_on'] >= $today && $c['expires_on'] <= $soon) {
                $counts['expiring']++;
            }
        }
        unset($c);
        $q = strtolower(trim((string) $this->request->getGet('q')));
        if ($q !== '') {
            $list = array_values(array_filter($list, static fn ($c) => str_contains(strtolower($c['name'] . ' ' . $c['code'] . ' ' . $c['domain'] . ' ' . $c['phone'] . ' ' . $c['email']), $q)));
        }
        $f = (string) $this->request->getGet('show');
        if ($f !== '' && $f !== 'all') {
            $list = array_values(array_filter($list, static fn ($c) => $f === 'expiring'
                ? ($c['expires_on'] && $c['expires_on'] >= $today && $c['expires_on'] <= $soon) : $c['state_label'] === $f));
        }

        return $this->page('owner/index', ['companies' => $list, 'counts' => $counts, 'q' => $q, 'show' => $f]);
    }

    // ---- companies -----------------------------------------------------------

    public function create()
    {
        if ($r = $this->guard()) {
            return $r;
        }

        $prefill = [];
        if ($leadId = (int) $this->request->getGet('lead')) {
            $l = Saas::db()->table(OwnerLeads::T_LEADS)->where('id', $leadId)->get()->getRowArray();
            if ($l && ! $l['company_id']) {
                $code    = substr(preg_replace('/[^a-z0-9]/', '', strtolower((string) ($l['company_name'] ?: $l['name']))), 0, 12);
                $code    = preg_match('/^[a-z]/', $code) ? $code : 'c' . substr($code, 0, 11);
                $base    = (string) env('saas.baseDomain', '');
                $prefill = ['lead_id' => $l['id'], 'name' => $l['company_name'] ?: $l['name'], 'code' => $code, 'domain' => $base !== '' && strlen($code) > 1 ? $code . '.' . $base : '',
                    'contact_name' => $l['name'], 'phone' => $l['phone'], 'email' => $l['email'], 'plan' => $l['quote_plan'], 'max_users' => $l['quote_users'],
                    'notes' => trim('From lead #' . $l['id'] . ($l['quote_amount'] !== null ? ' – quoted ₹' . number_format((float) $l['quote_amount'], 2) : '') . ($l['quote_note'] ? "\n" . $l['quote_note'] : ''))];
                $qt = Saas::db()->table(OwnerBilling::T_QUOTES)->where('lead_id', $l['id'])->orderBy("status = 'accepted'", 'DESC', false)->orderBy('id', 'DESC')->get()->getRowArray();
                if ($qt) {
                    $prefill = array_merge($prefill, ['plan' => $qt['plan'] ?: $prefill['plan'], 'max_users' => $qt['users'] ?: $prefill['max_users'],
                        'yearly_fee' => (float) $qt['yearly_fee'] > 0 ? $qt['yearly_fee'] : null, 'gstin' => $qt['to_gstin'], 'expires_on' => date('Y-m-d', strtotime('+1 year -1 day')),
                        'email' => $prefill['email'] ?: $qt['to_email']]);
                    $prefill['notes'] = 'From lead #' . $l['id'] . ', quotation ' . $qt['quote_no'] . ' (' . $qt['status'] . '): setup ₹' . number_format((float) $qt['setup_fee'], 2) . ', yearly ₹' . number_format((float) $qt['yearly_fee'], 2) . ' + GST';
                }
                if ($l['state']) {
                    $prefill['state'] = $l['state'];
                }
                if ($l['source'] === 'trial' && ! $qt) {
                    $tp      = OwnerTrial::plan();
                    $prefill = array_merge($prefill, ['status' => 'trial', 'plan' => $tp['title'], 'max_users' => OwnerTrial::users(),
                        'expires_on' => date('Y-m-d', strtotime('+' . OwnerTrial::days() . ' days'))]);
                    if (preg_match('/address wanted: ([a-z][a-z0-9]{1,11})/', (string) $l['notes'], $m) && ! Saas::findByCode($m[1])) {
                        $prefill['code']   = $m[1];
                        $prefill['domain'] = $base !== '' ? $m[1] . '.' . $base : '';
                    }
                }
            }
        }

        return $this->page('owner/form', ['c' => null, 'prefill' => $prefill, 'catalogue' => Features::config()->catalogue, 'off' => [], 'base' => (string) env('saas.baseDomain', '')]);
    }

    public function store()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $p = $this->request->getPost();
        @set_time_limit(300);
        try {
            $c = Saas::createCompany($p + ['off' => $this->offFromPost($p)]);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        if (($leadId = (int) ($p['lead_id'] ?? 0)) && ($l = Saas::db()->table(OwnerLeads::T_LEADS)->where('id', $leadId)->get()->getRowArray()) && ! $l['company_id']) {
            Saas::db()->table(OwnerLeads::T_LEADS)->where('id', $leadId)->update(['stage' => 'won', 'company_id' => $c['id'], 'next_followup' => null, 'updated_at' => date('Y-m-d H:i:s')]);
            OwnerLeads::note($leadId, 'company', 'Won – company created: ' . $c['name'] . ' (' . $c['domain'] . ')', (int) $this->me['id']);
            \App\Libraries\OwnerInvoices::linkCompany($leadId, (int) $c['id']);
        }

        $sent = '';
        if (! empty($p['send_welcome'])) {
            [$subj, $body] = OwnerBilling::welcomeText($c, (string) $p['admin_email'], (string) $p['admin_password']);
            $to  = array_unique(array_filter([strtolower((string) $p['admin_email']), strtolower((string) $c['email'])], static fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
            $res = ['ok' => false, 'error' => 'no email'];
            foreach ($to as $e) {
                $res = OwnerBilling::mail($e, $subj, $body);
            }
            Saas::log('welcome_email', (int) $c['id'], ($res['ok'] ? 'sent to ' : 'failed: ' . ($res['error'] ?? '') . ' – ') . implode(', ', $to));
            $sent = $res['ok'] ? ' Login details emailed to ' . implode(', ', $to) . '.' : ' The login email could not be sent (' . ($res['error'] ?? '') . ').';
        }

        return redirect()->to(site_url('owner/companies/' . $c['id']))->with('message', "{$c['name']} is ready. Give the client the address https://{$c['domain']}/ and the Super Admin login ({$p['admin_email']})." . $sent);
    }

    public function show($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $c = $this->company($id);
        $info = ['off' => [], 'usage' => [], 'pending' => null, 'admin' => null, 'error' => null];
        try {
            $info = Saas::within($c, static function (): array {
                $admin = null;
                if ($uid = Saas::firstAdminId()) {
                    $admin = db_connect()->table('auth_identities')->select('secret')->where(['user_id' => $uid, 'type' => 'email_password'])->get()->getRow()->secret ?? null;
                }

                return ['off' => (array) setting('Features.off'), 'usage' => Saas::usage(), 'pending' => Saas::pendingMigrations(), 'admin' => $admin, 'error' => null,
                    'logins' => db_connect()->table('auth_identities i')->select('i.secret AS email, GROUP_CONCAT(g.group) AS roles', false)->join('auth_groups_users g', 'g.user_id = i.user_id', 'left')
                        ->where('i.type', 'email_password')->groupBy('i.secret')->orderBy('i.user_id')->get()->getResultArray()];
            });
        } catch (\Throwable $e) {
            $info['error'] = $e->getMessage();
        }
        $info['reachable'] = self::resolves($c['domain']);
        $log = Saas::db()->table(Saas::T_LOG . ' l')->select('l.*, o.name AS owner')->join(Saas::T_OWNERS . ' o', 'o.id = l.owner_id', 'left')
            ->where('l.company_id', $c['id'])->orderBy('l.id', 'DESC')->limit(30)->get()->getResultArray();

        $payments = Saas::db()->table(OwnerBilling::T_PAYMENTS)->where('company_id', $c['id'])->where('invoice_id', null)->orderBy('id', 'DESC')->get()->getResultArray();
        $invoices = Saas::db()->table(\App\Libraries\OwnerInvoices::T)->where('company_id', $c['id'])->orderBy('id', 'DESC')->get()->getResultArray();

        return $this->page('owner/form', ['c' => $c, 'catalogue' => Features::config()->catalogue, 'base' => (string) env('saas.baseDomain', ''), 'log' => $log,
            'payments' => $payments, 'invoices' => $invoices, 'biz' => OwnerBilling::biz()] + $info);
    }

    public function update($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $c   = $this->company($id);
        $p   = $this->request->getPost();
        $alt = Saas::cleanHost($p['alt_domain'] ?? '');
        $dom = Saas::cleanHost($p['domain'] ?? '') ?? $c['domain'];
        foreach (array_filter([$dom, $alt]) as $h) {
            $other = Saas::findByHost($h);
            if (($other && (int) $other['id'] !== (int) $c['id']) || in_array($h, Saas::ownerHosts(), true)) {
                return redirect()->back()->withInput()->with('error', "The address {$h} is used by another company.");
            }
        }
        $status = in_array($p['status'] ?? '', ['active', 'trial', 'suspended'], true) ? $p['status'] : $c['status'];
        $row    = [
            'name' => trim((string) ($p['name'] ?? '')) ?: $c['name'], 'domain' => $dom, 'alt_domain' => $alt, 'status' => $status,
            'plan' => ($p['plan'] ?? '') ?: null, 'max_users' => ($p['max_users'] ?? '') !== '' ? max(1, (int) $p['max_users']) : null,
            'expires_on' => ($p['expires_on'] ?? '') ?: null, 'suspend_note' => ($p['suspend_note'] ?? '') ?: null,
            'contact_name' => ($p['contact_name'] ?? '') ?: null, 'phone' => ($p['phone'] ?? '') ?: null, 'email' => ($p['email'] ?? '') ?: null,
            'gstin' => strtoupper(trim((string) ($p['gstin'] ?? ''))) ?: null, 'state' => ($p['state'] ?? '') ?: null, 'notes' => ($p['notes'] ?? '') ?: null,
            'is_demo' => empty($p['is_demo']) ? 0 : 1,
            'yearly_fee' => is_numeric($p['yearly_fee'] ?? null) ? round((float) $p['yearly_fee'], 2) : null,
            'billing_months' => in_array($bm = (int) ($p['billing_months'] ?? 12), [1, 3, 6, 12, 24, 36], true) ? $bm : 12,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        Saas::db()->table(Saas::T_COMPANIES)->where('id', $c['id'])->update($row);
        $off    = $this->offFromPost($p);
        $before = Saas::within($c, static function () use ($off): array {
            $old = (array) setting('Features.off');
            Features::save($off);

            return $old;
        });
        $changes = [];
        foreach (['status', 'plan', 'max_users', 'expires_on', 'domain', 'alt_domain', 'yearly_fee'] as $k) {
            if ((string) $c[$k] !== (string) $row[$k]) {
                $changes[] = "{$k}: " . ($c[$k] ?: '–') . ' → ' . ($row[$k] ?: '–');
            }
        }
        $title = static fn ($k) => Features::title($k);
        if ($added = array_diff($off, $before)) {
            $changes[] = 'switched off: ' . implode(', ', array_map($title, $added));
        }
        if ($removed = array_diff($before, $off)) {
            $changes[] = 'switched on: ' . implode(', ', array_map($title, $removed));
        }
        if ($row['is_demo'] && empty($c['is_demo'])) {
            try {
                Saas::resetDemo(Saas::find((int) $c['id']));
                $changes[] = 'marked as demo company: sample data loaded';
            } catch (\Throwable $e) {
                return redirect()->to(site_url('owner/companies/' . $c['id']))->with('error', 'Saved, but the sample data could not be loaded: ' . $e->getMessage());
            }
        } elseif (! $row['is_demo'] && ! empty($c['is_demo'])) {
            $changes[] = 'no longer a demo company (no more nightly reset)';
        }
        Saas::log('company_updated', (int) $c['id'], $changes ? implode('; ', $changes) : 'details saved');

        return redirect()->to(site_url('owner/companies/' . $c['id']))->with('message', 'Saved.');
    }

    public function migrate($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $c = $this->company($id);
        @set_time_limit(300);
        try {
            $n = Saas::within($c, static fn () => Saas::runMigrations());
        } catch (\Throwable $e) {
            return redirect()->to(site_url('owner/companies/' . $c['id']))->with('error', 'Update failed: ' . $e->getMessage());
        }
        if ($c['status'] === 'setup') {
            Saas::db()->table(Saas::T_COMPANIES)->where('id', $c['id'])->update(['status' => 'active']);
        }
        Saas::log('migrate', (int) $c['id'], "{$n} update(s)");

        return redirect()->to(site_url('owner/companies/' . $c['id']))->with('message', $n ? "{$n} database update(s) applied." : 'Database already up to date.');
    }

    public function migrateAll()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        @set_time_limit(0);
        $ok = $fail = $applied = 0;
        $errors = [];
        foreach (Saas::companies() as $c) {
            try {
                $n = Saas::within($c, static fn () => Saas::runMigrations());
                $applied += $n;
                $ok++;
                if ($n) {
                    Saas::log('migrate', (int) $c['id'], "{$n} update(s) (all companies)");
                }
            } catch (\Throwable $e) {
                $fail++;
                $errors[] = $c['code'] . ': ' . $e->getMessage();
            }
        }

        return redirect()->to(site_url('owner'))->with($fail ? 'error' : 'message', "Database updates: {$ok} companies up to date ({$applied} updates applied)" . ($fail ? "; {$fail} failed: " . implode(' | ', $errors) : '.'));
    }

    public function admin($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $c     = $this->company($id);
        $email = strtolower(trim((string) $this->request->getPost('admin_email')));
        $pass  = (string) $this->request->getPost('admin_password');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
            return redirect()->to(site_url('owner/companies/' . $c['id']))->with('error', 'Enter a valid email and a password of at least 8 characters.');
        }
        try {
            Saas::within($c, static fn () => Saas::setAdmin($email, $pass));
        } catch (\Throwable $e) {
            return redirect()->to(site_url('owner/companies/' . $c['id']))->with('error', $e->getMessage());
        }
        Saas::log('admin_reset', (int) $c['id'], "Super Admin login set to {$email}");
        $sent = '';
        if ($this->request->getPost('send_login')) {
            [$subj, $body] = OwnerBilling::welcomeText($c, $email, $pass);
            $res  = OwnerBilling::mail($email, $subj, $body);
            $sent = $res['ok'] ? " Emailed to {$email}." : ' Not emailed: ' . $res['error'];
            Saas::log('welcome_email', (int) $c['id'], ($res['ok'] ? 'sent to ' : 'failed – ') . $email);
        }

        return redirect()->to(site_url('owner/companies/' . $c['id']))->with('message', "Super Admin login is now {$email} with the new password." . $sent);
    }

    public function support($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $c = $this->company($id);
        if ($c['status'] === 'suspended') {
            return redirect()->to(site_url('owner/companies/' . $c['id']))->with('error', 'The company is suspended. Make it active first.');
        }

        return redirect()->to($this->companyUrl($c, 'saas/support/' . Saas::supportToken($c, (int) $this->me['id'])));
    }

    /** Demo company: load the sample data again now. */
    public function demoReset($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $c = $this->company($id);
        try {
            Saas::resetDemo($c);
        } catch (\Throwable $e) {
            return redirect()->to(site_url('owner/companies/' . $c['id']))->with('error', 'Reset failed: ' . $e->getMessage());
        }

        return redirect()->to(site_url('owner/companies/' . $c['id']))->with('message', 'Demo data reset: sample data loaded with today\'s dates.');
    }

    public function delete($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $c = $this->company($id);
        if (strtolower(trim((string) $this->request->getPost('confirm'))) !== $c['code']) {
            return redirect()->to(site_url('owner/companies/' . $c['id']))->with('error', 'Type the company code exactly to delete it.');
        }
        if ($c['status'] !== 'suspended') {
            return redirect()->to(site_url('owner/companies/' . $c['id']))->with('error', 'Suspend the company first, then delete it.');
        }
        Saas::dropCompany($c);

        return redirect()->to(site_url('owner'))->with('message', "{$c['name']} and all its data were deleted.");
    }

    public function log()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $rows = Saas::db()->table(Saas::T_LOG . ' l')->select('l.*, o.name AS owner, c.name AS company, c.code')
            ->join(Saas::T_OWNERS . ' o', 'o.id = l.owner_id', 'left')->join(Saas::T_COMPANIES . ' c', 'c.id = l.company_id', 'left')
            ->orderBy('l.id', 'DESC')->limit(300)->get()->getResultArray();

        return $this->page('owner/log', ['rows' => $rows]);
    }

    public function account()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $owners = Saas::db()->table(Saas::T_OWNERS)->select('id, name, email, last_login_at')->orderBy('id')->get()->getResultArray();

        return $this->page('owner/account', ['owners' => $owners]);
    }

    public function saveAccount()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $p  = $this->request->getPost();
        $db = Saas::db();
        if (($p['action'] ?? '') === 'add') {
            $email = strtolower(trim((string) ($p['email'] ?? '')));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) ($p['password'] ?? '')) < 10) {
                return redirect()->to(site_url('owner/account'))->with('error', 'Enter an email and a password of at least 10 characters.');
            }
            if ($db->table(Saas::T_OWNERS)->where('email', $email)->countAllResults()) {
                return redirect()->to(site_url('owner/account'))->with('error', 'That email is already an owner login.');
            }
            $db->table(Saas::T_OWNERS)->insert(['name' => trim((string) ($p['name'] ?? '')) ?: 'Owner', 'email' => $email, 'password_hash' => password_hash((string) $p['password'], PASSWORD_DEFAULT), 'created_at' => date('Y-m-d H:i:s')]);
            Saas::log('owner_added', null, $email);

            return redirect()->to(site_url('owner/account'))->with('message', "Owner login {$email} added.");
        }
        if (! password_verify((string) ($p['current'] ?? ''), $this->me['password_hash'])) {
            return redirect()->to(site_url('owner/account'))->with('error', 'Your current password is wrong.');
        }
        if (strlen((string) ($p['new'] ?? '')) < 10 || ($p['new'] ?? '') !== ($p['confirm'] ?? '')) {
            return redirect()->to(site_url('owner/account'))->with('error', 'The new password needs at least 10 characters, typed the same twice.');
        }
        $db->table(Saas::T_OWNERS)->where('id', $this->me['id'])->update(['password_hash' => password_hash((string) $p['new'], PASSWORD_DEFAULT)]);
        Saas::log('owner_password', null, $this->me['email']);

        return redirect()->to(site_url('owner/account'))->with('message', 'Password changed.');
    }

    // ---- helpers -------------------------------------------------------------

    /** True when the address has a DNS record (i.e. the sub-domain exists in Hostinger / the wildcard covers it). */
    public static function resolves(string $host): bool
    {
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP)) {
            return true;
        }
        $r = @dns_get_record($host, DNS_A | DNS_AAAA | DNS_CNAME);

        return $r !== false ? $r !== [] : gethostbyname($host) !== $host;
    }

    /** active | trial | suspended | expired | setup */
    public static function stateOf(array $c): string
    {
        if (in_array($c['status'], ['suspended', 'setup'], true)) {
            return $c['status'];
        }
        if ($c['expires_on'] && $c['expires_on'] < date('Y-m-d')) {
            return 'expired';
        }

        return $c['status'] === 'trial' ? 'trial' : 'active';
    }

    /** Address of a page in the company's ERP (same scheme, port and path as this panel). */
    private function companyUrl(array $c, string $path): string
    {
        $uri  = $this->request->getUri();
        $port = $uri->getPort();
        $base = rtrim((string) parse_url(base_url(), PHP_URL_PATH), '/');

        return $uri->getScheme() . '://' . $c['domain'] . ($port && ! in_array($port, [80, 443], true) ? ':' . $port : '') . $base . '/' . ltrim($path, '/');
    }

    private function offFromPost(array $p): array
    {
        $on  = array_keys((array) ($p['on'] ?? []));
        $all = Features::all();
        // core modules are always on (their switch is not sent); their options can be off
        $can = array_filter(array_keys($all), static fn ($k) => str_contains($k, '.') || empty($all[$k]['core']));

        return array_values(array_diff($can, $on));
    }

    protected function company($id): array
    {
        $c = Saas::find((int) $id);
        if (! $c) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $c;
    }

    protected function ready(): void
    {
        if (! Saas::enabled() || ! Saas::isOwnerRequest()) {
            throw PageNotFoundException::forPageNotFound();
        }
        Saas::install();
    }

    protected function owner(): ?array
    {
        if ($this->me === null && ($id = (int) session()->get('owner_id'))) {
            $this->me = Saas::db()->table(Saas::T_OWNERS)->where('id', $id)->get()->getRowArray() ?: null;
        }

        return $this->me;
    }

    protected function guard()
    {
        $this->ready();
        if (! $this->owner()) {
            return redirect()->to(site_url('owner/login'));
        }

        return null;
    }

    protected function page(string $view, array $data)
    {
        return view($view, $data + ['me' => $this->me]);
    }
}
