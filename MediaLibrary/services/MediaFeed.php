<?php
namespace MediaLibrary\services;
use dbms\facade\DataBase;
use dbms\provider\sql\IPdoConnection;
use PDO;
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
        $cover = $coverId === null ? '0' : 'CASE WHEN i.id = ' . $coverId . ' THEN 1 ELSE 0 END';
        $sql = "SELECT i.*, s.name AS storage_name, s.path AS storage_path, s.size AS storage_size,
                s.middleware AS storage_middleware, $cover AS cover_priority
                FROM media_library_item i JOIN awt_storage s ON s.id = i.storage_id";
        $bindings = [':search' => '%' . $search . '%'];
        $conditions = ['s.name LIKE :search'];
        if ($kind !== '') $conditions[] = '(' . $this->typeCondition('s.name', $kind) . ')';
        if ($excludeAlbumId !== null) {
            $conditions[] = 'NOT EXISTS (SELECT 1 FROM media_library_album_item excluded WHERE excluded.item_id = i.id AND excluded.album_id = :excluded)';
            $bindings[':excluded'] = $excludeAlbumId;
        }
        if ($albumId !== null) {
            $sql .= ' JOIN media_library_album_item link ON link.item_id = i.id';
            $conditions[] = 'link.album_id = :album';
            $bindings[':album'] = $albumId;
        }
        $order = $albumId === null ? 'i.id' : 'link.id';
        $sql .= ' WHERE ' . implode(' AND ', $conditions) . " ORDER BY cover_priority DESC, $order DESC";
        $models = $this->rows($sql, $bindings, $limit + 1, $offset);
        $hasMore = count($models) > $limit;
        $items = [];
        foreach (array_slice($models, 0, $limit) as $model) {
            $entry = new StorageEntry();
            $entry->fromArray(['id' => $model->storage_id, 'name' => $model->storage_name, 'path' => $model->storage_path, 'middleware' => $model->storage_middleware]);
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
        $imageCondition = $this->typeCondition('s.name', 'image');
        $sql = "SELECT a.*, (SELECT COUNT(*) FROM media_library_album_item link WHERE link.album_id = a.id) AS item_count,
            (SELECT COUNT(*) FROM media_library_album_item link JOIN media_library_item i ON i.id = link.item_id
             JOIN awt_storage s ON s.id = i.storage_id WHERE link.album_id = a.id AND ($imageCondition)) AS image_count
            FROM media_library_album a WHERE a.name LIKE :search";
        if (!$includeEmpty) {
            $sql .= ' AND EXISTS (SELECT 1 FROM media_library_album_item link WHERE link.album_id = a.id)';
        }
        $models = $this->rows($sql . ' ORDER BY a.id DESC', [':search' => '%' . $search . '%'], $limit + 1, $offset);
        $hasMore = count($models) > $limit;
        $items = [];
        foreach (array_slice($models, 0, $limit) as $album) {
            $items[] = ['id' => $album->id, 'name' => $album->name, 'count' => (int) $album->item_count,
                'image_count' => (int) $album->image_count, 'cover_image_id' => $album->cover_image_id,
                'previews' => $this->items(0, $album->id, limit: 3, coverId: $album->cover_image_id)['items']];
        }
        return ['items' => $items, 'has_more' => $hasMore, 'next_offset' => $hasMore ? $offset + $limit : null];
    }

    private function rows(string $sql, array $bindings, int $count, int $offset): array
    {
        $connection = (new DataBase())->connection();
        if (!$connection instanceof IPdoConnection || ($pdo = $connection->pdo()) === null) {
            throw new \LogicException('The media feed requires a SQL provider.');
        }
        $statement = $pdo->prepare($sql . ' LIMIT :count OFFSET :offset');
        foreach ($bindings + [':count' => $count, ':offset' => $offset] as $key => $value) {
            $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        return $statement->fetchAll(PDO::FETCH_OBJ);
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
