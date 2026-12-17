<?php

namespace App\Database\Migrations;

/** E-way bill: transport details on the invoice (Part B) and the e-way bill no. the portal gives back. */
class EWayBill extends BaseSchema
{
    public function up()
    {
        if ($this->db->fieldExists('ewb_mode', 'invoices')) {
            return;
        }
        $this->forge->addColumn('invoices', [
            'ewb_mode'         => ['type' => 'VARCHAR', 'constraint' => 1, 'null' => true, 'after' => 'irn_qr'],   // 1 road, 2 rail, 3 air, 4 ship
            'ewb_vehicle_no'   => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true, 'after' => 'ewb_mode'],
            'ewb_vehicle_type' => ['type' => 'VARCHAR', 'constraint' => 1, 'null' => true, 'after' => 'ewb_vehicle_no'], // R regular, O over-dimensional
            'ewb_distance'     => ['type' => 'INT', 'null' => true, 'after' => 'ewb_vehicle_type'],                  // km; 0 = portal works it out from the PIN codes
            'ewb_transporter_id'   => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => true, 'after' => 'ewb_distance'],
            'ewb_transporter_name' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'ewb_transporter_id'],
            'ewb_doc_no'       => ['type' => 'VARCHAR', 'constraint' => 15, 'null' => true, 'after' => 'ewb_transporter_name'],   // LR / RR / airway bill
            'ewb_doc_date'     => ['type' => 'DATE', 'null' => true, 'after' => 'ewb_doc_no'],
            'ewb_ship_site'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1, 'after' => 'ewb_doc_date'],   // deliver to the project site
            'ewb_no'           => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true, 'after' => 'ewb_ship_site'],
            'ewb_date'         => ['type' => 'DATETIME', 'null' => true, 'after' => 'ewb_no'],
            'ewb_valid_upto'   => ['type' => 'DATETIME', 'null' => true, 'after' => 'ewb_date'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('invoices', ['ewb_mode', 'ewb_vehicle_no', 'ewb_vehicle_type', 'ewb_distance', 'ewb_transporter_id', 'ewb_transporter_name',
            'ewb_doc_no', 'ewb_doc_date', 'ewb_ship_site', 'ewb_no', 'ewb_date', 'ewb_valid_upto']);
    }
}
