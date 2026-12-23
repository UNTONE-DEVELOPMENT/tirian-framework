<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class TirianMedia extends AbstractMigration
{
    public function up(): void
    {
        // one row per unique file, keyed by the sha256 of the original
        // only facts about the file, anything the app picks (alt text, order) stays on whatever uses it
        $this->table('Tirian_Media', ['id' => false, 'primary_key' => ['Hash']])
            ->addColumn('Hash', 'char', ['null' => false, 'limit' => 64])
            // 64 bit dhash, near copies land within a few bits, see Media::Similar
            ->addColumn('Perceptual_Hash', 'biginteger', ['null' => true, 'default' => null, 'signed' => false])
            ->addColumn('First_Uploader', 'biginteger', ['null' => true, 'default' => null, 'signed' => false])
            ->addColumn('Created', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
            ->create();

        // every file for a hash, the original included
        // queued rows hold the box that was asked for (null side = no limit), the processor swaps in the real size
        $this->table('Tirian_Media_Sizes', ['id' => 'ID'])
            ->addColumn('Hash', 'char', ['null' => false, 'limit' => 64])
            ->addColumn('Width', 'integer', ['null' => true, 'default' => null])
            ->addColumn('Height', 'integer', ['null' => true, 'default' => null])
            ->addColumn('Format', 'string', ['null' => false, 'limit' => 8])
            // original.{ext} instead of {w}_{h}.{format}
            ->addColumn('Original', 'integer', ['null' => false, 'default' => 0])
            // 0 queued, 1 processing, 10 done, -1 failed
            ->addColumn('Ready', 'integer', ['null' => false, 'default' => 0])
            ->addIndex(['Hash'], ['name' => 'Hash'])
            ->addIndex(['Ready'], ['name' => 'Ready'])
            ->create();
    }

    public function down(): void
    {
        $this->table('Tirian_Media_Sizes')->drop()->save();
        $this->table('Tirian_Media')->drop()->save();
    }
}
