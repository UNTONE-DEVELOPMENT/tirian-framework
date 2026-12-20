<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class SystemSessions extends AbstractMigration
{
    public function up(): void
    {
        // Key is the sha256 of the cookie value, a leaked table can't be used to log in
        $this->table('System_Sessions', ['id' => false, 'primary_key' => ['Key']])
            ->addColumn('Key', 'char', ['null' => false, 'limit' => 64])
            ->addColumn('UserID', 'biginteger', ['null' => false, 'signed' => false])
            ->addColumn('Csrf', 'char', ['null' => false, 'limit' => 64])
            ->addColumn('Date', 'datetime', ['null' => false])
            ->addColumn('Expires', 'datetime', ['null' => false])
            ->addColumn('IP', 'string', ['null' => false, 'default' => '', 'limit' => 45])
            ->addColumn('UserAgent', 'string', ['null' => false, 'default' => '', 'limit' => 255])
            ->addIndex(['UserID'], ['name' => 'UserID'])
            ->addIndex(['Expires'], ['name' => 'Expires'])
            ->create();
    }

    public function down(): void
    {
        $this->table('System_Sessions')->drop()->save();
    }
}
