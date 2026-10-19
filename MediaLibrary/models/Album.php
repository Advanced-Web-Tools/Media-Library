<?php
namespace MediaLibrary\models;
use model\interfaces\{IRelationHasMany, IRelationWith};

final class Album extends MediaModel implements IRelationHasMany, IRelationWith
{
    public ?string $name = null;
    public ?int $cover_image_id = null;
    public ?MediaItem $coverImage = null;
    public ?string $creation_date = null;
    public ?string $update_date = null;
    public array $memberships = [];
    protected function writableAttributes(): ?array { return ['id', 'admin_id', 'name', 'cover_image_id', 'creation_date', 'update_date']; }
    protected function tableName(): string { return 'media_library_album'; }
    public function with(): array { return ['model' => MediaItem::class, 'column' => 'cover_image_id', 'as' => 'coverImage']; }
    public function hasMany(): array { return ['model' => AlbumItem::class, 'column' => 'album_id', 'as' => 'memberships']; }
    public function save(): bool
    {
        $this->update_date = date('Y-m-d H:i:s');
        return $this->getDirty() === [] || parent::save();
    }
}
