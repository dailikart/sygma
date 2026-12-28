<?php

namespace App\Controllers;

use App\Libraries\LeadInbox;
use App\Libraries\MetaConnect;
use App\Libraries\OwnerLeads as L;
use App\Libraries\Saas;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Owner panel → Leads: solar companies who want Sygma Solar Suite.
 * Meta Lead Ads (webhook), website demo form and typed-in leads; demo, quotation,
 * follow-ups and notes; a won lead becomes a company in one click.
 */
class OwnerLeads extends Owner
{
    public function index()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $g     = $this->request->getGet();
        $stage = (string) ($g['stage'] ?? 'open');
        $b     = Saas::db()->table(L::T_LEADS);
        if ($stage === 'open') {
            $b->whereNotIn('stage', ['won', 'lost']);
        } elseif ($stage === 'due') {
            $b->whereNotIn('stage', ['won', 'lost'])->where('next_followup <=', date('Y-m-d'));
        } elseif ($stage === 'today') {
            $b->where('created_at >=', date('Y-m-d 00:00:00'));
        } elseif (isset(L::STAGES[$stage])) {
            $b->where('stage', $stage);
        }
        if (! empty($g['source']) && isset(L::SOURCES[$g['source']])) {
            $b->where('source', $g['source']);
        }
        if (($q = trim((string) ($g['q'] ?? ''))) !== '') {
            $b->groupStart()->like('name', $q)->orLike('company_name', $q)->orLike('phone', $q)->orLike('email', $q)->orLike('city', $q)->groupEnd();
        }
        $leads = $b->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')->limit(500)->get()->getResultArray(); // last received first

