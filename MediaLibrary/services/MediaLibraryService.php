<?php
namespace MediaLibrary\services;

use MediaLibrary\collections\{Albums, MediaItems};
use MediaLibrary\models\{Album, AlbumItem, MediaItem};
use vfs\storage\{Storage, StorageManager, StorageRepository, StorageEntry, StorageAccess};
use vfs\storage\services\LocalFileSystemService;
use vfs\storage\enums\EOwnerType;

final class MediaLibraryService
{
    // Active formats (HTML, SVG and scripts) are deliberately excluded from inline media.
    private const TYPES = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'gif' => ['image/gif'], 'webp' => ['image/webp'], 'avif' => ['image/avif'],
        'mp4' => ['video/mp4'], 'webm' => ['video/webm'], 'mov' => ['video/quicktime'],
        'mp3' => ['audio/mpeg'], 'wav' => ['audio/x-wav', 'audio/wav'],
        'ogg' => ['audio/ogg', 'video/ogg', 'application/ogg'], 'm4a' => ['audio/mp4', 'video/mp4'],
        'pdf' => ['application/pdf'], 'txt' => ['text/plain'], 'csv' => ['text/plain', 'text/csv'],
        'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
        'odt' => ['application/vnd.oasis.opendocument.text', 'application/zip'],
        'ods' => ['application/vnd.oasis.opendocument.spreadsheet', 'application/zip'],
        'odp' => ['application/vnd.oasis.opendocument.presentation', 'application/zip'],
    ];

    public static function manager(): StorageManager
    {
        return new StorageManager(new StorageRepository(), new LocalFileSystemService());
    }

    public function item(int $id): MediaItem
    {
        $item = new MediaItem($id);
        if (!$item->existsInDatabase() || !$item->storage) throw new \OutOfBoundsException('Media item not found.');
        StorageAccess::authorize($item->storage);
        return $item;
    }

    public function album(int $id): Album
    {
        $album = new Album($id);
        if (!$album->existsInDatabase()) throw new \OutOfBoundsException('Album not found.');
        return $album;
    }

    public function items(?Album $album = null): array
    {
        $links = $album?->memberships ?? [];
        usort($links, fn($a, $b) => $b->id <=> $a->id);
        $items = $album ? array_map(fn($link) => $link->item, $links) : iterator_to_array(new MediaItems());
        $result = [];
        foreach ($items as $item) {
            if (!$item || !$item->storage) continue;
            try {
                StorageAccess::authorize($item->storage);
                $result[] = $this->describe($item);
            } catch (\vfs\storage\StorageAccessDenied) { continue; }
        }
        if (!$album) usort($result, fn($a, $b) => $b['id'] <=> $a['id']);
        return $result;
    }

    public function albums(): array
    {
        $result = [];
        foreach (new Albums() as $album) {
            $items = $this->items($album);
            $previews = $items;
            if ($album->cover_image_id !== null) {
                $cover = array_values(array_filter($items, fn($item) => $item['id'] === $album->cover_image_id));
                if ($cover) $previews = [...$cover, ...array_filter($items, fn($item) => $item['id'] !== $album->cover_image_id)];
            }
            $result[] = [
                'id' => $album->id, 'name' => $album->name,
                'creation_date' => $album->creation_date, 'update_date' => $album->update_date,
                'count' => count($items),
                'image_count' => count(array_filter($items, fn($item) => $item['kind'] === 'image')),
                'cover_image_id' => $album->cover_image_id,
                'previews' => array_slice($previews, 0, 3),
            ];
        }
        usort($result, fn($a, $b) => $b['id'] <=> $a['id']);
        return $result;
    }

    public function describe(MediaItem $item, bool $includeUploader = false): array
    {
        $entry = $item->storage;
        $ext = strtolower(pathinfo($entry->getName(), PATHINFO_EXTENSION));
        $kind = match (true) {
            in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'], true) => 'image',
            in_array($ext, ['mp4', 'webm', 'mov'], true) => 'video',
            in_array($ext, ['mp3', 'wav', 'ogg', 'm4a'], true) => 'audio',
            default => 'document',
        };
        return [
            'id' => $item->id, 'storage_id' => $item->storage_id, 'admin_id' => $item->admin_id,
            'name' => $entry->getName(), 'path' => $entry->getPath(), 'size' => $entry->getSize(),
            'last_modified' => date('Y-m-d H:i:s', $entry->getLastModified()),
            'upload_date' => date('Y-m-d H:i:s', $entry->getLastModified()),
            'uploader' => $includeUploader ? $this->uploader($item->admin_id) : null,
            'owner_id' => $entry->getOwnerId(), 'owner_type' => $entry->getOwnerType()?->value,
            'kind' => $kind, 'extension' => $ext, 'source' => $item->url,
            'albums' => array_values(array_map(fn($link) => $link->album_id, (new AlbumItem(null, false))->useConnectionFrom($item)->newQuery()->where(['item_id' => $item->id])->getModels())),
        ];
    }

    private function uploader(?int $id): ?array
    {
        if ($id === null) return null;
        // Manual construction avoids resolving the administrator from the current session.
        $admin = new \admin\model\AdminModel(null, true);
        $models = $admin->table('awt_admin')
            ->select(['id', 'firstname', 'lastname', 'username', 'profile_picture'])
            ->where(['id' => $id])->getModels(1);
        if (!$models) return null;
        $uploader = $models[0];
        return [
            'id' => $uploader->id,
            'name' => trim(($uploader->firstname ?? '') . ' ' . ($uploader->lastname ?? '')),
            'username' => $uploader->username ?? '',
            'profile_picture' => $uploader->profile_picture ?? null,
        ];
    }

    public function upload(array $files, int $adminId, ?int $albumId): array
    {
        $album = $albumId ? $this->album($albumId) : null;
        $storage = new Storage();
        $files = $storage->normaliseMultiFileArray($files);
        if (!$files) throw new \InvalidArgumentException('Choose at least one file.');
        $result = ['items' => [], 'errors' => []];
        foreach ($files as $file) {
            $entry = null;
            try {
                $name = self::name($file['name'] ?? '');
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new \InvalidArgumentException('Upload failed (PHP code ' . ($file['error'] ?? UPLOAD_ERR_NO_FILE) . ').');
                if (!is_uploaded_file($file['tmp_name'] ?? '')) throw new \InvalidArgumentException('Invalid upload.');
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                if (!isset(self::TYPES[$ext]) || !in_array($mime, self::TYPES[$ext], true)) throw new \InvalidArgumentException('Unsupported file format or content.');
                $file['name'] = $name;
                $entry = $storage->upload($file, EOwnerType::PACKAGE, ownerName: 'MediaLibrary');
                $item = new MediaItem();
                $item->transaction(function () use ($item, $entry, $adminId, $album): void {
                    $item->storage_id = $entry->getId();
                    $item->admin_id = $adminId;
                    // Storage IDs remain stable when a file is renamed.
                    $item->url = '/media/' . $entry->getId() . '-' . rawurlencode($entry->getName());
                    if (!$item->saveModel()) throw new \RuntimeException('Could not save media item.');
                    if ($album) $this->attach($album, $item, $adminId);
                });
                $result['items'][] = $item->id;
            } catch (\Throwable $e) {
                if ($entry) {
                    try {
                        if (!self::manager()->delete($entry->getId())) throw new \RuntimeException('Upload cleanup failed.');
                    } catch (\Throwable $cleanup) { error_log((string) $cleanup); }
                }
                if (!$e instanceof \InvalidArgumentException) error_log((string) $e);
                $result['errors'][] = ['name' => $file['name'] ?? 'File', 'message' => $e instanceof \InvalidArgumentException ? $e->getMessage() : 'Could not save this file.'];
            }
        }
        return $result;
    }

    public function rename(int $id, string $name): void
    {
        $item = $this->item($id);
        $name = self::name($name);
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== strtolower(pathinfo($item->storage->getName(), PATHINFO_EXTENSION))) {
            throw new \InvalidArgumentException('Keep the original file extension.');
        }
        if (!self::manager()->rename($item->storage_id, $name)) throw new \RuntimeException('Could not rename file.');
        // Keep the public URL stable; it is a database lookup, not a filesystem path.
        foreach ($item->memberships() as $link) if ($link->album && !$link->album->save()) throw new \RuntimeException('Could not update album.');
    }

    public function delete(int $id): void
    {
        $item = $this->item($id);
        $item->transaction(function () use ($item): void {
            // Clear through models as well as the FK, so cached album reads are invalidated.
            $covers = (new Album())->useConnectionFrom($item)->newQuery()->where(['cover_image_id' => $item->id])->getModels();
            foreach ($covers as $album) {
                $album->cover_image_id = null;
                if (!$album->save()) throw new \RuntimeException('Could not clear album cover.');
            }
            foreach ($item->memberships() as $link) {
                if ($link->album && !$link->album->save()) throw new \RuntimeException('Could not update album.');
                if (!$link->deleteModel()) throw new \RuntimeException('Could not remove membership.');
            }
            if (!$item->deleteModel()) throw new \RuntimeException('Could not remove media item.');
            if (!self::manager()->delete($item->storage_id)) throw new \RuntimeException('Could not delete file.');
        });
    }

    public function deleteAlbum(int $id): void
    {
        $album = $this->album($id);
        $album->transaction(function () use ($album): void {
            foreach ($album->memberships as $link) {
                if (!$link->deleteModel()) throw new \RuntimeException('Could not remove membership.');
            }
            if (!$album->deleteModel()) throw new \RuntimeException('Could not delete album.');
        });
    }

    public function deleteAlbums(array $ids): array
    {
        if (!$ids || count($ids) > 500) throw new \InvalidArgumentException('Select between 1 and 500 albums.');
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) throw new \InvalidArgumentException('Invalid album ID.');
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));
        foreach ($ids as $id) $this->album($id);
        return (new Album())->transaction(function () use ($ids): array {
            foreach ($ids as $id) $this->deleteAlbum($id);
            return ['deleted' => $ids];
        });
    }

    public function createAlbum(string $name, int $adminId): Album
    {
        $album = new Album();
        $album->name = self::albumName($name);
        $album->admin_id = $adminId;
        $album->creation_date = $album->update_date = date('Y-m-d H:i:s');
        if (!$album->saveModel()) throw new \RuntimeException('Could not create album.');
        return $album;
    }

    public function createAlbumWithItems(string $name, array $ids, int $adminId): Album
    {
        $ids = $this->itemIds($ids);
        $model = new Album();
        return $model->transaction(function () use ($name, $ids, $adminId): Album {
            $album = $this->createAlbum($name, $adminId);
            $this->addItems($album->id, $ids, $adminId);
            return $album;
        });
    }

    public function bulkDelete(array $ids): array
    {
        $ids = $this->itemIds($ids);
        // Validate the entire selection before deleting the first file.
        foreach ($ids as $id) $this->item($id);
        $result = ['deleted' => [], 'errors' => []];
        foreach ($ids as $id) {
            try { $this->delete($id); $result['deleted'][] = $id; }
            catch (\Throwable $error) {
                error_log((string) $error);
                $result['errors'][] = ['id' => $id, 'message' => 'Could not delete this file.'];
            }
        }
        return $result;
    }

    private function itemIds(array $ids): array
    {
        if (!$ids || count($ids) > 500) throw new \InvalidArgumentException('Select between 1 and 500 files.');
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) throw new \InvalidArgumentException('Invalid item ID.');
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    public function updateAlbum(Album $album, string $name, ?int $coverImageId): void
    {
        $name = self::albumName($name);
        if ($coverImageId !== null) {
            $item = $this->item($coverImageId);
            $belongs = false;
            foreach ($album->memberships as $link) {
                if ($link->item_id === $coverImageId) { $belongs = true; break; }
            }
            if (!$belongs || $this->describe($item)['kind'] !== 'image') {
                throw new \InvalidArgumentException('Choose an image from this album for its cover.');
            }
        }
        $album->name = $name;
        $album->cover_image_id = $coverImageId;
        if (!$album->save()) throw new \RuntimeException('Could not update album.');
    }

    public function addItems(int $albumId, array $ids, int $adminId): void
    {
        if (!$ids || count($ids) > 500) throw new \InvalidArgumentException('Select between 1 and 500 files.');
        $album = $this->album($albumId);
        $album->transaction(function () use ($album, $ids, $adminId): void {
            foreach (array_unique($ids) as $id) {
                if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) throw new \InvalidArgumentException('Invalid item ID.');
                $this->attach($album, $this->item((int) $id), $adminId);
            }
        });
    }

    private function attach(Album $album, MediaItem $item, int $adminId): void
    {
        $link = (new AlbumItem())->useConnectionFrom($album);
        if ($link->table('media_library_album_item')->select(['id'])->where(['album_id' => $album->id, 'item_id' => $item->id])->get(1)) return;
        $link->item_id = $item->id;
        $link->album_id = $album->id;
        $link->admin_id = $adminId;
        $link->creation_date = date('Y-m-d H:i:s');
        if (!$link->saveModel() || !$album->save()) throw new \RuntimeException('Could not add file to album.');
    }

    public function moveItems(int $sourceId, int $destinationId, array $ids, int $adminId): void
    {
        $ids = $this->itemIds($ids);
        if ($sourceId === $destinationId) throw new \InvalidArgumentException('Choose a different destination album.');
        $source = $this->album($sourceId);
        $this->album($destinationId);
        $source->transaction(function () use ($sourceId, $destinationId, $ids, $adminId): void {
            $this->addItems($destinationId, $ids, $adminId);
            $this->removeItems($sourceId, $ids);
        });
    }

    public function removeItems(int $albumId, array $ids): void
    {
        $ids = $this->itemIds($ids);
        $album = $this->album($albumId);
        $album->transaction(function () use ($album, $ids): void {
            $links = array_filter($album->memberships, fn($link) => in_array($link->item_id, $ids, true));
            $members = array_unique(array_map(fn($link) => $link->item_id, $links));
            if (array_diff($ids, $members)) throw new \InvalidArgumentException('Some selected files are no longer in this album. Refresh and try again.');
            if (in_array($album->cover_image_id, $ids, true)) $album->cover_image_id = null;
            foreach ($links as $link) {
                if (!$link->deleteModel()) throw new \RuntimeException('Could not remove album item.');
            }
            if (!$album->save()) throw new \RuntimeException('Could not update album.');
        });
    }

    public function removeItem(int $albumId, int $id): void
    {
        $this->removeItems($albumId, [$id]);
    }

    public static function name(mixed $name): string
    {
        if (!is_string($name) || trim($name) === '' || strlen($name) > 255 || preg_match('/[\\\\\/\x00-\x1f\x7f]/', $name) || in_array($name, ['.', '..'], true)) {
            throw new \InvalidArgumentException('Enter a valid filename (maximum 255 bytes, without slashes).');
        }
        return trim($name);
    }

    public static function albumName(mixed $name): string
    {
        if (!is_string($name) || trim($name) === '' || strlen($name) > 255 || preg_match('/[\x00-\x1f\x7f]/', $name)) throw new \InvalidArgumentException('Enter an album name (maximum 255 bytes).');
        return trim($name);
    }
}
