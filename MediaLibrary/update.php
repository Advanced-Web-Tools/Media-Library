<?php
namespace MediaLibrary;
final class update implements \installer\interfaces\package\actions\IPostUpdate
{
    public function postUpdate(int $packageId, string $packageName): void
    {
        \MediaLibrary\migrations\MediaLibrarySchema::install($packageId);
        \MediaLibrary\services\MediaSettings::install($packageId);
    }
}
