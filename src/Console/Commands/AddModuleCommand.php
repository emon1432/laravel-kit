<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Console\Commands;

use Illuminate\Console\Command;

final class AddModuleCommand extends Command
{
    protected $signature = 'kit:add {module? : Module slug to install (settings, contact-us, activity-log)}';

    protected $description = 'Add an optional laravel-kit module to an existing project.';

    public function handle(): int
    {
        $this->components->info('emon1432/laravel-kit module installer is registered and ready.');

        return self::SUCCESS;
    }
}
