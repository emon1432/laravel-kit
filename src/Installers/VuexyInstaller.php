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

        // 2. Publish Mastered Vuexy Blade layouts, includes, auth, dashboard, and UI components
        $viewsTarget = $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'admin';

        $this->publisher->publishDirectory('vuexy/layouts', $viewsTarget.DIRECTORY_SEPARATOR.'layouts', [], $overwrite);
        $this->publisher->publishDirectory('vuexy/auth', $viewsTarget.DIRECTORY_SEPARATOR.'auth', [], $overwrite);
        $this->publisher->publishDirectory('vuexy/pages', $viewsTarget.DIRECTORY_SEPARATOR.'pages', [], $overwrite);
        $this->publisher->publishDirectory(
            'vuexy/components',
            $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'components',
            [],
            $overwrite,
        );

        // Publish safe lara-izitoast toast view override (prevents toArray() crash when session('toasts') is an array)
        $toastViewPath = $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'lara-izitoast'.DIRECTORY_SEPARATOR.'toast.blade.php';
        $overwriteToast = $overwrite
            || ! $this->files->exists($toastViewPath)
            || str_contains((string) $this->files->get($toastViewPath), '->toArray()');

        $this->publisher->publish(
            'vuexy/vendor/lara-izitoast/toast.blade.php.stub',
            $toastViewPath,
            [],
            $overwriteToast,
        );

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

        // 3. Publish Admin Controllers, Support Datatable Engine, and View Component classes
        $this->publisher->publish(
            'vuexy/controllers/DashboardController.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR.'DashboardController.php',
            [],
            $overwrite,
        );
        $this->publisher->publish(
            'vuexy/controllers/GlobalSearchController.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR.'GlobalSearchController.php',
            [],
            $overwrite,
        );
        $this->publisher->publishDirectory(
            'vuexy/Support',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Support',
            [],
            $overwrite,
        );
        $this->publisher->publishDirectory(
            'vuexy/View',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'View',
            [],
            $overwrite,
        );

        // 4. Publish config/admin-menu.php & tuned config/lara-izitoast.php
        $this->publisher->publish(
            'config/admin-menu.php.stub',
            $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'admin-menu.php',
            [],
            $overwrite,
        );

        $toastConfigPath = $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'lara-izitoast.php';
        $overwriteToastConfig = $overwrite
            || ! $this->files->exists($toastConfigPath)
            || str_contains((string) $this->files->get($toastConfigPath), "'messageSize' => '38'");

        $this->publisher->publish(
            'config/lara-izitoast.php.stub',
            $toastConfigPath,
            [],
            $overwriteToastConfig,
        );
    }

    public function files(): Filesystem
    {
        return $this->files;
    }
}
