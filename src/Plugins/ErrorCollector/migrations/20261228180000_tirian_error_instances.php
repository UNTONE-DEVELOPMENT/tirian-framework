<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianErrorInstances extends AbstractMigration
{
    public function up(): void
    {
        // they're big and mostly the same, so each one is only in here once
        $this->table('Tirian_Error_Traces', ['id' => 'ID'])
            ->addColumn('Hash', 'char', ['null' => false, 'limit' => 64])
            ->addColumn('Trace', 'text', ['null' => false, 'limit' => 16777215])
            ->addIndex(['Hash'], ['unique' => true])
            ->create();

        // every time it happened, not only the newest few
        $this->table('Tirian_Error_Events')
            ->addColumn('Trace_ID', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('Is_Bot', 'boolean', ['null' => false, 'default' => false])
            ->addIndex(['Error_ID', 'Is_Bot', 'Seen'])
            ->addIndex(['Trace_ID'])
            ->update();

        $this->execute("INSERT IGNORE INTO Tirian_Error_Traces (Hash, Trace) SELECT SHA2(Trace, 256), Trace FROM Tirian_Error_Events");
        $this->execute("UPDATE Tirian_Error_Events JOIN Tirian_Error_Traces ON Tirian_Error_Traces.Hash = SHA2(Tirian_Error_Events.Trace, 256)
            SET Tirian_Error_Events.Trace_ID = Tirian_Error_Traces.ID");
        // close enough for the old ones, the service does it properly
        $this->execute("UPDATE Tirian_Error_Events SET Is_Bot = 1 WHERE User_Agent LIKE '%bot%' OR User_Agent LIKE '%crawl%' OR User_Agent LIKE '%spider%'");

        $this->table('Tirian_Error_Events')
            ->removeColumn('Trace')
            ->update();

        // the newest event the discord message knows about
        $this->table('Tirian_Errors')
            ->addColumn('Notified_Event', 'integer', ['null' => false, 'default' => 0])
            ->removeColumn('Times')
            ->removeColumn('Notified_Times')
            ->update();
        $this->execute("UPDATE Tirian_Errors SET Notified_Event = COALESCE((SELECT MAX(ID) FROM Tirian_Error_Events WHERE Error_ID = Tirian_Errors.ID), 0)");
    }

    public function down(): void
    {
        $this->table('Tirian_Errors')
            ->addColumn('Times', 'integer', ['null' => false, 'signed' => false, 'default' => 0])
            ->addColumn('Notified_Times', 'integer', ['null' => false, 'signed' => false, 'default' => 0])
            ->removeColumn('Notified_Event')
            ->update();
        $this->execute("UPDATE Tirian_Errors SET Times = (SELECT COUNT(*) FROM Tirian_Error_Events WHERE Error_ID = Tirian_Errors.ID)");
        $this->execute("UPDATE Tirian_Errors SET Notified_Times = Times");

        $this->table('Tirian_Error_Events')
            ->addColumn('Trace', 'text', ['null' => true, 'limit' => 16777215])
            ->update();
        $this->execute("UPDATE Tirian_Error_Events JOIN Tirian_Error_Traces ON Tirian_Error_Traces.ID = Tirian_Error_Events.Trace_ID
            SET Tirian_Error_Events.Trace = Tirian_Error_Traces.Trace");
        $this->execute("UPDATE Tirian_Error_Events SET Trace = '' WHERE Trace IS NULL");

        $this->table('Tirian_Error_Events')
            ->changeColumn('Trace', 'text', ['null' => false, 'limit' => 16777215])
            ->removeIndex(['Error_ID', 'Is_Bot', 'Seen'])
            ->removeIndex(['Trace_ID'])
            ->removeColumn('Trace_ID')
            ->removeColumn('Is_Bot')
            ->update();
        $this->table('Tirian_Error_Traces')->drop()->save();
    }
}
