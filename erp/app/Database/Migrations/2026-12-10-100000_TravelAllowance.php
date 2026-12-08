<?php

namespace App\Database\Migrations;

/**
 * Travel (petrol) allowance: the kilometres of a field person for a period, worked out from GPS check-ins,
 * approved by a manager at a rate per km, then marked paid.
 */
class TravelAllowance extends BaseSchema
{
    public function up()
    {
        if ($this->db->tableExists('travel_claims')) {
            return;
        }
        $this->forge->addField($this->id() + [
            'user_id'     => $this->fk(),
            'period_from' => $this->date(false),
            'period_to'   => $this->date(false),
            'days'        => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'visits'      => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'gps_km'      => $this->qty(),           // worked out from the check-ins
            'km'          => $this->qty(),           // approved (can be corrected by the manager)
            'rate'        => $this->money(),         // ₹ per km
            'amount'      => $this->money(),
            'status'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'approved'], // approved | paid
            'note'        => $this->str(255),
            'approved_by' => $this->fk(true),
            'approved_at' => $this->datetime(),
            'paid_at'     => $this->datetime(),
            'paid_how'    => $this->str(60),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['user_id', 'period_from']);
        $this->forge->createTable('travel_claims', true);
    }

    public function down()
    {
        $this->forge->dropTable('travel_claims', true);
    }
}
