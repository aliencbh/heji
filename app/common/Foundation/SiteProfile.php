<?php

namespace App\common\Foundation;

use RuntimeException;

enum SiteProfile: string
{
    case Shop = 'shop';
    case ShopDev = 'shop.dev';
    case Stock = 'stock';
    case StockDev = 'stock.dev';
    case Recipe = 'recipe';
    case RecipeDev = 'recipe.dev';

    public static function resolve(string|false $value): ?self
    {
        if ($value === false) {
            return null;
        }

        return self::tryFrom($value)
            ?? throw new RuntimeException('Invalid HEJI_SITE_PROFILE.');
    }

    public function environmentFile(): string
    {
        return '.env.'.$this->value;
    }

    public function isDevelopment(): bool
    {
        return str_ends_with($this->value, '.dev');
    }

    public function expectedEnvironment(): string
    {
        return $this->isDevelopment() ? 'local' : 'production';
    }

    public function cacheFile(string $default): string
    {
        return dirname($default).'/'.$this->value.'-'.basename($default);
    }

    public function assertConfiguration(string $file, mixed $profile, mixed $environment, mixed $debug): void
    {
        if ($file !== $this->environmentFile()
            || $profile !== $this->value
            || $environment !== $this->expectedEnvironment()
            || $debug !== $this->isDevelopment()) {
            throw new RuntimeException('Site profile configuration mismatch. Bootstrap stopped.');
        }
    }
}
