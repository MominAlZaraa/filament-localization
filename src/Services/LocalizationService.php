<?php

namespace MominAlZaraa\FilamentLocalization\Services;

use Illuminate\Support\Facades\File;
use MominAlZaraa\FilamentLocalization\Analyzers\PageAnalyzer;
use MominAlZaraa\FilamentLocalization\Analyzers\RelationManagerAnalyzer;
use MominAlZaraa\FilamentLocalization\Analyzers\ResourceAnalyzer;
use MominAlZaraa\FilamentLocalization\Analyzers\WidgetAnalyzer;
use MominAlZaraa\FilamentLocalization\Generators\PageModifier;
use MominAlZaraa\FilamentLocalization\Generators\RelationManagerModifier;
use MominAlZaraa\FilamentLocalization\Generators\ResourceModifier;
use MominAlZaraa\FilamentLocalization\Generators\TranslationFileGenerator;
use MominAlZaraa\FilamentLocalization\Generators\WidgetModifier;
use MominAlZaraa\FilamentLocalization\Support\ModifiablePath;

class LocalizationService
{
    protected ResourceAnalyzer $analyzer;

    protected PageAnalyzer $pageAnalyzer;

    protected RelationManagerAnalyzer $relationManagerAnalyzer;

    protected WidgetAnalyzer $widgetAnalyzer;

    protected TranslationFileGenerator $translationGenerator;

    protected ResourceModifier $resourceModifier;

    protected PageModifier $pageModifier;

    protected RelationManagerModifier $relationManagerModifier;

    protected WidgetModifier $widgetModifier;

    protected StatisticsService $statistics;

    public function __construct(?StatisticsService $statistics = null)
    {
        $this->analyzer = new ResourceAnalyzer;
        $this->pageAnalyzer = new PageAnalyzer;
        $this->relationManagerAnalyzer = new RelationManagerAnalyzer;
        $this->widgetAnalyzer = new WidgetAnalyzer;
        $this->statistics = $statistics ?? app(StatisticsService::class);
        $this->translationGenerator = new TranslationFileGenerator($this->statistics);
        $this->resourceModifier = new ResourceModifier($this->statistics);
        $this->pageModifier = new PageModifier($this->statistics);
        $this->relationManagerModifier = new RelationManagerModifier($this->statistics);
        $this->widgetModifier = new WidgetModifier;
    }

    public function processResource(string $resourceClass, $panel, array $locales, bool $dryRun = false, bool $force = false): void
    {
        try {
            // Analyze the resource to find all localizable fields
            $analysis = $this->analyzer->analyze($resourceClass, $panel);

            $hasInfolist = ! empty($analysis['infolist_entries'] ?? []);
            $hasNavigationGroup = is_array($analysis['navigation_group'] ?? null);
            $hasSectionsOrFilters = ! empty($analysis['sections'] ?? []) || ! empty($analysis['filters'] ?? []);

            if (
                empty($analysis['fields']) &&
                empty($analysis['actions']) &&
                empty($analysis['columns']) &&
                ! $hasInfolist &&
                ! $hasNavigationGroup &&
                ! $hasSectionsOrFilters
            ) {
                return; // Nothing to localize
            }

            // Generate translation files for each locale
            foreach ($locales as $locale) {
                $this->translationGenerator->generate(
                    $analysis,
                    $panel->getId(),
                    $locale,
                    $dryRun,
                    $force
                );
            }

            // Modify the resource file to use translation keys
            if (! $dryRun) {
                $this->resourceModifier->modify($resourceClass, $analysis, $panel, $force);

                // Handle static properties for getModelLabel method
                $this->translationGenerator->handleStaticPropertiesForGetModelLabel($analysis, $dryRun);
            }

            // Update statistics
            $this->statistics->incrementResourcesProcessed();
            $this->statistics->incrementFieldsLocalized(count($analysis['fields']));
            $this->statistics->incrementActionsLocalized(count($analysis['actions']));
            $this->statistics->incrementColumnsLocalized(count($analysis['columns']));
        } catch (\Exception $e) {
            $this->statistics->addError("Failed to process {$resourceClass}: {$e->getMessage()}");
        }
    }

