<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianRoles extends AbstractMigration
{
    public function up(): void
    {
        // code finds roles by Key, the ids are different on every site
        // both permission columns are json lists, like ["medal.*", "comment.delete"]
        $this->table('Tirian_Roles', ['id' => 'ID', 'signed' => false])
            ->addColumn('Key', 'string', ['null' => false, 'limit' => 64])
            ->addColumn('Name', 'string', ['null' => false, 'limit' => 255])
            ->addColumn('Short_Name', 'string', ['null' => false, 'limit' => 64])
            ->addColumn('Colour', 'string', ['null' => true, 'default' => null, 'limit' => 32])
            ->addColumn('Permissions', 'text', ['null' => false])
            ->addColumn('Blocked_Permissions', 'text', ['null' => false])
            ->addIndex(['Key'], ['name' => 'Key', 'unique' => true])
            ->create();

        $this->table('Tirian_Role_Assignments', ['id' => false, 'primary_key' => ['User_ID', 'Role_ID']])
            ->addColumn('User_ID', 'biginteger', ['null' => false, 'signed' => false])
            ->addColumn('Role_ID', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('Date', 'datetime', ['null' => false])
            ->addIndex(['Role_ID'], ['name' => 'Role_ID'])
            ->create();

        $this->table('Tirian_Roles')
            ->insert([
                [
                    'Key' => 'SuperAdmin',
                    'Name' => 'Super Admin',
                    'Short_Name' => 'Admin',
                    'Permissions' => '["*.*"]',
                    'Blocked_Permissions' => '[]',
                ],
                [
                    'Key' => 'Banned',
                    'Name' => 'Banned',
                    'Short_Name' => 'Banned',
                    'Permissions' => '[]',
                    'Blocked_Permissions' => '["*.*"]',
                ],
            ])
            ->saveData();
    }

    public function down(): void
    {
        $this->table('Tirian_Role_Assignments')->drop()->save();
        $this->table('Tirian_Roles')->drop()->save();
    }
}
