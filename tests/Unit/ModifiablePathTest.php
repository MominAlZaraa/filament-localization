<?php

use App\Models\LocalizeGuardProbe;
use Illuminate\Support\Facades\File;
use MominAlZaraa\FilamentLocalization\Generators\ResourceModifier;
use MominAlZaraa\FilamentLocalization\Support\ModifiablePath;

test('modifiable path rejects vendor paths', function () {
    expect(ModifiablePath::isModifiablePath(base_path('vendor/filament/filament/src/Resource.php')))->toBeFalse();
    expect(ModifiablePath::isModifiablePath('/tmp/vendor/foo/Bar.php'))->toBeFalse();
});

test('modifiable path allows paths under configured prefixes', function () {
    config()->set('filament-localization.allowed_path_prefixes', ['app']);

    expect(ModifiablePath::isModifiablePath(base_path('app/Filament/Resources/UserResource.php')))->toBeTrue();
    expect(ModifiablePath::isModifiablePath(base_path('routes/web.php')))->toBeFalse();
});

test('modifiable path respects custom allowed path prefixes', function () {
    config()->set('filament-localization.allowed_path_prefixes', ['app', 'modules']);

    expect(ModifiablePath::isModifiablePath(base_path('modules/Billing/Filament/Resources/InvoiceResource.php')))->toBeTrue();
});

test('is modifiable class uses reflection file path', function () {
    config()->set('filament-localization.allowed_path_prefixes', ['app']);

    $appDir = base_path('app/Models');
    File::ensureDirectoryExists($appDir);

    $classFile = $appDir.'/LocalizeGuardProbe.php';
    $classContents = <<<'PHP'
<?php

namespace App\Models;

class LocalizeGuardProbe
{
}
PHP;

    File::put($classFile, $classContents);
    require_once $classFile;

    expect(ModifiablePath::isModifiableClass(LocalizeGuardProbe::class))->toBeTrue();
    expect(ModifiablePath::isModifiableClass('NonExistent\\MissingClass'))->toBeFalse();

    File::delete($classFile);
});

test('excluded resources matches fqcn and basename', function () {
    config()->set('filament-localization.excluded_resources', ['UserResource']);

    expect(ModifiablePath::isExcludedResource('App\\Filament\\Resources\\UserResource'))->toBeTrue();
    expect(ModifiablePath::isExcludedResource('App\\Filament\\Resources\\PostResource'))->toBeFalse();

    config()->set('filament-localization.excluded_resources', ['App\\Filament\\Resources\\UserResource']);

    expect(ModifiablePath::isExcludedResource('App\\Filament\\Resources\\UserResource'))->toBeTrue();
});

test('should skip class combines exclusion and path rules', function () {
    config()->set('filament-localization.excluded_resources', ['UserResource']);
    config()->set('filament-localization.allowed_path_prefixes', ['app']);

    expect(ModifiablePath::shouldSkipClass('App\\Filament\\Resources\\UserResource'))->toBeTrue();
    expect(ModifiablePath::shouldSkipClass('Filament\\Resources\\Resource'))->toBeTrue();
});

test('resource modifier does not write to vendor php files', function () {
    $vendorDir = base_path('vendor/test-plugin');
    File::ensureDirectoryExists($vendorDir);

    $filePath = $vendorDir.'/PluginResource.php';
    $original = <<<'PHP'
<?php

class PluginResource
{
    protected static ?string $navigationLabel = 'Original';
}
PHP;

    File::put($filePath, $original);

    $modifier = app(ResourceModifier::class);
    $analysis = [
        'file_path' => $filePath,
        'resource_name' => 'Plugin',
        'fields' => [
            [
                'name' => 'title',
                'component' => 'TextInput',
                'has_label' => false,
                'translation_key' => 'fields.title',
            ],
        ],
        'columns' => [],
        'actions' => [],
        'sections' => [],
        'filters' => [],
        'infolist_entries' => [],
        'navigation_group' => null,
    ];

    $modifier->modify('PluginResource', $analysis, null, true);

    expect(File::get($filePath))->toBe($original);

    File::delete($filePath);
    File::deleteDirectory($vendorDir);
});
