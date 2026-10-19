<?php
namespace MediaLibrary\collections;
use model\ModelCollection;
use MediaLibrary\models\Album;
final class Albums extends ModelCollection
{
    public function getModel(): string { return Album::class; }
    protected function getTable(): string { return 'media_library_album'; }
}
