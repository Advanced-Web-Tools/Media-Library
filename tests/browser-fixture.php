<?php
// Development-only fixture: php -S 127.0.0.1:18766 tests/browser-fixture.php
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1'], true)) { http_response_code(403); exit; }
$requestPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($requestPath, '/awt_packages/')) {
    $assets = [
        '/awt_packages/MediaLibrary/views/assets/' => dirname(__DIR__) . '/MediaLibrary/views/assets/',
        '/awt_packages/Dashboard/views/assets/' => dirname(__DIR__, 2) . '/Dashboard/Dashboard/views/assets/',
        '/awt_packages/FontAwesome/' => dirname(__DIR__, 3) . '/Advanced-Web-Tools-Framework/awt_src/vendor/fontawesome-free-6.5-web/',
    ];
    foreach ($assets as $prefix => $directory) if (str_starts_with($requestPath, $prefix)) {
        $file = realpath($directory . substr($requestPath, strlen($prefix)));
        if (!$file || !str_starts_with($file, realpath($directory) . '/') || !is_file($file)) break;
        header('Content-Type: ' . (match (pathinfo($file, PATHINFO_EXTENSION)) { 'css' => 'text/css', 'js' => 'text/javascript', 'woff2' => 'font/woff2', 'webp' => 'image/webp', default => 'application/octet-stream' }));
        readfile($file); exit;
    }
    http_response_code(404); exit;
}
if (str_starts_with($requestPath, '/media/')) {
    preg_match('/([0-9]+)/', $requestPath, $id);
    $image = '/tmp/media-browser-images/' . (($id[1] ?? 0) % 5) . '.png';
    header('Content-Type: image/png'); readfile($image); exit;
}
if ($requestPath === '/browser.js') { header('Content-Type: text/javascript'); readfile(__DIR__ . '/browser.js'); exit; }
if ($requestPath === '/favicon.ico') { http_response_code(204); exit; }
ob_start();
require __DIR__ . '/integration.php';
ob_end_clean();
$controller = $factory->create();
switch ($requestPath) {
    case '/dashboard/media/feed': $controller->filesFeed([])->send(); break;
    case '/dashboard/album/feed': $controller->albumsFeed([])->send(); break;
    case '/dashboard/media/upload': $controller->upload([])->send(); break;
    default:
        if (preg_match('~^/dashboard/album/([0-9]+)/details$~', $requestPath, $match)) { $controller->albumDetails(['album_id' => $match[1]])->send(); break; }
        $action = $requestPath === '/dashboard/album' ? 'albums' : ($requestPath === '/album-test' ? 'album' : 'index');
        $html = $controller->$action(['album_id' => $pageAlbum->id])->render();
        $html = str_replace('http://localhost/awt_packages/', '/awt_packages/', $html);
        $html = str_replace('https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css', '/awt_packages/FontAwesome/css/all.min.css', $html);
        if (isset($_GET['test'])) $html = str_replace('</body>', '<script src="/browser.js"></script></body>', $html);
        header('Content-Type: text/html; charset=UTF-8');
        echo $html;
}
