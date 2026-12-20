<?php

namespace Tirian\Database;

use Phinx\Migration\AbstractMigration;
use Tirian\Internals\TaskRunner;

// a phinx migration that can also run tasks
class Migration extends AbstractMigration
{
    // runs a task inline, a failing task fails the migration
    protected function Task($name)
    {
        TaskRunner::Run($name);
    }
}
