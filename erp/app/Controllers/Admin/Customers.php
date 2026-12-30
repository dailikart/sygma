<?php

namespace App\Controllers\Admin;

class Customers extends AdminController
{
    public function index()
    {
        $this->requirePermission('customers.view');
        $b = db_connect()->table('customers c')
            ->select('c.*, (SELECT COUNT(*) FROM ' . db_connect()->prefixTable('projects') . ' p WHERE p.customer_id = c.id) AS projects,
                (SELECT COALESCE(SUM(i.total - i.amount_paid), 0) FROM ' . db_connect()->prefixTable('invoices') . ' i WHERE i.customer_id = c.id AND i.status IN (\'unpaid\',\'partial\')) AS due', false)
            ->where('c.deleted_at', null);
        if ($t = $this->request->getGet('type')) {
            $b->where('c.type', $t);
        }
        if ($q = trim((string) $this->request->getGet('q'))) {
            $b->groupStart()->like('c.name', $q)->orLike('c.phone', $q)->orLike('c.company', $q)->orLike('c.city', $q)->groupEnd();
        }

        return $this->render('customers/index', ['rows' => $b->orderBy('c.id', 'DESC')->get()->getResultArray()]);
    }

    public function form($id = null)
    {
        $this->requirePermission('customers.manage');

        return $this->render('customers/form', ['row' => $id ? $this->findOr404('customers', $id) : []]);
    }

    public function save($id = null)
    {
        $this->requirePermission('customers.manage');
        if (! $this->validate([
            'type'  => 'required|in_list[b2b,b2c]',
            'name'  => 'required|max_length[191]',
            'phone' => 'required|max_length[20]',
            'email' => 'permit_empty|valid_email',
            'gstin' => 'permit_empty|exact_length[15]',
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        $p    = $this->request->getPost();
        $data = [];
        foreach (['type', 'name', 'company', 'gstin', 'phone', 'email', 'address', 'city', 'state', 'pincode', 'eb_service_no', 'notes'] as $f) {
            $v        = trim((string) ($p[$f] ?? ''));
            $data[$f] = $v === '' ? null : $v;
        }
        $data['gstin'] = $data['gstin'] ? strtoupper($data['gstin']) : null;
        $data['type']  = customer_type($data['type']);
        $data += eb_charges_input($p);
        if (array_key_exists('payment_mode', $p)) {
            $data['payment_mode'] = in_array($p['payment_mode'], ['cash', 'loan'], true) && isset(\App\Libraries\Finance::modes()[$p['payment_mode']]) ? $p['payment_mode'] : null;
        }

        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        if ($id) {
            $this->findOr404('customers', $id);
            $db->table('customers')->where('id', (int) $id)->update($data + ['updated_at' => $now]);
            \App\Libraries\Ledger::syncName('customer', (int) $id, $data['name']);
            if (array_key_exists('payment_mode', $data)) { // keep the lead in step
                $db->table('leads')->where('customer_id', (int) $id)->update(['payment_mode' => $data['payment_mode']]);
            }
        } else {
            $db->table('customers')->insert($data + ['created_by' => auth()->id(), 'created_at' => $now, 'updated_at' => $now]);
            $id = $db->insertID();
        }

        return redirect()->to('admin/customers/' . $id)->with('message', 'Customer saved.');
    }

    public function show($id)
    {
        $this->requirePermission('customers.view');
        $c  = $this->findOr404('customers', $id);
        $db = db_connect();

        return $this->render('customers/show', [
            'c'        => $c,
            'invoices' => $db->table('invoices')->where('customer_id', $c['id'])->orderBy('id', 'DESC')->get()->getResultArray(),
            'proformas' => $db->table('proformas f')->select('f.*, (SELECT COALESCE(SUM(p.amount), 0) FROM ' . $db->prefixTable('payments') . ' p WHERE p.proforma_id = f.id) AS advance', false)
                ->where('f.customer_id', $c['id'])->orderBy('f.id', 'DESC')->get()->getResultArray(),
            'payments' => $db->table('payments')->where('customer_id', $c['id'])->orderBy('id', 'DESC')->get()->getResultArray(),
            'projects' => $db->table('projects')->where('customer_id', $c['id'])->orderBy('id', 'DESC')->get()->getResultArray(),
            'revertBlock' => self::revertBlock($c),
        ]);
    }

    /** Admin: delete a customer who has no invoices (delete their invoices first). */
    public function delete($id)
    {
        $this->requirePermission('entries.delete');
        $c  = $this->findOr404('customers', $id);
        $db = db_connect();
        $n  = $db->table('invoices')->where('customer_id', $c['id'])->countAllResults();
        if ($n) {
            return $this->back($c['name'] . ' has ' . $n . ' invoice(s). Delete those invoices first, then the customer.');
        }
        if ($db->table('payments')->where('customer_id', $c['id'])->countAllResults()) {
            return $this->back($c['name'] . ' has advance receipts on a proforma. Delete those receipts first, then the customer.');
        }
        $db->table('customers')->where('id', $c['id'])->update(['deleted_at' => date('Y-m-d H:i:s')]);
        $db->table('leads')->where('customer_id', $c['id'])->update(['customer_id' => null]);
        \App\Libraries\Workflow::log('customer', (int) $c['id'], 'deleted', 'Customer ' . $c['name'] . ' (' . $c['phone'] . ') deleted');

        return redirect()->to('admin/customers')->with('message', 'Customer ' . $c['name'] . ' deleted.');
    }

    /** Why a customer cannot go back to a lead (null = it can). */
    public static function revertBlock(array $c): ?string
    {
        if (empty($c['lead_id'])) {
            return 'Not made from a lead.';
        }
        $db = db_connect();
        // Each with what to do first. A proforma can only be cancelled (no delete), so cancelled ones do not count.
        $checks = [
            'invoices'        => ['an invoice', 'Delete the invoice first (Invoice → Delete).', []],
            'proformas'       => ['an open or invoiced proforma', 'Delete or cancel the proforma first.', ['status !=' => 'cancelled']],
            'payments'        => ['payment receipts', 'Delete the receipts first.', []],
            'projects'        => ['a project', 'Delete the project first.', []],
            'service_tickets' => ['complaints', 'Delete the complaints first.', []],
            'amc_contracts'   => ['an AMC contract', 'Remove the AMC contract first.', []],
        ];
        foreach ($checks as $t => [$what, $todo, $where]) {
            if ($t === 'projects') { // a project started at conversion, no invoice and no stage done yet, is removed with the undo
                $where = ['NOT (invoice_id IS NULL AND NOT EXISTS (SELECT 1 FROM ' . $db->prefixTable('project_stages') . " s WHERE s.project_id = " . $db->prefixTable('projects') . ".id AND s.status = 'done'))" => null];
            }
            if ($db->tableExists($t) && $db->table($t)->where('customer_id', $c['id'])->where($where)->countAllResults() > 0) {
                return 'this customer has ' . $what . '. ' . $todo;
            }
        }
        if ($db->table('voucher_entries e')->join('ledgers l', 'l.id = e.ledger_id')->where(['l.ref_type' => 'customer', 'l.ref_id' => $c['id']])->countAllResults() > 0) {
            return 'This customer has accounting entries.';
        }

        return null;
    }

    /**
     * Converted by mistake: back to the lead. Only while nothing is billed. The customer record is
     * removed; quotations, documents and roof designs go back to the lead; the lead is open again.
     */
    /** Start the installation project now, before the invoice (it joins the project when made). Only when the customer has no project. */
    public function startProject($id)
    {
        $this->requirePermission('projects.manage');
        $c  = $this->findOr404('customers', $id);
        $db = db_connect();
        if ($db->table('projects')->where('customer_id', $c['id'])->countAllResults()) {
            return $this->back('This customer already has a project.');
        }
        $kw  = (float) ($c['lead_id'] ? ($db->table('leads')->select('required_kw')->where('id', $c['lead_id'])->get()->getRow()->required_kw ?? 0) : 0);
        $pid = \App\Libraries\Workflow::createProjectForCustomer((int) $c['id'], $kw);

        return redirect()->to('admin/projects/' . $pid)->with('message', 'Project started. The invoice made later joins this project.');
    }

    public function revert($id)
    {
        $this->requirePermission('customers.manage');
        $this->requirePermission('leads.manage');
        $c = $this->findOr404('customers', $id);
        if ($why = self::revertBlock($c)) {
            return $this->back('Cannot change back to a lead: ' . $why);
        }
        $db   = db_connect();
        $lead = $db->table('leads')->where('id', $c['lead_id'])->get()->getRowArray();
        if (! $lead) {
            return $this->back('The lead of this customer no longer exists.');
        }
        $now  = date('Y-m-d H:i:s');
        // Status before it was confirmed: the last follow-up's status, else "Interested".
        $prev = $db->table('lead_followups')->select('status_after')->where('lead_id', $lead['id'])->whereNotIn('status_after', ['confirmed', ''])->where('status_after IS NOT NULL', null, false)
            ->orderBy('id', 'DESC')->limit(1)->get()->getRow('status_after');
        $status = $prev && $prev !== 'lost' && isset(config('Workflow')->leadStatuses[$prev]) ? $prev : 'interested';

        $db->transException(true)->transStart();
        try {
            $db->table('quotations')->where('customer_id', $c['id'])->update(['customer_id' => null, 'lead_id' => $lead['id']]);
            $db->table('customer_documents')->where('customer_id', $c['id'])->update(['customer_id' => null, 'lead_id' => $lead['id']]);
            if ($db->tableExists('roof_designs')) {
                $db->table('roof_designs')->where('customer_id', $c['id'])->update(['customer_id' => null, 'lead_id' => $lead['id']]);
            }
            foreach ($db->table('projects')->select('id')->where('customer_id', $c['id'])->get()->getResultArray() as $pr) {
                \App\Libraries\Removal::deleteProject((int) $pr['id']); // only an untouched project started at conversion is left here (checked above)
            }
            $db->table('ledgers')->where(['ref_type' => 'customer', 'ref_id' => $c['id']])->delete(); // no entries (checked above)
            $db->table('leads')->where('id', $lead['id'])->update(['customer_id' => null, 'status' => $status, 'payment_mode' => $c['payment_mode'] ?? $lead['payment_mode'], 'updated_at' => $now]);
            $db->table('customers')->where('id', $c['id'])->update(['deleted_at' => $now, 'lead_id' => null]);
            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();

            return $this->back('Could not change back: ' . $e->getMessage());
        }
        \App\Libraries\Workflow::log('lead', (int) $lead['id'], 'unconverted', 'Customer conversion undone (converted by mistake); lead is ' . strtolower(config('Workflow')->leadStatuses[$status]) . ' again');

        return redirect()->to('admin/leads/' . $lead['id'])->with('message', 'Changed back to a lead. Quotations and documents are on the lead again.');
    }
}
