<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Console\Commands;

use Illuminate\Console\Command;

final class MakePortalCommand extends Command
{
    protected $signature = 'kit:portal {name : Portal slug (e.g. seller, logistic)}';

    protected $description = 'Scaffold a new Tier 4 role-group portal (routes, controller, Vuexy views).';

    public function handle(): int
    {
        $this->components->info('emon1432/laravel-kit portal generator is registered and ready.');

        return self::SUCCESS;
    }
}
