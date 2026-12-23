<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianErrors extends AbstractMigration
{
    public function up(): void
    {
        // one row per unique error, times are unix seconds since php and bun both write them
        // Notified columns are what the discord message currently says
        $this->table('Tirian_Errors', ['id' => 'ID'])
            ->addColumn('Hash', 'char', ['null' => false, 'limit' => 64])
            ->addColumn('Kind', 'string', ['null' => false, 'limit' => 16])
            ->addColumn('Type', 'string', ['null' => false, 'limit' => 255])
            ->addColumn('Message', 'text', ['null' => false])
            ->addColumn('File', 'string', ['null' => false, 'limit' => 500])
            ->addColumn('Line', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('Times', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('First_Seen', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('Last_Seen', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('Status', 'string', ['null' => false, 'limit' => 16, 'default' => 'open'])
            ->addColumn('Returned', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('Message_ID', 'string', ['null' => true, 'default' => null, 'limit' => 32])
            ->addColumn('Notified_Times', 'integer', ['null' => false, 'signed' => false, 'default' => 0])
            ->addColumn('Notified_Status', 'string', ['null' => false, 'limit' => 16, 'default' => ''])
            ->addColumn('Notified_At', 'integer', ['null' => false, 'signed' => false, 'default' => 0])
            ->addIndex(['Hash'], ['unique' => true])
            ->addIndex(['Status', 'Last_Seen'])
            ->create();

        // the newest few times each one happened
        $this->table('Tirian_Error_Events', ['id' => 'ID'])
            ->addColumn('Error_ID', 'integer', ['null' => false])
            ->addColumn('Seen', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('URL', 'string', ['null' => false, 'limit' => 500])
            ->addColumn('Method', 'string', ['null' => false, 'limit' => 16])
            ->addColumn('User_ID', 'string', ['null' => true, 'default' => null, 'limit' => 64])
            ->addColumn('User_Agent', 'string', ['null' => false, 'limit' => 500])
            ->addColumn('Trace', 'text', ['null' => false, 'limit' => 16777215])
            ->addIndex(['Error_ID', 'ID'])
            ->addIndex(['Seen'])
            ->create();
    }

    public function down(): void
    {
        $this->table('Tirian_Error_Events')->drop()->save();
        $this->table('Tirian_Errors')->drop()->save();
    }
}
