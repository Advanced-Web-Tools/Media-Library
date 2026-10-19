<?php
use installer\interfaces\package\actions\IPostInstall;
use MediaLibrary\migrations\MediaLibrarySchema;

final class install implements IPostInstall
{
    public function postInstall(int $packageId, string $packageName): bool
    {
        MediaLibrarySchema::install($packageId);
        \MediaLibrary\services\MediaSettings::install($packageId);
        return true;
    }
}
