<?php

namespace App\Database\Migrations;

/**
 * Proforma invoices: raised before the tax invoice, advance received against them,
 * then converted into the invoice (the advance receipts move to the invoice).
 * An advance is a normal customer receipt (payments) with proforma_id and no invoice yet.
 */
class Proformas extends BaseSchema
{
    public function up()
    {
        $this->create('proformas', $this->id() + [
            'proforma_no'   => $this->str(40, false),
            'customer_id'   => $this->fk(),
            'quotation_id'  => $this->fk(true),
            'invoice_id'    => $this->fk(true),
            'proforma_date' => $this->date(false),
            'valid_until'   => $this->date(),
            'subsidy_type'  => $this->str(20, false),
            'capacity_kw'   => $this->qty(),
            'installation_type_id' => $this->fk(true),
            'kit_id'        => $this->fk(true),
            'gst_type'      => $this->str(10, false),
            'subtotal'      => $this->money(),
            'tax_total'     => $this->money(),
            'total'         => $this->money(),
            'status'        => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'open'], // open | converted | cancelled
            'notes'         => $this->text(),
        ] + $this->stamps(), ['customer_id', 'quotation_id', 'invoice_id'], ['proforma_no']);

        $this->create('proforma_items', $this->id() + [
            'proforma_id' => $this->fk(),
            'item_id'     => $this->fk(true),
            'description' => $this->str(255, false),
            'hsn'         => $this->str(20),
            'qty'         => $this->qty(),
            'rate'        => $this->money(),
            'tax_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
            'tax_amount'  => $this->money(),
            'amount'      => $this->money(),
        ], ['proforma_id']);

        if (! $this->db->fieldExists('proforma_id', 'payments')) {
            $this->forge->modifyColumn('payments', ['invoice_id' => ['name' => 'invoice_id', 'type' => 'INT', 'unsigned' => true, 'null' => true]]);
            $this->forge->addColumn('payments', ['proforma_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true, 'after' => 'invoice_id']]);
            $this->db->query('CREATE INDEX ' . $this->db->escapeIdentifiers($this->db->DBPrefix . 'payments_proforma_id') . ' ON ' . $this->db->prefixTable('payments') . ' (proforma_id)');
        }
    }

    public function down()
    {
        $this->forge->dropColumn('payments', 'proforma_id');
        $this->forge->dropTable('proforma_items', true);
        $this->forge->dropTable('proformas', true);
    }
}
