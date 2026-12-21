<?php

namespace App\Controllers\Admin;

use App\Libraries\Ledger;
use App\Libraries\Numbering;

/**
 * Accounts: ledger master, manual journal / contra vouchers, ledger report,
 * day book and trial balance.
 */
class Ledgers extends AdminController
{
    public function index()
    {
        $this->requirePermission('accounts.view');
        $b = db_connect()->table('ledgers')->orderBy('group_name')->orderBy('name');
        if ($g = $this->request->getGet('group')) {
            $b->where('group_name', $g);
        }

        return $this->render('ledgers/index', ['rows' => $b->get()->getResultArray()]);
    }

    /** Manual ledger (capital, loans, fixed assets…). Customer/supplier/bank ledgers are created automatically. */
    public function store()
    {
        $this->requirePermission('accounts.manage');
        $name  = trim((string) $this->request->getPost('name'));
        $group = $this->request->getPost('group_name');
        if ($name === '' || ! in_array($group, Ledger::GROUPS, true)) {
            return $this->back('Enter a name and choose a group.');
        }
        if (db_connect()->table('ledgers')->where('name', $name)->countAllResults()) {
            return $this->back('A ledger with this name already exists.');
        }
        $ob  = (float) $this->request->getPost('opening_balance');
        $now = date('Y-m-d H:i:s');
        db_connect()->table('ledgers')->insert([
            'name' => $name, 'group_name' => $group, 'ref_type' => 'manual',
            'opening_balance' => $this->request->getPost('opening_type') === 'Cr' ? -$ob : $ob,
            'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return redirect()->back()->with('message', 'Ledger created.');
    }

    public function show($id)
    {
        $this->requirePermission('accounts.view');
        $ledger = $this->findOr404('ledgers', $id);
        [$from, $to] = fy_range();
        $rows = db_connect()->table('voucher_entries e')
            ->select('v.id AS voucher_id, v.voucher_type, v.voucher_no, v.voucher_date, v.narration, v.ref_type, v.ref_id, e.debit, e.credit')
            ->join('vouchers v', 'v.id = e.voucher_id')
            ->where('e.ledger_id', $ledger['id'])->where('v.voucher_date >=', $from)->where('v.voucher_date <=', $to)
            ->orderBy('v.voucher_date')->orderBy('v.id')->get()->getResultArray();

        return $this->render('ledgers/show', [
            'ledger' => $ledger, 'rows' => $rows, 'from' => $from, 'to' => $to,
            'opening' => Ledger::balanceBefore((int) $ledger['id'], $from),
        ]);
    }

    public function dayBook()
    {
        $this->requirePermission('accounts.view');
        [$from, $to] = fy_range();
        if (! service('request')->getGet('from')) {
            $from = $to = date('Y-m-d');
        }
        $db  = db_connect();
        $b   = $db->table('vouchers')->where('voucher_date >=', $from)->where('voucher_date <=', $to);
        if ($t = $this->request->getGet('type')) {
            $b->where('voucher_type', $t);
        }
        $vouchers = $b->orderBy('voucher_date', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray(); // last first
        $entries  = [];
        if ($vouchers) {
            foreach ($db->table('voucher_entries e')->select('e.*, l.name')->join('ledgers l', 'l.id = e.ledger_id')
                ->whereIn('e.voucher_id', array_column($vouchers, 'id'))->orderBy('e.debit', 'DESC')->get()->getResultArray() as $e) {
                $entries[$e['voucher_id']][] = $e;
            }
        }

        return $this->render('ledgers/daybook', ['vouchers' => $vouchers, 'entries' => $entries, 'from' => $from, 'to' => $to]);
    }

    public function trialBalance()
    {
        $this->requirePermission('accounts.view');
        [$from, $to] = fy_range();
        $db   = db_connect();
        $move = [];
        foreach ($db->table('voucher_entries e')->select('e.ledger_id, SUM(e.debit) AS dr, SUM(e.credit) AS cr')
            ->join('vouchers v', 'v.id = e.voucher_id')->where('v.voucher_date <=', $to)
            ->groupBy('e.ledger_id')->get()->getResultArray() as $m) {
            $move[$m['ledger_id']] = (float) $m['dr'] - (float) $m['cr'];
        }
        $rows = [];
        foreach ($db->table('ledgers')->orderBy('group_name')->orderBy('name')->get()->getResultArray() as $l) {
            $bal = round((float) $l['opening_balance'] + ($move[$l['id']] ?? 0), 2);
            if (abs($bal) >= 0.01) {
                $rows[] = $l + ['balance' => $bal];
            }
        }

        return $this->render('ledgers/trial', ['rows' => $rows, 'to' => $to, 'from' => $from]);
    }

    public function journal($id = null)
    {
        $this->requirePermission('accounts.manage');
        $voucher = null;
        $lines   = [];
        if ($id) {
            $voucher = $this->findOr404('vouchers', $id);
            if ($voucher['ref_type'] !== 'manual') {
                return $this->back($this->sourceMessage($voucher));
            }
            $lines = db_connect()->table('voucher_entries')->where('voucher_id', $voucher['id'])->orderBy('debit', 'DESC')->orderBy('id')->get()->getResultArray();
        }

        $ledgers = [];
        foreach (db_connect()->table('ledgers')->orderBy('name')->get()->getResultArray() as $l) {
            // Inactive ledgers stay listed only when the voucher being edited uses them.
            if ($l['is_active'] || in_array($l['id'], array_column($lines, 'ledger_id'))) {
                $ledgers[$l['id']] = $l['name'] . ' (' . $l['group_name'] . ')';
            }
        }

        return $this->render('ledgers/journal', [
            'ledgers' => $ledgers, 'voucher' => $voucher, 'lines' => $lines,
            'nextNo'  => $voucher ? $voucher['voucher_no'] : Numbering::next('vouchers', 'voucher_no', (string) setting('Solar.journalPrefix')),
        ]);
    }

    public function storeJournal()
    {
        return $this->saveJournal();
    }

    /** Edit a manual journal / contra voucher: same number, lines replaced. */
    public function updateJournal($id)
    {
        return $this->saveJournal((int) $id);
    }

    private function saveJournal(?int $id = null)
    {
        $this->requirePermission('accounts.manage');
        $old = null;
        if ($id) {
            $old = $this->findOr404('vouchers', $id);
            if ($old['ref_type'] !== 'manual') {
                return $this->back($this->sourceMessage($old));
            }
        }
        $p    = $this->request->getPost();
        $type = ($p['voucher_type'] ?? '') === 'Contra' ? 'Contra' : 'Journal';
        if (empty($p['voucher_date']) || trim((string) ($p['narration'] ?? '')) === '') {
            return $this->back('Enter the date and narration.');
        }
        $entries = [];
        foreach ((array) ($p['lines'] ?? []) as $l) {
            if (! empty($l['ledger_id']) && ((float) ($l['debit'] ?? 0) > 0 || (float) ($l['credit'] ?? 0) > 0)) {
                $entries[] = [(int) $l['ledger_id'], (float) ($l['debit'] ?? 0), (float) ($l['credit'] ?? 0)];
            }
        }
        if (count($entries) < 2) {
            return $this->back('A voucher needs at least two lines.');
        }
        $db = db_connect();
        $db->transException(true)->transStart();
        try {
            if ($old) {
                $no = $old['voucher_no'];
                $db->table('voucher_entries')->where('voucher_id', $old['id'])->delete();
                $db->table('vouchers')->where('id', $old['id'])->delete();
            } else {
                $no = Numbering::next('vouchers', 'voucher_no', (string) setting('Solar.journalPrefix'), $p['voucher_date']);
            }
            Ledger::post($type, $no, $p['voucher_date'], trim($p['narration']), 'manual', null, $entries);
            $db->transComplete();
        } catch (\Throwable $e) {
            $db->transRollback();

            return $this->back($e->getMessage());
        }

        return redirect()->to('admin/accounts/day-book?from=' . $p['voucher_date'] . '&to=' . $p['voucher_date'])->with('message', $type . ' voucher ' . $no . ($old ? ' updated.' : ' saved.'));
    }

    /** Where to change a voucher that was made by a document (invoice, expense …). */
    private function sourceMessage(array $v): string
    {
        return 'This voucher was made from a ' . str_replace('_', ' ', (string) $v['ref_type']) . '. Edit that entry instead; its voucher is updated by itself.';
    }

    /** Edit page of the master a ledger belongs to, or null when the ledger is edited here. */
    public static function masterEditUrl(array $l): ?string
    {
        $map = ['income_head' => 'income-heads', 'expense_head' => 'expense-heads', 'supplier' => 'suppliers', 'account' => 'bank-accounts', 'customer' => 'customers'];

        return isset($map[$l['ref_type'] ?? '']) && $l['ref_id'] ? 'admin/' . $map[$l['ref_type']] . '/' . $l['ref_id'] . '/edit' : null;
    }

    /** Manual ledgers: name, group, opening balance. Ledgers of a master (head, supplier …) are edited there. */
    public function edit($id)
    {
        $this->requirePermission('accounts.manage');
        $l = $this->findOr404('ledgers', $id);
        if ($url = self::masterEditUrl($l)) {
            return redirect()->to($url);
        }

        return $this->render('ledgers/edit', ['l' => $l]);
    }

    public function update($id)
    {
        $this->requirePermission('accounts.manage');
        $l = $this->findOr404('ledgers', $id);
        if (self::masterEditUrl($l)) {
            return $this->back('Edit this ledger from its master.');
        }
        $manual = $l['ref_type'] === 'manual' || $l['ref_type'] === null || $l['ref_type'] === '';
        $name   = trim((string) $this->request->getPost('name'));
        $group  = (string) $this->request->getPost('group_name');
        if ($manual && ($name === '' || ! in_array($group, Ledger::GROUPS, true))) {
            return $this->back('Enter a name and choose a group.');
        }
        if ($manual && db_connect()->table('ledgers')->where('name', $name)->where('id !=', $l['id'])->countAllResults()) {
            return $this->back('A ledger with this name already exists.');
        }
        $ob   = round((float) $this->request->getPost('opening_balance'), 2);
        $data = [
            'opening_balance' => $this->request->getPost('opening_type') === 'Cr' ? -$ob : $ob,
            'is_active'       => $this->request->getPost('is_active') ? 1 : 0,
            'updated_at'      => date('Y-m-d H:i:s'),
        ];
        if ($manual) {
            $data += ['name' => $name, 'group_name' => $group];
        }
        db_connect()->table('ledgers')->where('id', $l['id'])->update($data);

        return redirect()->to('admin/ledgers')->with('message', 'Ledger saved: ' . ($data['name'] ?? $l['name']) . '.');
    }

    public function deleteJournal($id)
    {
        $this->requirePermission('accounts.manage');
        $v = $this->findOr404('vouchers', $id);
        if ($v['ref_type'] !== 'manual') {
            return $this->back('Only manual journal / contra vouchers can be deleted here. Delete or cancel the source document instead.');
        }
        db_connect()->table('voucher_entries')->where('voucher_id', $v['id'])->delete();
        db_connect()->table('vouchers')->where('id', $v['id'])->delete();

        return redirect()->back()->with('message', 'Voucher deleted.');
    }
}
