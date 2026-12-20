<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class SystemTasks extends AbstractMigration
{
    public function up(): void
    {
        // Frequency is in seconds, null for tasks that only run when called
        $this->table('System_Tasks', ['id' => false, 'primary_key' => ['TaskName']])
            ->addColumn('TaskName', 'string', ['null' => false, 'limit' => 255])
            ->addColumn('Frequency', 'integer', ['null' => true, 'default' => null])
            ->addColumn('LastRan', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('Status', 'string', ['null' => false, 'limit' => 16])
            ->create();
    }

    public function down(): void
    {
        $this->table('System_Tasks')->drop()->save();
    }
}
