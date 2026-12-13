<?php

namespace MediaLibrary\migrations;

use dbms\DBMS;
use dbms\facade\Field;
use dbms\interfaces\ISourceManager;

final class MediaLibrarySchema
{
    public static function install(int $packageId, ?ISourceManager $schema = null): void
    {
        $schema ??= DBMS::configure()->open()->schema();
        if (!$schema->sourceExists('media_library_item')) {
            $schema->define('media_library_item')->ownedBy($packageId)
                ->field(Field::INT('id')->primary()->generated())
                ->field(Field::INT('storage_id')->unique())
                ->field(Field::VARCHAR('url', 2048))
                ->field(Field::INT('admin_id')->nullable())
                ->foreignKey('fk_media_item_storage', ['storage_id'], 'awt_storage', ['id'], 'CASCADE', 'CASCADE')
                ->foreignKey('fk_media_item_admin', ['admin_id'], 'awt_admin', ['id'], 'SET NULL', 'CASCADE')
                ->create();
        }
        if (!$schema->sourceExists('media_library_album')) {
            $schema->define('media_library_album')->ownedBy($packageId)
                ->field(Field::INT('id')->primary()->generated())
                ->field(Field::INT('admin_id')->nullable())
                ->field(Field::VARCHAR('name', 255))
                ->field(Field::INT('cover_image_id')->nullable())
                ->field(Field::DATETIME('creation_date'))
                ->field(Field::DATETIME('update_date'))
                ->foreignKey('fk_media_album_admin', ['admin_id'], 'awt_admin', ['id'], 'SET NULL', 'CASCADE')
                ->foreignKey('fk_media_album_cover', ['cover_image_id'], 'media_library_item', ['id'], 'SET NULL', 'CASCADE')
                ->create();
        }
        if (!$schema->sourceExists('media_library_album_item')) {
            $schema->define('media_library_album_item')->ownedBy($packageId)
                ->field(Field::INT('id')->primary()->generated())
                ->field(Field::INT('item_id')->index())
                ->field(Field::INT('album_id')->index())
                ->field(Field::INT('admin_id')->nullable())
                ->field(Field::DATETIME('creation_date'))
                ->foreignKey('fk_media_membership_item', ['item_id'], 'media_library_item', ['id'], 'CASCADE', 'CASCADE')
                ->foreignKey('fk_media_membership_album', ['album_id'], 'media_library_album', ['id'], 'CASCADE', 'CASCADE')
                ->foreignKey('fk_media_membership_admin', ['admin_id'], 'awt_admin', ['id'], 'SET NULL', 'CASCADE')
                ->create();
        }
        if (!$schema->fieldExists('media_library_album', 'cover_image_id')) {
            $schema->addField('media_library_album', Field::INT('cover_image_id')->nullable(), reference: [
                'name' => 'fk_media_album_cover', 'fields' => ['cover_image_id'],
                'referencedSource' => 'media_library_item', 'referencedFields' => ['id'],
                'onDelete' => 'SET NULL', 'onUpdate' => 'CASCADE',
            ]);
        }
    }
}
