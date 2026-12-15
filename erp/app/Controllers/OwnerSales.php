<?php

namespace App\Controllers;

use App\Libraries\OwnerBilling as B;
use App\Libraries\OwnerInvoices as I;
use App\Libraries\Pdf;
use App\Libraries\Saas;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Owner panel: invoices (from accepted quotations or for a company), payments against them
 * (receipts), the invoice list and the dues list.
 */
class OwnerSales extends Owner
{
    public function index()
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $show = (string) ($this->request->getGet('show') ?: 'all');
        $b    = Saas::db()->table(I::T . ' i')->select('i.*, c.name AS company')->join(Saas::T_COMPANIES . ' c', 'c.id = i.company_id', 'left');
        if ($show === 'due') {
            $b->whereIn('i.status', ['unpaid', 'partial'])->orderBy('i.due_date')->orderBy('i.id');
        } else {
            if (isset(I::STATUS[$show])) {
                $b->where('i.status', $show);
            }
            $b->orderBy('i.id', 'DESC');
        }
        if ($q = trim((string) $this->request->getGet('q'))) {
            $b->groupStart()->like('i.invoice_no', $q)->orLike('i.to_name', $q)->orLike('i.to_phone', $q)->orLike('c.name', $q)->groupEnd();
        }
        $rows = $b->get()->getResultArray();
        $due  = I::due();
        $sum  = static fn (array $l, string $k) => array_sum(array_map(static fn ($r) => (float) $r[$k], $l));

        return $this->page('owner/invoices/index', ['rows' => $rows, 'show' => $show, 'q' => $q, 'title' => $show === 'due' ? 'Invoice dues' : 'Invoices',
            'dueCount' => count($due), 'dueTotal' => array_sum(array_map(static fn ($r) => I::balance($r), $due)),
            'overdue' => count(array_filter($due, static fn ($r) => $r['due_date'] && $r['due_date'] < date('Y-m-d'))),
            'month' => (float) (Saas::db()->table(B::T_PAYMENTS)->selectSum('total', 's')->where('paid_on >=', date('Y-m-01'))->get()->getRow()->s ?? 0),
            'listTotal' => $sum($rows, 'total')]);
    }

    public function show($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $inv = $this->invoice($id);

        return $this->page('owner/invoices/show', ['inv' => $inv, 'lines' => I::lines($inv), 'title' => $inv['invoice_no'],
            'receipts' => Saas::db()->table(B::T_PAYMENTS)->where('invoice_id', $inv['id'])->orderBy('id')->get()->getResultArray(),
            'c' => $inv['company_id'] ? Saas::find((int) $inv['company_id']) : null,
            'quote' => $inv['quote_id'] ? B::quote((int) $inv['quote_id']) : null]);
    }

    /** Accepted quotation → invoice. */
    public function fromQuote($quoteId)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $q = B::quote((int) $quoteId);
        if (! $q) {
            throw PageNotFoundException::forPageNotFound();
        }
        if ($q['status'] !== 'accepted') {
            return redirect()->back()->with('error', 'Mark the quotation as accepted first.');
        }
        $had = I::forQuote((int) $q['id']);
        $inv = I::fromQuote($q, (int) $this->me['id']);

        return redirect()->to(site_url('owner/invoices/' . $inv['id']))->with('message', $had ? 'This quotation already has invoice ' . $inv['invoice_no'] . '.'
            : 'Invoice ' . $inv['invoice_no'] . ' made from quotation ' . $q['quote_no'] . '. Record the payment below when it comes.');
    }

    public function receive($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $inv = $this->invoice($id);
        try {
            $rc = I::receive($inv, $this->request->getPost(), (int) $this->me['id']);
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
        $inv = I::find((int) $inv['id']);
        $msg = 'Payment saved, receipt ' . $rc['invoice_no'] . '. ' . ($inv['status'] === 'paid' ? 'Invoice fully paid.' : 'Balance ' . B::inr(I::balance($inv)) . '.');
        if ($this->request->getPost('email_receipt') && filter_var($inv['to_email'], FILTER_VALIDATE_EMAIL)) {
            $res  = $this->mailPdf($inv['to_email'], 'Payment receipt ' . $rc['invoice_no'], I::receiptText($rc, $inv), 'pdf/owner_receipt', ['p' => $rc, 'inv' => $inv], $rc['invoice_no']);
            $msg .= $res['ok'] ? ' Receipt emailed to ' . $inv['to_email'] . '.' : ' Receipt not emailed: ' . $res['error'];
        }

        return redirect()->to(site_url('owner/invoices/' . $inv['id']))->with('message', $msg);
    }

    public function pdf($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $inv = $this->invoice($id);
        Pdf::stream('pdf/owner_sales_invoice', $this->pdfData($inv), str_replace('/', '-', $inv['invoice_no']));
    }

    /** Customer link (WhatsApp): the invoice PDF without a login. */
    public function publicPdf($token)
    {
        $this->ready();
        $inv = I::byToken((string) $token);
        if (! $inv || $inv['status'] === 'cancelled') {
            throw PageNotFoundException::forPageNotFound();
        }
        Pdf::stream('pdf/owner_sales_invoice', $this->pdfData($inv), str_replace('/', '-', $inv['invoice_no']), true);
    }

    public function email($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $inv = $this->invoice($id);
        $to  = trim((string) ($this->request->getPost('to') ?: $inv['to_email']));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return redirect()->back()->with('error', 'Enter a valid email address.');
        }
        $res = $this->mailPdf($to, 'Invoice ' . $inv['invoice_no'] . ' – Sygma Solar Suite', I::sendText($inv), 'pdf/owner_sales_invoice', $this->pdfData($inv), $inv['invoice_no']);
        if ($res['ok'] && $to !== $inv['to_email']) {
            Saas::db()->table(I::T)->where('id', $inv['id'])->update(['to_email' => $to]);
        }

        return redirect()->back()->with($res['ok'] ? 'message' : 'error', $res['ok'] ? 'Invoice emailed to ' . $to . '.' : 'Not emailed: ' . $res['error']);
    }

    public function cancel($id)
    {
        if ($r = $this->guard()) {
            return $r;
        }
        $inv = $this->invoice($id);
        if ((float) $inv['paid'] > 0) {
            return redirect()->back()->with('error', 'Delete its payments first.');
        }
        Saas::db()->table(I::T)->where('id', $inv['id'])->update(['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')]);
        Saas::log('invoice_cancelled', $inv['company_id'] ? (int) $inv['company_id'] : null, $inv['invoice_no'], (int) $this->me['id']);

        return redirect()->to(site_url('owner/invoices/' . $inv['id']))->with('message', 'Invoice ' . $inv['invoice_no'] . ' cancelled.');
    }

    private function pdfData(array $inv): array
    {
        return ['inv' => $inv, 'lines' => I::lines($inv), 'biz' => B::biz(), 'link' => I::link($inv)];
    }

    private function mailPdf(string $to, string $subject, string $body, string $view, array $data, string $no): array
    {
        $name = str_replace('/', '-', $no);
        $file = Pdf::toFile($view, $data + ['biz' => B::biz()], $name);
        $res  = B::mail($to, $subject, $body, [['path' => $file, 'name' => $name . '.pdf']]);
        @unlink($file);

        return $res;
    }

    private function invoice($id): array
    {
        $inv = I::find((int) $id);
        if (! $inv) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $inv;
    }
}
