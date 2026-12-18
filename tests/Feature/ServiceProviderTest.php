<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;

it('registers all laravel-kit artisan commands', function (): void {
    $commands = Artisan::all();

    expect($commands)
        ->toHaveKey('kit:install')
        ->toHaveKey('kit:add')
        ->toHaveKey('kit:portal')
        ->toHaveKey('kit:make-crud')
        ->toHaveKey('kit:upgrade')
        ->toHaveKey('kit:sync');
});
