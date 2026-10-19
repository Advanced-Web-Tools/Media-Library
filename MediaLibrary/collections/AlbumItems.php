<?php
namespace MediaLibrary\collections;
use model\ModelCollection;
use MediaLibrary\models\AlbumItem;
final class AlbumItems extends ModelCollection
{
    public function getModel(): string { return AlbumItem::class; }
    protected function getTable(): string { return 'media_library_album_item'; }
}
