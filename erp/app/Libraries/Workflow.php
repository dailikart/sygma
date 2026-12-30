<?php

namespace App\Libraries;

use RuntimeException;

/**
 * Installation workflow engine.
 *
 * Invoice → project → stages (survey → dispatch → delivery → installation →
 * EB / net meter → subsidy*) → completed.  (*subsidy customers only)
 */
class Workflow
{
    public static function config(): \Config\Workflow
    {
        return config('Workflow');
    }

    public static function stageTitle(string $stage): string
    {
        return self::config()->stages[$stage]['title'] ?? ucfirst(str_replace('_', ' ', $stage));
    }

    /**
     * Stages this company uses (options switched off in Modules & Options are
     * left out). With $subsidyType, subsidy-only stages need a subsidy project.
     * A product-sale project ($productSale) has only the product-sale stages (dispatch).
     */
    public static function activeStages(?string $subsidyType = null, bool $productSale = false): array
    {
        $only = self::config()->b2bStages;

        return array_filter(self::config()->stages, static function (array $s, string $key) use ($subsidyType, $productSale, $only): bool {
            if (! empty($s['option']) && ! Features::on($s['option'])) {
                return false;
            }
            if ($productSale) {
                return in_array($key, $only, true);
            }

            return ! ($subsidyType !== null && ! empty($s['subsidy_only']) && $subsidyType !== 'subsidy');
        }, ARRAY_FILTER_USE_BOTH);
    }

    /** Product sale (no installation stage): no survey, installation or completion certificate. */
    public static function isProductSale(int $projectId): bool
    {
        return ! db_connect()->table('project_stages')->where(['project_id' => $projectId, 'stage' => 'installation'])->countAllResults();
    }

    /**
     * Turns an open project into a product sale: survey / application / delivery / installation / EB /
     * subsidy stages not done yet are removed (done ones stay as history). With the dispatch already
     * done, the project is completed.
     */
    public static function makeProductSale(int $projectId): void
    {
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        $db->table('project_stages')->where('project_id', $projectId)->whereNotIn('stage', self::config()->b2bStages)->whereIn('status', ['pending', 'active', 'rejected'])->delete();
        $db->table('project_stages')->where(['project_id' => $projectId, 'stage' => 'installation'])->delete(); // a done installation would make it an installation again
        self::log('project', $projectId, 'product_sale', 'Changed to a product sale: only material dispatch remains.');
        $left = $db->table('project_stages')->where('project_id', $projectId)->whereIn('status', ['pending', 'active'])->orderBy('sequence')->get()->getResultArray();
        $db->table('projects')->where('id', $projectId)->update(['status' => 'active', 'updated_at' => $now]);
        if (! array_filter($left, static fn ($r) => $r['status'] === 'active')) {
            self::activateNext($projectId); // dispatch, or completes the project
        } else {
            $db->table('projects')->where('id', $projectId)->update(['current_stage' => $left[0]['stage']]);
        }
    }

    /** Default person for each project stage (Settings → Project stage staff): [stage => userId]. */
    public static function stageStaff(): array
    {
        $map   = json_decode((string) setting('Solar.stageStaff'), true) ?: [];
        $staff = staff_options();

        return array_filter(array_map('intval', $map), static fn ($uid) => isset($staff[$uid]));
    }

    /**
     * Undo "dispatch only": a product-sale project gets all its installation stages back
     * (survey, application, installation, EB, subsidy …). Stages already done stay done;
     * the work restarts at the first stage not done.
     */
    public static function makeInstallation(int $projectId): void
    {
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');
        $p   = $db->table('projects')->where('id', $projectId)->get()->getRowArray();
        $have = [];
        foreach ($db->table('project_stages')->where('project_id', $projectId)->get()->getResultArray() as $r) {
            $have[$r['stage']] = $r;
        }
        $seq = 0;
        foreach (array_keys(self::activeStages((string) $p['subsidy_type'], false)) as $key) {
            $seq++;
            if (isset($have[$key])) {
                $db->table('project_stages')->where('id', $have[$key]['id'])->update(['sequence' => $seq]);
            } else {
                $db->table('project_stages')->insert(['project_id' => $projectId, 'stage' => $key, 'sequence' => $seq, 'status' => 'pending', 'assigned_to' => self::stageStaff()[$key] ?? null,
                    'data' => json_encode($key === 'subsidy' ? ['status' => 'not_applied'] : [])]);
            }
        }
        $db->table('project_stages')->where(['project_id' => $projectId, 'status' => 'active'])->update(['status' => 'pending']); // restart at the first stage not done
        $db->table('projects')->where('id', $projectId)->update(['status' => 'active', 'completed_at' => null, 'updated_at' => $now]);
        self::log('project', $projectId, 'installation', 'Changed back to a full installation project: all stages restored.');
        self::activateNext($projectId);
    }

