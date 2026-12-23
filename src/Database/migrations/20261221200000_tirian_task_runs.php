<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianTaskRuns extends AbstractMigration
{
    public function up(): void
    {
        // Duration is in seconds, null until the run ends
        $this->table('Tirian_Task_Runs', ['id' => 'ID'])
            ->addColumn('Task_Name', 'string', ['null' => false, 'limit' => 255])
            ->addColumn('Started', 'datetime', ['null' => false])
            ->addColumn('Duration', 'float', ['null' => true, 'default' => null])
            ->addColumn('Status', 'string', ['null' => false, 'limit' => 16])
            ->addColumn('Output', 'text', ['null' => true, 'default' => null, 'limit' => 16777215])
            ->addIndex(['Task_Name', 'ID'])
            ->create();
    }

    public function down(): void
    {
        $this->table('Tirian_Task_Runs')->drop()->save();
    }
}
