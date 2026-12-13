<?php
// Run: php tests/integration.php [path/to/Advanced-Web-Tools-Framework]
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$framework = $argv[1] ?? dirname(__DIR__, 3) . '/Advanced-Web-Tools-Framework';
if (!is_dir($framework . '/awt_src/classes')) throw new RuntimeException('Supply the framework directory.');
$temporary = sys_get_temp_dir() . '/awt-media-test-' . bin2hex(random_bytes(6));
mkdir($temporary, 0700, true);
register_shutdown_function(static function () use ($temporary): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) ($file->isDir() && !$file->isLink()) ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($temporary);
});
define('CONFIG', $temporary . '/');
define('DATA', $temporary . '/');
define('DB_TYPE', 'sqlite');
define('DEBUG', false);
file_put_contents(CONFIG . '/awt_db.php', '<?php');
file_put_contents(CONFIG . 'services', serialize([]));
spl_autoload_register(static function (string $class) use ($framework): void {
    $path = str_replace('\\', '/', $class) . '.php';
    $file = str_starts_with($class, 'MediaLibrary\\')
        ? dirname(__DIR__) . '/' . $path
        : $framework . '/awt_src/classes/' . $path;
    if (str_starts_with($class, 'Dashboard\\')) $file = dirname($framework) . '/Packages/Dashboard/' . $path;
    if (is_file($file)) require_once $file;
});
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON');
$shared = ['DBEngine' => ['PDO' => $pdo]];
$pdo->exec('CREATE TABLE awt_table (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, creator INTEGER)');
$pdo->exec('CREATE TABLE awt_table_structure (id INTEGER PRIMARY KEY AUTOINCREMENT, table_id INTEGER, column_name TEXT, column_type TEXT)');
$pdo->exec('CREATE TABLE awt_admin (id INTEGER PRIMARY KEY)');
$pdo->exec('CREATE TABLE awt_storage (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, path TEXT, url TEXT, size INTEGER, lastModified INTEGER, middleware TEXT, ownerId INTEGER, ownerType TEXT)');
$pdo->exec('INSERT INTO awt_admin VALUES (1)');
$pdo->exec('CREATE TABLE awt_package (id INTEGER PRIMARY KEY, name TEXT)');
$pdo->exec("INSERT INTO awt_package VALUES (7, 'MediaLibrary')");
$pdo->exec('CREATE TABLE awt_setting (id INTEGER PRIMARY KEY AUTOINCREMENT, package_id INTEGER, name TEXT, value TEXT, value_type TEXT, category TEXT, required_permission_level INTEGER)');
\MediaLibrary\services\MediaSettings::install(7);
\MediaLibrary\services\MediaSettings::install(7);
check((int) $pdo->query('SELECT COUNT(*) FROM awt_setting')->fetchColumn() === 2, 'Settings registration must be idempotent.');
$settings = (new setting\Settings())->fetchSettings()->initSettings()->getSettings();
foreach ($settings as $setting) {
    check($setting->category === 'Media library' && $setting->value_type === 'boolean', 'Upload settings require the Media library category and boolean type.');
    $setting->setValue('true');
}
\MediaLibrary\services\MediaSettings::install(7);
check(\MediaLibrary\services\MediaSettings::uploadOptions() === ['imageOptimization' => true, 'removeMetadata' => true], 'Framework settings should reach the browser as booleans.');

use MediaLibrary\migrations\MediaLibrarySchema;
use MediaLibrary\models\{Album, AlbumItem, MediaItem};
use MediaLibrary\collections\{Albums, AlbumItems, MediaItems};
use MediaLibrary\services\MediaLibraryService;
use vfs\storage\{StorageEntry, StorageRepository};
use vfs\storage\enums\EOwnerType;

