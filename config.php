<?php

/*
|--------------------------------------------------------------------------
| Shared configuration
|--------------------------------------------------------------------------
| Single source of truth for the HMAC secret. Change this to a long random
| value before deploying. All signing/verification (stream URLs and upload
| access) uses this key.
*/

const SECRET_KEY = "CHANGE_THIS_TO_A_RANDOM_SECRET";

// How long a minted upload token stays valid, in seconds.
const UPLOAD_TOKEN_TTL = 3600;

/**
 * Mint a signed, time-limited upload token. Embedded in upload-video.php and
 * sent with every POST to upload.php, so the raw secret never reaches the
 * browser.
 */
function make_upload_token(int $exp): string
{
    $sig = hash_hmac("sha256", "upload|" . $exp, SECRET_KEY);
    return $exp . "." . $sig;
}

/**
 * Verify an upload token produced by make_upload_token(). Returns true only
 * if the signature matches and the token has not expired.
 */
function verify_upload_token(string $token): bool
{
    $parts = explode(".", $token, 2);
    if (count($parts) !== 2) {
        return false;
    }

    [$exp, $sig] = $parts;
    $exp = intval($exp);

    if ($exp < time()) {
        return false;
    }

    $expected = hash_hmac("sha256", "upload|" . $exp, SECRET_KEY);

    return hash_equals($expected, $sig);
}
