<?php
namespace MediaLibrary\models;
use model\interfaces\{IRelationHasMany, IRelationWith};

final class Album extends MediaModel implements IRelationHasMany, IRelationWith
{
    public ?string $name = null;
    public ?int $cover_image_id = null;
    public ?MediaItem $coverImage { get => $this->relation(MediaItem::class, $this->cover_image_id); }
    public ?string $creation_date = null;
    public ?string $update_date = null;
    public array $memberships {
        get => !$this->loadRelations || $this->id === null
            ? []
            : (new AlbumItem(database: $this->db))->findBy(['album_id' => $this->id]);
    }
    protected function writableAttributes(): ?array { return ['id', 'admin_id', 'name', 'cover_image_id', 'creation_date', 'update_date']; }
    protected function tableName(): string { return 'media_library_album'; }
    public function with(): array { return ['model' => MediaItem::class, 'column' => 'cover_image_id', 'as' => 'coverImage']; }
    public function hasMany(): array { return ['model' => AlbumItem::class, 'column' => 'album_id', 'as' => 'memberships']; }
    public function touch(): void
    {
        $this->update_date = date('Y-m-d H:i:s');
        $this->update();
    }
}
