<?php
namespace MediaLibrary\migrations;

use database\creator\{ColumnCreator as Column, TableWizard};

final class MediaLibrarySchema
{
    public static function install(int $packageId, ?TableWizard $wizard = null): void
    {
        $wizard ??= TableWizard::create($packageId);
        $schemas = [
            'media_library_item' => [
                Column::INT('id')->primary()->autoIncrement(),
                Column::INT('storage_id')->unique()->foreignKey('awt_storage', 'id', 'CASCADE', 'CASCADE'),
                Column::VARCHAR('url', '2048'),
                self::admin(),
            ],
            'media_library_album' => [
                Column::INT('id')->primary()->autoIncrement(), self::admin(),
                Column::VARCHAR('name', '255'), self::cover(),
                Column::DATETIME('creation_date'), Column::DATETIME('update_date'),
            ],
            'media_library_album_item' => [
                Column::INT('id')->primary()->autoIncrement(),
                Column::INT('item_id')->index()->foreignKey('media_library_item', 'id', 'CASCADE', 'CASCADE'),
                Column::INT('album_id')->index()->foreignKey('media_library_album', 'id', 'CASCADE', 'CASCADE'),
                self::admin(), Column::DATETIME('creation_date'),
            ],
        ];
        foreach ($schemas as $table => $columns) {
            if ($wizard->tableExists($table)) continue;
            foreach ($columns as $column) $wizard->addColumn($column);
            if (!$wizard->createTable($table)) throw new \RuntimeException('Could not create ' . $table);
        }
        // Existing installations also receive the nullable cover reference.
        if (!$wizard->columnExists('media_library_album', 'cover_image_id')
            && !$wizard->addColumnToTable('media_library_album', self::cover())) {
            throw new \RuntimeException('Could not add album cover image.');
        }
    }

    private static function cover(): Column
    {
        return Column::INT('cover_image_id')->nullable()
            ->foreignKey('media_library_item', 'id', 'SET NULL', 'CASCADE');
    }

    private static function admin(): Column
    {
        return Column::INT('admin_id')->nullable()->foreignKey('awt_admin', 'id', 'SET NULL', 'CASCADE');
    }
}
