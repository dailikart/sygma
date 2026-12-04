<?php

namespace App\Database\Migrations;

use App\Libraries\Features;

/**
 * - invoices.stock_location_id: a product sale (B2B) has no project; its items leave this store with the invoice.
 * - users.phone: shown to the customer on the status page as the contact for the current stage.
 * - Payment / Loan Sanction stage before dispatch: added to open installation projects whose dispatch has not started.
 */
class SalesPaymentContact extends BaseSchema
{
    public function up()
    {
        $this->forge->addColumn('invoices', ['stock_location_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'project_id']]);
        $this->forge->addColumn('users', ['phone' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true, 'after' => 'username']]);

        if (! Features::on('projects.payment')) {
            return;
        }
        $db   = $this->db;
        $rows = $db->table('project_stages s')->select('s.project_id, s.sequence')->join('projects p', 'p.id = s.project_id')
            ->where('s.stage', 'dispatch')->where('s.status', 'pending')->whereIn('p.status', ['active', 'on_hold'])
            ->where("EXISTS (SELECT 1 FROM {$db->prefixTable('project_stages')} x WHERE x.project_id = s.project_id AND x.stage = 'installation')", null, false)
            ->get()->getResultArray();
        foreach ($rows as $r) {
            if ($db->table('project_stages')->where(['project_id' => $r['project_id'], 'stage' => 'payment'])->countAllResults()) {
                continue;
            }
            $db->table('project_stages')->where('project_id', $r['project_id'])->where('sequence >=', $r['sequence'])->set('sequence', 'sequence + 1', false)->update();
            $db->table('project_stages')->insert(['project_id' => $r['project_id'], 'stage' => 'payment', 'sequence' => (int) $r['sequence'], 'status' => 'pending', 'data' => '[]']);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('invoices', ['stock_location_id']);
        $this->forge->dropColumn('users', ['phone']);
    }
}
