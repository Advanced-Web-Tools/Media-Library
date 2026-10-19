<?php
use controller\Controller;
use object\ObjectFactory;
use runtime\api\RuntimeControllerAPI;
use runtime\enums\ERuntimeFlags;

final class MediaLibraryControllerAPI extends RuntimeControllerAPI
{
    public function environmentSetup(): void
    {
        parent::environmentSetup();
        $this->setRuntimeFlag(ERuntimeFlags::EventDispatcher);
    }
    public function main(): void
    {
        foreach (['MediaLibraryController', 'MediaFileController'] as $name) {
            $factory = (new ObjectFactory())
                ->setClassName('MediaLibrary\\controllers\\' . $name)
                ->setType(Controller::class)
                ->setProperties([
                    'controllerName' => $name,
                    'localAssetPath' => '/awt_packages/Dashboard/views/assets',
                    'eventDispatcher' => $this->eventDispatcher,
                ])
                ->setMethodCalls(['setRootPath', 'setViewPath'])
                ->setMethodArgs(['setRootPath' => [$this->runtimePath], 'setViewPath' => ['/views/']]);
            $this->addController($factory, $name);
        }
    }
}
