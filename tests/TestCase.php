<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Tests;

use Emon1432\LaravelKit\LaravelKitServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            LaravelKitServiceProvider::class,
        ];
    }
}
