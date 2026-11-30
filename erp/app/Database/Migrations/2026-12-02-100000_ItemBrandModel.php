<?php

namespace App\Database\Migrations;

/** Brand / make and model of an item, printed in the invoice's equipment details (subsidy / net metering). */
class ItemBrandModel extends BaseSchema
{
    public function up()
    {
        $this->forge->addColumn('items', [
            'brand' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true, 'after' => 'name'],
            'model' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true, 'after' => 'brand'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('items', ['brand', 'model']);
    }
}
