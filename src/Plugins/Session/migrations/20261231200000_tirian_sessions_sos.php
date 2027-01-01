<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianSessionsSos extends AbstractMigration
{
    public function up(): void
    {
        // session of sessions, the same for every account logged in on one browser
        $this->table('Tirian_Sessions')
            ->addColumn('Sos', 'char', ['null' => true, 'default' => null, 'limit' => 64])
            ->addIndex(['Sos'], ['name' => 'Sos'])
            ->update();
    }

    public function down(): void
    {
        $this->table('Tirian_Sessions')
            ->removeIndexByName('Sos')
            ->removeColumn('Sos')
            ->update();
    }
}