// Simulate upgrading an installation created before album covers existed.
$database = new dbms\facade\DataBase();
$schema = $database->schema();
$pdo->exec('CREATE TABLE media_library_album (
    id INTEGER PRIMARY KEY AUTOINCREMENT, admin_id INTEGER REFERENCES awt_admin(id) ON DELETE SET NULL ON UPDATE CASCADE,
    name TEXT NOT NULL, creation_date TEXT NOT NULL, update_date TEXT NOT NULL
)');
(new dbms\source\SourceRegistry($database))->registerSource('media_library_album', 7, [
    'id' => 'int', 'admin_id' => 'int', 'name' => 'varchar', 'creation_date' => 'datetime', 'update_date' => 'datetime',
]);
MediaLibrarySchema::install(7);
check($schema->fieldExists('media_library_album', 'cover_image_id'), 'Upgrade migration must add cover_image_id.');
// Also exercise a fresh installation and repeatability.
foreach (['media_library_album_item', 'media_library_album', 'media_library_item'] as $table) $schema->drop($table);
MediaLibrarySchema::install(7);
MediaLibrarySchema::install(7);
check((int) $pdo->query('SELECT COUNT(*) FROM awt_table')->fetchColumn() === 3, 'Migration must be repeatable.');
$service = new MediaLibraryService();
$album = $service->createAlbum('Summer', 1);
check(count(new Albums()) === 1, 'Album collection should hydrate models.');
$path = DATA . 'photo.png';
file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j5WQAAAAASUVORK5CYII='));
$entry = (new StorageEntry())->setName('photo.png')->setPath($path)->setSize(filesize($path))->setLastModified(time())->setOwnerType(EOwnerType::PACKAGE)->setOwnerId(7);
$entry = (new StorageRepository())->create($entry);
$item = new MediaItem();
$item->storage_id = $entry->id; $item->admin_id = 1; $item->url = '/media/' . $entry->id . '-photo.png';
check($item->save() !== null, 'Media model insert failed.');
$service->addItems($album->id, [$item->id, $item->id], 1);
$service->addItems($album->id, [$item->id], 1);
check(count(new AlbumItems()) === 1, 'Repeated add must not duplicate membership.');
check(count(new MediaItems()) === 1, 'Media collection should hydrate models.');
$loaded = $service->album($album->id);
check(count($loaded->memberships) === 1, 'Album has-many relation failed.');
check($loaded->memberships[0]->item->storage->getName() === 'photo.png', 'Membership and storage relations failed.');
check($service->items($loaded)[0]['kind'] === 'image', 'Media classification failed.');
check($service->albums()[0]['image_count'] === 1, 'Album image count failed.');
$service->updateAlbum($service->album($album->id), 'Summer', $item->id);
check($service->album($album->id)->coverImage->id === $item->id, 'Cover image ORM relation failed.');
$service->rename($item->id, 'renamed.png');
$renamed = $service->item($item->id);
check($renamed->storage->getName() === 'renamed.png', 'VFS rename failed.');
check(is_file($renamed->storage->getPath()) && !is_file($path), 'VFS rename must relocate the stored file.');
check($renamed->url === $item->url, 'Public URL should survive renaming.');
if (PHP_SAPI !== 'cli-server') {
$fileController = new MediaLibrary\controllers\MediaFileController();
ob_start();
$fileController->index(['file' => basename($item->url)])->send();
$body = ob_get_clean();
check($body === file_get_contents($renamed->storage->getPath()), 'File route must stream VFS content after renaming.');
ob_start();
$fileController->index(['file' => '999999-missing.png'])->send();
$missing = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
check($missing['status'] === 404, 'Unknown file must return 404.');
http_response_code(200);
}
$service->removeItem($album->id, $item->id);
check($service->album($album->id)->cover_image_id === null, 'Removing a cover from the album must clear the selection.');
check(count(new AlbumItems()) === 0, 'Removing a membership must invalidate collection caches.');
check(count(new MediaItems()) === 1, 'Removing from an album must preserve its file.');
$service->addItems($album->id, [$item->id], 1);
$pdo->exec('UPDATE awt_admin SET id=2 WHERE id=1');
foreach (['media_library_item', 'media_library_album', 'media_library_album_item'] as $table) {
    check((int) $pdo->query("SELECT admin_id FROM $table")->fetchColumn() === 2, 'Admin update must cascade for ' . $table);
}
$pdo->exec('DELETE FROM awt_admin WHERE id=2');
foreach (['media_library_item', 'media_library_album', 'media_library_album_item'] as $table) {
    check($pdo->query("SELECT admin_id FROM $table")->fetchColumn() === null, 'Admin deletion must SET NULL for ' . $table);
}
// Raw SQL above simulates external administrator changes; clear framework query caches.
foreach (['media_library_item', 'media_library_album', 'media_library_album_item'] as $table) (new database\cache\DatabaseCache())->invalidateTable($table);
$service->deleteAlbum($album->id);
check(count(new Albums()) === 0 && count(new AlbumItems()) === 0, 'Album deletion must remove memberships and invalidate caches.');
check(count(new MediaItems()) === 1, 'Album deletion must preserve files.');
$service->delete($item->id);
check(count(new MediaItems()) === 0, 'VFS deletion must remove the media model and invalidate caches.');
check(!is_file($renamed->storage->getPath()), 'VFS deletion must remove the physical file.');
foreach (['../file.png', 'a/b.png', 'a\\b.png', "bad\nname.png", '', '.', '..'] as $name) {
    try { MediaLibraryService::name($name); throw new RuntimeException('Unsafe filename accepted.'); }
    catch (InvalidArgumentException) {}
}
check(MediaLibraryService::name('image one.png') === 'image one.png', 'Valid filename rejected.');
require dirname(__DIR__) . '/MediaLibrary/install.php';
require dirname(__DIR__) . '/MediaLibrary/update.php';
check(is_subclass_of(install::class, installer\interfaces\package\actions\IPostInstall::class), 'Install hook contract mismatch.');
check(is_subclass_of(MediaLibrary\update::class, installer\interfaces\package\actions\IPostUpdate::class), 'Update hook contract mismatch.');
// Render all three pages through the real controller and Dashboard template.
session_save_path($temporary);
session_start();
$_SESSION['admin'] = ['id' => 3, 'token' => 'test-session'];
foreach (['username', 'password', 'email', 'firstname', 'lastname', 'profile_picture', 'token', 'permission_level'] as $column) {
    $pdo->exec("ALTER TABLE awt_admin ADD COLUMN $column TEXT");
}
$pdo->exec("INSERT INTO awt_admin (id, username, password, email, firstname, lastname, profile_picture, token, permission_level) VALUES (3, 'tester', '', '', 'Test', 'Admin', '', 'test-session', '0')");
(new database\cache\DatabaseCache())->invalidateTable('awt_admin');
define('WEB_NAME', 'AWT test');
define('HOSTNAME', 'http://localhost');
define('COMPILED', $temporary . '/compiled');
mkdir(COMPILED);
define('PACKAGES', $temporary . '/packages/');
mkdir(PACKAGES);
symlink(dirname(__DIR__) . '/MediaLibrary', PACKAGES . 'MediaLibrary');
symlink(dirname($framework) . '/Packages/Dashboard/Dashboard', PACKAGES . 'Dashboard');
libxml_use_internal_errors(true);
$factory = (new object\ObjectFactory())
    ->setClassName(MediaLibrary\controllers\MediaLibraryController::class)
    ->setType(controller\Controller::class)
    ->setProperties(['eventDispatcher' => new event\EventDispatcher(), 'packageName' => 'MediaLibrary', 'controllerName' => 'MediaLibraryController', 'localAssetPath' => '/awt_packages/Dashboard/views/assets'])
    ->setMethodCalls(['setRootPath', 'setViewPath'])
    ->setMethodArgs(['setRootPath' => [dirname(__DIR__) . '/MediaLibrary'], 'setViewPath' => ['/views/']]);
