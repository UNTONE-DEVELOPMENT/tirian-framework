<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianUserRegistrations extends AbstractMigration
{
    public function up(): void
    {
        // people who logged in but have no account yet, User_ID is what theirs is going to be
        $this->table('Tirian_User_Registrations', ['id' => false, 'primary_key' => ['User_ID']])
            ->addColumn('User_ID', 'biginteger', ['null' => false, 'signed' => false])
            ->addColumn('Username', 'string', ['null' => false, 'default' => '', 'limit' => 255])
            // sha256 of the cookie value, like in Tirian_Sessions
            ->addColumn('Token', 'char', ['null' => false, 'limit' => 64])
            ->addColumn('Expires', 'datetime', ['null' => false])
            ->addIndex(['Token'], ['name' => 'Token', 'unique' => true])
            ->addIndex(['Expires'], ['name' => 'Expires'])
            ->create();
    }

    public function down(): void
    {
        $this->table('Tirian_User_Registrations')->drop()->save();
    }
}
