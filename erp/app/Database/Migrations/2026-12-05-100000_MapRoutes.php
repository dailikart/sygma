<?php

namespace App\Database\Migrations;

/**
 * Map & routes: a location for every lead and customer, GPS check-ins at visits, and Facebook Messenger /
 * Instagram chats in the same inbox as WhatsApp (wa_contacts.channel).
 */
class MapRoutes extends BaseSchema
{
    public function up()
    {
        foreach (['leads' => 'city', 'customers' => 'pincode'] as $t => $after) {
            $this->forge->addColumn($t, [
                'latitude'  => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true, 'after' => $after],
                'longitude' => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true, 'after' => 'latitude'],
            ]);
        }
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'     => ['type' => 'INT', 'unsigned' => true],
            'kind'        => ['type' => 'VARCHAR', 'constraint' => 20],   // lead | amc_visit | ticket | project
            'ref_id'      => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'lead_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'customer_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'latitude'    => ['type' => 'DECIMAL', 'constraint' => '9,6'],
            'longitude'   => ['type' => 'DECIMAL', 'constraint' => '9,6'],
            'accuracy_m'  => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'distance_m'  => ['type' => 'INT', 'unsigned' => true, 'null' => true],   // from the saved site location
            'note'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['user_id', 'created_at']);
        $this->forge->addKey(['kind', 'ref_id']);
        $this->forge->addKey('lead_id');
        $this->forge->addKey('customer_id');
        $this->forge->createTable('checkins', true);

        $this->forge->modifyColumn('wa_contacts', ['wa_id' => ['name' => 'wa_id', 'type' => 'VARCHAR', 'constraint' => 40]]);
        $this->forge->addColumn('wa_contacts', [
            'channel' => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'whatsapp', 'after' => 'id'],
            'page_id' => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true, 'after' => 'wa_id'],
        ]);

        // the same id can exist on two channels: unique per channel
        $t = $this->db->prefixTable('wa_contacts');
        if ($this->db->query("SHOW INDEX FROM `{$t}` WHERE Key_name = 'wa_id'")->getResultArray()) {
            $this->db->query("ALTER TABLE `{$t}` DROP INDEX `wa_id`");
        }
        $this->db->query("ALTER TABLE `{$t}` ADD UNIQUE KEY `channel_wa_id` (`channel`, `wa_id`)");

        $saved = setting()->get('AuthGroups.matrix');
        if (is_array($saved) && $saved !== (new \Config\AuthGroups())->matrix) {
            foreach (['superadmin' => ['map.*'], 'admin' => ['map.*'], 'marketing' => ['map.view'], 'service' => ['map.view'], 'surveyor' => ['map.view'], 'installer' => ['map.view']] as $group => $perms) {
                if (isset($saved[$group])) {
                    $saved[$group] = array_values(array_unique(array_merge($saved[$group], $perms)));
                }
            }
            setting()->set('AuthGroups.matrix', $saved);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('wa_contacts', ['channel', 'page_id']);
        $this->forge->dropTable('checkins', true);
        foreach (['leads', 'customers'] as $t) {
            $this->forge->dropColumn($t, ['latitude', 'longitude']);
        }
    }
}
