<?php

namespace App\Controllers\Admin;

use App\Libraries\Ledger;
use App\Libraries\Messenger;
use App\Libraries\Numbering;
use App\Libraries\Pdf;
use App\Libraries\Tax;
use App\Libraries\Workflow;

/**
 * Proforma invoices: quotation confirmed → proforma → advance received against it →
 * tax invoice on delivery. The advance is a normal customer receipt (Dr bank, Cr customer);
 * on conversion the receipts move to the new invoice, so its paid amount already counts them.
 * The direct invoice route stays as it is.
 */
class Proformas extends AdminController
{
    public const STATUSES = ['open' => 'Open', 'converted' => 'Converted to invoice', 'cancelled' => 'Cancelled'];

    public function index()
    {
        $this->requirePermission('invoices.view');
        $db = db_connect();
        $P  = $db->prefixTable('payments');
        $b  = $db->table('proformas f')->select("f.*, c.name AS customer, i.invoice_no, (SELECT COALESCE(SUM(p.amount), 0) FROM $P p WHERE p.proforma_id = f.id) AS advance", false)
            ->join('customers c', 'c.id = f.customer_id')->join('invoices i', 'i.id = f.invoice_id', 'left');
        $status = (string) $this->request->getGet('status');
        if (isset(self::STATUSES[$status])) {
            $b->where('f.status', $status);
        }
        if ($q = trim((string) $this->request->getGet('q'))) {
            $b->groupStart()->like('f.proforma_no', $q)->orLike('c.name', $q)->groupEnd();
        }
        [$from, $to] = fy_range();
        $b->where('f.proforma_date >=', $from)->where('f.proforma_date <=', $to);

        return $this->render('proformas/index', [
            'rows' => $b->orderBy('f.proforma_no', 'DESC')->orderBy('f.id', 'DESC')->get()->getResultArray(),
            'from' => $from, 'to' => $to,
        ]);
    }

    public function create()
    {
        $this->requirePermission('invoices.manage');
        $pre  = [];
        $rows = [];
        $customerId = (int) $this->request->getGet('customer');
        if ($qid = (int) $this->request->getGet('quotation')) {
            $q = $this->findOr404('quotations', $qid);
            $customerId = (int) $q['customer_id'];
            $pre  = ['quotation_id' => $q['id'], 'quote_no' => $q['quote_no'], 'subsidy_type' => $q['subsidy_type'], 'installation_type_id' => $q['installation_type_id'],
                'capacity_kw' => $q['capacity_kw'], 'kit_id' => $q['kit_id']];
            $rows = db_connect()->table('quotation_items')->where('quotation_id', $q['id'])->orderBy('id')->get()->getResultArray();
        }

        return $this->form(null, $pre, $rows, $customerId);
    }

    public function edit($id)
    {
        $this->requirePermission('invoices.manage');
        $pf = $this->findOr404('proformas', $id);
        if ($pf['status'] !== 'open') {
            return $this->back('Only an open proforma can be changed.');
        }

        return $this->form($pf, [], db_connect()->table('proforma_items')->where('proforma_id', $pf['id'])->orderBy('id')->get()->getResultArray(), (int) $pf['customer_id']);
    }

    private function form(?array $pf, array $pre, array $rows, int $customerId)
    {
        $db = db_connect();

        return $this->render('proformas/form', [
            'pf' => $pf, 'pre' => $pre, 'rows' => $rows, 'customerId' => $customerId,
            'customers' => $db->table('customers')->select('id, name, type, city')->where('deleted_at', null)->orderBy('name')->get()->getResultArray(),
            'items'     => $db->table('items')->where(['is_active' => 1, 'deleted_at' => null])->orderBy('name')->get()->getResultArray(),
            'kits'      => $db->table('kits')->where('is_active', 1)->orderBy('capacity_kw')->get()->getResultArray(),
            'types'     => options('installation_types'),
            'nextNo'    => $pf['proforma_no'] ?? Numbering::next('proformas', 'proforma_no', (string) (setting('Solar.proformaPrefix') ?: 'PI')),
        ]);
    }