$pageAlbum = $service->createAlbum('Render test', 3);
$previewPath = DATA . 'preview.png';
file_put_contents($previewPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j5WQAAAAASUVORK5CYII='));
$previewEntry = (new StorageRepository())->create((new StorageEntry())->setName('preview.png')->setPath($previewPath)->setSize(filesize($previewPath))->setLastModified(time())->setOwnerType(EOwnerType::PACKAGE)->setOwnerId(7));
$previewItem = new MediaItem();
$previewItem->storage_id = $previewEntry->id;
$previewItem->admin_id = 3;
$previewItem->url = '/media/' . $previewEntry->id . '-preview.png';
$previewItem->save();
$service->addItems($pageAlbum->id, [$previewItem->id], 3);
$documentPath = DATA . 'document.txt';
file_put_contents($documentPath, 'Cover selection test document.');
$documentEntry = (new StorageRepository())->create((new StorageEntry())->setName('document.txt')->setPath($documentPath)->setSize(filesize($documentPath))->setLastModified(time())->setOwnerType(EOwnerType::PACKAGE)->setOwnerId(7));
$documentItem = new MediaItem();
$documentItem->storage_id = $documentEntry->id;
$documentItem->admin_id = 3;
$documentItem->url = '/media/' . $documentEntry->id . '-document.txt';
$documentItem->save();
$service->addItems($pageAlbum->id, [$documentItem->id], 3);
$service->updateAlbum($service->album($pageAlbum->id), 'Render test', $previewItem->id);
check($service->albums()[0]['previews'][0]['id'] === $previewItem->id, 'Chosen cover must take priority over the newest album item.');
try {
    $service->updateAlbum($service->album($pageAlbum->id), 'Invalid change', $documentItem->id);
    throw new RuntimeException('A document must not be accepted as a cover image.');
} catch (InvalidArgumentException) {}
check($service->album($pageAlbum->id)->name === 'Render test', 'Invalid cover must not partially update the album.');
$unrelated = $service->createAlbum('Unrelated album', 3);
try {
    $service->updateAlbum($unrelated, 'Unrelated album', $previewItem->id);
    throw new RuntimeException('A cover must belong to the album.');
} catch (InvalidArgumentException) {}
$service->deleteAlbum($unrelated->id);
$service->updateAlbum($service->album($pageAlbum->id), 'Render test', null);
check($service->albums()[0]['previews'][0]['id'] === $documentItem->id, 'Clearing the cover must restore automatic selection.');
$service->updateAlbum($service->album($pageAlbum->id), 'Render test', $previewItem->id);

$description = $service->describe($service->item($previewItem->id), true);
check($description['uploader']['name'] === 'Test Admin', 'Uploader should expose first and last name.');
check($description['uploader']['username'] === 'tester', 'Uploader username is missing.');
check(array_keys($description['uploader']) === ['id', 'name', 'username', 'profile_picture'], 'Uploader must expose only public identity fields.');
check($description['upload_date'] === date('Y-m-d H:i:s', $previewEntry->getLastModified()), 'Upload date must use the VFS timestamp.');
$withoutUploader = clone $previewItem;
$withoutUploader->admin_id = null;
$withoutUploader->storage = $previewEntry;
check($service->describe($withoutUploader, true)['uploader'] === null, 'Deleted uploader must be handled.');
foreach (['index', 'albums', 'album'] as $action) {
    $controller = $factory->create();
    $html = $controller->$action(['album_id' => $pageAlbum->id])->render();
    check(str_contains($html, 'id="media-library"'), $action . ' did not render its content.');
    check(str_contains($html, 'class="app-shell"'), $action . ' did not extend the Dashboard shell.');
    check(str_contains($html, '/awt_packages/Dashboard/views/assets/css/main.css'), 'Inherited Dashboard assets must resolve to the Dashboard package.');
    check(str_contains($html, '<details id="item-metadata"') && !str_contains($html, 'id="item-metadata" open'), 'Extended metadata should start collapsed.');
    check(str_contains($html, 'class="nav-tabs') && str_contains($html, '>All files</a>'), 'Media navigation tabs are missing.');
    check(str_contains($html, 'id="item-summary"') && str_contains($html, 'Extended metadata'), 'Preview metadata sections are missing.');
    check(!str_contains($html, 'class="card p-0 media-tile"'), 'Media content must not use bordered cards.');
    if ($previewDirectory = getenv('MEDIA_PREVIEW_DIR')) {
        if (!is_dir($previewDirectory)) mkdir($previewDirectory, 0700, true);
        file_put_contents($previewDirectory . '/' . $action . '.html', $html);
        file_put_contents($previewDirectory . '/details.json', json_encode($description, JSON_THROW_ON_ERROR));
    }
    if ($action === 'album') {
        check(str_contains($html, '> Move to album</button>') || str_contains($html, 'Move to album'), 'Album context requires Move to album.');
        check(str_contains($html, 'id="bulk-remove-album"'), 'Album context requires bulk remove.');
        check(str_contains($html, 'name="cover_image_id"'), 'Album editor needs a cover selector.');
        $viewDom = new DOMDocument();
        $viewDom->loadHTML($html);
        $viewXPath = new DOMXPath($viewDom);
        check(str_contains($html, 'data-manage-album="' . $pageAlbum->id . '"'), 'Album page must open its manager directly.');
        check(str_contains($html, 'id="cover-search"') && str_contains($html, 'id="add-items-grid"'), 'Cover and album content pickers must use searchable thumbnail feeds.');
    }
    check(!str_contains($html, '@foreach') && !str_contains($html, '@extends'), 'Uncompiled template directives.');
}
ob_start();
response\Response::make()->data(['items' => [1], 'errors' => []])->asJson()->send();
$envelope = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
check($envelope['data']['items'] === [1], 'Clients must unpack the framework response data envelope.');
// Exercise database FK behavior independently of application cleanup.
$pdo->beginTransaction();
$pdo->exec('DELETE FROM media_library_item WHERE id=' . $previewItem->id);
check($pdo->query('SELECT cover_image_id FROM media_library_album WHERE id=' . $pageAlbum->id)->fetchColumn() === null, 'Deleting a cover item must SET NULL in the database.');
$pdo->rollBack();
$pdo->beginTransaction();
$pdo->exec('UPDATE media_library_item SET id=id+1000 WHERE id=' . $previewItem->id);
check((int) $pdo->query('SELECT cover_image_id FROM media_library_album WHERE id=' . $pageAlbum->id)->fetchColumn() === $previewItem->id + 1000, 'Cover item ID updates must cascade.');
$pdo->rollBack();
$service->delete($previewItem->id);
check($service->album($pageAlbum->id)->cover_image_id === null, 'Deleting a VFS item must clear the cached cover selection.');
check($service->album($pageAlbum->id)->coverImage === null, 'Deleted covers must not leave a stale ORM relation.');
$documentAlbumHtml = $factory->create()->albums([])->render();
$documentAlbumDom = new DOMDocument(); $documentAlbumDom->loadHTML($documentAlbumHtml);
$documentAlbumXPath = new DOMXPath($documentAlbumDom);
$documentCounter = $documentAlbumXPath->query('//a[@href="/dashboard/album/' . $pageAlbum->id . '"]//span[contains(@class,"media-album-count")]')->item(0);
check($documentCounter !== null && trim($documentCounter->textContent) === '1', 'Album counter must include documents when no images remain.');

// Verify bounded database pages and full-library search (not client-only filtering).
$feed = new \MediaLibrary\services\MediaFeed();
$seedIds = [];
for ($index = 0; $index < 53; $index++) {
    $filePath = DATA . 'page-' . $index . '.png';
    file_put_contents($filePath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j5WQAAAAASUVORK5CYII='));
    $storage = (new StorageRepository())->create((new StorageEntry())->setName(sprintf('Paged image %02d.png', $index))->setPath($filePath)->setSize(filesize($filePath))->setLastModified(time())->setOwnerType(EOwnerType::PACKAGE)->setOwnerId(7));
    $seed = new MediaItem();
    $seed->storage_id = $storage->id; $seed->admin_id = 3; $seed->url = '/media/' . $storage->id . '-image.png';
    $seedIds[] = $seed->save();
    if ($index < 27) {
        $link = new AlbumItem();
        $link->item_id = $seed->id; $link->album_id = $pageAlbum->id; $link->admin_id = 3; $link->creation_date = date('Y-m-d H:i:s');
        $link->save();
    }
}
$found = []; $offset = 0; $pages = 0;
do {
    $page = $feed->items($offset, search: 'Paged image');
    check(count($page['items']) <= 24, 'A media page must be bounded.');
    array_push($found, ...array_column($page['items'], 'id'));
    $offset = $page['next_offset']; $pages++;
} while ($page['has_more']);
check($pages === 3 && count($found) === 53 && count(array_unique($found)) === 53, 'Infinite pages must have no missing or duplicate records.');
check($feed->items(search: 'Paged image 00')['items'][0]['id'] === $seedIds[0], 'Search must find an item beyond the first page.');
check($feed->items(search: 'Paged image', kind: 'document')['items'] === [], 'Type filtering must happen before pagination.');
$excluded = $feed->items(search: 'Paged image', excludeAlbumId: $pageAlbum->id);
check(count($excluded['items']) === 24 && $excluded['has_more'], 'Album picker must exclude existing memberships before pagination.');
$memberPage = $feed->items(albumId: $pageAlbum->id, search: 'Paged image');
check(count($memberPage['items']) === 24 && $memberPage['has_more'], 'Album contents must be paginated.');
$emptyAlbum = $service->createAlbum('Empty paged album', 3);
check(!in_array($emptyAlbum->id, array_column($feed->albums()['items'], 'id'), true), 'Empty albums must remain hidden in the main feed.');
check(in_array($emptyAlbum->id, array_column($feed->albums(includeEmpty: true)['items'], 'id'), true), 'Empty albums must remain selectable as upload destinations.');
// Bulk album creation is atomic; bulk deletion validates all IDs before mutation.
$bulkIds = [];
for ($index = 0; $index < 2; $index++) {
    $filePath = DATA . 'bulk-' . $index . '.txt'; file_put_contents($filePath, 'Bulk operation fixture');
    $storage = (new StorageRepository())->create((new StorageEntry())->setName('bulk-' . $index . '.txt')->setPath($filePath)->setSize(filesize($filePath))->setLastModified(time())->setOwnerType(EOwnerType::PACKAGE)->setOwnerId(7));
    $model = new MediaItem(); $model->storage_id = $storage->id; $model->admin_id = 3; $model->url = '/media/' . $storage->id . '-bulk.txt';
    $bulkIds[] = $model->save();
}
$countBefore = count(new Albums());
try { $service->createAlbumWithItems('Must roll back', [$bulkIds[0], 999999], 3); throw new RuntimeException('Invalid bulk create should fail.'); }
catch (OutOfBoundsException) {}
check(count(new Albums()) === $countBefore, 'Failed bulk create left an orphan album.');
$bulkAlbum = $service->createAlbumWithItems('Bulk album', [$bulkIds[0], $bulkIds[0], $bulkIds[1]], 3);
check(count($service->album($bulkAlbum->id)->memberships) === 2, 'Bulk create must add each selected item once.');
$destination = $service->createAlbum('Move destination', 3);
$service->addItems($bulkAlbum->id, [$seedIds[0]], 3);
$service->updateAlbum($service->album($bulkAlbum->id), 'Bulk album', $seedIds[0]);
$originalPath = $service->item($seedIds[0])->storage->getPath();
$service->moveItems($bulkAlbum->id, $destination->id, [$bulkIds[0], $seedIds[0]], 3);
check($service->album($bulkAlbum->id)->cover_image_id === null, 'Moving a cover out of its album must clear the cover.');
check(array_column($service->album($bulkAlbum->id)->memberships, 'item_id') === [$bulkIds[1]], 'Move must remove only the selected source memberships.');
check(count($service->album($destination->id)->memberships) === 2, 'Move must add all selected items to the destination.');
check(in_array($seedIds[0], array_column($service->album($pageAlbum->id)->memberships, 'item_id'), true), 'Move must preserve memberships in other albums.');
check($service->item($seedIds[0])->storage->getPath() === $originalPath && is_file($originalPath), 'Moving albums must not relocate or delete VFS content.');
try { $service->moveItems($bulkAlbum->id, $destination->id, [$bulkIds[1], $seedIds[1]], 3); throw new RuntimeException('Moving an item outside the source must fail.'); }
catch (InvalidArgumentException) {}
check(count($service->album($destination->id)->memberships) === 2, 'Failed move must roll back destination additions.');
$service->updateAlbum($service->album($destination->id), 'Move destination', $seedIds[0]);
$service->removeItems($destination->id, [$bulkIds[0], $seedIds[0]]);
check($service->album($destination->id)->memberships === [] && $service->album($destination->id)->cover_image_id === null, 'Bulk remove must clear memberships and cover.');
check(is_file($originalPath) && $service->item($bulkIds[0])->existsInDatabase(), 'Removing from an album must preserve library files.');
$service->deleteAlbum($destination->id);

try { $service->bulkDelete([$bulkIds[0], 999999]); throw new RuntimeException('Invalid bulk delete should fail preflight.'); }
catch (OutOfBoundsException) {}
check($service->item($bulkIds[0])->existsInDatabase(), 'Invalid bulk selection partially deleted files.');
$deleted = $service->bulkDelete($bulkIds);
check($deleted['deleted'] === $bulkIds && $deleted['errors'] === [], 'Bulk delete did not return accurate per-item results.');
check($service->album($bulkAlbum->id)->memberships === [], 'Bulk delete left album memberships.');
$service->deleteAlbum($bulkAlbum->id);
if ($previewDirectory = getenv('MEDIA_PREVIEW_DIR')) {
    foreach (['index', 'albums', 'album'] as $action) {
        file_put_contents($previewDirectory . '/' . $action . '.html', $factory->create()->$action(['album_id' => $pageAlbum->id])->render());
    }
}
// Album management validates the whole selection and preserves VFS content.
$managedOne = $service->createAlbumWithItems('Managed one', [$seedIds[0]], 3);
$managedTwo = $service->createAlbum('Managed empty', 3);
try { $service->deleteAlbums([$managedOne->id, 999999]); throw new RuntimeException('Invalid album selection must fail.'); }
catch (OutOfBoundsException) {}
check($service->album($managedOne->id)->existsInDatabase(), 'Invalid selection partially deleted albums.');
$result = $service->deleteAlbums([$managedOne->id, $managedTwo->id]);
check(count($result['deleted']) === 2, 'Bulk album deletion did not return both IDs.');
check(!(new MediaLibrary\models\Album($managedOne->id, false))->existsInDatabase() && !(new MediaLibrary\models\Album($managedTwo->id, false))->existsInDatabase(), 'Selected albums were not deleted.');
check($service->item($seedIds[0])->existsInDatabase() && is_file($originalPath), 'Album deletion must preserve files.');
check((int) $pdo->query('SELECT COUNT(*) FROM media_library_album_item WHERE album_id=' . $managedOne->id)->fetchColumn() === 0, 'Album deletion left memberships.');
// Existing router provides CSRF checks before executing POST actions.
$route = new router\Router('/dashboard/media/upload', 'upload', $factory);
check($route->requiresCsrf(), 'Upload route must keep framework CSRF protection.');
$matcher = new router\matching\SegmentPathMatcher();
check($matcher->match('/dashboard/album/{album_id}', '/dashboard/album/42')['album_id'] === '42', 'Album route capture failed.');
echo "OK: migrations, admin foreign keys, ORM relations/collections, membership, VFS rename/delete, cache invalidation, validation, hooks, settings, paginated/searchable feeds, bulk actions and album moves, authenticated controllers and all three Dashboard views.\n";
