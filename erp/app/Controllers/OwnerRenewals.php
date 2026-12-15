<?php

namespace App\Controllers;

use App\Libraries\OwnerBilling as B;
use App\Libraries\OwnerLeads as L;
use App\Libraries\Pdf;
use App\Libraries\Saas;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Owner panel → Renewals (subscriptions of client companies, payments, invoices, reminders)
 * and → Business details (printed on quotations and invoices).
 */
class OwnerRenewals extends Owner
{
    public function index()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $list = array_values(array_filter(Saas::companies(), static fn ($c) => empty($c['is_demo']) && $c['status'] !== 'setup'));
        usort($list, static fn ($a, $b) => strcmp($a['expires_on'] ?: '9999', $b['expires_on'] ?: '9999'));
        $show = (string) ($this->request->getGet('show') ?: 'due');
        $today = date('Y-m-d');
        $soon  = date('Y-m-d', strtotime('+30 days'));
        $counts = ['expired' => 0, 'due' => 0, 'all' => count($list), 'due_value' => 0.0];
        foreach ($list as $c) {
            if ($c['expires_on'] && $c['expires_on'] < $today) {
                $counts['expired']++;
            }
            if ($c['expires_on'] && $c['expires_on'] <= $soon) {
                $counts['due']++;
                $counts['due_value'] += (float) $c['yearly_fee'];
            }
        }
        if ($show === 'due') {
            $list = array_values(array_filter($list, static fn ($c) => $c['expires_on'] && $c['expires_on'] <= $soon));
        } elseif ($show === 'expired') {
            $list = array_values(array_filter($list, static fn ($c) => $c['expires_on'] && $c['expires_on'] < $today));
        }
        $db       = Saas::db();
        $month    = date('Y-m-01');
        $received = (float) ($db->table(B::T_PAYMENTS)->selectSum('total', 's')->where('paid_on >=', $month)->get()->getRow()->s ?? 0);
        $year     = (float) ($db->table(B::T_PAYMENTS)->selectSum('total', 's')->where('paid_on >=', substr(B::fy(), 0, 4) . '-04-01')->get()->getRow()->s ?? 0);
        $recent   = $db->table(B::T_PAYMENTS . ' p')->select('p.*, c.name company')->join(Saas::T_COMPANIES . ' c', 'c.id = p.company_id', 'left')->orderBy('p.id', 'DESC')->limit(15)->get()->getResultArray();

