<?php

require __DIR__ . "/config.php";

// Gate the page behind the shared secret. Basic protection "for now":
// visit upload-video.php?key=<SECRET_KEY>. Wrong/missing key -> 403.
if (!hash_equals(SECRET_KEY, $_GET["key"] ?? "")) {
    http_response_code(403);
    exit("Forbidden");
}

// Mint a short-lived upload token for this session; the JS sends it with
// every POST to upload.php so the raw secret never reaches the browser.
$uploadToken = make_upload_token(time() + UPLOAD_TOKEN_TTL);

?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Video</title>

    <!-- Built by uploader/ (npm run build) -->
    <link rel="stylesheet" href="assets/uploader/upload.css">
    <script type="module" src="assets/uploader/upload.js"></script>
</head>

<body>

<div id="app">

    <h1>Upload Video</h1>

    <p>UUID</p>

    <input id="uuid" value="<?php echo htmlspecialchars(bin2hex(random_bytes(16))); ?>">

    <input id="upload-token" type="hidden" value="<?php echo htmlspecialchars($uploadToken); ?>">

    <br><br>

    <input
        id="video"
        type="file"
        accept="video/mp4"
    >

    <br><br>

    <button id="convert">Convert & Upload</button>

    <br><br>

    <label for="progress">Conversion</label>

    <br>

    <progress
        id="progress"
        max="100"
        value="0"
    ></progress>

    <br><br>

    <label for="upload-progress">Upload</label>

    <br>

    <progress
        id="upload-progress"
        max="100"
        value="0"
    ></progress>

    <br><br>

    <div id="status"></div>

    <div id="upload-status"></div>

    <ul id="files"></ul>

</div>

</body>

</html>
