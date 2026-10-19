<?php
namespace MediaLibrary\collections;
use model\ModelCollection;
use MediaLibrary\models\MediaItem;
final class MediaItems extends ModelCollection
{
    public function getModel(): string { return MediaItem::class; }
    protected function getTable(): string { return 'media_library_item'; }
}
