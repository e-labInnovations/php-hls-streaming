# PHP HLS Streaming

Convert MP4 videos to multi-resolution HLS **entirely in the browser**, upload
the generated segments to a PHP backend as they are produced, and stream them
back through short-lived signed URLs.

No server-side transcoding. The heavy lifting (demux → decode → resize →
re-encode → segment → playlist) runs client-side via
[Mediabunny](https://mediabunny.dev) on top of the browser's native, hardware
accelerated **WebCodecs** API. PHP only stores files and signs playback URLs.

## How it works

```
┌─────────────────────────── Browser ───────────────────────────┐
│  upload-video.php  (gated by ?key=SECRET)                     │
│    └─ Vite-built uploader (Mediabunny / WebCodecs)            │
│         MP4 → [480p, 720p, 1080p] HLS renditions + audio      │
│         each file uploaded the moment it is written           │
└───────────────────────────────┬───────────────────────────────┘
                                 │ multipart POST (signed token)
                                 ▼
                            upload.php
                                 │ saves to
                                 ▼
              videos/{uuid}/{resolution}/playlist.m3u8 + segments
                                 │
┌────────────────────────────────┴───────────────────────────────┐
│  index.php  → Plyr player + hls.js (Auto/1080p/720p/480p menu) │
│    generate.php  mints a short-lived signed master URL         │
│    stream.php    serves playlists/segments, HMAC-verified,     │
│                  rewriting every reference to a signed URL     │
└────────────────────────────────────────────────────────────────┘
```

### Upload pipeline (client-side)

Renditions are produced at 480p / 720p / 1080p (only those ≤ the source
height). As soon as Mediabunny finishes writing each file it is uploaded
immediately — segments and media playlists first, then `master.m3u8` **last**,
so a video only becomes playable once everything else is in place. Files are
released from memory after a successful upload rather than accumulating until
the end.

### Storage layout

Each resolution gets its own folder:

```
videos/{uuid}/
├── master.m3u8
├── 1080/  playlist.m3u8  segment1.ts  segment2.ts …
├── 720/   playlist.m3u8  segment1.ts  segment2.ts …
├── 480/   playlist.m3u8  segment1.ts  segment2.ts …
└── audio/ playlist.m3u8  segment1.ts …
```

### Playback & signing

`generate.php` builds a `stream.php` URL signed with an HMAC of
`video|expiry`. `stream.php` verifies the signature and expiry, serves `.ts`
segments directly, and rewrites every reference inside a `.m3u8` (including the
`URI="…"` on audio renditions) into a freshly signed `stream.php` URL —
resolving each playlist's relative references against its own folder.

## Requirements

- **PHP 8.0+** (uses `str_ends_with`, `random_bytes`)
- **Node.js 18+** — only to build the uploader front-end
- A browser with **WebCodecs** (Chrome/Edge; Safari 16.4+) for the upload page

## Setup

1. **Set the secret.** Edit [`config.php`](config.php) and replace
   `SECRET_KEY` with a long random value. The same key gates the upload page,
   signs upload tokens, and signs playback URLs.

2. **Build the uploader front-end** (outputs to `assets/uploader/`):

   ```bash
   cd uploader
   npm install
   npm run build
   ```

   The built `assets/uploader/upload.js` + `upload.css` are committed, so the
   PHP app runs without a build step on the server. Rebuild after changing
   anything under `uploader/src/`.

3. **Serve the project root** with PHP:

   ```bash
   php -S localhost:8080
   ```

   (Or point Apache/Nginx at the project root.)

## Usage

- **Upload:** open `upload-video.php?key=YOUR_SECRET`, pick an MP4, hit
  *Convert & Upload*. A UUID is generated for you; conversion and upload
  progress are shown separately.
- **Play:** open `index.php`, choose a video, and use the player's gear menu to
  switch between **Auto / 1080p / 720p / 480p**.

## Development

Run the uploader with hot-reload against a PHP backend on `:8080`:

```bash
cd uploader
npm run dev
```

`vite.config.js` proxies `/upload.php` to `http://localhost:8080` in dev. Note
that dev uploads will be rejected unless a valid upload token is present — the
production page (`upload-video.php`) mints one; the standalone dev harness does
not.

## Security notes

This is a demo/test project. Before any real use:

- Replace `SECRET_KEY` in `config.php` with a strong random value.
- The upload page is gated by a `?key=` query param — fine for local testing,
  but the key appears in URLs/logs. Put a real login in front of it for
  production.
- `stream.php`/`upload.php` send permissive CORS headers (`*`); tighten the
  allowed origin.

## Project layout

| Path | Purpose |
|------|---------|
| `config.php` | Shared HMAC secret + upload-token helpers |
| `upload-video.php` | Gated upload page; embeds built uploader assets |
| `upload.php` | Receives each file, validates token/path, saves under `videos/{uuid}/` |
| `generate.php` | Mints a signed master-playlist URL |
| `stream.php` | Signature-verified playlist/segment server |
| `index.php` | Playback page (Plyr + hls.js, resolution switching) |
| `uploader/` | Vite + Mediabunny front-end source |
| `assets/uploader/` | Built front-end (committed) |
| `videos/` | Generated HLS output (git-ignored) |
