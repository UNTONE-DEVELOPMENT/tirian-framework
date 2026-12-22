<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class SystemSessionsLastUsed extends AbstractMigration
{
    public function up(): void
    {
        $this->table('System_Sessions')
            ->addColumn('LastUsed', 'datetime', ['null' => true, 'default' => null])
            ->update();
    }

    public function down(): void
    {
        $this->table('System_Sessions')
            ->removeColumn('LastUsed')
            ->update();
    }
}
