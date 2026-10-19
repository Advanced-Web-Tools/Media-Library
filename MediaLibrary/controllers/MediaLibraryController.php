<?php
namespace MediaLibrary\controllers;
use admin\Admin;
use Dashboard\api\page\DashboardControllerBase;
use MediaLibrary\services\{MediaLibraryService, MediaFeed, MediaSettings};
use response\Response;
use view\View;

final class MediaLibraryController extends DashboardControllerBase
{
    public string $name;
    public string $navigation;
    public string $mode;
    public ?\MediaLibrary\models\Album $album = null;
    public array $items = [];
    public array $albums = [];
    public array $availableItems = [];
    public array $pageState = [];
    public array $uploadOptions = [];
    private MediaLibraryService $media;
    private int $adminId;

    public function __construct()
    {
        $this->checkAuth();
        $this->setPermissionLevel(2);
        $admin = new Admin();
        // Dashboard's permission helper sends a response but does not terminate execution.
        if (!$admin->checkPermission(2)) exit;
        $this->adminId = $admin->getKey();
        $this->media = new MediaLibraryService();
    }

    public function index(array|string $params): View|Response { return $this->page('media'); }
    public function albums(array|string $params): View|Response { return $this->page('albums'); }
    public function album(array|string $params): View|Response
    {
        try { return $this->page('album', $this->id($params, 'album_id')); }
        catch (\InvalidArgumentException|\OutOfBoundsException $e) { return Response::make(404, $e->getMessage())->data([])->asJson(); }
    }

    private function page(string $mode, ?int $albumId = null): View
    {
        $album = $albumId ? new \MediaLibrary\models\Album($albumId, false) : null;
        if ($album && !$album->existsInDatabase()) throw new \OutOfBoundsException('Album not found.');
        $feed = new MediaFeed();
        $page = $mode === 'albums' ? $feed->albums() : $feed->items(albumId: $albumId);
        $this->viewName = 'index';
        return $this->view([
            'name' => $album?->name ?? ($mode === 'albums' ? 'Albums' : 'Media library'),
            'navigation' => $this->buildNavigation(), 'mode' => $mode, 'album' => $album,
            'items' => $mode === 'albums' ? [] : $page['items'],
            'albums' => $mode === 'albums' ? $page['items'] : [],
            'pageState' => $page, 'uploadOptions' => MediaSettings::uploadOptions(),
            'availableItems' => [],
        ]);
    }

    public function filesFeed(array|string $params): Response
    {
        return $this->run(function (): array {
            $albumId = $this->queryId('album_id');
            $exclude = $this->queryId('exclude_album_id');
            foreach (array_filter([$albumId, $exclude]) as $id) {
                $album = new \MediaLibrary\models\Album($id, false);
                if (!$album->existsInDatabase()) throw new \OutOfBoundsException('Album not found.');
            }
            return (new MediaFeed())->items($this->offset(), $albumId, $this->queryText('q'), $this->queryText('kind'), $exclude);
        });
    }
    public function albumsFeed(array|string $params): Response
    {
        return $this->run(fn() => (new MediaFeed())->albums($this->offset(), $this->queryText('q'), ($_GET['include_empty'] ?? '') === '1'));
    }
    private function queryText(string $key): string
    {
        $value = $_GET[$key] ?? '';
        if (!is_string($value) || strlen($value) > 255) throw new \InvalidArgumentException('Invalid search.');
        return $value;
    }
    private function queryId(string $key): ?int
    {
        return empty($_GET[$key]) ? null : $this->id($_GET, $key);
    }
    private function offset(): int
    {
        $offset = $_GET['offset'] ?? '0';
        if (!is_string($offset) || !ctype_digit($offset) || strlen($offset) > 8) throw new \InvalidArgumentException('Invalid page.');
        return (int) $offset;
    }