        return $this->page('owner/renewals', ['list' => $list, 'counts' => $counts, 'show' => $show, 'received' => $received, 'year' => $year, 'recent' => $recent, 'title' => 'Renewals']);
    }

    public function pay($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $c = $this->company($id);
        try {
            $p = B::recordPayment($c, $this->request->getPost(), (int) $this->me['id']);
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
        $msg = 'Payment saved, invoice ' . $p['invoice_no'] . '.' . ($p['period_to'] ? ' Paid until ' . date('d-m-Y', strtotime($p['period_to'])) . '.' : '');
        if ($this->request->getPost('email_invoice') && filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
            $res = $this->sendInvoice($p, Saas::find((int) $c['id']));
            $msg .= $res['ok'] ? ' Invoice emailed to ' . $c['email'] . '.' : ' Invoice not emailed: ' . $res['error'];
        }

        return redirect()->to(site_url('owner/companies/' . $c['id']) . '#billing')->with('message', $msg);
    }

    public function invoice($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        [$p, $c] = $this->payment($id);
        Pdf::stream('pdf/owner_invoice', ['p' => $p, 'c' => $c, 'biz' => B::biz()], str_replace('/', '-', $p['invoice_no']));
    }

    public function emailInvoice($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        [$p, $c] = $this->payment($id);
        $res = $this->sendInvoice($p, $c);

        return redirect()->to(site_url('owner/companies/' . $c['id']) . '#billing')->with($res['ok'] ? 'message' : 'error', $res['ok'] ? 'Invoice emailed to ' . $c['email'] . '.' : 'Not emailed: ' . $res['error']);
    }

    public function deletePayment($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        [$p, $c] = $this->payment($id);
        $last = Saas::db()->table(B::T_PAYMENTS)->selectMax('id', 'm')->where('company_id', $c['id'])->get()->getRow()->m ?? 0;
        if ((int) $last !== (int) $p['id']) {
            return redirect()->back()->with('error', 'Only the latest payment of a company can be deleted.');
        }
        Saas::db()->table(B::T_PAYMENTS)->where('id', $p['id'])->delete();
        if ($p['period_from'] && $p['period_to'] === $c['expires_on']) {
            Saas::db()->table(Saas::T_COMPANIES)->where('id', $c['id'])->update(['expires_on' => $p['prev_expires_on'] ?? date('Y-m-d', strtotime($p['period_from'] . ' -1 day'))]);
        }
        Saas::log('payment_deleted', (int) $c['id'], $p['invoice_no'] . ' ₹' . number_format((float) $p['total'], 2), (int) $this->me['id']);

        return redirect()->to(site_url('owner/companies/' . $c['id']) . '#billing')->with('message', 'Payment ' . $p['invoice_no'] . ' deleted' . ($p['period_from'] ? '; paid-until date moved back' : '') . '.');
    }

    /** Email the renewal reminder now (WhatsApp is a link in the page). */
    public function remind($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $c = $this->company($id);
        if (! $c['expires_on']) {
            return redirect()->back()->with('error', 'Set the paid-until date first.');
        }
        [$subj, $body] = B::reminderText($c);
        $res = B::mail((string) $c['email'], $subj, $body);
        if ($res['ok']) {
            Saas::db()->table(Saas::T_COMPANIES)->where('id', $c['id'])->update(['reminded_on' => date('Y-m-d'), 'reminded_days' => B::daysLeft($c)]);
        }
        Saas::log('renewal_reminder', (int) $c['id'], ($res['ok'] ? 'emailed ' : 'email failed ') . $c['email'], (int) $this->me['id']);

        return redirect()->back()->with($res['ok'] ? 'message' : 'error', $res['ok'] ? 'Reminder emailed to ' . $c['email'] . '.' : 'Not emailed: ' . $res['error']);
    }

    public function business()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        if ($this->request->getMethod() === 'POST') {
            if ($this->request->getPost('test_email')) {
                $to  = trim((string) $this->request->getPost('test_to'));
                $res = B::mail($to, 'Test email from your Sygma owner panel', "This is a test.\n\nIf you can read this, emails from the owner panel (quotations, invoices, renewal reminders, login details) work.");

                return redirect()->to(site_url('owner/business') . '#email')->with($res['ok'] ? 'message' : 'error', $res['ok'] ? "Test email sent to {$to}. Check the inbox (and spam)." : 'Not sent: ' . $res['error']);
            }
            foreach (array_keys(B::BUSINESS) as $k) {
                L::set($k, trim((string) $this->request->getPost($k)));
            }
            B::saveSmtp($this->request->getPost());
            Saas::log('business_details', null, 'saved', (int) $this->me['id']);

            return redirect()->to(site_url('owner/business'))->with('message', 'Saved. Used on new quotations, invoices and reminders.');
        }

        return $this->page('owner/business', ['b' => B::biz(), 'smtp' => B::smtp(), 'env' => config('Email'), 'title' => 'Business details']);
    }

    /** Paid invoice for the customer, from the WhatsApp link (no login; signed link). */
    public function publicInvoice($id, $token)
    {
        $p = Saas::db()->table(B::T_PAYMENTS)->where('id', (int) $id)->get()->getRowArray();
        if (! $p || ! hash_equals(Saas::sign('invoice|' . $p['id'] . '|' . $p['invoice_no']), (string) $token)) {
            throw PageNotFoundException::forPageNotFound();
        }
        Pdf::stream('pdf/owner_invoice', ['p' => $p, 'c' => Saas::find((int) $p['company_id']), 'biz' => B::biz()], str_replace('/', '-', $p['invoice_no']), true);
    }

    private function sendInvoice(array $p, array $c): array
    {
        $b    = B::biz();
        $name = str_replace('/', '-', $p['invoice_no']);
        $file = Pdf::toFile('pdf/owner_invoice', ['p' => $p, 'c' => $c, 'biz' => $b], $name);
        $res  = B::mail((string) $c['email'], 'Invoice ' . $p['invoice_no'] . ' – Sygma Solar Suite', 'Dear ' . ($c['contact_name'] ?: $c['name']) . ",\n\nThank you for your payment of "
            . B::inr((float) $p['total']) . '. Please find invoice ' . $p['invoice_no'] . ' attached.' . ($p['period_to'] ? "\nYour subscription is now paid until " . date('d M Y', strtotime($p['period_to'])) . '.' : '')
            . "\n\nRegards,\n{$b['bizName']}", [['path' => $file, 'name' => $name . '.pdf']]);
        @unlink($file);

        return $res;
    }

    private function payment($id): array
    {
        $p = Saas::db()->table(B::T_PAYMENTS)->where('id', (int) $id)->get()->getRowArray();
        if (! $p) {
            throw PageNotFoundException::forPageNotFound();
        }

        return [$p, $this->company($p['company_id'])];
    }
}
