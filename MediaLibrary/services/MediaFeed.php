<?php
namespace MediaLibrary\services;
use MediaLibrary\collections\ModelPage;
use MediaLibrary\models\{MediaItem, AlbumFeed};
use vfs\storage\{StorageEntry, StorageAccess};

final class MediaFeed
{
    public const PAGE_SIZE = 24;
    private const EXTENSIONS = [
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'],
        'video' => ['mp4', 'webm', 'mov'], 'audio' => ['mp3', 'wav', 'ogg', 'm4a'],
    ];

    public function items(int $offset = 0, ?int $albumId = null, string $search = '', string $kind = '', ?int $excludeAlbumId = null, int $limit = self::PAGE_SIZE, ?int $coverId = null): array
    {
        $this->validate($offset, $search, $limit);
        if (!in_array($kind, ['', 'image', 'video', 'audio', 'document'], true)) throw new \InvalidArgumentException('Invalid media type.');
        $query = (new MediaItem(null, false))->newQuery()->select([
            'media_library_item.*', 'awt_storage.name AS storage_name', 'awt_storage.path AS storage_path',
            'awt_storage.size AS storage_size', 'awt_storage.middleware AS storage_middleware',
            $coverId === null ? '0 AS cover_priority' : '(media_library_item.id = ' . (int) $coverId . ') AS cover_priority',
        ]);
        $condition = 'awt_storage.id = media_library_item.storage_id';
        if ($kind !== '') $condition .= ' AND (' . $this->typeCondition('awt_storage.name', $kind) . ')';
        if ($excludeAlbumId !== null) $condition .= ' AND NOT EXISTS (SELECT 1 FROM media_library_album_item WHERE media_library_album_item.item_id = media_library_item.id AND media_library_album_item.album_id = ' . (int) $excludeAlbumId . ')';
        $query->join('awt_storage', $condition)->like(['awt_storage.name' => '%' . $search . '%']);
        if ($albumId !== null) {
            $query->join('media_library_album_item', 'media_library_album_item.item_id = media_library_item.id')
                ->andWhere(['media_library_album_item.album_id' => $albumId]);
        }
        $query->orderBy('cover_priority', 'DESC')->orderBy($albumId === null ? 'media_library_item.id' : 'media_library_album_item.id', 'DESC');
        $models = iterator_to_array(new ModelPage($query, $limit + 1, $offset));
        $hasMore = count($models) > $limit;
        $items = [];
        foreach (array_slice($models, 0, $limit) as $model) {
            $entry = (new StorageEntry())->hydrateRow(['id' => $model->storage_id, 'name' => $model->storage_name, 'path' => $model->storage_path, 'middleware' => $model->storage_middleware]);
            try { StorageAccess::authorize($entry); }
            catch (\vfs\storage\StorageAccessDenied) { continue; }
            $extension = strtolower(pathinfo($model->storage_name, PATHINFO_EXTENSION));
            $type = 'document';
            foreach (self::EXTENSIONS as $candidate => $extensions) if (in_array($extension, $extensions, true)) { $type = $candidate; break; }
            $items[] = ['id' => $model->id, 'name' => $model->storage_name, 'size' => (int) $model->storage_size, 'source' => $model->url, 'extension' => $extension, 'kind' => $type];
        }
        return ['items' => $items, 'has_more' => $hasMore, 'next_offset' => $hasMore ? $offset + $limit : null];
    }

    public function albums(int $offset = 0, string $search = '', bool $includeEmpty = false, int $limit = self::PAGE_SIZE): array
    {
        $this->validate($offset, $search, $limit);
        $query = (new AlbumFeed(null, false))->newQuery()->select([
            'DISTINCT media_library_album.*',
            '(SELECT COUNT(*) FROM media_library_album_item WHERE media_library_album_item.album_id = media_library_album.id) AS item_count',
            '(SELECT COUNT(*) FROM media_library_album_item JOIN media_library_item ON media_library_item.id = media_library_album_item.item_id JOIN awt_storage ON awt_storage.id = media_library_item.storage_id WHERE media_library_album_item.album_id = media_library_album.id AND (' . $this->typeCondition('awt_storage.name', 'image') . ')) AS image_count',
        ])->like(['media_library_album.name' => '%' . $search . '%']);
        if (!$includeEmpty) $query->join('media_library_album_item', 'media_library_album_item.album_id = media_library_album.id');
        $models = iterator_to_array(new ModelPage($query->orderBy('media_library_album.id', 'DESC'), $limit + 1, $offset));
        $hasMore = count($models) > $limit;
        $items = [];
        foreach (array_slice($models, 0, $limit) as $album) {
            $items[] = ['id' => $album->id, 'name' => $album->name, 'count' => (int) $album->item_count,
                'image_count' => (int) $album->image_count, 'cover_image_id' => $album->cover_image_id,
                'previews' => $this->items(0, $album->id, limit: 3, coverId: $album->cover_image_id)['items']];
        }
        return ['items' => $items, 'has_more' => $hasMore, 'next_offset' => $hasMore ? $offset + $limit : null];
    }

    private function typeCondition(string $column, string $kind): string
    {
        $extensions = $kind === 'document' ? array_merge(...array_values(self::EXTENSIONS)) : self::EXTENSIONS[$kind];
        $clauses = array_map(fn($extension) => 'LOWER(' . $column . ") LIKE '%." . $extension . "'", $extensions);
        $expression = implode(' OR ', $clauses);
        return $kind === 'document' ? 'NOT (' . $expression . ')' : $expression;
    }
    private function validate(int $offset, string $search, int $limit): void
    {
        if ($offset < 0 || $offset > 10000000 || $limit < 1 || $limit > self::PAGE_SIZE || strlen($search) > 255) throw new \InvalidArgumentException('Invalid page request.');
    }
}
