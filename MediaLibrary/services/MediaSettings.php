<?php
namespace MediaLibrary\services;
use setting\{Config, Settings};

final class MediaSettings
{
    public static function install(int $packageId): void
    {
        $settings = new Settings();
        $settings->createSetting($packageId, 'Image optimization', 'false', 0, 'boolean', 'Media library');
        $settings->createSetting($packageId, 'Remove metadata before upload', 'false', 0, 'boolean', 'Media library');
    }

    public static function uploadOptions(): array
    {
        return [
            'imageOptimization' => filter_var(Config::getConfig('MediaLibrary', 'Image optimization')?->getValue() ?? false, FILTER_VALIDATE_BOOLEAN),
            'removeMetadata' => filter_var(Config::getConfig('MediaLibrary', 'Remove metadata before upload')?->getValue() ?? false, FILTER_VALIDATE_BOOLEAN),
        ];
    }
}
