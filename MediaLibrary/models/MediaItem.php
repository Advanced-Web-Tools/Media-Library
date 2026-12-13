<?php
namespace MediaLibrary\models;
use model\interfaces\IRelationWith;
use vfs\storage\StorageEntry;

final class MediaItem extends MediaModel implements IRelationWith
{
    public ?int $storage_id = null;
    public ?string $url = null;
    private ?StorageEntry $storageEntry = null;
    public ?StorageEntry $storage { get => $this->storageEntry ??= $this->relation(StorageEntry::class, $this->storage_id);
        set => $this->storageEntry = $value;
    }
    protected function writableAttributes(): ?array { return ['id', 'admin_id', 'storage_id', 'url']; }
    protected function tableName(): string { return 'media_library_item'; }
    public function with(): array { return ['model' => StorageEntry::class, 'column' => 'storage_id', 'as' => 'storage']; }
    /** Query the inverse relation explicitly to avoid eager cycles across every album. */
    public function memberships(): array
    {
        return $this->id === null ? [] : (new AlbumItem(database: $this->db))->findBy(['item_id' => $this->id]);
    }
}
