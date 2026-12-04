<?php

namespace App\Database\Migrations;

/** Work completion certificate of a project (for bank-loan customers): the details as last printed. */
class CompletionCertificate extends BaseSchema
{
    public function up()
    {
        $this->forge->addColumn('projects', [
            'completion_cert' => ['type' => 'TEXT', 'null' => true, 'after' => 'completed_at'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('projects', ['completion_cert']);
    }
}
