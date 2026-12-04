<?php

namespace App\Controllers;

use App\Libraries\OwnerBilling as B;
use App\Libraries\OwnerLeads as L;
use App\Libraries\Pdf;
use App\Libraries\Saas;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Owner panel → quotations to leads (Sygma Solar Suite subscription offers):
 * form, PDF, customer link (view / download / accept), WhatsApp and email.
 */
class OwnerQuotes extends Owner
{
    public function index()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $list = Saas::db()->table(B::T_QUOTES)->orderBy('id', 'DESC')->limit(300)->get()->getResultArray();

        return $this->page('owner/quotes/index', ['quotes' => $list, 'title' => 'Quotations']);
    }

    public function create()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $b = B::biz();
        $q = ['id' => null, 'lead_id' => null, 'to_name' => '', 'to_company' => '', 'to_phone' => '', 'to_email' => '', 'to_address' => '', 'to_gstin' => '', 'to_state' => '',
            'plan' => 'Business', 'users' => 10, 'setup_fee' => '', 'yearly_fee' => '', 'items' => null, 'gst_rate' => $b['gstRate'],
            'valid_until' => date('Y-m-d', strtotime('+' . (int) $b['quoteValidDays'] . ' days')), 'modules' => 'Leads & follow-ups, Quick Quote, quotations, 3D roof design, projects (survey to subsidy), inventory & purchase, GST invoices & e-invoice file, payments, accounts, Tally export, AMC & service, payroll, customer status link, mobile app',
            'terms' => $b['quoteTerms']];
        if (($lid = (int) $this->request->getGet('lead')) && ($l = Saas::db()->table(L::T_LEADS)->where('id', $lid)->get()->getRowArray())) {
            $q = array_merge($q, ['lead_id' => $l['id'], 'to_name' => $l['name'], 'to_company' => $l['company_name'], 'to_phone' => $l['phone'], 'to_email' => $l['email'],
                'to_address' => trim(($l['city'] ?? '') . ($l['state'] ? ', ' . $l['state'] : ''), ', '), 'to_state' => $l['state'],
                'plan' => $l['quote_plan'] ?: 'Business', 'users' => $l['quote_users'] ?: 10]);
        }

        $leads = Saas::db()->table(L::T_LEADS)->select('id, name, company_name, phone')->where('company_id', null)->where('stage !=', 'lost')
            ->orderBy('updated_at', 'DESC')->limit(500)->get()->getResultArray();

        return $this->page('owner/quotes/form', ['q' => $q, 'leads' => $leads, 'title' => 'New quotation']);
    }

    public function store()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        try {
            $q = B::saveQuote($this->request->getPost(), null, (int) $this->me['id']);
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
        if ($q['lead_id']) {
            L::note((int) $q['lead_id'], 'quote', 'Quotation ' . $q['quote_no'] . ' made: ' . B::inr((float) $q['total']) . ' incl. GST', (int) $this->me['id']);
        }
        Saas::log('quote_created', null, $q['quote_no'] . ' for ' . $q['to_name']);

        return redirect()->to(site_url('owner/quotes/' . $q['id']))->with('message', 'Quotation ' . $q['quote_no'] . ' saved. Now send it by WhatsApp or email.');
    }

    public function show($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $q = $this->quote($id);

        return $this->page('owner/quotes/show', ['q' => $q, 'lines' => B::quoteLines($q), 'biz' => B::biz(), 'link' => $this->link($q), 'title' => $q['quote_no']]);
    }

    public function edit($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }

        return $this->page('owner/quotes/form', ['q' => $this->quote($id), 'title' => 'Change quotation']);
    }

    public function update($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $q = $this->quote($id);
        if ($q['status'] === 'accepted') {
            return redirect()->back()->with('error', 'An accepted quotation cannot be changed. Make a new one.');
        }
        try {
            $q = B::saveQuote($this->request->getPost(), $q, (int) $this->me['id']);
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->to(site_url('owner/quotes/' . $q['id']))->with('message', 'Saved. The customer link shows the new figures.');
    }

    public function pdf($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $q = $this->quote($id);
        Pdf::stream('pdf/owner_quote', ['q' => $q, 'lines' => B::quoteLines($q), 'biz' => B::biz(), 'link' => $this->link($q)], str_replace('/', '-', $q['quote_no']));
    }

    /** Marks as sent and opens WhatsApp with the message and link. */
    public function whatsapp($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $q = $this->quote($id);
        B::markSent($q, 'WhatsApp', (int) $this->me['id']);
        $phone = $q['to_phone'] ? (strlen($q['to_phone']) === 10 ? '91' . $q['to_phone'] : $q['to_phone']) : '';

        return redirect()->to('https://wa.me/' . $phone . '?text=' . rawurlencode(B::waText($q, $this->link($q))));
    }

    public function email($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $q  = $this->quote($id);
        $to = trim((string) ($this->request->getPost('to') ?: $q['to_email']));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->with('error', 'Enter the customer\'s email address.');
        }
        $b    = B::biz();
        $file = Pdf::toFile('pdf/owner_quote', ['q' => $q, 'lines' => B::quoteLines($q), 'biz' => $b, 'link' => $this->link($q)], str_replace('/', '-', $q['quote_no']));
        $res  = B::mail($to, 'Quotation ' . $q['quote_no'] . ' – Sygma Solar Suite', B::waText($q, $this->link($q)), [['path' => $file, 'name' => str_replace('/', '-', $q['quote_no']) . '.pdf']]);
        @unlink($file);
        if (! $res['ok']) {
            return redirect()->back()->with('error', 'Email not sent: ' . $res['error'] . ' (WhatsApp still works.)');
        }
        if ($to !== $q['to_email']) {
            Saas::db()->table(B::T_QUOTES)->where('id', $q['id'])->update(['to_email' => $to]);
        }
        B::markSent($q, 'email to ' . $to, (int) $this->me['id']);

        return redirect()->to(site_url('owner/quotes/' . $q['id']))->with('message', 'Emailed to ' . $to . ' with the PDF.');
    }

    /** Owner records the customer's answer (accepted on the phone / declined). */
    public function status($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $q  = $this->quote($id);
        $to = $this->request->getPost('status');
        if (! in_array($to, ['accepted', 'declined', 'sent'], true)) {
            return redirect()->back();
        }
        if ($to === 'sent') {
            B::markSent($q, 'hand (PDF / link shared by ' . $this->me['name'] . ')', (int) $this->me['id']);

            return redirect()->to(site_url('owner/quotes/' . $q['id']))->with('message', 'Marked as sent. The lead is now "Quotation sent", follow-up in 2 days.');
        }
        $this->setStatus($q, $to, 'marked by ' . $this->me['name'], (int) $this->me['id']);

        return redirect()->to(site_url('owner/quotes/' . $q['id']))->with('message', 'Quotation marked ' . $to . '.');
    }

    public function delete($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $q = $this->quote($id);
        if ($q['status'] !== 'draft') {
            return redirect()->back()->with('error', 'Only a draft (not yet sent) quotation can be deleted.');
        }
        Saas::db()->table(B::T_QUOTES)->where('id', $q['id'])->delete();

        return redirect()->to(site_url($q['lead_id'] ? 'owner/leads/' . $q['lead_id'] : 'owner/quotes'))->with('message', 'Quotation deleted.');
    }

    // ---- customer link (no login) ------------------------------------------------

    public function publicView($token)
    {
        $q = $this->publicQuote($token);
        if (! $q['viewed_at'] && ! session()->get('owner_id')) {
            Saas::db()->table(B::T_QUOTES)->where('id', $q['id'])->update(['viewed_at' => date('Y-m-d H:i:s')]);
            if ($q['lead_id']) {
                L::note((int) $q['lead_id'], 'quote', 'Customer opened quotation ' . $q['quote_no']);
            }
        }

        return view('owner/quotes/public', ['q' => $q, 'lines' => B::quoteLines($q), 'biz' => B::biz(), 'token' => $token,
            'expired' => $q['valid_until'] && $q['valid_until'] < date('Y-m-d') && $q['status'] !== 'accepted', 'msg' => session()->getFlashdata('message')]);
    }

    public function publicPdf($token)
    {
        $q = $this->publicQuote($token);
        Pdf::stream('pdf/owner_quote', ['q' => $q, 'lines' => B::quoteLines($q), 'biz' => B::biz(), 'link' => $this->link($q)], str_replace('/', '-', $q['quote_no']), true);
    }

    public function publicAccept($token)
    {
        $q    = $this->publicQuote($token);
        $name = trim((string) $this->request->getPost('name'));
        if ($name === '') {
            return redirect()->back()->with('message', 'Please type your name to accept.');
        }
        if ($q['status'] !== 'accepted' && ! ($q['valid_until'] && $q['valid_until'] < date('Y-m-d'))) {
            $this->setStatus($q, 'accepted', 'online by ' . mb_substr($name, 0, 100) . (($n = trim((string) $this->request->getPost('note'))) !== '' ? ': ' . mb_substr($n, 0, 500) : ''), null, $name);
        }

        return redirect()->to(site_url('owner/q/' . $token))->with('message', 'Thank you! We have received your acceptance and will call you shortly to set up your account.');
    }

    private function setStatus(array $q, string $to, string $why, ?int $ownerId, ?string $by = null): void
    {
        $now = date('Y-m-d H:i:s');
        $up  = ['status' => $to, 'updated_at' => $now];
        if ($to === 'accepted') {
            $up += ['accepted_at' => $now, 'accepted_by' => $by ?: $why];
        }
        Saas::db()->table(B::T_QUOTES)->where('id', $q['id'])->update($up);
        Saas::log('quote_' . $to, null, $q['quote_no'] . ' ' . $why, $ownerId ?? 0);
        if ($q['lead_id'] && ($l = Saas::db()->table(L::T_LEADS)->where('id', $q['lead_id'])->get()->getRowArray())) {
            L::note((int) $l['id'], 'quote', 'Quotation ' . $q['quote_no'] . ' ' . $to . ' (' . $why . ')', $ownerId);
            $lu = ['updated_at' => $now, 'next_followup' => date('Y-m-d')];
            if ($to === 'accepted' && ! in_array($l['stage'], ['won', 'lost'], true) && $l['stage'] !== 'negotiation') {
                $lu['stage'] = 'negotiation';
                L::note((int) $l['id'], 'stage', L::STAGES[$l['stage']][0] . ' → Negotiation (quotation accepted – create the company)', $ownerId);
            }
            Saas::db()->table(L::T_LEADS)->where('id', $l['id'])->update($lu);
        }
    }

    private function quote($id): array
    {
        $q = B::quote((int) $id);
        if (! $q) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $q;
    }

    private function publicQuote(string $token): array
    {
        if (! Saas::enabled() || ! Saas::isOwnerRequest()) {
            throw PageNotFoundException::forPageNotFound();
        }
        Saas::install();
        $q = B::quoteByToken($token);
        if (! $q) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $q;
    }

    private function link(array $q): string
    {
        return site_url('owner/q/' . $q['token']);
    }
}
