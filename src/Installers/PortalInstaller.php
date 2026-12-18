<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Support\Str;

final class PortalInstaller
{
    public function __construct(
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(string $portalName, bool $overwrite = false): string
    {
        $base = $this->basePath ?? base_path();
        $slug = Str::slug($portalName);
        $studly = Str::studly($slug);
        $title = Str::headline($slug);

        $replacements = [
            'PORTAL_SLUG' => $slug,
            'PORTAL_STUDLY' => $studly,
            'PORTAL_TITLE' => $title,
        ];

        $this->publisher->publish(
            'portal/Http/Controllers/PortalDashboardController.php.stub',
            $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.$studly.DIRECTORY_SEPARATOR.'DashboardController.php',
            $replacements,
            $overwrite,
        );

        $this->publisher->publish(
            'portal/routes/portal.php.stub',
            $base.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR."{$slug}.php",
            $replacements,
            $overwrite,
        );

        $this->publisher->publish(
            'portal/config/portal-menu.php.stub',
            $base.DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR."{$slug}-menu.php",
            $replacements,
            $overwrite,
        );

        $this->publisher->publish(
            'portal/views/dashboard.blade.php.stub',
            $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.$slug.DIRECTORY_SEPARATOR.'pages'.DIRECTORY_SEPARATOR.'dashboard.blade.php',
            $replacements,
            $overwrite,
        );

        $this->routeInjector->registerRouteFileInBootstrap(
            "routes/{$slug}.php",
            $slug,
            "{$slug}.",
            ['web', 'auth', 'active', "role.group:{$slug}"],
        );

        return $slug;
    }
}
