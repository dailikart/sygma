<?php

namespace App\Controllers\Admin;

/**
 * Marketing: leads, follow-ups, and conversion to a customer.
 */
class Leads extends AdminController
{
    public function index()
    {
        $this->requirePermission('leads.view');
        $db = db_connect();
        $b  = $db->table('leads')->where('deleted_at', null);

        $status = $this->request->getGet('status');
        if ($status) {
            $b->where('status', $status);
        } elseif (! $this->request->getGet('all')) {
            $b->whereNotIn('status', ['confirmed', 'lost']);
        }
        if ($this->request->getGet('due')) {
            $b->where('next_followup_date <=', date('Y-m-d'));
        }
        if ($this->request->getGet('today')) {
            $b->where('created_at >=', date('Y-m-d 00:00:00'));
        }
        if ($src = $this->request->getGet('source')) {
            $b->where('source', (string) $src);
        }
        $a = (string) $this->request->getGet('assigned');
        if ($a === 'me') {
            $b->where('assigned_to', (int) auth()->id());
        } elseif ($a === 'none') {
            $b->where('assigned_to', null);
        } elseif ((int) $a > 0) {
            $b->where('assigned_to', (int) $a);
        }
        $pay = (string) $this->request->getGet('pay');
        if ($pay === 'none') {
            $b->groupStart()->where('payment_mode', null)->orWhere('payment_mode', '')->groupEnd();
        } elseif (in_array($pay, ['cash', 'loan'], true)) {
            $b->where('payment_mode', $pay);
        }
        $city = trim((string) $this->request->getGet('city'));
        if ($city === '-') {
            $b->groupStart()->where('city', null)->orWhere('city', '')->groupEnd();
        } elseif ($city !== '') {
            $b->where('city', $city);
        }
        if ($by = (int) $this->request->getGet('added_by')) {
            $b->where('created_by', $by);
        }
        if ($q = trim((string) $this->request->getGet('q'))) {
            $b->groupStart()->like('name', $q)->orLike('phone', $q)->orLike('city', $q)->groupEnd();
        }

        // counts for the stage buttons above the list (all leads, other filters not applied)
        $today  = date('Y-m-d');
        $counts = ['all' => 0, 'open' => 0, 'today' => 0, 'due' => 0];
        foreach ($db->table('leads')->select("status, COUNT(*) n, SUM(created_at >= '$today 00:00:00') t, SUM(next_followup_date <= '$today' AND status NOT IN ('confirmed','lost')) d", false)
            ->where('deleted_at', null)->groupBy('status')->get()->getResultArray() as $c) {
            $counts[(string) $c['status']] = (int) $c['n'];
            $counts['all']   += (int) $c['n'];
            $counts['today'] += (int) $c['t'];
            $counts['due']   += (int) $c['d'];
            if (! in_array($c['status'], ['confirmed', 'lost'], true)) {
                $counts['open'] += (int) $c['n'];
            }
        }

        return $this->render('leads/index', [
            // last entered first (the sample dates of the demo company are moved each night, so not by created_at); the follow-ups-due list by follow-up date (oldest due first)
            'rows'     => ($this->request->getGet('due') ? $b->orderBy('next_followup_date')->orderBy('id', 'DESC') : $b->orderBy('id', 'DESC'))->get()->getResultArray(),
            'statuses' => config('Workflow')->leadStatuses,
            'staff'    => staff_can('leads.view'),
            'counts'   => $counts,
            'cities'   => $db->table('leads')->select('city, COUNT(*) n')->where('deleted_at', null)->where("city IS NOT NULL AND city <> ''", null, false)
                ->groupBy('city')->orderBy('city')->get()->getResultArray(),
        ]);
    }

