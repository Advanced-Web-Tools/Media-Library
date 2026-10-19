<?php
namespace MediaLibrary\controllers;
use controller\Controller;
use MediaLibrary\models\MediaItem;
use response\Response;
use vfs\storage\StorageAccess;

final class MediaFileController extends Controller
{
    public function index(array|string $params): Response
    {
        $file = is_array($params) ? ($params['file'] ?? '') : '';
        if (!preg_match('/^([1-9][0-9]*)-(.+)$/D', $file, $match)) return Response::make(404, 'File not found.')->data([])->asJson();
        $prototype = new MediaItem();
        $rows = $prototype->find('storage_id', (int) $match[1]);
        if (!$rows) return Response::make(404, 'File not found.')->data([])->asJson();
        $item = $prototype->hydrateRow($rows[0]);
        if (!$item->storage || rawurldecode(basename($item->url)) !== rawurldecode($file)) return Response::make(404, 'File not found.')->data([])->asJson();
        try { StorageAccess::authorize($item->storage); }
        catch (\vfs\storage\StorageAccessDenied) { return Response::make(403, 'Access denied.')->data([])->asJson(); }
        $path = $item->storage->getPath();
        if (!is_file($path) || !is_readable($path)) return Response::make(404, 'File not found.')->data([])->asJson();
        $ext = strtolower(pathinfo($item->storage->getName(), PATHINFO_EXTENSION));
        $inline = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'mp4', 'webm', 'mov', 'mp3', 'wav', 'ogg', 'm4a', 'pdf'], true);
        // Framework response senders stream VFS paths and handle audio/video ranges.
        $response = Response::make()->file($path)
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Content-Security-Policy', "default-src 'none'; sandbox")
            ->header('Content-Disposition', ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($item->storage->getName()));
        return $inline ? $response : $response->asFile();
    }
}
