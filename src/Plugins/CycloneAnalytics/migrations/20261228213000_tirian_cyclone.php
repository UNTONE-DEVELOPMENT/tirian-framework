<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianCyclone extends AbstractMigration
{
    public function up(): void
    {
        // routes are only in here once, there are far more hits than routes
        $this->table('Tirian_Cyclone_Routes', ['id' => 'ID'])
            ->addColumn('Type', 'string', ['null' => false, 'limit' => 8])
            ->addColumn('Method', 'string', ['null' => false, 'limit' => 8])
            ->addColumn('Host', 'string', ['null' => false, 'limit' => 64])
            ->addColumn('Route', 'string', ['null' => false, 'limit' => 255])
            ->addIndex(['Type', 'Method', 'Host', 'Route'], ['unique' => true])
            ->create();

        $this->table('Tirian_Cyclone_Hits', ['id' => false, 'primary_key' => ['ID']])
            ->addColumn('ID', 'biginteger', ['null' => false, 'signed' => false, 'identity' => true])
            ->addColumn('Time', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('Route_ID', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('Path', 'string', ['null' => false, 'limit' => 500])
            ->addColumn('Status', 'smallinteger', ['null' => false])
            ->addColumn('Alert', 'string', ['null' => false, 'limit' => 32, 'default' => ''])
            ->addColumn('Duration', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('User_ID', 'string', ['null' => true, 'default' => null, 'limit' => 64])
            ->addColumn('Visitor', 'char', ['null' => false, 'limit' => 16])
            ->addColumn('Agent_ID', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('Country', 'char', ['null' => false, 'limit' => 2, 'default' => ''])
            ->addColumn('Referrer', 'string', ['null' => false, 'limit' => 255, 'default' => ''])
            ->addColumn('Source', 'string', ['null' => false, 'limit' => 255, 'default' => ''])
            ->addColumn('Extra', 'text', ['null' => true, 'default' => null])
            ->addIndex(['Time'])
            ->addIndex(['Route_ID', 'Time'])
            ->addIndex(['User_ID', 'Time'])
            ->create();

        // one per day, visitors who aren't logged in are hashed with it
        $this->table('Tirian_Cyclone_Salts', ['id' => 'ID'])
            ->addColumn('Day', 'date', ['null' => false])
            ->addColumn('Salt', 'char', ['null' => false, 'limit' => 64])
            ->addIndex(['Day'], ['unique' => true])
            ->create();
    }

    public function down(): void
    {
        $this->table('Tirian_Cyclone_Salts')->drop()->save();
        $this->table('Tirian_Cyclone_Hits')->drop()->save();
        $this->table('Tirian_Cyclone_Routes')->drop()->save();
    }
}
