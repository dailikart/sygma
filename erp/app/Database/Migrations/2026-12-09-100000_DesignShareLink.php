<?php

namespace App\Database\Migrations;

/**
 * Customer link for a 3D roof design: a random token, the date it stops
 * working, and how often the customer opened it.
 */
class DesignShareLink extends BaseSchema
{
    public function up()
    {
        if ($this->db->fieldExists('share_token', 'roof_designs')) {
            return;
        }
        $this->forge->addColumn('roof_designs', [
            'share_token'     => ['type' => 'VARCHAR', 'constraint' => 32, 'null' => true, 'after' => 'snapshot_path'],
            'share_expires_on' => ['type' => 'DATE', 'null' => true, 'after' => 'share_token'],
            'share_views'     => ['type' => 'INT', 'constraint' => 10, 'unsigned' => true, 'default' => 0, 'after' => 'share_expires_on'],
            'share_viewed_at' => ['type' => 'DATETIME', 'null' => true, 'after' => 'share_views'],
        ]);
        $this->db->query('CREATE UNIQUE INDEX roof_designs_share_token ON ' . $this->db->prefixTable('roof_designs') . ' (share_token)');
    }

    public function down()
    {
        $this->forge->dropColumn('roof_designs', ['share_token', 'share_expires_on', 'share_views', 'share_viewed_at']);
    }
}
