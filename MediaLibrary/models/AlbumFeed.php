<?php
namespace MediaLibrary\models;
use database\trait\DoNotCache;
final class AlbumFeed extends MediaModel
{
    use DoNotCache;
    protected function tableName(): string { return 'media_library_album'; }
}
