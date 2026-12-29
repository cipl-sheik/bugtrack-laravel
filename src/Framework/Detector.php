<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking\Framework;

final class Detector
{
    public static function detect(): string
    {
        if (self::isLaravel()) {
            return 'laravel';
        }
        if (self::isSymfony()) {
            return 'symfony';
        }
        if (self::isCodeIgniter4()) {
            return 'codeigniter4';
        }
        if (self::isCodeIgniter3()) {
            return 'codeigniter3';
        }

        return 'php';
    }

    public static function isLaravel(): bool
    {
        return class_exists(\Illuminate\Foundation\Application::class)
            || (function_exists('app') && class_exists(\Illuminate\Support\ServiceProvider::class));
    }

    public static function isSymfony(): bool
    {
        return class_exists(\Symfony\Component\HttpKernel\Kernel::class)
            || class_exists(\Symfony\Component\HttpKernel\HttpKernel::class);
    }

    public static function isCodeIgniter4(): bool
    {
        return class_exists(\CodeIgniter\CodeIgniter::class)
            || defined('SYSTEMPATH') && class_exists(\CodeIgniter\Events\Events::class);
    }

    public static function isCodeIgniter3(): bool
    {
        return defined('CI_VERSION') || function_exists('get_instance') && defined('BASEPATH');
    }
}
