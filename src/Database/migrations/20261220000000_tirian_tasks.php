<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianTasks extends AbstractMigration
{
    public function up(): void
    {
        // Frequency is in seconds, null for tasks that only run when called
        $this->table('Tirian_Tasks', ['id' => false, 'primary_key' => ['Task_Name']])
            ->addColumn('Task_Name', 'string', ['null' => false, 'limit' => 255])
            ->addColumn('Frequency', 'integer', ['null' => true, 'default' => null])
            ->addColumn('Last_Ran', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('Status', 'string', ['null' => false, 'limit' => 16])
            ->create();
    }

    public function down(): void
    {
        $this->table('Tirian_Tasks')->drop()->save();
    }
}
