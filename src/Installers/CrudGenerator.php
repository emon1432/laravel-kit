<?php

declare(strict_types=1);

namespace Emon1432\LaravelKit\Installers;

use Emon1432\LaravelKit\Support\KitBlueprint;
use Emon1432\LaravelKit\Support\MenuInjector;
use Emon1432\LaravelKit\Support\PermissionInjector;
use Emon1432\LaravelKit\Support\RouteInjector;
use Emon1432\LaravelKit\Support\StubPublisher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;

final class CrudGenerator
{
    public function __construct(
        private readonly Filesystem $files,
        private readonly StubPublisher $publisher,
        private readonly RouteInjector $routeInjector,
        private readonly MenuInjector $menuInjector,
        private readonly PermissionInjector $permissionInjector,
        private readonly ?string $basePath = null,
    ) {}

    /**
     * @param  array{
     *     fields?: string,
     *     soft_deletes?: bool,
     *     scoped?: bool,
     *     overwrite?: bool
     * }  $options
     * @return array{
     *     model: string,
     *     table: string,
     *     route_slug: string,
     *     migration: string
     * }
     */
    public function generate(string $modelName, KitBlueprint|string $blueprintOrTier, array $options = []): array
    {
        $blueprint = KitBlueprint::resolve($blueprintOrTier);
        $base = $this->basePath ?? base_path();
        $hasRbac = $blueprint->hasRbac();
        $softDeletes = (bool) ($options['soft_deletes'] ?? false);
        $scoped = (bool) ($options['scoped'] ?? false) && $blueprint->isScoped();
        $overwrite = (bool) ($options['overwrite'] ?? true);

        $studly = Str::studly($modelName);
        $modelVar = Str::camel($studly);
        $table = Str::plural(Str::snake($studly));
        $routeSlug = Str::kebab(Str::plural($studly));
        $viewSlug = $routeSlug;
        $singularTitle = Str::headline($studly);
        $pluralTitle = Str::headline(Str::plural($studly));

        $fields = $this->parseFields((string) ($options['fields'] ?? ''));

        $migrationColumns = [];
        $fillableFields = [];
        $castsFields = [];
        $validationRules = [];
        $searchableCols = [];
        $orderableCols = [];
        $datatableRowMap = [];
        $datatableColumnsJson = [];
        $tableHeaders = [];
        $formFieldsHtml = [];

        if ($scoped) {
            $fillableFields[] = "'scope_type',";
            $fillableFields[] = "'scope_id',";
            $castsFields[] = "'scope_id' => 'integer',";
        }

        foreach ($fields as $index => $field) {
            $name = $field['name'];
            $type = $field['type'];
            $label = $field['label'];

            $migrationColumns[] = $this->migrationLine($name, $type);
            $fillableFields[] = "'{$name}',";

            $cast = $this->castForType($type);
            if ($cast !== null) {
                $castsFields[] = "'{$name}' => '{$cast}',";
            }

            $validationRules[] = "'{$name}' => ".$this->validationRule($type).',';

            if (in_array($type, ['string', 'text', 'enum'], true)) {
                $searchableCols[] = "'{$name}'";
            }

            $orderableCols[] = "{$index} => '{$name}'";
            $datatableColumnsJson[] = "{ \"data\": \"{$name}\" }";
            $tableHeaders[] = "<th>{{ __('{$label}') }}</th>";
            $datatableRowMap[] = $this->datatableCell($name, $type);
            $formFieldsHtml[] = $this->formFieldHtml($modelVar, $name, $type, $label);
        }

        $replacements = [
            'MODEL_NAME' => $studly,
            'MODEL_VARIABLE' => $modelVar,
            'TABLE_NAME' => $table,
            'TABLE_PROPERTY' => "protected \$table = '{$table}';",
            'ROUTE_SLUG' => $routeSlug,
            'VIEW_SLUG' => $viewSlug,
            'SINGULAR_TITLE' => $singularTitle,
            'PLURAL_TITLE' => $pluralTitle,
            'SCOPE_COLUMNS' => $scoped
                ? "            \$table->nullableMorphs('scope');"
                : '            // Global (unscoped) resource.',
            'MIGRATION_COLUMNS' => implode("\n", $migrationColumns),
            'SOFT_DELETES_COLUMN' => $softDeletes
                ? '            $table->softDeletes();'
                : '            // Hard delete enabled.',
            'SCOPE_TRAIT_IMPORT' => $scoped ? 'use App\Traits\BelongsToScope;' : '',
            'SCOPE_TRAIT_USE' => $scoped ? 'use BelongsToScope;' : '',
            'SOFT_DELETES_IMPORT' => $softDeletes ? 'use Illuminate\Database\Eloquent\SoftDeletes;' : '',
            'SOFT_DELETES_USE' => $softDeletes ? 'use SoftDeletes;' : '',
            'FILLABLE_FIELDS' => implode("\n        ", $fillableFields),
            'CASTS_FIELDS' => $castsFields !== [] ? implode("\n            ", $castsFields) : '// Add casts if needed.',
            'VALIDATION_RULES' => implode("\n            ", $validationRules),
            'SEARCHABLE_COLUMNS' => $searchableCols !== [] ? implode(', ', $searchableCols) : "'id'",
            'ORDERABLE_COLUMNS' => implode(', ', $orderableCols),
            'DATATABLE_ROW_MAP' => implode("\n                    ", $datatableRowMap),
            'DATATABLE_COLUMNS_JSON' => implode(",\n                    ", $datatableColumnsJson),
            'TABLE_HEADERS' => implode("\n                        ", $tableHeaders),
            'FORM_FIELDS_HTML' => implode("\n\n", $formFieldsHtml),
        ];

        // Deterministic or reused migration filename to avoid duplicate migrations on --force
        $migrationsDir = $base.DIRECTORY_SEPARATOR.'database'.DIRECTORY_SEPARATOR.'migrations';
        $this->files->ensureDirectoryExists($migrationsDir);
        $existingMigrations = $this->files->glob($migrationsDir.DIRECTORY_SEPARATOR."*create_{$table}_table.php") ?: [];
        $migrationPath = $existingMigrations[0] ?? $migrationsDir.DIRECTORY_SEPARATOR.date('Y_m_d_His')."_create_{$table}_table.php";

        $this->publisher->publish('crud/migration.php.stub', $migrationPath, $replacements, $overwrite);
        $this->publisher->publish('crud/Model.php.stub', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Models'.DIRECTORY_SEPARATOR."{$studly}.php", $replacements, $overwrite);
        $this->publisher->publish('crud/StoreRequest.php.stub', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Requests'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR."Store{$studly}Request.php", $replacements, $overwrite);
        $this->publisher->publish('crud/UpdateRequest.php.stub', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Requests'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR."Update{$studly}Request.php", $replacements, $overwrite);
        $this->publisher->publish('crud/SaveAction.php.stub', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Actions'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR."Save{$studly}Action.php", $replacements, $overwrite);
        $this->publisher->publish('crud/Controller.php.stub', $base.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Http'.DIRECTORY_SEPARATOR.'Controllers'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR."{$studly}Controller.php", $replacements, $overwrite);
        $this->publisher->publish('crud/views/index.blade.php.stub', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'admin'.DIRECTORY_SEPARATOR.'pages'.DIRECTORY_SEPARATOR.$viewSlug.DIRECTORY_SEPARATOR.'index.blade.php', $replacements, $overwrite);
        $this->publisher->publish('crud/views/form.blade.php.stub', $base.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'views'.DIRECTORY_SEPARATOR.'admin'.DIRECTORY_SEPARATOR.'pages'.DIRECTORY_SEPARATOR.$viewSlug.DIRECTORY_SEPARATOR.'form.blade.php', $replacements, $overwrite);
        $this->publisher->publish('crud/FeatureTest.php.stub', $base.DIRECTORY_SEPARATOR.'tests'.DIRECTORY_SEPARATOR.'Feature'.DIRECTORY_SEPARATOR.'Admin'.DIRECTORY_SEPARATOR."{$studly}Test.php", $replacements, $overwrite);

        if ($hasRbac) {
            $this->permissionInjector->inject($routeSlug, ['view', 'create', 'edit', 'delete']);
        }

        $permissionLine = $hasRbac ? "\n        'permission' => '{$routeSlug}.view'," : '';
        $menuSnippet = <<<PHP
    [
        'key' => '{$routeSlug}',
        'title' => '{$pluralTitle}',
        'section' => 'Modules',
        'order' => 45,
        'icon' => 'ti tabler-box',
        'route' => 'admin.{$routeSlug}.index',
        'active_pattern' => 'admin.{$routeSlug}.*',{$permissionLine}
    ],
PHP;
        $this->menuInjector->inject($routeSlug, $menuSnippet);

        $controllerFqcn = "\\App\\Http\\Controllers\\Admin\\{$studly}Controller::class";
        $routes = $hasRbac
            ? <<<PHP
Route::prefix('{$routeSlug}')->name('{$routeSlug}.')->controller({$controllerFqcn})->group(function (): void {
    Route::get('/', 'index')->middleware('permission:{$routeSlug}.view')->name('index');
    Route::get('/create', 'create')->middleware('permission:{$routeSlug}.create')->name('create');
    Route::post('/', 'store')->middleware('permission:{$routeSlug}.create')->name('store');
    Route::get('/{{$modelVar}}/edit', 'edit')->middleware('permission:{$routeSlug}.edit')->name('edit');
    Route::put('/{{$modelVar}}', 'update')->middleware('permission:{$routeSlug}.edit')->name('update');
    Route::delete('/{{$modelVar}}', 'destroy')->middleware('permission:{$routeSlug}.delete')->name('destroy');
});
PHP
            : <<<PHP
Route::prefix('{$routeSlug}')->name('{$routeSlug}.')->controller({$controllerFqcn})->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::get('/create', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/{{$modelVar}}/edit', 'edit')->name('edit');
    Route::put('/{{$modelVar}}', 'update')->name('update');
    Route::delete('/{{$modelVar}}', 'destroy')->name('destroy');
});
PHP;

        $this->routeInjector->injectIntoRouteFile('routes/admin.php', $routeSlug, $routes);

        return [
            'model' => $studly,
            'table' => $table,
            'route_slug' => $routeSlug,
            'migration' => basename($migrationPath),
        ];
    }

    /**
     * @return list<array{name: string, type: string, label: string}>
     */
    private function parseFields(string $rawFields): array
    {
        $raw = trim($rawFields);
        if ($raw === '') {
            $raw = 'name:string,status:enum';
        }

        $parsed = [];
        foreach (explode(',', $raw) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }

            $segments = explode(':', $part, 2);
            $name = Str::snake(trim($segments[0]));
            $type = strtolower(trim($segments[1] ?? 'string'));

            if ($name === '') {
                continue;
            }

            $parsed[] = [
                'name' => $name,
                'type' => $type,
                'label' => Str::headline($name),
            ];
        }

        return $parsed !== [] ? $parsed : [
            ['name' => 'name', 'type' => 'string', 'label' => 'Name'],
            ['name' => 'status', 'type' => 'enum', 'label' => 'Status'],
        ];
    }

    private function migrationLine(string $name, string $type): string
    {
        return match ($type) {
            'text' => "            \$table->text('{$name}')->nullable();",
            'integer', 'int' => "            \$table->integer('{$name}')->default(0);",
            'decimal', 'float' => "            \$table->decimal('{$name}', 12, 2)->default(0);",
            'boolean', 'bool' => "            \$table->boolean('{$name}')->default(true);",
            'date' => "            \$table->date('{$name}')->nullable();",
            'datetime' => "            \$table->dateTime('{$name}')->nullable();",
            'enum' => "            \$table->string('{$name}', 30)->default('active')->index();",
            default => "            \$table->string('{$name}', 255);",
        };
    }

    private function castForType(string $type): ?string
    {
        return match ($type) {
            'integer', 'int' => 'integer',
            'decimal', 'float' => 'decimal:2',
            'boolean', 'bool' => 'boolean',
            'date' => 'date',
            'datetime' => 'datetime',
            default => null,
        };
    }

    private function validationRule(string $type): string
    {
        return match ($type) {
            'text' => "['nullable', 'string']",
            'integer', 'int' => "['required', 'integer']",
            'decimal', 'float' => "['required', 'numeric', 'min:0']",
            'boolean', 'bool' => "['required', 'boolean']",
            'date', 'datetime' => "['nullable', 'date']",
            'enum' => "['required', 'string', 'in:active,inactive']",
            default => "['required', 'string', 'max:255']",
        };
    }

    private function datatableCell(string $name, string $type): string
    {
        return match ($type) {
            'enum' => "'{$name}' => (new StatusBadge((string) (\$record->{$name} ?? 'active')))->render()->render(),",
            'boolean', 'bool' => "'{$name}' => \$record->{$name} ? '<span class=\"badge bg-label-success\">'.__('Yes').'</span>' : '<span class=\"badge bg-label-secondary\">'.__('No').'</span>',",
            'decimal', 'float' => "'{$name}' => e(number_format((float) \$record->{$name}, 2)),",
            default => "'{$name}' => e(\Illuminate\Support\Str::limit((string) (\$record->{$name} ?? '-'), 60)),",
        };
    }

    private function formFieldHtml(string $modelVar, string $name, string $type, string $label): string
    {
        if ($type === 'text') {
            return <<<HTML
                        <div class="col-12 form-control-validation">
                            <label class="form-label" for="{$name}">{{ __('{$label}') }}</label>
                            <textarea name="{$name}" id="{$name}" rows="3" class="form-control">{{ old('{$name}', \${$modelVar}?->{$name}) }}</textarea>
                        </div>
HTML;
        }

        if ($type === 'boolean' || $type === 'bool') {
            return <<<HTML
                        <div class="col-md-6 form-control-validation d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input type="hidden" name="{$name}" value="0" />
                                <input class="form-check-input" type="checkbox" id="{$name}" name="{$name}" value="1" @checked((bool) old('{$name}', \${$modelVar}?->{$name} ?? true)) />
                                <label class="form-check-label" for="{$name}">{{ __('{$label}') }}</label>
                            </div>
                        </div>
HTML;
        }

        if ($type === 'enum') {
            return <<<HTML
                        <div class="col-md-6 form-control-validation">
                            <label class="form-label" for="{$name}">{{ __('{$label}') }} <span class="text-danger">*</span></label>
                            <select name="{$name}" id="{$name}" class="form-select select2" required>
                                <option value="active" @selected(old('{$name}', \${$modelVar}?->{$name} ?? 'active') === 'active')>{{ __('Active') }}</option>
                                <option value="inactive" @selected(old('{$name}', \${$modelVar}?->{$name}) === 'inactive')>{{ __('Inactive') }}</option>
                            </select>
                        </div>
HTML;
        }

        $inputType = match ($type) {
            'integer', 'int', 'decimal', 'float' => 'number',
            'date' => 'date',
            'datetime' => 'datetime-local',
            default => 'text',
        };
        $stepAttr = in_array($type, ['decimal', 'float'], true) ? ' step="0.01"' : '';
        $requiredAttr = in_array($type, ['date', 'datetime'], true) ? '' : ' required';

        return <<<HTML
                        <div class="col-md-6 form-control-validation">
                            <label class="form-label" for="{$name}">{{ __('{$label}') }}</label>
                            <input
                                type="{$inputType}"{$stepAttr}
                                name="{$name}"
                                id="{$name}"
                                class="form-control"
                                value="{{ old('{$name}', \${$modelVar}?->{$name}) }}"{$requiredAttr}
                            />
                        </div>
HTML;
    }
}
