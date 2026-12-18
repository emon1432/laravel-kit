<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;

final class VuexyInstaller
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly StubPublisher $publisher,
        private readonly ?string $basePath = null,
    ) {}

    public function install(bool $overwrite = false): void
    {
        $base = $this->basePath ?? base_path();

        // 1. Copy curated Vuexy assets to public/admin/
        $this->publisher->copyDirectory(
            'assets/vuexy',
            $base.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'admin',
            $overwrite,
        );

        // 2. Publish Mastered Vuexy Blade layouts, includes, auth, and dashboard views
        $viewsTarget = $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'admin';

        $this->publisher->publishDirectory('vuexy/layouts', $viewsTarget.DIRECTORY_SEPARATOR.'layouts', [], $overwrite);
        $this->publisher->publishDirectory('vuexy/auth', $viewsTarget.DIRECTORY_SEPARATOR.'auth', [], $overwrite);
        $this->publisher->publishDirectory('vuexy/pages', $viewsTarget.DIRECTORY_SEPARATOR.'pages', [], $overwrite);

        // Publish welcome page (replaces Laravel's default welcome.blade.php on fresh installs)
        $welcomePath = $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'welcome.blade.php';
        $overwriteWelcome = $overwrite
            || ! $this->files->exists($welcomePath)
            || str_contains((string) $this->files->get($welcomePath), 'laravel.com/docs');

        $this->publisher->publish(
            'vuexy/welcome.blade.php.stub',
            $welcomePath,
            [],
            $overwriteWelcome,
        );

        // 3. Publish Admin DashboardController
        $this->publisher->publish(
            'vuexy/controllers/DashboardController.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR.'DashboardController.php',
            [],
            $overwrite,
        );

        // 4. Publish config/admin-menu.php
        $this->publisher->publish(
            'config/admin-menu.php.stub',
            $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'admin-menu.php',
            [],
            $overwrite,
        );
    }

    public function files(): Filesystem
    {
        return $this->files;
    }
}
