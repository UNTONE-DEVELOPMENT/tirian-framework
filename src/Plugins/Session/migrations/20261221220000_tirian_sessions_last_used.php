<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianSessionsLastUsed extends AbstractMigration
{
    public function up(): void
    {
        $this->table('Tirian_Sessions')
            ->addColumn('Last_Used', 'datetime', ['null' => true, 'default' => null])
            ->update();
    }

    public function down(): void
    {
        $this->table('Tirian_Sessions')
            ->removeColumn('Last_Used')
            ->update();
    }
}
