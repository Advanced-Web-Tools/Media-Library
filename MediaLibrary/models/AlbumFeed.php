<?php

namespace MediaLibrary\models;

use model\Model;

final class AlbumFeed extends Model
{
    public function inferSourceName(): string { return 'media_library_album'; }
}
