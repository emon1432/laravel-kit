<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Console\Commands;

use Emon1432\LaravelKit\Installers\CrudGenerator;
use Emon1432\LaravelKit\Support\KitManifest;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

final class MakeCrudCommand extends Command
{
    protected $signature = 'kit:make-crud
        {model : Singular StudlyCase model name (e.g. Product, BlogPost)}
        {--fields= : Comma-separated field:type pairs (e.g. name:string,price:decimal,is_active:boolean,status:enum)}
        {--soft-deletes : Add SoftDeletes to model and migration}
        {--scoped : Add BelongsToScope trait for Tier 5 Scoped applications}
        {--force : Overwrite existing generated files}
        {--path= : Custom target application base path}';

    protected $description = 'Generate a full Vuexy CRUD module (Migration, Model, FormRequests, Action, Controller, Views, Routes, Permissions, Pest Test).';

    public function handle(Filesystem $files): int
    {
        $pathOpt = $this->option('path');
        $basePath = is_string($pathOpt) && trim($pathOpt) !== '' ? trim($pathOpt) : null;

        $manifest = new KitManifest($files, $basePath);
        if (! $manifest->exists()) {
            $this->components->error('Laravel Kit is not initialized in this project. Run `php artisan kit:install` first.');

            return self::FAILURE;
        }

        $blueprint = $manifest->blueprint();
        $modelArg = $this->argument('model');
        $model = is_string($modelArg) ? trim($modelArg) : '';
        if ($model === '') {
            $this->components->error('Model name cannot be empty.');

            return self::FAILURE;
        }

        $generator = new CrudGenerator(
            $files,
            new StubPublisher($files),
            new RouteInjector($files, $basePath),
            new MenuInjector($files, $basePath),
            new PermissionInjector($files, $basePath),
            $basePath,
        );

        $fieldsOpt = $this->option('fields');
        $result = $generator->generate($model, $blueprint, [
            'fields' => is_string($fieldsOpt) ? $fieldsOpt : '',
            'soft_deletes' => (bool) $this->option('soft-deletes'),
            'scoped' => (bool) $this->option('scoped'),
            'overwrite' => true,
        ]);

        $this->components->info("CRUD module [{$result['model']}] generated successfully!");
        $this->components->bulletList([
            "Migration: database/migrations/{$result['migration']}",
            "Model: app/Models/{$result['model']}.php",
            "Controller: app/Http/Controllers/Admin/{$result['model']}Controller.php",
            "Routes: routes/admin.php (prefix: {$result['route_slug']})",
            "Test: tests/Feature/Admin/{$result['model']}Test.php",
        ]);

        return self::SUCCESS;
    }
}
