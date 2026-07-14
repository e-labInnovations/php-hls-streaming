<?php

require __DIR__ . "/config.php";

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: *");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

$video = $_GET["video"] ?? "";
$exp = intval($_GET["exp"] ?? 0);
$sig = $_GET["sig"] ?? "";

if ($video == "" || $exp == 0 || $sig == "") {
    http_response_code(403);
    exit("Missing parameters");
}

if ($exp < time()) {
    http_response_code(403);
    exit("Expired");
}

$expected = hash_hmac("sha256", $video . "|" . $exp, SECRET_KEY);

if (!hash_equals($expected, $sig)) {
    http_response_code(403);
    exit("Invalid signature");
}

$videoDir = __DIR__ . "/videos/" . basename($video);

if (!is_dir($videoDir)) {
    http_response_code(404);
    exit("Video not found");
}

// Root playlist (no ?file=) is the master playlist. Files may live in
// per-resolution subfolders (e.g. "1080/segment0.ts"), so accept a safe
// relative subpath but reject anything that could traverse out.
$file = $_GET["file"] ?? "master.m3u8";

if (!preg_match('#^[A-Za-z0-9_.-]+(?:/[A-Za-z0-9_.-]+)*$#', $file) || strpos($file, "..") !== false) {
    http_response_code(400);
    exit("Invalid file path");
}

$path = $videoDir . "/" . $file;

if (!file_exists($path)) {
    http_response_code(404);
    exit("File not found");
}

// Directory of the current file, used to resolve the playlist's relative
// references (e.g. a "1080/playlist.m3u8" that references "segment0.ts").
$dir = dirname($file);
$currentDir = ($dir === "." || $dir === "") ? "" : $dir . "/";

/*
|--------------------------------------------------------------------------
| MEDIA SEGMENT (.ts) — serve bytes directly
|--------------------------------------------------------------------------
*/

if (!str_ends_with($file, ".m3u8")) {

    header("Content-Type: video/mp2t");
    header("Content-Length: " . filesize($path));

    readfile($path);

    exit;
}

/*
|--------------------------------------------------------------------------
| PLAYLIST (.m3u8) — rewrite every referenced file into a signed URL.
| Covers both the master playlist (references media playlists, including
| URI="..." attributes on #EXT-X-MEDIA lines) and media playlists
| (reference segments).
|--------------------------------------------------------------------------
*/

$content = file_get_contents($path);

$base =
    (isset($_SERVER["HTTPS"]) ? "https" : "http")
    . "://"
    . $_SERVER["HTTP_HOST"]
    . rtrim(dirname($_SERVER["PHP_SELF"]), "/")
    . "/";

// Resolves a playlist-relative reference against the current directory,
// then signs it. "segment0.ts" in "1080/playlist.m3u8" -> "1080/segment0.ts".
$signedUrl = function ($ref) use ($video, $exp, $sig, $base, $currentDir) {
    $resolved = $currentDir . trim($ref);
    return $base
        . "stream.php?video=" . urlencode($video)
        . "&file=" . urlencode($resolved)
        . "&exp=" . $exp
        . "&sig=" . $sig;
};

// Plain URI lines (segments in media playlists, variants in the master)
$content = preg_replace_callback(
    '/^(?!#)(.+)$/m',
    fn($m) => $signedUrl($m[1]),
    $content
);

// URI="..." attributes (audio/subtitle renditions on #EXT-X-MEDIA lines)
$content = preg_replace_callback(
    '/URI="([^"]+)"/',
    fn($m) => 'URI="' . $signedUrl($m[1]) . '"',
    $content
);

header("Content-Type: application/vnd.apple.mpegurl");

echo $content;