    public function store()
    {
        return $this->save(null);
    }

    public function update($id)
    {
        return $this->save((int) $id);
    }

    private function save(?int $id)
    {
        $this->requirePermission('invoices.manage');
        $old = $id ? $this->findOr404('proformas', $id) : null;
        if ($old && $old['status'] !== 'open') {
            return $this->back('Only an open proforma can be changed.');
        }
        if (! $this->validate([
            'customer_id'   => 'required|is_natural_no_zero',
            'proforma_date' => 'required|valid_date[Y-m-d]',
            'valid_until'   => 'permit_empty|valid_date[Y-m-d]',
            'subsidy_type'  => 'required|in_list[subsidy,non_subsidy]',
            'capacity_kw'   => 'required|decimal|greater_than_equal_to[0]',
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        $p        = $this->request->getPost();
        $customer = $this->findOr404('customers', $p['customer_id']);
        [$lines, $sub, $tax, $total] = Tax::lines($this->postedRows());
        if ($lines === []) {
            return $this->back('Add at least one item line.');
        }
        if ($old) {
            $adv = self::advance((int) $old['id']);
            if ($total + 0.001 < $adv) {
                return $this->back('The total cannot be less than the advance already received (' . money($adv) . ').');
            }
            if ((int) $customer['id'] !== (int) $old['customer_id'] && $adv > 0) {
                return $this->back('The customer cannot change after an advance is received.');
            }
        }

        $db   = db_connect();
        $now  = date('Y-m-d H:i:s');
        $data = [
            'customer_id' => $customer['id'], 'proforma_date' => $p['proforma_date'], 'valid_until' => ($p['valid_until'] ?? '') ?: null,
            'subsidy_type' => $p['subsidy_type'], 'capacity_kw' => (float) $p['capacity_kw'],
            'installation_type_id' => ($p['installation_type_id'] ?? '') ?: null, 'kit_id' => ($p['kit_id'] ?? '') ?: null,
            'gst_type' => Tax::gstType($customer['state']), 'subtotal' => $sub, 'tax_total' => $tax, 'total' => $total,
            'notes' => trim((string) ($p['notes'] ?? '')) ?: null, 'updated_at' => $now,
        ];
        $db->transException(true)->transStart();
        try {
            if ($old) {
                $db->table('proformas')->where('id', $old['id'])->update($data);
                $db->table('proforma_items')->where('proforma_id', $old['id'])->delete();
                $id = (int) $old['id'];
                $db->table('payments')->where('proforma_id', $id)->where('invoice_id', null)->update(['customer_id' => $customer['id']]);
            } else {
                $db->table('proformas')->insert($data + [
                    'proforma_no' => Numbering::next('proformas', 'proforma_no', (string) (setting('Solar.proformaPrefix') ?: 'PI'), $p['proforma_date']),
                    'quotation_id' => ((int) ($p['quotation_id'] ?? 0)) ?: null, 'status' => 'open',
                    'created_by' => auth()->id(), 'created_at' => $now,
                ]);
                $id = (int) $db->insertID();
                if ($qid = (int) ($p['quotation_id'] ?? 0)) {
                    $db->table('quotations')->where('id', $qid)->whereIn('status', ['draft', 'sent'])->update(['status' => 'accepted']);
                    $db->table('quotations')->where('id', $qid)->where('customer_id', null)->update(['customer_id' => $customer['id']]);
                }
            }
            foreach ($lines as $l) {
                $db->table('proforma_items')->insert([
                    'proforma_id' => $id, 'item_id' => ($l['item_id'] ?? '') ?: null,
                    'description' => trim($l['description'] ?? '') ?: 'Item', 'hsn' => $l['hsn'] ?? null,
                    'qty' => $l['qty'], 'rate' => $l['rate'], 'tax_percent' => $l['tax_percent'],
                    'tax_amount' => $l['tax_amount'], 'amount' => $l['amount'],
                ]);
            }
            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();

            return $this->back('Could not save the proforma: ' . $e->getMessage());
        }
        Workflow::log('proforma', $id, $old ? 'edited' : 'created', ($old ? 'Proforma edited' : 'Proforma created') . ' · ' . money($total));
        $sent = ! $old && ! empty($p['email_proforma']) ? ' ' . $this->send($id) : '';

        return redirect()->to('admin/proformas/' . $id)->with(str_contains($sent, 'FAILED') ? 'warning' : 'message', ($old ? 'Proforma saved.' : 'Proforma invoice created.') . $sent);
    }

    public function show($id)
    {
        $this->requirePermission('invoices.view');

        return $this->render('proformas/show', $this->data((int) $id) + ['accounts' => options('accounts')]);
    }

    public function pdf($id)
    {
        $this->requirePermission('invoices.view');
        $d = $this->data((int) $id);
        Pdf::stream('pdf/proforma', $d, str_replace('/', '-', $d['pf']['proforma_no']), (bool) $this->request->getGet('download'));
    }

    public function email($id)
    {
        $this->requirePermission('invoices.view');
        $d  = $this->data((int) $id);
        $to = trim((string) $this->request->getPost('to')) ?: $d['customer']['email'];
        if (! $to || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->back('The customer has no valid email address.');
        }
        $res = $this->send((int) $id, $to);

        return redirect()->back()->with(str_contains($res, 'FAILED') ? 'error' : 'message', $res);
    }

    private function send(int $id, ?string $to = null): string
    {
        $d        = $this->data($id);
        $customer = $d['customer'];
        if ($to) {
            $customer['email'] = $to;
        }
        $pf  = $d['pf'];
        $pdf = Pdf::toFile('pdf/proforma', $d, $pf['proforma_no']);
        $res = Messenger::customer('proforma_created', $customer, [
            'proforma_no' => $pf['proforma_no'], 'total' => money($pf['total']), 'capacity_kw' => qty($pf['capacity_kw']),
        ], 'Proforma invoice ' . $pf['proforma_no'] . ' – ' . setting('Solar.companyName'), sprintf(
            "Dear %s,\n\nPlease find attached proforma invoice %s dated %s for your %s kW solar system.\nTotal: %s\nAdvance received: %s\n\nThe tax invoice follows on delivery.",
            $customer['name'], $pf['proforma_no'], fdate($pf['proforma_date']), qty($pf['capacity_kw']), money($pf['total']), money($d['advance'])
        ), true, [['path' => $pdf, 'name' => str_replace('/', '-', $pf['proforma_no']) . '.pdf']]);
        Workflow::log('proforma', $id, 'emailed', $res);

        return $res;
    }

    /** Advance received against the proforma: a customer receipt that moves to the invoice later. */
    public function payment($id)
    {
        $this->requirePermission('payments.manage');
        $pf = $this->findOr404('proformas', $id);
        if ($pf['status'] !== 'open') {
            return $this->back('Advance can be recorded only on an open proforma. Record payments on invoice ' . ($pf['invoice_id'] ? 'page' : '') . '.');
        }
        if (! $this->validate([
            'amount'       => 'required|decimal|greater_than[0]',
            'payment_date' => 'required|valid_date[Y-m-d]',
            'mode'         => 'required|in_list[bank,upi,cheque,cash,loan]',
            'account_id'   => 'required|is_natural_no_zero',
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        $p      = $this->request->getPost();
        $amount = round((float) $p['amount'], 2);
        $due    = round((float) $pf['total'] - self::advance((int) $pf['id']), 2);
        if ($amount > $due + 0.001) {
            return $this->back('Amount is more than the balance of the proforma (' . money($due) . ').');
        }
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        $db->transStart();
        $db->table('payments')->insert([
            'receipt_no'  => Numbering::next('payments', 'receipt_no', setting('Solar.receiptPrefix'), $p['payment_date']),
            'invoice_id'  => null, 'proforma_id' => $pf['id'], 'customer_id' => $pf['customer_id'], 'account_id' => (int) $p['account_id'],
            'payment_date' => $p['payment_date'], 'amount' => $amount, 'mode' => $p['mode'],
            'reference'   => trim((string) ($p['reference'] ?? '')) ?: null, 'notes' => trim((string) ($p['notes'] ?? '')) ?: null,
            'created_by'  => auth()->id(), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $paymentId = (int) $db->insertID();
        Ledger::postPayment($paymentId);
        $db->transComplete();
        if (! $db->transStatus()) {
            return $this->back('Could not save the advance.');
        }
        $rno = $db->table('payments')->select('receipt_no')->where('id', $paymentId)->get()->getRow()->receipt_no;
        Workflow::log('proforma', (int) $pf['id'], 'payment', 'Advance ' . $rno . ' of ' . money($amount) . ' received');

        $sent = '';
        if (! empty($p['send_receipt'])) {
            $customer = $db->table('customers')->where('id', $pf['customer_id'])->get()->getRowArray();
            $pdf      = VoucherPrint::fileForRef('payment', $paymentId);
            $balance  = money((float) $pf['total'] - self::advance((int) $pf['id']));
            $sent     = ' ' . Messenger::customer('payment_received', $customer, [
                'amount' => money($amount), 'payment_date' => fdate($p['payment_date']), 'invoice_no' => $pf['proforma_no'],
                'receipt_no' => $rno, 'balance' => $balance,
            ], 'Payment receipt ' . $rno, sprintf(
                "Dear %s,\n\nWe have received %s on %s as advance against proforma invoice %s. Your receipt %s is attached.\nBalance: %s\n\nThank you.",
                $customer['name'], money($amount), fdate($p['payment_date']), $pf['proforma_no'], $rno, $balance
            ), true, $pdf ? [['path' => $pdf, 'name' => str_replace('/', '-', $rno) . '.pdf']] : []);
        }

        return redirect()->to('admin/proformas/' . $pf['id'])->with(str_contains($sent, 'FAILED') ? 'warning' : 'message', 'Advance ' . $rno . ' of ' . money($amount) . ' recorded on ' . $pf['proforma_no'] . '.' . $sent);
    }

    public function cancel($id)
    {
        $this->requirePermission('invoices.manage');
        $pf = $this->findOr404('proformas', $id);
        if ($pf['status'] !== 'open') {
            return $this->back('This proforma is already ' . strtolower(self::STATUSES[$pf['status']] ?? $pf['status']) . '.');
        }
        if (self::advance((int) $pf['id']) > 0) {
            return $this->back('An advance is recorded on this proforma. Delete or refund the advance first, or convert it to an invoice.');
        }
        db_connect()->table('proformas')->where('id', $pf['id'])->update(['status' => 'cancelled', 'updated_at' => date('Y-m-d H:i:s')]);
        Workflow::log('proforma', (int) $pf['id'], 'cancelled', 'Proforma cancelled');

        return redirect()->back()->with('message', 'Proforma ' . $pf['proforma_no'] . ' cancelled.');
    }

    /** Admin: delete a proforma with its lines and its advance receipts (and their accounting entries). */
    public function delete($id)
    {
        $this->requirePermission('entries.delete');
        $pf = $this->findOr404('proformas', $id);
        if ($pf['status'] === 'converted') {
            $no = (string) (db_connect()->table('invoices')->select('invoice_no')->where('id', $pf['invoice_id'])->get()->getRow('invoice_no') ?? '');

            return $this->back('This proforma is converted to invoice ' . $no . '. Delete the invoice first; the proforma opens again and can then be deleted.');
        }
        $db = db_connect();
        $db->transException(true)->transStart();
        try {
            $n = 0;
            foreach ($db->table('payments')->select('id')->where('proforma_id', $pf['id'])->where('invoice_id', null)->get()->getResultArray() as $p) {
                \App\Libraries\Removal::deletePayment((int) $p['id']);
                $n++;
            }
            $db->table('proforma_items')->where('proforma_id', $pf['id'])->delete();
            $db->table('proformas')->where('id', $pf['id'])->delete();
            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();

            return $this->back('Could not delete: ' . $e->getMessage());
        }
        Workflow::log('customer', (int) $pf['customer_id'], 'proforma_deleted', 'Proforma ' . $pf['proforma_no'] . ' (' . money($pf['total']) . ') deleted' . ($n ? ' with ' . $n . ' advance receipt(s)' : ''));

        return redirect()->to('admin/proformas')->with('message', 'Proforma ' . $pf['proforma_no'] . ' deleted' . ($n ? ' with its advance receipt(s)' : '') . '.');
    }

    /** Total advance received against a proforma (still on it, or moved to its invoice). */
    public static function advance(int $proformaId): float
    {
        return round((float) (db_connect()->table('payments')->selectSum('amount')->where('proforma_id', $proformaId)->get()->getRow()->amount ?? 0), 2);
    }

    /**
     * Called while the invoice is being saved from a proforma (inside its transaction):
     * the advance receipts move to the invoice, and the proforma is marked converted.
     */
    public static function convertInto(int $proformaId, int $invoiceId): float
    {
        $db = db_connect();
        $pf = $db->table('proformas')->where('id', $proformaId)->get()->getRowArray();
        $inv = $db->table('invoices')->where('id', $invoiceId)->get()->getRowArray();
        if (! $pf || $pf['status'] !== 'open') {
            throw new \RuntimeException('This proforma is not open (already converted or cancelled).');
        }
        if ((int) $pf['customer_id'] !== (int) $inv['customer_id']) {
            throw new \RuntimeException('The invoice must be for the same customer as the proforma.');
        }
        $adv = self::advance($proformaId);
        if ($adv > (float) $inv['total'] + 0.001) {
            throw new \RuntimeException('The invoice total (' . money($inv['total']) . ') is less than the advance received on the proforma (' . money($adv) . ').');
        }
        $ids = array_map('intval', array_column($db->table('payments')->select('id')->where('proforma_id', $proformaId)->where('invoice_id', null)->get()->getResultArray(), 'id'));
        if ($ids) {
            $db->table('payments')->whereIn('id', $ids)->update(['invoice_id' => $invoiceId]);
            \App\Libraries\Removal::recalcInvoice($invoiceId);
            foreach ($ids as $pid) {
                Ledger::postPayment($pid); // narration now names the invoice
            }
        }
        $db->table('proformas')->where('id', $proformaId)->update(['status' => 'converted', 'invoice_id' => $invoiceId, 'updated_at' => date('Y-m-d H:i:s')]);
        Workflow::log('proforma', $proformaId, 'converted', 'Converted to invoice ' . $inv['invoice_no'] . ($adv > 0 ? '; advance ' . money($adv) . ' carried to the invoice' : ''));
        Workflow::log('invoice', $invoiceId, 'from_proforma', 'Made from proforma ' . $pf['proforma_no'] . ($adv > 0 ? '; advance ' . money($adv) . ' carried forward' : ''));

        return $adv;
    }

    private function data(int $id): array
    {
        $pf = $this->findOr404('proformas', $id);
        $db = db_connect();

        return [
            'pf'       => $pf,
            'customer' => $db->table('customers')->where('id', $pf['customer_id'])->get()->getRowArray(),
            'lines'    => $db->table('proforma_items')->where('proforma_id', $id)->orderBy('id')->get()->getResultArray(),
            'payments' => $db->table('payments p')->select('p.*, a.name AS account')->join('accounts a', 'a.id = p.account_id', 'left')
                ->where('p.proforma_id', $id)->orderBy('p.id')->get()->getResultArray(),
            'advance'  => self::advance($id),
            'invoice'  => $pf['invoice_id'] ? $db->table('invoices')->select('id, invoice_no, status')->where('id', $pf['invoice_id'])->get()->getRowArray() : null,
            'quote'    => $pf['quotation_id'] ? $db->table('quotations')->select('id, quote_no')->where('id', $pf['quotation_id'])->get()->getRowArray() : null,
            'type'     => $pf['installation_type_id'] ? (string) ($db->table('installation_types')->select('name')->where('id', $pf['installation_type_id'])->get()->getRow()->name ?? '') : '',
            'log'      => $db->table('activity_log')->where(['entity' => 'proforma', 'entity_id' => $id])->orderBy('id', 'DESC')->get()->getResultArray(),
        ];
    }
}
