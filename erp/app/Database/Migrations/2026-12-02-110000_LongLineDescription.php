<?php

namespace App\Database\Migrations;

/** Line descriptions can be long (EPC composite-supply wording with everything included). */
class LongLineDescription extends BaseSchema
{
    public function up()
    {
        foreach (['invoice_items', 'quotation_items'] as $t) {
            if ($this->db->tableExists($t) && $this->db->fieldExists('description', $t)) {
                $this->forge->modifyColumn($t, ['description' => ['name' => 'description', 'type' => 'TEXT', 'null' => true]]);
            }
        }
    }

    public function down()
    {
    }
}
