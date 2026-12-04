<?php

namespace App\Database\Migrations;


/** Saved role matrices: give roles the default rights of modules added since (Payroll…). */
class RoleDefaultsSync extends BaseSchema
{
    public function up()
    {
        \App\Libraries\RoleDefaults::syncNew();
    }

    public function down()
    {
    }
}
