<?php

namespace MominAlZaraa\FilamentLocalization\Support;

use ReflectionClass;

class ModifiablePath
{
    public static function isModifiablePath(?string $path): bool
    {
        if ($path === null || $path === '') {
            return false;
        }

        $basePath = rtrim(str_replace('\\', '/', realpath(base_path()) ?: base_path()), '/');
        $normalized = str_replace('\\', '/', $path);
        $vendorRoot = $basePath.'/vendor';

        if ($normalized === $vendorRoot || str_starts_with($normalized, $vendorRoot.'/')) {
            return false;
        }

        if (! str_starts_with($normalized, $basePath.'/') && $normalized !== $basePath) {
            return false;
        }

        $prefixes = config('filament-localization.allowed_path_prefixes', ['app']);

        if (! is_array($prefixes) || $prefixes === []) {
            return false;
        }

        foreach ($prefixes as $prefix) {
            if (! is_string($prefix) || $prefix === '') {
                continue;
            }

            $allowedRoot = $basePath.'/'.trim($prefix, '/');

            if ($normalized === $allowedRoot || str_starts_with($normalized, $allowedRoot.'/')) {
                return true;
            }
        }

        return false;
    }

    public static function isModifiableClass(string $class): bool
    {
        if (! class_exists($class) && ! interface_exists($class) && ! trait_exists($class)) {
            return false;
        }

        try {
            $reflection = new ReflectionClass($class);
            $filePath = $reflection->getFileName();

            return self::isModifiablePath($filePath !== false ? $filePath : null);
        } catch (\ReflectionException) {
            return false;
        }
    }

    public static function isExcludedResource(string $class): bool
    {
        $excluded = config('filament-localization.excluded_resources', []);

        if (! is_array($excluded) || $excluded === []) {
            return false;
        }

        $basename = class_basename($class);

        foreach ($excluded as $entry) {
            if (! is_string($entry) || $entry === '') {
                continue;
            }

            if ($class === $entry || $basename === $entry) {
                return true;
            }
        }

        return false;
    }

    public static function shouldSkipClass(string $class): bool
    {
        return self::isExcludedResource($class) || ! self::isModifiableClass($class);
    }
}
