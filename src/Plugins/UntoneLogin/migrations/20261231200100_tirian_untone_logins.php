<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianUntoneLogins extends AbstractMigration
{
    public function up(): void
    {
        // Key is the sha256 of the cookie value, like in Tirian_Sessions
        $this->table('Tirian_Untone_Logins', ['id' => false, 'primary_key' => ['Key']])
            ->addColumn('Key', 'char', ['null' => false, 'limit' => 64])
            // only works together with this site's client secret
            ->addColumn('Token', 'string', ['null' => false, 'limit' => 255])
            // what untone said last time, as json
            ->addColumn('Accounts', 'text', ['null' => false])
            ->addColumn('Checked', 'datetime', ['null' => false])
            ->addColumn('Expires', 'datetime', ['null' => false])
            ->addIndex(['Expires'], ['name' => 'Expires'])
            ->create();
    }

    public function down(): void
    {
        $this->table('Tirian_Untone_Logins')->drop()->save();
    }
}
