<?php

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

require __DIR__.'/bootstrap.php';

$port = recettePort();
if (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' || (int) ($_SERVER['SERVER_PORT'] ?? 0) !== $port) {
    http_response_code(400);

    return;
}

$project = dirname(__DIR__, 3);
$public = realpath($project.'/public');
$built = recetteBuiltPublicPath();
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($uri === '/__usk_recipe/version' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    require_once $project.'/vendor/autoload.php';
    require __DIR__.'/version.php';

    return;
}

if ($uri && $built && str_starts_with($uri, '/build/')) {
    $buildRoot = realpath($built.'/build');
    $asset = realpath($built.'/'.rawurldecode($uri));
    $types = ['css' => 'text/css', 'js' => 'text/javascript', 'json' => 'application/json', 'svg' => 'image/svg+xml', 'woff' => 'font/woff', 'woff2' => 'font/woff2'];
    $type = $types[strtolower(pathinfo($uri, PATHINFO_EXTENSION))] ?? null;
    if ($asset && $type && str_starts_with($asset, $buildRoot.DIRECTORY_SEPARATOR) && is_file($asset)) {
        header('Content-Type: '.$type);
        readfile($asset);
    } else {
        http_response_code(404);
    }

    return;
}

if ($uri && $built && str_starts_with($uri, '/storage/')) {
    $expected = realpath(dirname($built).'/storage/app/public');
    $linked = realpath($built.'/storage');
    $asset = realpath($built.'/'.rawurldecode($uri));
    if ($expected && $linked === $expected && $asset && str_starts_with($asset, $expected.DIRECTORY_SEPARATOR) && is_file($asset)) {
        $mime = mime_content_type($asset);
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif', 'image/x-icon', 'image/vnd.microsoft.icon'], true)) {
            header('Content-Type: '.$mime);
            header('X-Content-Type-Options: nosniff');
            readfile($asset);

            return;
        }
    }
    http_response_code(404);

    return;
}

$asset = $uri ? realpath($public.'/'.rawurldecode($uri)) : false;
if ($uri === '/assets/usk/fanfare-reussite-feu-artifice.mp3' && $asset === $public.$uri && is_file($asset)) {
    require_once $project.'/vendor/autoload.php';
    $audio = new BinaryFileResponse($asset, 200, ['Content-Type' => 'audio/mpeg']);
    $audio->prepare(Request::capture())->send();

    return;
}

if ($asset && str_starts_with($asset, $public.DIRECTORY_SEPARATOR) && is_file($asset)
    && ($uri === '/pwa/offline.html'
        || in_array(strtolower(pathinfo($asset, PATHINFO_EXTENSION)), ['css', 'js', 'json', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'avif', 'gif', 'ico', 'woff', 'woff2', 'webmanifest', 'pdf'], true))) {
    return false;
}

recetteApplication()->handleRequest(Request::capture());
