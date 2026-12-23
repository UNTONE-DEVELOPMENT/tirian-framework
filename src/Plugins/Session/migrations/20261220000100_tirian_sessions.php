<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianSessions extends AbstractMigration
{
    public function up(): void
    {
        // Key is the sha256 of the cookie value, a leaked table can't be used to log in
        $this->table('Tirian_Sessions', ['id' => false, 'primary_key' => ['Key']])
            ->addColumn('Key', 'char', ['null' => false, 'limit' => 64])
            ->addColumn('User_ID', 'biginteger', ['null' => false, 'signed' => false])
            ->addColumn('Csrf', 'char', ['null' => false, 'limit' => 64])
            ->addColumn('Date', 'datetime', ['null' => false])
            ->addColumn('Expires', 'datetime', ['null' => false])
            ->addColumn('IP', 'string', ['null' => false, 'default' => '', 'limit' => 45])
            ->addColumn('User_Agent', 'string', ['null' => false, 'default' => '', 'limit' => 255])
            ->addIndex(['User_ID'], ['name' => 'User_ID'])
            ->addIndex(['Expires'], ['name' => 'Expires'])
            ->create();
    }

    public function down(): void
    {
        $this->table('Tirian_Sessions')->drop()->save();
    }
}
