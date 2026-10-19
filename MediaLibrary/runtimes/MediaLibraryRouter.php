<?php
use router\Router;
use runtime\api\RuntimeRouterAPI;

final class MediaLibraryRouter extends RuntimeRouterAPI
{
    public function main(): void
    {
        $api = $this->getPassable('MediaLibraryControllerAPI');
        $factory = $api->getController('MediaLibraryController');
        foreach ([
            ['/dashboard/media/bulk/delete', 'bulkDelete', 'POST'],
            ['/dashboard/album/bulk/delete', 'deleteAlbums', 'POST'],
            ['/dashboard/album/create', 'createAlbum', 'POST'],
            ['/dashboard/album/create-with-items', 'createAlbumWithItems', 'POST'],
            ['/dashboard/media/feed', 'filesFeed', 'GET'],
            ['/dashboard/album/feed', 'albumsFeed', 'GET'],
            ['/dashboard/media', 'index', 'GET'],
            ['/dashboard/album', 'albums', 'GET'],
            ['/dashboard/album/{album_id}', 'album', 'GET'],
            ['/dashboard/album_id', 'album', 'GET'],
            ['/dashboard/media/{id}/details', 'details', 'GET'],
            ['/dashboard/media/upload', 'upload', 'POST'],
            ['/dashboard/media/{id}/rename', 'rename', 'POST'],
            ['/dashboard/media/{id}/delete', 'delete', 'POST'],
            ['/dashboard/album/{album_id}/details', 'albumDetails', 'GET'],
            ['/dashboard/album/{album_id}/rename', 'renameAlbum', 'POST'],
            ['/dashboard/album/{album_id}/delete', 'deleteAlbum', 'POST'],
            ['/dashboard/album/{album_id}/items/move', 'moveItems', 'POST'],
            ['/dashboard/album/{album_id}/items/remove', 'removeItems', 'POST'],
            ['/dashboard/album/{album_id}/items', 'addItems', 'POST'],
            ['/dashboard/album/{album_id}/items/{id}/remove', 'removeItem', 'POST'],
        ] as [$path, $action, $method]) {
            $this->addRouter((new Router($path, $action, clone $factory))->setMethod($method));
        }
        $this->addRouter((new Router('/media/{file}', 'index', $api->getController('MediaFileController')))->setMethod('GET'));
    }
}
