<?php

namespace App\Database\Migrations;

use App\Libraries\Features;

/**
 * New "Application Process" stage after the site survey: open installation projects whose survey
 * is not finished yet get it too. (Open B2B projects are not changed here; use "Make dispatch only"
 * on the project to turn one into a product sale.)
 */
class ApplicationStage extends BaseSchema
{
    public function up()
    {
        if (! Features::on('projects.eb')) {
            return;
        }
        $db   = $this->db;
        $rows = $db->table('project_stages s')->select('s.project_id, s.sequence')->join('projects p', 'p.id = s.project_id')
            ->where('s.stage', 'survey')->whereIn('s.status', ['pending', 'active', 'rejected'])
            ->where('p.customer_type !=', 'b2b')->whereIn('p.status', ['active', 'on_hold'])->get()->getResultArray();
        foreach ($rows as $r) {
            if ($db->table('project_stages')->where(['project_id' => $r['project_id'], 'stage' => 'application'])->countAllResults()) {
                continue;
            }
            $db->table('project_stages')->where('project_id', $r['project_id'])->where('sequence >', $r['sequence'])->set('sequence', 'sequence + 1', false)->update();
            $db->table('project_stages')->insert(['project_id' => $r['project_id'], 'stage' => 'application', 'sequence' => (int) $r['sequence'] + 1, 'status' => 'pending', 'data' => '[]']);
        }
    }

    public function down()
    {
        $this->db->table('project_stages')->where(['stage' => 'application', 'status' => 'pending'])->delete();
    }
}
