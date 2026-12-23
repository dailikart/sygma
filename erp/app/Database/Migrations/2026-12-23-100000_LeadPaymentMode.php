<?php

namespace App\Database\Migrations;

/** How the customer will pay (cash / bank loan), noted at the lead stage and carried to the customer and invoice. */
class LeadPaymentMode extends BaseSchema
{
    public function up()
    {
        if (! $this->db->fieldExists('payment_mode', 'leads')) {
            $this->forge->addColumn('leads', ['payment_mode' => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true, 'after' => 'monthly_bill']]);
        }
        if (! $this->db->fieldExists('payment_mode', 'customers')) {
            $this->forge->addColumn('customers', ['payment_mode' => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true]]);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('leads', 'payment_mode');
        $this->forge->dropColumn('customers', 'payment_mode');
    }
}
