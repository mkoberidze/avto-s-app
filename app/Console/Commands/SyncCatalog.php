<?php

namespace App\Console\Commands;

use App\Services\Catalog\CatalogSynchronizer;
use Illuminate\Console\Command;

class SyncCatalog extends Command
{
    protected $signature = 'catalog:sync';

    protected $description = 'Upsert the Neotech category and product feeds into local tables';

    public function handle(CatalogSynchronizer $synchronizer): int
    {
        $result = $synchronizer->run();

        foreach ($result->lines as $line) {
            match ($line['level']) {
                'error' => $this->error($line['text']),
                'warn' => $this->warn($line['text']),
                default => $this->info($line['text']),
            };
        }

        return $result->succeeded() ? self::SUCCESS : self::FAILURE;
    }
}
