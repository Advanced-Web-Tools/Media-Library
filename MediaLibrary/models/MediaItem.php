<?php
namespace MediaLibrary\models;
use model\interfaces\IRelationWith;
use vfs\storage\StorageEntry;

final class MediaItem extends MediaModel implements IRelationWith
{
    public ?int $storage_id = null;
    public ?string $url = null;
    public ?StorageEntry $storage = null;
    protected function writableAttributes(): ?array { return ['id', 'admin_id', 'storage_id', 'url']; }
    protected function tableName(): string { return 'media_library_item'; }
    public function with(): array { return ['model' => StorageEntry::class, 'column' => 'storage_id', 'as' => 'storage']; }
    /** Query the inverse relation explicitly to avoid eager cycles across every album. */
    public function memberships(): array
    {
        return (new AlbumItem())->useConnectionFrom($this)->newQuery()->where(['item_id' => $this->id])->getModels();
    }
}
