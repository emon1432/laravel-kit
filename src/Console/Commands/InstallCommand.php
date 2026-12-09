<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Console\Commands;

use Illuminate\Console\Command;

final class InstallCommand extends Command
{
    protected $signature = 'kit:install';

    protected $description = 'Interactively scaffold Vuexy Admin Panel, 4-Tier Auth & RBAC, and core modules.';

    public function handle(): int
    {
        $this->components->info('emon1432/laravel-kit installer is registered and ready.');

        return self::SUCCESS;
    }
}
