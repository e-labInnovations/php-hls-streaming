<?php

require __DIR__ . "/config.php";

$video = $_GET["video"] ?? "";

if ($video == "") {
    exit("Video missing");
}

$exp = time() + 600;

$sig = hash_hmac(
    "sha256",
    $video . "|" . $exp,
    SECRET_KEY
);

// Build the URL from the current host so it works on localhost and prod alike
$base =
    (isset($_SERVER["HTTPS"]) ? "https" : "http")
    . "://"
    . $_SERVER["HTTP_HOST"]
    . rtrim(dirname($_SERVER["PHP_SELF"]), "/");

echo sprintf(
    "%s/stream.php?video=%s&exp=%d&sig=%s",
    $base,
    urlencode($video),
    $exp,
    $sig
);
