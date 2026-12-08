<?php

namespace MominAlZaraa\FilamentLocalization\Generators;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use MominAlZaraa\FilamentLocalization\Services\StatisticsService;
use MominAlZaraa\FilamentLocalization\Support\ModifiablePath;

class PageModifier
{
    protected StatisticsService $statistics;

    public function __construct(?StatisticsService $statistics = null)
    {
        $this->statistics = $statistics ?? app(StatisticsService::class);
    }

    public function modify(string $pageClass, array $analysis, $panel, bool $force = false): void
    {
        $filePath = $analysis['file_path'];

        if (! File::exists($filePath)) {
            return;
        }

        if (! ModifiablePath::isModifiablePath($filePath)) {
            return;
        }

        // Create backup if enabled
        if (config('filament-localization.backup', true)) {
            $this->createBackup($filePath);
        }

        $content = File::get($filePath);
        $originalContent = $content;

        // Modify infolist entries
        $content = $this->modifyInfolistEntries($content, $analysis['infolist_entries'], $analysis, $panel, $force);

        // Modify actions
        $content = $this->modifyActions($content, $analysis['actions'], $analysis, $panel, $force);

        // Modify sections
        $content = $this->modifySections($content, $analysis['sections'], $analysis, $panel, $force);

        // Modify custom content
        $content = $this->modifyCustomContent($content, $analysis['custom_content'], $analysis, $panel, $force);

        // Modify labels, navigation, and titles
        $content = $this->modifyLabels($content, $analysis['labels'], $analysis, $panel, $force);
        $content = $this->modifyNavigation($content, $analysis['navigation'], $analysis, $panel, $force);
        $content = $this->modifyTitles($content, $analysis['titles'], $analysis, $panel, $force);

        // In force mode, update existing translation keys to use correct panel reference
        if ($force) {
            $content = $this->updateTranslationKeysToCorrectPanel($content, $analysis, $panel);
        }

        // Add missing label methods if needed
        $content = $this->addMissingLabelMethods($content, $analysis, $panel);

        // Only write if content changed
        if ($content !== $originalContent) {
            File::put($filePath, $content);
            $this->statistics->incrementFilesModified();
        }
    }

    protected function modifyInfolistEntries(string $content, array $entries, array $analysis, $panel, bool $force = false): string
    {
        foreach ($entries as $entry) {
            // Skip if preserve existing labels is enabled and entry has a label (unless force mode)
            if ($entry['has_label'] && config('filament-localization.preserve_existing_labels', false) && ! $force) {
                continue;
            }

            $component = $entry['component'];
            $entryName = $entry['name'];
            $translationKey = $this->buildTranslationKey($analysis, $panel, $entry['translation_key']);

            // If entry already has a label, we need to replace it
            if ($entry['has_label']) {
                $escapedEntryName = preg_quote($entryName, '/');

                // Pattern: Find make('entry') followed by ->label() anywhere after it
                $pattern = "/({$component}::make\(['\"]".$escapedEntryName."['\"]\)(?:.*?))->label\((?:[^()]*|\([^()]*\))*\)/s";
                $replacement = "$1->label(__('$translationKey'))";

                $newContent = preg_replace($pattern, $replacement, $content, 1);

                // If replacement worked, use it
                if ($newContent !== $content) {
                    $content = $newContent;
                    $this->statistics->incrementFieldsLocalized();
                }
            } else {
                // Add label after make()
                $escapedEntryName = preg_quote($entryName, '/');
                $pattern = "/({$component}::make\(['\"]".$escapedEntryName."['\"]\))/";
                $replacement = "$1\n                    ->label(__('$translationKey'))";

                $newContent = preg_replace($pattern, $replacement, $content, 1);

                // If replacement worked, use it
                if ($newContent !== $content) {
                    $content = $newContent;
                    $this->statistics->incrementFieldsLocalized();
                }
            }
        }

        return $content;
    }