    /**
     * Settings → Projects "the lead is converted to a customer": the project starts then, without an
     * invoice (size from the lead). The invoice made later joins it (attachInvoice).
     */
    public static function createProjectForCustomer(int $customerId, float $kw = 0): int
    {
        $db       = db_connect();
        $customer = $db->table('customers')->where('id', $customerId)->get()->getRowArray();
        $kit      = $kw > 0 ? $db->table('kits')->where('is_active', 1)->where('capacity_kw >=', $kw)->orderBy('capacity_kw', 'ASC')->limit(1)->get()->getRowArray() : null;
        $now      = date('Y-m-d H:i:s');
        $db->table('projects')->insert([
            'project_no'    => Numbering::next('projects', 'project_no', setting('Solar.projectPrefix'), date('Y-m-d')),
            'customer_id'   => $customerId,
            'customer_type' => $customer['type'],
            'capacity_kw'   => $kw,
            'kit_id'        => $kit['id'] ?? null,
            'site_address'  => trim(($customer['address'] ?? '') . ', ' . ($customer['city'] ?? ''), ', '),
            'status'        => 'active',
            'created_by'    => auth()->id(),
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);
        $projectId = (int) $db->insertID();
        $seq   = 0;
        $staff = self::stageStaff();
        foreach (array_keys(self::activeStages(null, false)) as $key) {
            $db->table('project_stages')->insert(['project_id' => $projectId, 'stage' => $key, 'sequence' => ++$seq, 'status' => 'pending',
                'assigned_to' => $staff[$key] ?? null, 'data' => json_encode($key === 'subsidy' ? ['status' => 'not_applied'] : [])]);
        }
        self::log('project', $projectId, 'created', 'Project created when ' . $customer['name'] . ' became a customer (the invoice joins it when it is made)');
        self::activateNext($projectId);

        return $projectId;
    }

    /** The open project of this customer still waiting for its invoice, or null. */
    public static function waitingProject(int $customerId): ?array
    {
        return db_connect()->table('projects')->where(['customer_id' => $customerId, 'invoice_id' => null])->whereNotIn('status', ['completed', 'cancelled'])
            ->orderBy('id', 'DESC')->get()->getRowArray() ?: null;
    }

    /** The invoice joins the customer's waiting project: size, subsidy type and installation type come from it. */
    public static function attachInvoice(int $projectId, int $invoiceId, ?int $kitId = null): void
    {
        $db  = db_connect();
        $inv = $db->table('invoices')->where('id', $invoiceId)->get()->getRowArray();
        $p   = $db->table('projects')->where('id', $projectId)->get()->getRowArray();
        $kit = $kitId ?: (int) $p['kit_id'];
        if (! $kitId && (float) $inv['capacity_kw'] > 0 && (float) $inv['capacity_kw'] !== (float) $p['capacity_kw']) {
            $kit = (int) ($db->table('kits')->select('id')->where('is_active', 1)->where('capacity_kw >=', $inv['capacity_kw'])->orderBy('capacity_kw', 'ASC')->limit(1)->get()->getRow()->id ?? 0);
        }
        $db->table('projects')->where('id', $projectId)->update([
            'invoice_id' => $invoiceId, 'capacity_kw' => (float) $inv['capacity_kw'] > 0 ? $inv['capacity_kw'] : $p['capacity_kw'],
            'subsidy_type' => $inv['subsidy_type'], 'installation_type_id' => $inv['installation_type_id'], 'kit_id' => $kit ?: null, 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $db->table('invoices')->where('id', $invoiceId)->update(['project_id' => $projectId]);
        if ((string) $inv['subsidy_type'] !== 'subsidy') { // non-subsidy: subsidy-only stages not done are dropped
            $only = array_keys(array_filter(self::config()->stages, static fn ($s) => ! empty($s['subsidy_only'])));
            if ($only) {
                $db->table('project_stages')->where('project_id', $projectId)->whereIn('stage', $only)->whereIn('status', ['pending', 'rejected'])->delete();
            }
        }
        self::log('project', $projectId, 'invoice', 'Invoice ' . $inv['invoice_no'] . ' joined this project');
    }

    /**
     * Creates the project and its stages for an invoice and activates the first stage.
     */

    public static function createProject(int $invoiceId, ?int $kitId = null, string $kind = ''): int
    {
        $db       = db_connect();
        $invoice  = $db->table('invoices')->where('id', $invoiceId)->get()->getRowArray();
        $customer = $db->table('customers')->where('id', $invoice['customer_id'])->get()->getRowArray();
        $productSale = $kind === 'product_sale' || ($kind !== 'installation' && $customer['type'] === 'b2b');

        // Pick the kit for the system size (exact kW match, else the next bigger kit).
        $kitQ = $db->table('kits')->where('is_active', 1)->where('capacity_kw >=', $invoice['capacity_kw']);
        if ($invoice['installation_type_id']) {
            $kitQ->groupStart()->where('installation_type_id', $invoice['installation_type_id'])->orWhere('installation_type_id', null)->groupEnd()
                ->orderBy('installation_type_id IS NULL', '', false);
        }
        $kit = $kitId ? $db->table('kits')->where('id', $kitId)->get()->getRowArray() : null;
        $kit ??= $kitQ->orderBy('capacity_kw', 'ASC')->limit(1)->get()->getRowArray();

        $db->table('projects')->insert([
            'project_no'    => Numbering::next('projects', 'project_no', setting('Solar.projectPrefix'), $invoice['invoice_date']),
            'customer_id'   => $customer['id'],
            'invoice_id'    => $invoiceId,
            'customer_type' => $customer['type'],
            'subsidy_type'  => $invoice['subsidy_type'],
            'capacity_kw'   => $invoice['capacity_kw'],
            'installation_type_id' => $invoice['installation_type_id'],
            'kit_id'        => $kit['id'] ?? null,
            'site_address'  => trim(($customer['address'] ?? '') . ', ' . ($customer['city'] ?? ''), ', '),
            'status'        => 'active',
            'created_by'    => auth()->id(),
            'created_at'    => date('Y-m-d H:i:s'),
            'updated_at'    => date('Y-m-d H:i:s'),
        ]);
        $projectId = (int) $db->insertID();
        $db->table('invoices')->where('id', $invoiceId)->update(['project_id' => $projectId]);

        $seq   = 0;
        $staff = self::stageStaff();
        foreach (self::activeStages((string) $invoice['subsidy_type'], $productSale) as $key => $stage) {
            $db->table('project_stages')->insert([
                'project_id' => $projectId,
                'stage'      => $key,
                'sequence'   => ++$seq,
                'status'     => 'pending',
                'assigned_to' => $staff[$key] ?? null,
                'data'       => json_encode($key === 'subsidy' ? ['status' => 'not_applied'] : []),
            ]);
        }

        self::log('project', $projectId, 'created', 'Project created from invoice ' . $invoice['invoice_no'] . ($productSale ? ' (product sale: dispatch only)' : ''));
        self::activateNext($projectId);

        return $projectId;
    }

    public static function stages(int $projectId): array
    {
        $rows = db_connect()->table('project_stages')->where('project_id', $projectId)
            ->orderBy('sequence')->get()->getResultArray();
        foreach ($rows as &$r) {
            $r['data'] = json_decode($r['data'] ?? '[]', true) ?: [];
        }

        return $rows;
    }

    public static function stage(int $projectId, string $stage): ?array
    {
        foreach (self::stages($projectId) as $s) {
            if ($s['stage'] === $stage) {
                return $s;
            }
        }

        return null;
    }

    /** Can the logged-in user work on this stage? */
    public static function canAct(array $stageRow): bool
    {
        $user = auth()->user();
        if ($user === null) {
            return false;
        }
        $perm = self::config()->stages[$stageRow['stage']]['permission'] ?? null;

        return $user->can('projects.manage')
            || ($perm && $user->can($perm))
            || ((int) $stageRow['assigned_to'] === (int) $user->id);
    }

    /** Activates the first pending stage, or completes the project when none are left. */
    public static function activateNext(int $projectId): void
    {
        $db   = db_connect();
        $next = $db->table('project_stages')->where(['project_id' => $projectId, 'status' => 'pending'])
            ->orderBy('sequence')->limit(1)->get()->getRowArray();

        if ($next === null) {
            $db->table('projects')->where('id', $projectId)->update([
                'status' => 'completed', 'current_stage' => 'completed',
                'completed_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            ]);
            self::log('project', $projectId, 'completed', 'All stages completed. Project closed.');
            self::notifyCreator($projectId, 'Project completed', 'All stages are completed and the project is closed.');

            return;
        }

        $db->table('project_stages')->where('id', $next['id'])->update([
            'status' => 'active', 'started_at' => date('Y-m-d H:i:s'),
        ]);
        $db->table('projects')->where('id', $projectId)->update([
            'current_stage' => $next['stage'], 'updated_at' => date('Y-m-d H:i:s'),
        ]);
        if ($next['stage'] === 'payment' && self::paymentPending($projectId, json_decode((string) ($next['data'] ?? ''), true) ?: []) === null) {
            self::complete($projectId, 'payment', ['auto' => 'Already paid']); // nothing to wait for

            return;
        }
        self::notifyStage($projectId, $next['stage'], $next['assigned_to'] ? (int) $next['assigned_to'] : null);
    }

    /**
     * Marks a stage done (after its gate checks) and moves to the next stage.
     */
    public static function complete(int $projectId, string $stage, array $data = [], ?string $notes = null): void
    {
        $row = self::stage($projectId, $stage);
        if ($row === null || $row['status'] !== 'active') {
            throw new RuntimeException('This stage is not active.');
        }

        $merged = array_merge($row['data'], $data);
        self::checkGate($projectId, $stage, $merged);

        db_connect()->table('project_stages')->where('id', $row['id'])->update([
            'status'       => 'done',
            'data'         => json_encode($merged),
            'notes'        => $notes ?? $row['notes'],
            'completed_at' => date('Y-m-d H:i:s'),
            'completed_by' => auth()->id(),
        ]);
        self::log('project', $projectId, 'stage_done', self::stageTitle($stage) . ' completed');
        self::activateNext($projectId);
    }

    /** Saves stage data without completing it (partial progress). */
    public static function save(int $projectId, string $stage, array $data, ?string $notes = null): void
    {
        $row = self::stage($projectId, $stage);
        if ($row === null) {
            throw new RuntimeException('Stage not found.');
        }
        db_connect()->table('project_stages')->where('id', $row['id'])->update([
            'data'  => json_encode(array_merge($row['data'], $data)),
            'notes' => $notes ?? $row['notes'],
        ]);
    }

    /** Survey rejected: project goes on hold and the creator / admins are told. */
    public static function rejectSurvey(int $projectId, string $reason): void
    {
        $row = self::stage($projectId, 'survey');
        db_connect()->table('project_stages')->where('id', $row['id'])->update([
            'status' => 'rejected', 'notes' => $reason,
            'data'   => json_encode(array_merge($row['data'], ['approved' => 'no'])),
            'completed_at' => date('Y-m-d H:i:s'), 'completed_by' => auth()->id(),
        ]);
        db_connect()->table('projects')->where('id', $projectId)->update(['status' => 'on_hold', 'updated_at' => date('Y-m-d H:i:s')]);
        self::log('project', $projectId, 'survey_rejected', 'Site survey rejected: ' . $reason);
        self::notifyCreator($projectId, 'Site survey rejected', $reason);
        Notifier::role('admin', 'Site survey rejected', $reason, 'admin/projects/' . $projectId);
    }

    /** Re-opens a rejected survey (e.g. after the customer fixes the site). */
    public static function reopenSurvey(int $projectId): void
    {
        $row = self::stage($projectId, 'survey');
        db_connect()->table('project_stages')->where('id', $row['id'])->update([
            'status' => 'active', 'started_at' => date('Y-m-d H:i:s'), 'completed_at' => null,
        ]);
        db_connect()->table('projects')->where('id', $projectId)->update(['status' => 'active', 'current_stage' => 'survey']);
        self::log('project', $projectId, 'survey_reopened', 'Site survey reopened');
        self::notifyStage($projectId, 'survey', $row['assigned_to'] ? (int) $row['assigned_to'] : null);
    }

    public static function assign(int $stageId, ?int $userId, ?string $plannedDate = null): void
    {
        $db  = db_connect();
        $row = $db->table('project_stages')->where('id', $stageId)->get()->getRowArray();
        $db->table('project_stages')->where('id', $stageId)->update([
            'assigned_to' => $userId ?: null, 'planned_date' => $plannedDate ?: null,
        ]);
        if ($userId && in_array($row['status'], ['active', 'pending'], true)) {
            $project = $db->table('projects')->where('id', $row['project_id'])->get()->getRowArray();
            Notifier::users([$userId], 'Assigned: ' . self::stageTitle($row['stage']) . ' – ' . $project['project_no'],
                'You have been assigned this stage' . ($plannedDate ? ' for ' . date('d-m-Y', strtotime($plannedDate)) : '') . '.',
                'admin/projects/' . $row['project_id']);
        }
        self::log('project', (int) $row['project_id'], 'assigned', self::stageTitle($row['stage']) . ' assigned to user #' . (int) $userId);
    }

    /**
     * Rules a stage must meet before it can be completed.
     */
    public static function checkGate(int $projectId, string $stage, array $data): void
    {
        $db = db_connect();

        switch ($stage) {
            case 'survey':
                if (($data['approved'] ?? '') !== 'yes') {
                    throw new RuntimeException('Approve the site to complete the survey.');
                }
                break;

            case 'application':
                if (($data['status'] ?? '') !== 'completed') {
                    throw new RuntimeException('Set the application status to Completed (after it is approved on the PM Surya Ghar portal).');
                }
                break;

            case 'payment':
                if ($why = self::paymentPending($projectId, $data)) {
                    throw new RuntimeException($why);
                }
                break;

            case 'dispatch':
                if (! $db->table('dispatches')->where('project_id', $projectId)->whereIn('status', ['dispatched', 'delivered'])->countAllResults()) {
                    throw new RuntimeException('Dispatch the material first.');
                }
                break;

            case 'delivery':
                if ($db->table('dispatches')->where(['project_id' => $projectId, 'status' => 'dispatched'])->countAllResults()) {
                    throw new RuntimeException('Mark all dispatches as delivered first.');
                }
                if (! self::hasFile($projectId, 'delivery', 'delivery_photo')) {
                    throw new RuntimeException('Upload the delivery photo.');
                }
                break;

            case 'installation':
                $missing = [];
                foreach (['panel_photo' => 'panel photo', 'net_meter_agreement' => 'net-meter agreement', 'panel_serial_photo' => 'panel serial number photo'] as $label => $name) {
                    if (! self::hasFile($projectId, 'installation', $label)) {
                        $missing[] = $name;
                    }
                }
                if (trim($data['inverter_serial'] ?? '') === '') {
                    $missing[] = 'inverter serial number';
                }
                if (trim($data['panel_serials'] ?? '') === '') {
                    $missing[] = 'panel serial numbers';
                }
                if ($missing !== []) {
                    throw new RuntimeException('Still needed: ' . implode(', ', $missing) . '.');
                }
                break;

            case 'dcr':
                if (! self::hasFile($projectId, 'dcr', 'dcr_certificate')) {
                    throw new RuntimeException('Upload the DCR certificate.');
                }
                if (trim($data['submission_ref'] ?? '') === '') {
                    throw new RuntimeException('Enter the installation submission / portal reference number.');
                }
                $need = [];
                if (trim($data['panel_serials'] ?? '') === '') {
                    $need[] = 'panel serial numbers';
                }
                if (trim($data['inverter_serial'] ?? '') === '') {
                    $need[] = 'inverter serial number';
                }
                if ($need) {
                    throw new RuntimeException('Type the ' . implode(' and the ', $need) . ' (they print on the invoice).');
                }
                break;

            case 'eb_process':
                $pending = [];
                foreach (self::config()->ebSteps as $key => $title) {
                    if (empty($data['steps'][$key])) {
                        $pending[] = $title;
                    }
                }
                if ($pending) {
                    throw new RuntimeException('Tick every EB step (with its date) before completing. Pending: ' . implode('; ', $pending) . '. Use "Save progress" as each step happens.');
                }
                if (! self::invoicePaid($projectId)) {
                    throw new RuntimeException('The invoice must be fully paid before the EB / net-meter process can be completed.');
                }
                break;

            case 'subsidy':
                if (! in_array($data['status'] ?? '', self::config()->subsidyFinal, true)) {
                    throw new RuntimeException('Set the subsidy status to Received, Rejected or Refunded to close.');
                }
                break;
        }
    }

    /**
     * Why the Payment / Loan Sanction stage cannot close yet, or null:
     * cash → the full invoice amount received; loan → the loan sanctioned (sanction date entered).
     */
    public static function paymentPending(int $projectId, array $data): ?string
    {
        $inv = db_connect()->table('projects p')->select('i.finance_mode, i.total, i.amount_paid')
            ->join('invoices i', 'i.id = p.invoice_id')->where('p.id', $projectId)->get()->getRowArray();
        if (! $inv) {
            return 'Make the invoice for this customer first: it joins this project by itself.';
        }
        if (($inv['finance_mode'] ?? '') === '') {
            return 'Set the payment mode (cash / loan) on the invoice first.';
        }
        if ((float) $inv['amount_paid'] + 0.001 >= (float) $inv['total']) {
            return null; // fully paid, cash or loan
        }
        if ($inv['finance_mode'] === 'loan') {
            return trim($data['sanction_date'] ?? '') === '' ? 'Enter the loan sanction date (and number) when the bank sanctions the loan.' : null;
        }

        $need = self::dispatchNeed((float) $inv['total']);
        if ((float) $inv['amount_paid'] + 0.001 >= $need) {
            return null;
        }

        return $need < (float) $inv['total'] - 0.001
            ? 'An advance of ' . money($need) . ' (' . self::advancePct() . '% of the invoice) must be received first (received ' . money((float) $inv['amount_paid']) . ').'
            : 'The full invoice amount must be received first (balance ' . money((float) $inv['total'] - (float) $inv['amount_paid']) . ').';
    }

    /** Advance % needed before dispatch, or null when the full amount is needed (Settings → Material dispatch). */
    public static function advancePct(): ?float
    {
        return setting('Solar.dispatchPayment') === 'advance' ? min(100, max(0, (float) setting('Solar.dispatchAdvancePct'))) : null;
    }

    /** Amount that must be received (cash) before the material is dispatched. */
    public static function dispatchNeed(float $total): float
    {
        $pct = self::advancePct();

        return $pct === null ? $total : round($total * $pct / 100, 2);
    }

    /** After a payment: closes an active Payment stage of the invoice's project when it is now satisfied. */
    public static function paymentReceived(int $invoiceId): void
    {
        $db  = db_connect();
        $pid = (int) ($db->table('invoices')->select('project_id')->where('id', $invoiceId)->get()->getRow()->project_id ?? 0);
        $row = $pid ? self::stage($pid, 'payment') : null;
        $p   = $pid ? $db->table('projects')->select('status')->where('id', $pid)->get()->getRowArray() : null;
        if ($row && $row['status'] === 'active' && ($p['status'] ?? '') === 'active' && self::paymentPending($pid, $row['data']) === null) {
            $inv = $db->table('invoices')->select('total, amount_paid')->where('id', $invoiceId)->get()->getRowArray();
            self::complete($pid, 'payment', ['auto' => (float) $inv['amount_paid'] + 0.001 >= (float) $inv['total'] ? 'Full payment received' : 'Advance received']);
        }
    }

    /**
     * Who the customer can call about the stage the project is at: the person assigned to the
     * active stage (their phone from the user, else the employee record), else the office.
     *
     * @return array{stage: string, name: string, phone: string}|null
     */
    public static function contact(array $project): ?array
    {
        if (! in_array($project['status'], ['active', 'on_hold'], true)) {
            return null;
        }
        $db  = db_connect();
        $row = $db->table('project_stages')->where('project_id', $project['id'])->whereIn('status', ['active', 'rejected'])->orderBy('sequence')->get()->getRowArray();
        if (! $row) {
            return null;
        }
        $name = $phone = '';
        if ($row['assigned_to']) {
            $u     = $db->table('users')->select('username, phone')->where('id', $row['assigned_to'])->get()->getRowArray() ?? [];
            $e     = $db->table('employees')->select('name, phone')->where('user_id', $row['assigned_to'])->where('deleted_at', null)->get()->getRowArray() ?? [];
            $name  = (string) (($e['name'] ?? '') ?: ($u['username'] ?? ''));
            $phone = (string) (($u['phone'] ?? '') ?: ($e['phone'] ?? ''));
        }

        return [
            'stage' => self::stageTitle($row['stage']),
            'name'  => $name !== '' ? $name : (string) setting('Solar.companyName'),
            'phone' => $phone !== '' ? $phone : (string) setting('Solar.companyPhone'),
        ];
    }

    public static function hasFile(int $projectId, string $stage, string $label): bool
    {
        return db_connect()->table('project_files')
            ->where(['project_id' => $projectId, 'stage' => $stage, 'label' => $label])
            ->countAllResults() > 0;
    }

    /** Is the project's invoice fully paid? (needed before EB charges are paid) */
    public static function invoicePaid(int $projectId): bool
    {
        $p = db_connect()->table('projects p')->select('i.total, i.amount_paid')
            ->join('invoices i', 'i.id = p.invoice_id')->where('p.id', $projectId)->get()->getRowArray();

        return $p && (float) $p['amount_paid'] + 0.001 >= (float) $p['total'];
    }

    private static function notifyStage(int $projectId, string $stage, ?int $assignedTo): void
    {
        $db      = db_connect();
        $project = $db->table('projects p')->select('p.project_no, p.capacity_kw, c.name, c.city')
            ->join('customers c', 'c.id = p.customer_id')->where('p.id', $projectId)->get()->getRowArray();
        $title = self::stageTitle($stage) . ' – ' . $project['project_no'];
        $msg   = sprintf('%s, %s – %s kW. This stage is now ready for you.', $project['name'], $project['city'] ?? '', rtrim(rtrim($project['capacity_kw'], '0'), '.'));
        $link  = 'admin/projects/' . $projectId;

        if ($assignedTo) {
            Notifier::users([$assignedTo], $title, $msg, $link);
        } else {
            Notifier::role(self::config()->stages[$stage]['role'], $title, $msg, $link);
        }
    }

    private static function notifyCreator(int $projectId, string $title, string $msg): void
    {
        $p = db_connect()->table('projects')->select('created_by, project_no')->where('id', $projectId)->get()->getRowArray();
        if ($p && $p['created_by']) {
            Notifier::users([(int) $p['created_by']], $title . ' – ' . $p['project_no'], $msg, 'admin/projects/' . $projectId);
        }
    }

    public static function log(string $entity, int $entityId, string $action, string $description): void
    {
        db_connect()->table('activity_log')->insert([
            'user_id' => auth()->id(), 'entity' => $entity, 'entity_id' => $entityId,
            'action' => $action, 'description' => $description, 'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