    public function processPage(string $pageClass, $panel, array $locales, bool $dryRun = false, bool $force = false): void
    {
        try {
            // Analyze the page to find all localizable content
            $analysis = $this->pageAnalyzer->analyze($pageClass, $panel, $force);

            // Always process if it's a Page class (Filament Page)
            $isFilamentPage = $analysis['is_page'] ?? false;

            // Skip if not a Page class and no custom content (unless force mode)
            if (! $isFilamentPage && ! $analysis['has_custom_content'] && ! $force) {
                return; // No custom content to localize and not a Page class
            }

            // Skip if not a Page class, nothing to localize, and not in force mode
            $hasContent = ! empty($analysis['infolist_entries']) ||
                ! empty($analysis['actions']) ||
                ! empty($analysis['sections']) ||
                ! empty($analysis['custom_content']) ||
                ! empty($analysis['titles']) ||
                ! empty($analysis['labels']) ||
                ! empty($analysis['navigation']);

            if (! $isFilamentPage && ! $hasContent && ! $force) {
                return; // Nothing to localize, not in force mode, not a Page class
            }

            // Generate translation files for each locale
            foreach ($locales as $locale) {
                $this->translationGenerator->generatePageTranslations(
                    $analysis,
                    $panel->getId(),
                    $locale,
                    $dryRun,
                    $force
                );
            }

            // Modify the page file to use translation keys
            if (! $dryRun) {
                $this->pageModifier->modify($pageClass, $analysis, $panel, $force);
            }

            // Update statistics
            $this->statistics->incrementResourcesProcessed();
            $this->statistics->incrementFieldsLocalized(count($analysis['infolist_entries']));
            $this->statistics->incrementActionsLocalized(count($analysis['actions']));
        } catch (\Exception $e) {
            $this->statistics->addError("Failed to process page {$pageClass}: {$e->getMessage()}");
        }
    }

    public function processRelationManager(string $relationManagerClass, $panel, array $locales, bool $dryRun = false, bool $force = false): void
    {
        try {
            // Analyze the relation manager to find all localizable content
            $analysis = $this->relationManagerAnalyzer->analyze($relationManagerClass, $panel, $force);

            if (! $analysis['has_custom_content'] && ! $force) {
                return; // No custom content to localize
            }

            if (
                empty($analysis['fields']) &&
                empty($analysis['columns']) &&
                empty($analysis['actions']) &&
                empty($analysis['sections']) &&
                empty($analysis['filters']) &&
                empty($analysis['table_messages'] ?? []) &&
                empty($analysis['key_value_auxiliary_labels'] ?? []) &&
                empty($analysis['action_modal_copy'] ?? []) &&
                ! $force
            ) {
                return; // Nothing to localize
            }

            // Generate translation files for each locale
            foreach ($locales as $locale) {
                $this->translationGenerator->generateRelationManagerTranslations(
                    $analysis,
                    $panel->getId(),
                    $locale,
                    $dryRun,
                    $force
                );
            }

            // Modify the relation manager file to use translation keys
            if (! $dryRun) {
                $this->relationManagerModifier->modify($relationManagerClass, $analysis, $panel, $force);
            }

            // Update statistics
            $this->statistics->incrementResourcesProcessed();
            $this->statistics->incrementFieldsLocalized(count($analysis['fields']));
            $this->statistics->incrementActionsLocalized(count($analysis['actions']));
            $this->statistics->incrementColumnsLocalized(count($analysis['columns']));
        } catch (\Exception $e) {
            $this->statistics->addError("Failed to process relation manager {$relationManagerClass}: {$e->getMessage()}");
        }
    }

    public function processWidget(string $widgetClass, $panel, array $locales, bool $dryRun = false, bool $force = false): void
    {
        try {
            // Analyze the widget to find all localizable content
            $analysis = $this->widgetAnalyzer->analyze($widgetClass, $panel);

            if (empty($analysis['stats']) && ! $analysis['custom_content']) {
                return; // Nothing to localize
            }

            // Generate translation files for each locale
            foreach ($locales as $locale) {
                $this->translationGenerator->generateWidgetTranslations($analysis, $panel->getId(), $locale, $dryRun, $force);
            }

            // Modify the widget file to use translation keys
            if (! $dryRun) {
                $reflection = new \ReflectionClass($widgetClass);
                $filePath = $reflection->getFileName();

                if (
                    $filePath
                    && File::exists($filePath)
                    && ModifiablePath::isModifiablePath($filePath)
                ) {
                    $content = File::get($filePath);
                    $modifiedContent = $this->widgetModifier->modify($content, $analysis, $panel, $force);
                    File::put($filePath, $modifiedContent);
                }
            }

            // Update statistics
            $this->statistics->incrementResourcesProcessed();
            $this->statistics->incrementFieldsLocalized(count($analysis['stats']));
        } catch (\Exception $e) {
            $this->statistics->addError("Failed to process widget {$widgetClass}: {$e->getMessage()}");
        }
    }
}