    public function details(array|string $params): Response
    {
        return $this->run(fn() => $this->media->describe($this->media->item($this->id($params)), true));
    }
    public function upload(array|string $params): Response
    {
        return $this->run(function (): array {
            $files = $_FILES['files'] ?? null;
            if (!is_array($files) || !is_array($files['name'] ?? null)) throw new \InvalidArgumentException('Choose files to upload.');
            $albumId = empty($_POST['album_id']) ? null : $this->id($_POST, 'album_id');
            return $this->media->upload($files, $this->adminId, $albumId);
        });
    }
    public function rename(array|string $params): Response
    {
        return $this->run(function () use ($params): array { $this->media->rename($this->id($params), MediaLibraryService::name($_POST['name'] ?? null)); return []; });
    }
    public function delete(array|string $params): Response
    {
        return $this->run(function () use ($params): array { $this->media->delete($this->id($params)); return []; });
    }
    public function createAlbum(array|string $params): Response
    {
        return $this->run(fn() => ['id' => $this->media->createAlbum(MediaLibraryService::albumName($_POST['name'] ?? null), $this->adminId)->id]);
    }
    public function createAlbumWithItems(array|string $params): Response
    {
        return $this->run(fn() => ['id' => $this->media->createAlbumWithItems(
            MediaLibraryService::albumName($_POST['name'] ?? null), $this->selectedIds(), $this->adminId
        )->id]);
    }
    public function bulkDelete(array|string $params): Response
    {
        return $this->run(fn() => $this->media->bulkDelete($this->selectedIds()));
    }
    private function selectedIds(): array
    {
        $ids = $_POST['items'] ?? null;
        if (!is_array($ids)) throw new \InvalidArgumentException('Select files first.');
        return $ids;
    }
    public function albumDetails(array|string $params): Response
    {
        return $this->run(function () use ($params): array {
            $album = new \MediaLibrary\models\Album($this->id($params, 'album_id'), false);
            if (!$album->existsInDatabase()) throw new \OutOfBoundsException('Album not found.');
            return ['id' => $album->id, 'name' => $album->name, 'cover_image_id' => $album->cover_image_id];
        });
    }
    public function deleteAlbums(array|string $params): Response
    {
        return $this->run(function (): array {
            $ids = $_POST['albums'] ?? null;
            if (!is_array($ids)) throw new \InvalidArgumentException('Select albums first.');
            return $this->media->deleteAlbums($ids);
        });
    }
    public function renameAlbum(array|string $params): Response
    {
        return $this->run(function () use ($params): array {
            $album = $this->media->album($this->id($params, 'album_id'));
            $coverImageId = $album->cover_image_id;
            if (array_key_exists('cover_image_id', $_POST)) {
                $coverImageId = $_POST['cover_image_id'] === '' ? null : $this->id($_POST, 'cover_image_id');
            }
            $this->media->updateAlbum($album, MediaLibraryService::albumName($_POST['name'] ?? null), $coverImageId);
            return [];
        });
    }
    public function deleteAlbum(array|string $params): Response
    {
        return $this->run(function () use ($params): array {
            $this->media->deleteAlbum($this->id($params, 'album_id'));
            return [];
        });
    }
    public function addItems(array|string $params): Response
    {
        return $this->run(function () use ($params): array {
            $ids = $_POST['items'] ?? [];
            if (!is_array($ids)) throw new \InvalidArgumentException('Invalid item selection.');
            $this->media->addItems($this->id($params, 'album_id'), $ids, $this->adminId);
            return [];
        });
    }
    public function moveItems(array|string $params): Response
    {
        return $this->run(function () use ($params): array {
            $this->media->moveItems($this->id($params, 'album_id'), $this->id($_POST, 'destination_album_id'), $this->selectedIds(), $this->adminId);
            return [];
        });
    }
    public function removeItems(array|string $params): Response
    {
        return $this->run(function () use ($params): array {
            $this->media->removeItems($this->id($params, 'album_id'), $this->selectedIds());
            return [];
        });
    }
    public function removeItem(array|string $params): Response
    {
        return $this->run(function () use ($params): array { $this->media->removeItem($this->id($params, 'album_id'), $this->id($params)); return []; });
    }
    private function id(array|string $params, string $key = 'id'): int
    {
        $value = is_array($params) ? ($params[$key] ?? null) : null;
        if ($key === 'album_id' && $value === null) $value = $_GET['album_id'] ?? null;
        if (!is_scalar($value) || !ctype_digit((string) $value) || (int) $value < 1) throw new \InvalidArgumentException('Invalid ID.');
        return (int) $value;
    }
    private function run(callable $action): Response
    {
        try { return Response::make()->data($action())->asJson()->header('Cache-Control', 'no-store'); }
        catch (\InvalidArgumentException $e) { return Response::make(422, $e->getMessage())->data(['message' => $e->getMessage()])->asJson(); }
        catch (\OutOfBoundsException $e) { return Response::make(404, $e->getMessage())->data(['message' => $e->getMessage()])->asJson(); }
        catch (\vfs\storage\StorageAccessDenied $e) { return Response::make(403, 'Access denied.')->data(['message' => 'Access denied.'])->asJson(); }
        catch (\Throwable $e) { error_log((string) $e); return Response::make(500, 'The operation could not be completed.')->data(['message' => 'The operation could not be completed.'])->asJson(); }
    }
}
