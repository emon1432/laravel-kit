<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;

final class ApiAuthInstaller
{
    public function __construct(
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly ?string $basePath = null,
    ) {}

    public function install(KitBlueprint|string $blueprintOrTier, bool $overwrite = true): void
    {
        $blueprint = KitBlueprint::resolve($blueprintOrTier);
        $base = $this->basePath ?? base_path();

        $extraAttrs = $blueprint->usesUserTypeColumn()
            ? "'user_type' => 'customer',"
            : '// No extra attributes.';

        $defaultGroup = $blueprint->defaultRegistrationRoleGroup();
        $postCreate = match (true) {
            $defaultGroup === null => '// No default role assignment needed.',
            $blueprint->isScoped() => "\$user->assignRole('{$defaultGroup}', null, '{$defaultGroup}');",
            default => "\$user->assignRole('{$defaultGroup}', '{$defaultGroup}');",
        };

        $replacements = [
            'API_REGISTER_EXTRA_ATTRIBUTES' => $extraAttrs,
            'API_REGISTER_POST_CREATE' => $postCreate,
        ];

        $this->publisher->publishDirectory('api/Support', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Support', $replacements, $overwrite);
        $this->publisher->publishDirectory('api/Http', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http', $replacements, $overwrite);

        $this->publisher->publish(
            'api/routes/api.php.stub',
            $base.DIRECTORY_SEPARATOR.'routes'.DIRECTORY_SEPARATOR.'api.php',
            $replacements,
            false,
        );

        $this->routeInjector->registerRouteFileInBootstrap('routes/api.php', 'api/v1', 'api.v1.', ['api']);
    }
}
