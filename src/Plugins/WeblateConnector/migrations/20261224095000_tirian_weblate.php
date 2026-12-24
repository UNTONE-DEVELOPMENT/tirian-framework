<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianWeblate extends AbstractMigration
{
    public function change(): void
    {
        // weblate's strings, so /tirian/translate can go between lingui ids and weblate checksums
        $this->table('Tirian_Weblate_Units', ['id' => false, 'primary_key' => ['Message_ID']])
            ->addColumn('Message_ID', 'string', ['null' => false, 'limit' => 16])
            ->addColumn('Checksum', 'string', ['null' => false, 'limit' => 32])
            ->addColumn('Source', 'text', ['null' => false])
            ->addColumn('Context', 'string', ['null' => false, 'default' => '', 'limit' => 255])
            ->addIndex(['Checksum'], ['name' => 'Checksum', 'unique' => true])
            ->create();

        // which pages each message has been seen on in translate mode
        $this->table('Tirian_Weblate_Seen', ['id' => false, 'primary_key' => ['Message_ID', 'Path']])
            ->addColumn('Message_ID', 'string', ['null' => false, 'limit' => 16])
            ->addColumn('Path', 'string', ['null' => false, 'limit' => 255])
            ->addColumn('Last_Seen', 'timestamp', [
                'null' => false,
                'default' => 'CURRENT_TIMESTAMP',
                'update' => 'CURRENT_TIMESTAMP',
            ])
            ->create();

        // site user <-> weblate account, so translators get credited
        $this->table('Tirian_Weblate_Links', ['id' => false, 'primary_key' => ['User_ID']])
            ->addColumn('User_ID', 'biginteger', ['null' => false, 'signed' => false])
            ->addColumn('Weblate_Username', 'string', ['null' => false, 'limit' => 150])
            ->addColumn('Linked_At', 'datetime', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['Weblate_Username'], ['name' => 'Weblate_Username', 'unique' => true])
            ->create();

        // one time codes the weblate bridge uses to find who's linking, only live for a few minutes
        $this->table('Tirian_Weblate_Link_Codes', ['id' => false, 'primary_key' => ['Code']])
            ->addColumn('Code', 'string', ['null' => false, 'limit' => 64])
            ->addColumn('User_ID', 'biginteger', ['null' => false, 'signed' => false])
            ->addColumn('Created_At', 'datetime', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['User_ID'], ['name' => 'User_ID'])
            ->create();

        // every string someone translated on weblate
        // kept for everyone, not just linked users, so linking shows up straight away
        $this->table('Tirian_Weblate_Contributions', ['id' => false, 'primary_key' => ['Weblate_Username', 'Unit_ID']])
            ->addColumn('Weblate_Username', 'string', ['null' => false, 'limit' => 150])
            ->addColumn('Unit_ID', 'integer', ['null' => false])
            ->addColumn('Language', 'string', ['null' => false, 'limit' => 20])
            ->addColumn('Last_Change', 'datetime', ['null' => false])
            ->addIndex(['Language'], ['name' => 'Language'])
            ->create();
    }
}