    /**
     * Lead follow-up report for the sales head: per person, the open leads assigned, how many were
     * never followed up, overdue follow-ups, follow-ups done, won and lost in the period, and the
     * time to the first follow-up. Below: the leads that need attention.
     */
    public function team()
    {
        $this->requirePermission('leads.manage');
        $db    = db_connect();
        $g     = $this->request->getGet();
        $from  = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($g['from'] ?? '')) ? $g['from'] : date('Y-m-01');
        $to    = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($g['to'] ?? '')) ? $g['to'] : date('Y-m-d');
        $today = date('Y-m-d');
        $F     = $db->prefixTable('lead_followups');
        $L     = $db->prefixTable('leads');
        $staff = staff_can('leads.view');
        $blank = ['open' => 0, 'never' => 0, 'overdue' => 0, 'today' => 0, 'new' => 0, 'fups' => 0, 'followed' => 0, 'last' => null, 'won' => 0, 'lost' => 0, 'first_h' => [], 'answered' => 0, 'cash' => 0, 'loan' => 0];
        $rows  = [];
        $row   = static function ($k) use (&$rows, $blank) { $rows[$k] ??= $blank; return $k; };

        // Open leads now, by the person they are assigned to
        foreach ($db->table('leads l')->select("l.assigned_to, COUNT(*) n, SUM(l.next_followup_date < '$today') overdue, SUM(l.next_followup_date = '$today') due_today, SUM(NOT EXISTS (SELECT 1 FROM $F f WHERE f.lead_id = l.id)) never, SUM(l.payment_mode = 'cash') cash, SUM(l.payment_mode = 'loan') loan", false)
            ->where('l.deleted_at', null)->whereNotIn('l.status', ['confirmed', 'lost'])->groupBy('l.assigned_to')->get()->getResultArray() as $r) {
            $k = $row((int) $r['assigned_to']);
            $rows[$k]['open'] = (int) $r['n']; $rows[$k]['overdue'] = (int) $r['overdue']; $rows[$k]['today'] = (int) $r['due_today']; $rows[$k]['never'] = (int) $r['never'];
            $rows[$k]['cash'] = (int) $r['cash']; $rows[$k]['loan'] = (int) $r['loan'];
        }
        // Follow-ups written in the period, by the person who wrote them
        foreach ($db->table('lead_followups')->select('created_by, COUNT(*) n, COUNT(DISTINCT lead_id) leads, MAX(created_at) last, SUM(status_after = \'lost\') lost', false)
            ->where('created_at >=', $from . ' 00:00:00')->where('created_at <=', $to . ' 23:59:59')->groupBy('created_by')->get()->getResultArray() as $r) {
            $k = $row((int) $r['created_by']);
            $rows[$k]['fups'] = (int) $r['n']; $rows[$k]['followed'] = (int) $r['leads']; $rows[$k]['last'] = $r['last']; $rows[$k]['lost'] = (int) $r['lost'];
        }
        // New leads in the period (by assignee) and how fast the first follow-up came
        foreach ($db->table('leads l')->select("l.assigned_to, l.created_at, (SELECT MIN(f.created_at) FROM $F f WHERE f.lead_id = l.id) first_at", false)
            ->where('l.deleted_at', null)->where('l.created_at >=', $from . ' 00:00:00')->where('l.created_at <=', $to . ' 23:59:59')->get()->getResultArray() as $r) {
            $k = $row((int) $r['assigned_to']);
            $rows[$k]['new']++;
            if ($r['first_at']) {
                $rows[$k]['answered']++;
                $rows[$k]['first_h'][] = max(0, (strtotime($r['first_at']) - strtotime($r['created_at'])) / 3600);
            }
        }
        // Won: leads that became customers in the period
        foreach ($db->table('customers c')->select('l.assigned_to, COUNT(*) n')->join('leads l', 'l.id = c.lead_id')
            ->where('c.created_at >=', $from . ' 00:00:00')->where('c.created_at <=', $to . ' 23:59:59')->groupBy('l.assigned_to')->get()->getResultArray() as $r) {
            $rows[$row((int) $r['assigned_to'])]['won'] = (int) $r['n'];
        }
        foreach ($rows as &$r) {
            $r['first_h'] = $r['first_h'] ? round(array_sum($r['first_h']) / count($r['first_h']), 1) : null;
        }
        unset($r);
        $total = $blank;
        foreach ($rows as $r) {
            foreach (['open', 'never', 'overdue', 'today', 'new', 'fups', 'followed', 'won', 'lost', 'answered', 'cash', 'loan'] as $c) {
                $total[$c] += $r[$c];
            }
        }
        $unassigned = $rows[0] ?? null;
        unset($rows[0]);
        uksort($rows, static fn ($a, $b) => strcasecmp($staff[$a] ?? user_name($a), $staff[$b] ?? user_name($b)));

        // Leads needing attention: never followed up, or follow-up date passed
        $person = (string) ($g['person'] ?? '');
        $b      = $db->table('leads l')->select("l.id, l.name, l.phone, l.city, l.source, l.status, l.assigned_to, l.next_followup_date, l.created_at, (SELECT MAX(f.created_at) FROM $F f WHERE f.lead_id = l.id) last_at", false)
            ->where('l.deleted_at', null)->whereNotIn('l.status', ['confirmed', 'lost'])
            ->groupStart()->where("NOT EXISTS (SELECT 1 FROM $F f2 WHERE f2.lead_id = l.id)", null, false)->orWhere('l.next_followup_date <', $today)->groupEnd();
        if ($person === 'none') {
            $b->where('l.assigned_to', null);
        } elseif ((int) $person > 0) {
            $b->where('l.assigned_to', (int) $person);
        }
        $attention = $b->orderBy('l.next_followup_date IS NULL', '', false)->orderBy('l.next_followup_date')->orderBy('l.created_at')->limit(300)->get()->getResultArray();

        return $this->render('leads/team', compact('rows', 'total', 'unassigned', 'staff', 'from', 'to', 'attention', 'person', 'today'));
    }

    /** Payment method (cash / bank loan) chosen on the lead page; Save like Assign. */
    public function paymentMode($id)
    {
        $this->requirePermission('leads.manage');
        $lead = $this->findOr404('leads', $id);
        $mode = (string) $this->request->getPost('payment_mode');
        if (! array_key_exists($mode, \App\Libraries\Finance::modes())) {
            return $this->back('Choose cash or bank loan.');
        }
        $db = db_connect();
        $db->table('leads')->where('id', $lead['id'])->update(['payment_mode' => $mode ?: null, 'updated_at' => date('Y-m-d H:i:s')]);
        if ($lead['customer_id']) {
            $db->table('customers')->where('id', $lead['customer_id'])->update(['payment_mode' => $mode ?: null]);
        }

        return redirect()->back()->with('message', 'Payment method saved: ' . \App\Libraries\Finance::MODES[$mode] . '.');
    }

    /** Tell the person the lead(s) were given to (not when you assign to yourself). */
    private function notifyAssigned(int $to, array $ids): void
    {
        if ($to && $to !== (int) auth()->id()) {
            $names = array_column(db_connect()->table('leads')->select('name')->whereIn('id', $ids)->get()->getResultArray(), 'name');
            \App\Libraries\Notifier::users([$to], count($ids) === 1 ? 'New lead assigned: ' . $names[0] : count($ids) . ' leads assigned to you', implode(', ', array_slice($names, 0, 5)), count($ids) === 1 ? 'admin/leads/' . $ids[0] : 'admin/leads?assigned=me');
        }
    }

    /** Assign (or re-assign) one or many leads to a person who has lead access. */
    public function assign()
    {
        $this->requirePermission('leads.manage');
        $ids = array_filter(array_map('intval', (array) $this->request->getPost('ids')));
        $to  = (int) $this->request->getPost('assigned_to');
        if (! $ids) {
            return redirect()->back()->with('error', 'Tick the leads to assign first.');
        }
        if ($to && ! isset(staff_can('leads.view')[$to])) {
            return redirect()->back()->with('error', 'That user has no access to Leads. Give their role "Leads: view" in Roles & Permissions.');
        }
        $db = db_connect();
        $db->table('leads')->whereIn('id', $ids)->where('deleted_at', null)
            ->update(['assigned_to' => $to ?: null, 'updated_at' => date('Y-m-d H:i:s')]);
        $n = $db->affectedRows();
        $this->notifyAssigned($to, $ids);

        return redirect()->back()->with('message', $n . ' lead(s) ' . ($to ? 'assigned to ' . user_name($to) : 'unassigned') . '.');
    }

    public function form($id = null)
    {
        $this->requirePermission('leads.manage');

        return $this->render('leads/form', [
            'row'   => $id ? $this->findOr404('leads', $id) : [],
            'staff' => staff_can('leads.view', $id ? (int) ($this->findOr404('leads', $id)['assigned_to'] ?? 0) : null),
        ]);
    }

    public function save($id = null)
    {
        $this->requirePermission('leads.manage');
        if (! $this->validate([
            'name'  => 'required|max_length[191]',
            'phone' => 'required|max_length[20]',
            'email' => 'permit_empty|valid_email',
            'customer_type' => 'required|in_list[b2b,b2c]',
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }
        $p    = $this->request->getPost() + [
            'email' => '', 'address' => '', 'city' => '', 'source' => '', 'required_kw' => 0, 'monthly_bill' => 0,
            'assigned_to' => '', 'next_followup_date' => '', 'notes' => '',
        ];
        $data = [
            'name' => trim($p['name']), 'phone' => trim($p['phone']), 'email' => ($p['email'] ?? '') ?: null,
            'address' => ($p['address'] ?? '') ?: null, 'city' => ($p['city'] ?? '') ?: null, 'source' => ($p['source'] ?? '') ?: null,
            'customer_type' => customer_type($p['customer_type']), 'required_kw' => (float) $p['required_kw'],
            'monthly_bill' => (float) $p['monthly_bill'], 'assigned_to' => ($p['assigned_to'] ?? '') ?: null,
            'next_followup_date' => ($p['next_followup_date'] ?? '') ?: null, 'notes' => ($p['notes'] ?? '') ?: null,
        ];
        if (array_key_exists('payment_mode', $p)) {
            $data['payment_mode'] = array_key_exists($p['payment_mode'], \App\Libraries\Finance::modes()) && $p['payment_mode'] !== '' ? $p['payment_mode'] : null;
        }
        if (isset($p['status']) && array_key_exists($p['status'], config('Workflow')->leadStatuses) && $p['status'] !== 'confirmed') {
            $data['status'] = $p['status'];
        }

        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        if (! $id) {
            $dupe = $db->table('leads')->where(['phone' => $data['phone'], 'deleted_at' => null])->get()->getRowArray();
            if ($dupe && ! $this->request->getPost('allow_duplicate')) {
                return $this->back('A lead with this phone number already exists: ' . $dupe['name'] . '. Tick "save anyway" to add it again.');
            }
            $db->table('leads')->insert($data + ['created_by' => auth()->id(), 'created_at' => $now, 'updated_at' => $now]);
            $id = $db->insertID();
            if ($data['assigned_to'] && (int) $data['assigned_to'] !== (int) auth()->id()) {
                \App\Libraries\Notifier::users([(int) $data['assigned_to']], 'New lead assigned: ' . $data['name'], $data['phone'] . ' ' . ($data['city'] ?? ''), 'admin/leads/' . $id);
            }
        } else {
            $this->findOr404('leads', $id);
            $db->table('leads')->where('id', (int) $id)->update($data + ['updated_at' => $now]);
        }

        return redirect()->to('admin/leads/' . $id)->with('message', 'Lead saved.');
    }

    public function show($id)
    {
        $this->requirePermission('leads.view');
        $lead = $this->findOr404('leads', $id);
        if ($lead['deleted_at']) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return $this->render('leads/show', [
            'lead'      => $lead,
            'followups' => db_connect()->table('lead_followups')->where('lead_id', $lead['id'])->orderBy('id', 'DESC')->get()->getResultArray(),
            // Quotations made for this lead (or for the customer it became), newest first.
            'quotes'    => can('quotations.view') || can('quotations.manage') ? db_connect()->table('quotations')
                ->groupStart()->where('lead_id', $lead['id'])->orGroupStart()->where('customer_id', $lead['customer_id'] ?: -1)->groupEnd()->groupEnd()
                ->orderBy('id', 'DESC')->get()->getResultArray() : [],
            'statuses'  => config('Workflow')->leadStatuses,
            'staff'     => staff_can('leads.view', (int) $lead['assigned_to']),
            'series'    => \App\Libraries\LeadSeries::since() !== null && trim((string) $lead['phone']) !== '' ? \App\Libraries\LeadSeries::forLead($lead) : [],
        ]);
    }

    public function followup($id)
    {
        $this->requirePermission('leads.manage');
        $lead   = $this->findOr404('leads', $id);
        $status = $this->request->getPost('status');
        if (! array_key_exists($status, config('Workflow')->leadStatuses) || $status === 'confirmed') {
            $status = $lead['status'];
        }
        $note = trim((string) $this->request->getPost('note'));
        if ($note === '') {
            return $this->back('Write what was discussed.');
        }
        $next = $this->request->getPost('next_followup_date') ?: null;

        $db = db_connect();
        $db->table('lead_followups')->insert([
            'lead_id' => $lead['id'], 'note' => $note, 'status_after' => $status,
            'next_followup_date' => $next, 'created_by' => auth()->id(), 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $db->table('leads')->where('id', $lead['id'])->update([
            'status' => $status, 'next_followup_date' => $next,
            'lost_reason' => $status === 'lost' ? $note : null, 'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to('admin/leads/' . $lead['id'])->with('message', 'Follow-up saved.');
    }

    /** Lead confirmed → becomes a customer (B2B / B2C). */
    /** Leads: delete (permission leads.delete). A lead converted to a customer stays. */
    public function delete($id)
    {
        $this->requirePermission('leads.delete');
        $lead = $this->findOr404('leads', $id);
        if ($lead['deleted_at']) {
            return redirect()->to('admin/leads');
        }
        if ($lead['customer_id']) {
            return $this->back('This lead is already a customer. Delete the customer instead, if needed.');
        }
        db_connect()->table('leads')->where('id', $lead['id'])->update(['deleted_at' => date('Y-m-d H:i:s')]);
        \App\Libraries\Workflow::log('lead', (int) $lead['id'], 'deleted', 'Lead ' . $lead['name'] . ' (' . $lead['phone'] . ') deleted');

        return redirect()->to('admin/leads')->with('message', 'Lead ' . $lead['name'] . ' deleted.');
    }

    public function convert($id)
    {
        $this->requirePermission('leads.manage');
        $this->requirePermission('customers.manage');
        $lead = $this->findOr404('leads', $id);
        if ($lead['customer_id']) {
            return redirect()->to('admin/customers/' . $lead['customer_id']);
        }
        $type = customer_type(in_array($this->request->getPost('type'), ['b2b', 'b2c'], true) ? $this->request->getPost('type') : $lead['customer_type']);

        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        $db->transStart();
        $db->table('customers')->insert([
            'type' => $type, 'name' => $lead['name'], 'phone' => $lead['phone'], 'email' => $lead['email'],
            'address' => $lead['address'], 'city' => $lead['city'], 'state' => setting('Solar.companyState'),
            'lead_id' => $lead['id'], 'notes' => $lead['notes'], 'payment_mode' => $lead['payment_mode'] ?? null,
            'created_by' => auth()->id(), 'created_at' => $now, 'updated_at' => $now,
        ]);
        $customerId = $db->insertID();
        $db->table('leads')->where('id', $lead['id'])->update(['status' => 'confirmed', 'customer_id' => $customerId, 'updated_at' => $now]);
        Documents::moveToCustomer((int) $lead['id'], (int) $customerId);
        $pno = '';
        if (setting('Solar.projectWhen') === 'customer') { // Settings → Projects: the project starts now, the invoice joins it later
            $pid = \App\Libraries\Workflow::createProjectForCustomer((int) $customerId, (float) ($lead['required_kw'] ?? 0));
            $pno = (string) $db->table('projects')->select('project_no')->where('id', $pid)->get()->getRow()->project_no;
        }
        $db->transComplete();

        return redirect()->to('admin/customers/' . $customerId . '/edit')->with('message', 'Lead converted to a customer' . ($pno !== '' ? ' and project ' . $pno . ' started' : '') . '. Check the details, then create the invoice.');
    }
}
