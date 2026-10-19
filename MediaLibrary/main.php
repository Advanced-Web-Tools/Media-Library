<?php
use Dashboard\api\events\NavigationResponseEvent;
use Dashboard\api\navigation\NavigationItem;
use runtime\api\RuntimeLinkerAPI;
use runtime\enums\ERuntimeFlags;

final class MediaLibrary extends RuntimeLinkerAPI
{
    public function environmentSetup(): void
    {
        parent::environmentSetup();
        $this->setRuntimeFlag(ERuntimeFlags::EventDispatcher);
        $this->waitForPackage('Dashboard');
    }

    public function main(): void
    {
        $this->createLink('MediaLibraryControllerAPI', '/runtimes/MediaLibraryControllerAPI.php');
        $this->createLink('MediaLibraryRouter', '/runtimes/MediaLibraryRouter.php');
        $item = new NavigationItem('Media library', '/dashboard/media', '/awt_packages/MediaLibrary/views/assets/images/icon.webp', permissionLevel: 2);
        $item->addChild(new NavigationItem('Albums', '/dashboard/album', permissionLevel: 2));
        $this->eventDispatcher->addListener(NavigationResponseEvent::NAME, new NavigationResponseEvent($item));
    }
}
