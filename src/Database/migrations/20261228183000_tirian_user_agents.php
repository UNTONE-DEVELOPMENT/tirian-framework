<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianUserAgents extends AbstractMigration
{
    public function up(): void
    {
        // unknown values are empty, for bots Browser is their name
        $this->table('Tirian_User_Agents', ['id' => 'ID'])
            ->addColumn('Hash', 'char', ['null' => false, 'limit' => 64])
            ->addColumn('User_Agent', 'string', ['null' => false, 'limit' => 500])
            ->addColumn('Browser', 'string', ['null' => false, 'limit' => 64, 'default' => ''])
            ->addColumn('Browser_Version', 'string', ['null' => false, 'limit' => 16, 'default' => ''])
            ->addColumn('OS', 'string', ['null' => false, 'limit' => 64, 'default' => ''])
            ->addColumn('Device', 'string', ['null' => false, 'limit' => 32, 'default' => ''])
            ->addColumn('Is_Bot', 'boolean', ['null' => false, 'default' => false])
            ->addIndex(['Hash'], ['unique' => true])
            ->create();
    }

    public function down(): void
    {
        $this->table('Tirian_User_Agents')->drop()->save();
    }
}