    protected function modifyActions(string $content, array $actions, array $analysis, $panel, bool $force = false): string
    {
        foreach ($actions as $action) {
            // Skip if preserve existing labels is enabled and action has a label (unless force mode)
            if ($action['has_label'] && config('filament-localization.preserve_existing_labels', false) && ! $force) {
                continue;
            }

            $component = $action['component'];
            $actionName = $action['name'];
            $translationKey = $this->buildTranslationKey($analysis, $panel, $action['translation_key']);

            // If action already has a label, we need to replace it
            if ($action['has_label']) {
                $escapedActionName = preg_quote($actionName, '/');

                // Pattern: Find make('action') followed by ->label() anywhere after it
                $pattern = "/({$component}::make\(['\"]".$escapedActionName."['\"]\)(?:.*?))->label\((?:[^()]*|\([^()]*\))*\)/s";
                $replacement = "$1->label(__('$translationKey'))";

                $newContent = preg_replace($pattern, $replacement, $content, 1);

                if ($newContent !== $content) {
                    $content = $newContent;
                    $this->statistics->incrementActionsLocalized();
                }
            } else {
                // Add label after make()
                $escapedActionName = preg_quote($actionName, '/');
                $pattern = "/({$component}::make\(['\"]".$escapedActionName."['\"]\))/";
                $replacement = "$1\n                    ->label(__('$translationKey'))";

                $newContent = preg_replace($pattern, $replacement, $content, 1);

                if ($newContent !== $content) {
                    $content = $newContent;
                    $this->statistics->incrementActionsLocalized();
                }
            }
        }

        return $content;
    }

    protected function modifySections(string $content, array $sections, array $analysis, $panel, bool $force = false): string
    {
        foreach ($sections as $section) {
            $component = $section['component'];
            $title = $section['title'];
            $translationKey = $this->buildTranslationKey($analysis, $panel, $section['translation_key']);

            // Replace hardcoded section titles with translation keys
            $pattern = "/{$component}::make\(['\"]".preg_quote($title, '/')."['\"]\)/";
            $replacement = "{$component}::make(__('$translationKey'))";

            $content = preg_replace($pattern, $replacement, $content, 1);
        }

        return $content;
    }

    protected function modifyCustomContent(string $content, array $customContent, array $analysis, $panel, bool $force = false): string
    {
        foreach ($customContent as $item) {
            $translationKey = $this->buildTranslationKey($analysis, $panel, $item['translation_key']);
            $escapedContent = preg_quote($item['content'], '/');

            // Replace hardcoded strings with translation keys
            $pattern = "/['\"]{$escapedContent}['\"]/";
            $replacement = "__('$translationKey')";

            $content = preg_replace($pattern, $replacement, $content, 1);
        }

        return $content;
    }

    protected function buildTranslationKey(array $analysis, $panel, string $key): string
    {
        $prefix = config('filament-localization.translation_key_prefix', 'filament');
        $structure = config('filament-localization.structure', 'panel-based');

        return match ($structure) {
            'flat' => "{$prefix}.{$key}",
            'nested' => "{$prefix}/".Str::snake($analysis['page_name']).".{$key}",
            'panel-based' => "{$prefix}/{$panel->getId()}/".Str::snake($analysis['page_name']).".{$key}",
            default => "{$prefix}/{$panel->getId()}/".Str::snake($analysis['page_name']).".{$key}",
        };
    }

    protected function modifyLabels(string $content, array $labels, array $analysis, $panel, bool $force = false): string
    {
        foreach ($labels as $label) {
            // In force mode, always update translations even if they already exist
            if ($label['has_translation'] && ! $force) {
                continue; // Already has translation
            }

            $translationKey = $this->buildTranslationKey($analysis, $panel, $label['translation_key']);
            $escapedValue = preg_quote($label['value'], '/');

            // Replace hardcoded values with translation keys
            $pattern = '/return\s+[\'"]'.$escapedValue.'[\'"]/';
            $replacement = "return __('$translationKey')";

            $content = preg_replace($pattern, $replacement, $content, 1);
        }

        return $content;
    }

    protected function modifyNavigation(string $content, array $navigation, array $analysis, $panel, bool $force = false): string
    {
        foreach ($navigation as $nav) {
            // In force mode, always update translations even if they already exist
            if ($nav['has_translation'] && ! $force) {
                continue; // Already has translation
            }

            $translationKey = $this->buildTranslationKey($analysis, $panel, $nav['translation_key']);
            $escapedValue = preg_quote($nav['value'], '/');

            // Replace hardcoded values with translation keys
            $pattern = '/return\s+[\'"]'.$escapedValue.'[\'"]/';
            $replacement = "return __('$translationKey')";

            $content = preg_replace($pattern, $replacement, $content, 1);
        }

        return $content;
    }