        $qs = [];
        if ($leads) {
            foreach (Saas::db()->table(\App\Libraries\OwnerBilling::T_QUOTES)->select('lead_id, status, total, quote_no')->whereIn('lead_id', array_column($leads, 'id'))->orderBy('id')->get()->getResultArray() as $r) {
                $qs[$r['lead_id']] = $r; // latest quotation of each lead
            }
        }
        return $this->page('owner/leads/index', ['leads' => $leads, 'qs' => $qs, 'last' => L::lastContacts(array_column($leads, 'id')), 'counts' => L::counts(), 'stage' => $stage, 'q' => $q, 'source' => (string) ($g['source'] ?? ''), 'title' => 'Leads']);
    }

    /** For the live alert in the owner panel: leads newer than ?after=<id>. */
    public function poll()
    {
        if (! session()->get('owner_id') || ! Saas::enabled() || ! Saas::isOwnerRequest()) {
            return $this->response->setStatusCode(401)->setJSON(['error' => 'sign in']);
        }
        $after = (int) $this->request->getGet('after');
        $db    = Saas::db();
        $max   = (int) ($db->table(L::T_LEADS)->selectMax('id', 'm')->get()->getRow()->m ?? 0);
        $new   = $after > 0 ? $db->table(L::T_LEADS)->select('id, name, phone, company_name, source')->where('id >', $after)->orderBy('id')->limit(10)->get()->getResultArray() : [];
        foreach ($new as &$n) {
            $n['source'] = L::SOURCES[$n['source']] ?? $n['source'];
            $n['url']    = site_url('owner/leads/' . $n['id']);
        }

        return $this->response->setJSON(['latest' => $max, 'new' => $new, 'due' => L::counts()['due']]);
    }

    public function create()
    {
        if ($r = $this->guard()) {
            return $r;
        }

        return $this->page('owner/leads/new', ['title' => 'New lead']);
    }

    public function store()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $p = $this->request->getPost();
        if (trim((string) ($p['name'] ?? '')) === '' && trim((string) ($p['company_name'] ?? '')) === '') {
            return redirect()->back()->withInput()->with('error', 'Enter the contact name or the company name.');
        }
        [$how, $id] = L::add((string) ($p['source'] ?? 'other'), null, $p, (int) $this->me['id']);

        return redirect()->to(site_url('owner/leads/' . $id))->with('message', $how === 'merged' ? 'This phone / email is already an open lead; the enquiry was added to it.' : 'Lead added.');
    }

    public function show($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $lead  = $this->lead($id);
        $notes = Saas::db()->table(L::T_NOTES . ' n')->select('n.*, o.name owner_name')->join(Saas::T_OWNERS . ' o', 'o.id = n.owner_id', 'left')
            ->where('n.lead_id', $lead['id'])->orderBy('n.created_at', 'DESC')->orderBy('n.id', 'DESC')->get()->getResultArray();

        return $this->page('owner/leads/show', ['l' => $lead, 'notes' => $notes, 'company' => $lead['company_id'] ? Saas::find((int) $lead['company_id']) : null, 'quotes' => Saas::db()->table(\App\Libraries\OwnerBilling::T_QUOTES)->where('lead_id', $lead['id'])->orderBy('id', 'DESC')->get()->getResultArray(), 'title' => $lead['name']]);
    }

    /** Contact details, stage, follow-up date, demo and quotation, in one form. */
    public function update($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $l   = $this->lead($id);
        $p   = $this->request->getPost();
        $now = date('Y-m-d H:i:s');
        $d   = ['updated_at' => $now];
        foreach (['name' => 150, 'company_name' => 150, 'email' => 150, 'city' => 80, 'state' => 60, 'campaign' => 190, 'interest' => 255, 'quote_plan' => 100, 'lost_reason' => 255] as $k => $max) {
            if (array_key_exists($k, $p)) {
                $d[$k] = trim((string) $p[$k]) === '' ? null : mb_substr(trim((string) $p[$k]), 0, $max);
            }
        }
        if (array_key_exists('phone', $p)) {
            $d['phone'] = LeadInbox::phone((string) $p['phone']) ?: null;
        }
        foreach (['next_followup', 'quote_valid_until'] as $k) {
            if (array_key_exists($k, $p)) {
                $d[$k] = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $p[$k]) ? $p[$k] : null;
            }
        }
        if (array_key_exists('demo_at', $p)) {
            $d['demo_at'] = ($t = strtotime((string) $p['demo_at'])) ? date('Y-m-d H:i:s', $t) : null;
        }
        if (array_key_exists('quote_amount', $p)) {
            $d['quote_amount'] = is_numeric($p['quote_amount']) ? round((float) $p['quote_amount'], 2) : null;
        }
        if (array_key_exists('quote_users', $p)) {
            $d['quote_users'] = (int) $p['quote_users'] > 0 ? (int) $p['quote_users'] : null;
        }
        if (array_key_exists('quote_note', $p)) {
            $d['quote_note'] = trim((string) $p['quote_note']) ?: null;
        }
        if (array_key_exists('notes', $p)) {
            $d['notes'] = trim((string) $p['notes']) ?: null;
        }
        if (array_key_exists('name', $d) && $d['name'] === null) {
            unset($d['name']); // the name may not be blanked
        }

        $log   = [];
        $stage = (string) ($p['stage'] ?? $l['stage']);
        if (! isset(L::STAGES[$stage])) {
            $stage = $l['stage'];
        }
        if ($stage === 'won' && ! $l['company_id']) {
            $stage = $l['stage']; // "won" is set when the company is created
            $log[] = 'To mark as won, use "Create company".';
        }
        if ($stage === 'lost' && empty($d['lost_reason'] ?? $l['lost_reason'])) {
            return redirect()->back()->withInput()->with('error', 'Give the reason the lead was lost.');
        }
        if ($stage !== $l['stage']) {
            $d['stage'] = $stage;
            if ($stage === 'demo_given' && ! $l['demo_given_at']) {
                $d['demo_given_at'] = $now;
            }
            if ($stage === 'quotation_sent' && ! $l['quote_sent_at']) {
                $d['quote_sent_at'] = $now;
            }
            if ($stage === 'lost') {
                $d['next_followup'] = null;
            }
            L::note((int) $l['id'], 'stage', L::STAGES[$l['stage']][0] . ' → ' . L::STAGES[$stage][0] . ($stage === 'lost' ? ': ' . ($d['lost_reason'] ?? $l['lost_reason']) : ''), (int) $this->me['id']);
        }
        if (($d['demo_at'] ?? $l['demo_at']) !== $l['demo_at'] && ! empty($d['demo_at'])) {
            L::note((int) $l['id'], 'demo', 'Demo fixed for ' . date('d M Y, h:i A', strtotime($d['demo_at'])), (int) $this->me['id']);
            if ($l['stage'] === 'new' || $l['stage'] === 'contacted') {
                $d['stage'] ??= 'demo_scheduled';
            }
            $d['next_followup'] ??= substr($d['demo_at'], 0, 10);
        }
        if (isset($d['quote_amount']) && (float) $d['quote_amount'] !== (float) $l['quote_amount']) {
            L::note((int) $l['id'], 'quote', 'Quotation: ' . ($d['quote_plan'] ?? $l['quote_plan'] ?? 'plan') . ' – ₹' . number_format((float) $d['quote_amount'], 2)
                . (! empty($d['quote_users'] ?? $l['quote_users']) ? ' for ' . ($d['quote_users'] ?? $l['quote_users']) . ' users' : ''), (int) $this->me['id']);
        }
        Saas::db()->table(L::T_LEADS)->where('id', $l['id'])->update($d);

        return redirect()->to(site_url('owner/leads/' . $l['id']))->with('message', trim('Saved. ' . implode(' ', $log)));
    }

    public function note($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $l    = $this->lead($id);
        $text = trim((string) $this->request->getPost('text'));
        $kind = in_array($this->request->getPost('kind'), [...L::CONTACT_KINDS, 'note'], true) ? $this->request->getPost('kind') : 'note';
        $up   = ['updated_at' => date('Y-m-d H:i:s')];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->request->getPost('next_followup'))) {
            $up['next_followup'] = $this->request->getPost('next_followup');
        }
        // When the contact happened: today by default, an earlier day if it is entered late (never a future day).
        $on = (string) $this->request->getPost('contacted_on');
        $on = preg_match('/^\d{4}-\d{2}-\d{2}$/', $on) && $on < date('Y-m-d') && strtotime($on) ? $on : date('Y-m-d');
        if ($text === '' && count($up) === 1) {
            return redirect()->back()->with('error', 'Write what was discussed.');
        }
        if ($text !== '') {
            $how = ['call' => 'Called', 'whatsapp' => 'WhatsApp', 'email' => 'Emailed', 'meeting' => 'Met', 'note' => 'Note'][$kind];
            $msg = ($on < date('Y-m-d') ? $how . ' on ' . date('d M Y', strtotime($on)) . ': ' : '') . $text
                . (isset($up['next_followup']) ? "\nNext follow-up: " . date('d M Y', strtotime($up['next_followup'])) : '');
            L::note((int) $l['id'], $kind, $msg, (int) $this->me['id'], $on < date('Y-m-d') ? $on . ' ' . date('H:i:s') : null);
        }
        if ($l['stage'] === 'new' && in_array($kind, L::CONTACT_KINDS, true)) {
            $up['stage'] = 'contacted';
            L::note((int) $l['id'], 'stage', 'New → Contacted', (int) $this->me['id']);
        }
        Saas::db()->table(L::T_LEADS)->where('id', $l['id'])->update($up);

        return redirect()->to(site_url('owner/leads/' . $l['id']))->with('message', 'Follow-up saved.');
    }

    /** Sends the demo details (the free-trial thank-you message) on WhatsApp and records it in the history. */
    public function demoDetails($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $l   = $this->lead($id);
        $msg   = \App\Controllers\OwnerTrial::thanks((string) ($l['company_name'] ?? ''), (string) $l['name']);
        $email = $this->request->getPost('via') === 'email';
        if ($email) {
            if (! filter_var((string) $l['email'], FILTER_VALIDATE_EMAIL)) {
                return redirect()->to(site_url('owner/leads/' . $l['id']))->with('error', 'This lead has no valid email address.');
            }
            $sent = \App\Libraries\OwnerBilling::mail((string) $l['email'], 'Sygma Solar Suite – demo login', $msg);
            if (! $sent['ok']) {
                return redirect()->to(site_url('owner/leads/' . $l['id']))->with('error', 'Email not sent: ' . ($sent['error'] ?? 'mail error'));
            }
            L::note((int) $l['id'], 'email', "Demo details emailed to {$l['email']}:\n\n" . $msg, (int) $this->me['id']);
        } else {
            L::note((int) $l['id'], 'whatsapp', "Demo details sent on WhatsApp:\n\n" . $msg, (int) $this->me['id']);
        }
        $up = ['updated_at' => date('Y-m-d H:i:s')];
        if ($l['stage'] === 'new') {
            $up['stage'] = 'contacted';
            L::note((int) $l['id'], 'stage', 'New → Contacted', (int) $this->me['id']);
        }
        Saas::db()->table(L::T_LEADS)->where('id', $l['id'])->update($up);
        if ($email) {
            return redirect()->to(site_url('owner/leads/' . $l['id']))->with('message', 'Demo details emailed to ' . $l['email'] . '.');
        }
        $phone = preg_replace('/\D/', '', (string) $l['phone']);

        return redirect()->to('https://wa.me/' . (strlen($phone) === 10 ? '91' . $phone : $phone) . '?text=' . rawurlencode($msg));
    }

    public function delete($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $l = $this->lead($id);
        if ($l['company_id']) {
            return redirect()->back()->with('error', 'This lead became a company; it is kept.');
        }
        Saas::db()->table(L::T_NOTES)->where('lead_id', $l['id'])->delete();
        Saas::db()->table(L::T_LEADS)->where('id', $l['id'])->delete();
        Saas::log('lead_deleted', null, $l['name'] . ' ' . $l['phone'], (int) $this->me['id']);

        return redirect()->to(site_url('owner/leads'))->with('message', 'Lead deleted.');
    }

    /** Meta ads + website form setup. */
    public function settings()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        if ($this->request->getMethod() === 'POST') {
            $p = $this->request->getPost();
            L::set('metaGraphUrl', trim((string) ($p['metaGraphUrl'] ?? '')) ?: 'https://graph.facebook.com/v27.0');
            L::set('metaAppId', preg_replace('/\D/', '', (string) ($p['metaAppId'] ?? '')));
            L::set('metaConfigId', preg_replace('/\D/', '', (string) ($p['metaConfigId'] ?? '')));
            foreach (['metaAppSecret', 'metaPageToken', 'metaSystemToken'] as $k) {
                if (trim((string) ($p[$k] ?? '')) !== '') {
                    L::set($k, trim((string) $p[$k]));
                }
                if (! empty($p['clear_' . $k])) {
                    L::set($k, '');
                }
            }
            if (! empty($p['new_verify'])) {
                L::set('metaVerifyToken', '');
            }
            Saas::log('leads_settings', null, 'Meta ads setup saved', (int) $this->me['id']);

            return redirect()->to(site_url('owner/leads/settings'))->with('message', 'Saved.');
        }

        return $this->page('owner/leads/settings', [
            'title'    => 'Meta ads setup',
            'hook'     => site_url('owner/webhooks/meta'),
            'verify'   => L::secret('metaVerifyToken'),
            'hasSecret' => L::get('metaAppSecret') !== '',
            'hasToken' => L::get('metaPageToken') !== '',
            'ownPages' => MetaConnect::forCompany(null),
            'tokenBad' => str_contains(L::get('metaPullLast'), 'token not accepted') || (bool) preg_match('/could not read the answers|add the Page access token/', (string) ((json_decode(L::get('metaHookLog', '[]'), true) ?: [[]])[0]['what'] ?? '')),
            'hasSystem' => L::get('metaSystemToken') !== '',
            'numbers'  => \App\Libraries\Saas::db()->table(\App\Libraries\WaCloud::T_NUMBERS . ' n')->select('n.*, c.name company')->join(\App\Libraries\Saas::T_COMPANIES . ' c', 'c.id = n.company_id', 'left')->get()->getResultArray(),
            'graph'    => L::get('metaGraphUrl', 'https://graph.facebook.com/v27.0'),
            'appId'    => L::get('metaAppId'),
            'configId' => L::get('metaConfigId'),
            'redirect' => MetaConnect::callbackUrl(),
            'pages'    => MetaConnect::all(),
            'hookLog'  => json_decode(L::get('metaHookLog', '[]'), true) ?: [],
            'ready'    => MetaConnect::ready(),
            'msg'      => $this->request->getGet('meta_connected') ? 'Connected: ' . $this->request->getGet('meta_connected') : null,
            'err'      => $this->request->getGet('meta_error'),
        ]);
    }

    /** "Fetch leads from Meta": leads of the last 30 days that did not arrive by themselves. */
    public function metaPull()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $r   = L::pullMeta(30);
        $msg = $r['pages'] ? 'Checked ' . implode(', ', $r['pages']) . ': ' . $r['forms'] . ' lead form(s), ' . $r['added'] . ' new lead(s) added, ' . ($r['filled'] ? $r['filled'] . ' earlier lead(s) filled in with name and phone, ' : '') . $r['skipped'] . ' already here.' : '';
        L::set('metaPullLast', date('Y-m-d H:i:s') . ' · ' . trim($msg . ' ' . implode(' ', $r['errors'])));
        if ($r['added'] || $r['filled']) {
            Saas::log('leads_meta', null, $r['added'] . ' lead(s) fetched from Meta, ' . $r['filled'] . ' filled in', (int) $this->me['id']);
        }

        return redirect()->to(site_url('owner/leads/settings'))->with($r['errors'] ? 'error' : 'message', trim($msg . ' ' . implode(' ', $r['errors'])) ?: 'Nothing found.');
    }

    // ---- Meta Lead Ads webhook (no owner login; Meta signs each call) --------

    public function metaVerify()
    {
        $this->hookReady();
        $g = $this->request->getGet();
        $mode  = (string) ($g['hub_mode'] ?? $g['hub.mode'] ?? '');
        $token = (string) ($g['hub_verify_token'] ?? $g['hub.verify_token'] ?? '');
        $want  = L::get('metaVerifyToken');
        if ($mode === 'subscribe' && $want !== '' && hash_equals($want, $token)) {
            $this->hookNote(['Meta checked the Callback URL and Verify token: OK']);

            return $this->response->setContentType('text/plain')->setBody((string) ($g['hub_challenge'] ?? $g['hub.challenge'] ?? ''));
        }

        if ($mode === 'subscribe') {
            $this->hookNote(['Meta checked the Callback URL, but the Verify token did not match: copy it again from this page']);
        }

        return $this->response->setStatusCode(403)->setBody('Forbidden');
    }

    public function meta()
    {
        $this->hookReady();
        $raw    = (string) $this->request->getBody();
        $secret = L::get('metaAppSecret');
        $sig    = (string) $this->request->getHeaderLine('X-Hub-Signature-256');
        if ($secret === '' || ! hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $sig)) {
            $this->hookNote([$secret === '' ? 'Rejected: the App secret is not saved here' : 'Rejected: the signature does not match the saved App secret (copy it again from App settings → Basic)']);

            return $this->response->setStatusCode(403)->setBody('Bad signature');
        }
        $data  = json_decode($raw, true);
        $added = 0;
        $notes = [];
        foreach ((array) ($data['entry'] ?? []) as $entry) {
            // Messenger (object "page", entry id = Page) / Instagram (object "instagram", entry id = IG account)
            if (! empty($entry['messaging'])) {
                $ig   = ($data['object'] ?? '') === 'instagram';
                $page = $ig ? MetaConnect::byIgOrRefresh((string) ($entry['id'] ?? '')) : MetaConnect::byPage((string) ($entry['id'] ?? ''));
                $notes[] = ($ig ? 'Instagram' : 'Messenger') . ' message → ' . ($page && $page['company_id'] && Saas::find((int) $page['company_id']) ? (string) Saas::find((int) $page['company_id'])['name'] : ($ig ? 'ignored (Instagram account ' . ($entry['id'] ?? '?') . ' is not linked to any connected Page: in Meta Business Suite link the Instagram account to the Page, then Connect Facebook again)' : 'ignored (page ' . ($entry['id'] ?? '?') . ' is not connected to a company)'));
                if ($page && $page['company_id'] && ($company = Saas::find((int) $page['company_id']))) {
                    $tok = MetaConnect::token($page);
                    foreach ((array) $entry['messaging'] as $ev) {
                        try {
                            Saas::within($company, static fn () => \App\Libraries\DmInbox::handle((array) $ev, $ig ? 'instagram' : 'messenger', (string) $page['page_id'], $tok));
                        } catch (\Throwable $e) {
                            log_message('error', 'Meta message for ' . $company['code'] . ': ' . $e->getMessage());
                            $notes[] = '… error while handling it: ' . mb_substr($e->getMessage(), 0, 200);
                        }
                    }
                }
            }
            foreach ((array) ($entry['changes'] ?? []) as $ch) {
                if (($ch['field'] ?? '') === 'messages') {
                    // WhatsApp Cloud API → the company that owns the number
                    $num = \App\Libraries\WaCloud::byPhoneId((string) ($ch['value']['metadata']['phone_number_id'] ?? ''));
                    $notes[] = 'WhatsApp → ' . ($num && $num['company_id'] && Saas::find((int) $num['company_id']) ? (string) Saas::find((int) $num['company_id'])['name'] : 'ignored (number not connected)');
                    if ($num && $num['company_id'] && ($company = Saas::find((int) $num['company_id']))) {
                        try {
                            Saas::within($company, static fn () => \App\Libraries\WaInbox::handle((array) $ch['value'], $num));
                        } catch (\Throwable $e) {
                            log_message('error', 'WhatsApp for ' . $company['code'] . ': ' . $e->getMessage());
                        }
                    }

                    continue;
                }
                if (($ch['field'] ?? '') !== 'leadgen' || empty($ch['value']['leadgen_id'])) {
                    $notes[] = 'Field "' . ($ch['field'] ?? '?') . '" ignored';

                    continue;
                }
                $lid  = (string) $ch['value']['leadgen_id'];
                $page = MetaConnect::byPage((string) ($ch['value']['page_id'] ?? ''));
                if ($page && $page['company_id'] && ($company = Saas::find((int) $page['company_id']))) {
                    // a client company's Page → that company's Leads
                    $tok = MetaConnect::token($page);
                    $f   = LeadInbox::metaLead($lid, $tok, MetaConnect::graph());
                    try {
                        $how = '';
                        Saas::within($company, static function () use ($lid, $f, &$how): void {
                            $how = LeadInbox::add('Facebook / Instagram', 'FB-' . $lid, $f);
                            LeadInbox::notify();
                        });
                        $bad = str_starts_with((string) ($f['note'] ?? ''), 'Details could not be read') ? $f['note'] : null;
                        MetaConnect::noteLead($page, $bad);
                        $notes[] = 'Lead from ' . $page['page_name'] . ' → ' . $company['name'] . ' (' . $how . ')' . ($bad ? ': ' . $bad : '');
                    } catch (\Throwable $e) {
                        log_message('error', 'Meta lead for ' . $company['code'] . ': ' . $e->getMessage());
                        MetaConnect::noteLead($page, $e->getMessage());
                        $notes[] = 'Lead from ' . $page['page_name'] . ' → ' . $company['name'] . ' failed: ' . $e->getMessage();
                    }

                    continue;
                }
                $f = $page ? L::metaLead($lid, MetaConnect::token($page)) : L::metaLead($lid);
                [$how] = L::add('meta', 'meta:' . $lid, $f);
                $added += $how === 'added' ? 1 : 0;
                $nt  = (string) ($f['note'] ?? '');
                $bad = str_contains($nt, 'could not read the answers') || str_contains($nt, 'add the Page access token') ? ': ' . $nt : '';
                $notes[] = 'Lead from ' . ($page ? $page['page_name'] : 'page ' . ($ch['value']['page_id'] ?? '?')) . ' → your Leads (' . $how . ')' . $bad;
                if ($page) {
                    MetaConnect::noteLead($page, null);
                }
            }
        }
        if ($added) {
            Saas::log('leads_meta', null, $added . ' lead(s) from Meta ads');
        }
        $this->hookNote($notes ?: ['Nothing to do (' . (($data['object'] ?? '') ?: 'empty message') . ')']);

        return $this->response->setJSON(['ok' => true, 'added' => $added]);
    }

    /** Keeps the last 10 calls from Meta for the setup page, so "0 leads" has a reason next to it. */
    private function hookNote(array $lines): void
    {
        try {
            $old = json_decode(L::get('metaHookLog', '[]'), true) ?: [];
            array_unshift($old, ['at' => date('Y-m-d H:i:s'), 'what' => mb_substr(implode('; ', $lines), 0, 400)]);
            L::set('metaHookLog', json_encode(array_slice($old, 0, 10)));
        } catch (\Throwable $e) {
            log_message('error', 'Meta hook note: ' . $e->getMessage());
        }
    }

    private function hookReady(): void
    {
        if (! Saas::enabled() || ! Saas::isOwnerRequest()) {
            throw PageNotFoundException::forPageNotFound();
        }
        Saas::install();
    }

    private function lead($id): array
    {
        $l = Saas::db()->table(L::T_LEADS)->where('id', (int) $id)->get()->getRowArray();
        if (! $l) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $l;
    }
}
