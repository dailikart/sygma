<?php

namespace App\Database\Migrations;

/**
 * Phones / browsers that turned on notifications (free Web Push). One row per device.
 */
class PushSubscriptions extends BaseSchema
{
    public function up()
    {
        if ($this->db->tableExists('push_subscriptions')) {
            return;
        }
        $this->forge->addField($this->id() + [
            'user_id'      => $this->fk(),
            'endpoint'     => ['type' => 'TEXT'],
            'endpoint_md5' => ['type' => 'CHAR', 'constraint' => 32],
            'p256dh'       => $this->str(200, false),
            'auth'         => $this->str(100, false),
            'device'       => $this->str(120),
            'fail_count'   => ['type' => 'INT', 'default' => 0],
            'created_at'   => $this->datetime(),
            'last_used_at' => $this->datetime(),
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('endpoint_md5');
        $this->forge->addKey('user_id');
        $this->forge->createTable('push_subscriptions', true);
    }

    public function down()
    {
        $this->forge->dropTable('push_subscriptions', true);
    }
}
