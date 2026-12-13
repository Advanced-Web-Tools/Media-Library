<?php
namespace MediaLibrary\models;
use model\interfaces\{IRelationBelongs, IRelationWith};

final class AlbumItem extends MediaModel implements IRelationBelongs, IRelationWith
{
    public ?int $item_id = null;
    public ?int $album_id = null;
    public ?string $creation_date = null;
    public ?MediaItem $item { get => $this->relation(MediaItem::class, $this->item_id); }
    public ?Album $album { get => $this->relation(Album::class, $this->album_id); }
    protected function writableAttributes(): ?array { return ['id', 'admin_id', 'item_id', 'album_id', 'creation_date']; }
    protected function tableName(): string { return 'media_library_album_item'; }
    public function belongsTo(): array { return ['model' => Album::class, 'column' => 'album_id', 'as' => 'album']; }
    public function with(): array { return ['model' => MediaItem::class, 'column' => 'item_id', 'as' => 'item']; }
}