    protected function modifyTitles(string $content, array $titles, array $analysis, $panel, bool $force = false): string
    {
        foreach ($titles as $title) {
            // In force mode, always update translations even if they already exist
            if ($title['has_translation'] && ! $force) {
                continue; // Already has translation
            }

            $translationKey = $this->buildTranslationKey($analysis, $panel, $title['translation_key']);
            $escapedValue = preg_quote($title['value'], '/');

            // For static properties, we need to replace them with null and add getter methods
            if ($title['is_static']) {
                // Replace hardcoded values with null
                $pattern = '/protected\s+static\s+\?string\s+\$'.$title['property'].'\s*=\s*[\'"]'.$escapedValue.'[\'"]/';
                $replacement = 'protected static ?string $'.$title['property'].' = null';

                $content = preg_replace($pattern, $replacement, $content, 1);

                // Add getter method if it doesn't exist
                $content = $this->addGetterMethod($content, $title, $translationKey);
            }
        }

        return $content;
    }

    protected function addMissingLabelMethods(string $content, array $analysis, $panel): string
    {
        $pageName = $analysis['page_name'];
        $titleTranslationKey = $this->buildTranslationKey($analysis, $panel, 'title');

        // For navigation label, use title as fallback if navigation_label doesn't exist
        // This matches Filament's behavior where navigation label falls back to title
        $navigationTranslationKey = $this->buildTranslationKey($analysis, $panel, 'title');

        $methodsToAdd = '';

        // Check if this is a Filament Page class
        $isPageClass = ($analysis['is_page'] ?? false) === true;

        // For Page classes, always add the methods if they don't exist
        if ($isPageClass) {
            // Check if getTitle method exists
            if (! preg_match('/public\s+(?:static\s+)?function\s+getTitle\s*\(/', $content)) {
                $methodsToAdd .= "\n    public function getTitle(): string\n    {\n        return __('{$titleTranslationKey}');\n    }";
            }

            // Check if getNavigationLabel method exists - static for proper Filament convention
            if (! preg_match('/public\s+(?:static\s+)?function\s+getNavigationLabel\s*\(/', $content)) {
                $methodsToAdd .= "\n\n    public static function getNavigationLabel(): string\n    {\n        return __('{$navigationTranslationKey}');\n    }";
            }
        }

        // If there are methods to add, add them before the closing brace
        if (! empty($methodsToAdd)) {
            $pattern = '/(\n\s*}\s*)$/';
            if (preg_match($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
                $insertPosition = $matches[0][1];
                $content = substr_replace($content, $methodsToAdd."\n", $insertPosition, 0);
            }
        }

        // Note: We don't add static $title property as it can't contain function calls
        // The getTitle() method will handle the translation

        return $content;
    }

    protected function addGetterMethod(string $content, array $title, string $translationKey): string
    {
        $methodName = 'get'.ucfirst($title['property']);

        // Check if method already exists
        if (preg_match('/public\s+(?:static\s+)?function\s+'.$methodName.'\s*\(/', $content)) {
            return $content;
        }

        // Determine if the method should be static based on the property type
        $isStatic = in_array($title['property'], ['navigationLabel', 'navigationIcon', 'navigationGroup', 'navigationSort']);
        $staticKeyword = $isStatic ? 'static ' : '';

        // Add getter method before the closing brace
        $pattern = '/(\n\s*}\s*)$/';
        if (preg_match($pattern, $content, $matches, PREG_OFFSET_CAPTURE)) {
            $insertPosition = $matches[0][1];
            $method = "\n    public {$staticKeyword}function {$methodName}(): string\n    {\n        return __('{$translationKey}');\n    }\n";
            $content = substr_replace($content, $method, $insertPosition, 0);
        }

        return $content;
    }

    protected function updateTranslationKeysToCorrectPanel(string $content, array $analysis, $panel): string
    {
        $pageName = Str::snake($analysis['page_name']);
        $currentPanelId = $panel->getId();
        $prefix = config('filament-localization.translation_key_prefix', 'filament');

        // Look for translation keys that reference other panels
        $possiblePanels = config('filament-localization.other_panel_ids', ['admin', 'Admin']);

        foreach ($possiblePanels as $otherPanel) {
            if (strtolower($otherPanel) === strtolower($currentPanelId)) {
                continue; // Skip current panel
            }

            // Pattern to match translation keys with other panel references
            // This pattern matches __('filament/other_panel/...')
            $pattern = "/__\(['\"]".preg_quote($prefix, '/')."\/(?i:".preg_quote($otherPanel, '/').")\/([^'\"]+)['\"]\)/";
            $replacement = "__('$prefix/$currentPanelId/$1')";

            $content = preg_replace($pattern, $replacement, $content);
        }

        return $content;
    }

    protected function createBackup(string $filePath): void
    {
        $backupPath = $filePath.'.backup.'.date('Y-m-d-H-i-s');
        File::copy($filePath, $backupPath);
    }
}
