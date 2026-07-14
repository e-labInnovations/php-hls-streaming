import './style.css'

import {
    Input,
    Output,
    Conversion,
    BlobSource,
    StreamTarget,
    PathedTarget,
    HlsOutputFormat,
    MpegTsOutputFormat,
    ALL_FORMATS,
} from 'mediabunny'

// Relative: upload-video.php and upload.php live on the same PHP origin.
// In dev (vite), this is proxied — see vite.config.js.
const UPLOAD_URL = 'upload.php'

const uuidInput = document.querySelector('#uuid')
const uploadTokenInput = document.querySelector('#upload-token')
const videoInput = document.querySelector('#video')
const convertButton = document.querySelector('#convert')
const convertProgress = document.querySelector('#progress')
const uploadProgress = document.querySelector('#upload-progress')
const statusEl = document.querySelector('#status')
const uploadStatusEl = document.querySelector('#upload-status')
const filesList = document.querySelector('#files')

const RENDITION_HEIGHTS = [1080, 720, 480]
const SEGMENT_DURATION = 4 // seconds

const setStatus = (text) => {
    statusEl.textContent = text
}

const setUploadStatus = (text) => {
    uploadStatusEl.textContent = text
}

const uploadFile = async (uuid, path, blob) => {
    const formData = new FormData()
    formData.append('uuid', uuid)
    formData.append('path', path)
    formData.append('token', uploadTokenInput?.value ?? '')
    formData.append('file', blob, path.split('/').pop())

    const response = await fetch(UPLOAD_URL, {
        method: 'POST',
        body: formData,
    })

    if (!response.ok) {
        throw new Error(`Upload of ${path} failed with HTTP ${response.status}`)
    }

    const result = await response.json()
    if (!result.success) {
        throw new Error(`Upload of ${path} rejected: ${JSON.stringify(result)}`)
    }
}

// Joins the sparse chunks StreamTarget emits into one contiguous buffer
const assembleChunks = (chunks) => {
    const size = chunks.reduce(
        (max, chunk) => Math.max(max, chunk.position + chunk.data.byteLength),
        0,
    )
    const buffer = new Uint8Array(size)
    for (const chunk of chunks) {
        buffer.set(chunk.data, chunk.position)
    }
    return buffer
}

const convert = async (file, uuid) => {
    setStatus('Reading input...')
    setUploadStatus('')
    convertProgress.value = 0
    uploadProgress.value = 0
    filesList.innerHTML = ''

    const input = new Input({
        source: new BlobSource(file),
        formats: ALL_FORMATS,
    })

    const videoTrack = await input.getPrimaryVideoTrack()
    if (!videoTrack) {
        throw new Error('No video track found in file.')
    }

    // Only produce renditions at or below the source resolution
    const heights = RENDITION_HEIGHTS.filter((h) => h <= videoTrack.displayHeight)
    if (heights.length === 0) {
        heights.push(videoTrack.displayHeight)
    }

    // Each media playlist gets its own folder: video renditions by height
    // (e.g. "1080/"), audio in "audio/". MediaBunny rewrites the references
    // inside master/media playlists to match, so playback stays consistent.
    const folderForPlaylist = (playlist) => {
        const hasVideo = playlist.tracks.some((t) => t.isVideoTrack())
        if (!hasVideo) return 'audio'
        // Video playlists are numbered after the single audio playlist,
        // in fan-out (descending height) order.
        const height = heights[playlist.n - 2] ?? heights[heights.length - 1]
        return String(height)
    }

    let filesFinished = 0
    let filesUploaded = 0
    let masterFile = null // { path, blob } — held back until everything else is up
    let uploadChain = Promise.resolve()
    let uploadError = null

    const listUploaded = (path, size) => {
        const li = document.createElement('li')
        li.textContent = `${path} (${formatBytes(size)}) — uploaded`
        filesList.appendChild(li)
    }

    const refreshUploadUi = () => {
        setUploadStatus(`Uploaded ${filesUploaded}/${filesFinished} files`)
        uploadProgress.value = filesFinished === 0
            ? 0
            : Math.round((filesUploaded / filesFinished) * 100)
    }

    // FIFO queue: each finished file uploads immediately, one at a time,
    // while the conversion keeps running. Memory is freed once uploaded.
    const enqueueUpload = (path, mimeType, blob) => {
        filesFinished++
        refreshUploadUi()
        uploadChain = uploadChain.then(async () => {
            if (uploadError) return // stop uploading after first failure
            try {
                await uploadFile(uuid, path, blob)
                filesUploaded++
                listUploaded(path, blob.size)
                refreshUploadUi()
            } catch (error) {
                uploadError = error
            }
        })
    }

    const output = new Output({
        format: new HlsOutputFormat({
            segmentFormat: new MpegTsOutputFormat(),
            targetDuration: SEGMENT_DURATION,
            // e.g. "1080/playlist.m3u8", "audio/playlist.m3u8"
            getPlaylistPath: (info) => `${folderForPlaylist(info)}/playlist.m3u8`,
            // Relative to the playlist's folder -> "1080/segment0.ts"
            getSegmentPath: (info) => `segment${info.n}.ts`,
        }),
        target: new PathedTarget('master.m3u8', (request) => {
            const chunks = []
            return new StreamTarget(new WritableStream({
                write(chunk) {
                    // Copy: mediabunny may reuse the underlying buffer
                    chunks.push({ position: chunk.position, data: chunk.data.slice() })
                },
                close() {
                    // This file is complete — hand it off and drop the chunks
                    const buffer = assembleChunks(chunks)
                    chunks.length = 0
                    const blob = new Blob([buffer], { type: request.mimeType })
                    if (request.isRoot) {
                        masterFile = { path: request.path, blob }
                    } else {
                        enqueueUpload(request.path, request.mimeType, blob)
                    }
                },
            }))
        }),
    })

    const conversion = await Conversion.init({
        input,
        output,
        video: heights.map((height) => ({
            codec: 'avc',
            height,
            bitrate: bitrateForHeight(height),
            keyFrameInterval: SEGMENT_DURATION,
        })),
        audio: {
            codec: 'aac',
        },
    })

    if (!conversion.isValid) {
        console.error('Discarded tracks:', conversion.discardedTracks)
        throw new Error('Conversion is not valid. See console for discarded tracks.')
    }

    conversion.onProgress = (progress) => {
        convertProgress.value = Math.round(progress * 100)
        setStatus(`Converting... ${Math.round(progress * 100)}%`)
    }

    setStatus(`Converting to ${heights.map((h) => h + 'p').join(', ')}...`)
    await conversion.execute()
    setStatus('Conversion done. Finishing uploads...')

    // Drain the queue: all segments and media playlists must be up
    await uploadChain
    if (uploadError) throw uploadError

    // master.m3u8 goes last so the video only becomes available when complete
    if (!masterFile) {
        throw new Error('Conversion finished but no master playlist was produced.')
    }
    filesFinished++
    await uploadFile(uuid, masterFile.path, masterFile.blob)
    filesUploaded++
    listUploaded(masterFile.path, masterFile.blob.size)
    refreshUploadUi()

    convertProgress.value = 100
    uploadProgress.value = 100
    setStatus(`Done. ${filesUploaded} files uploaded to videos/${uuid}/.`)
}

const bitrateForHeight = (height) => {
    if (height >= 1080) return 5_000_000
    if (height >= 720) return 3_000_000
    return 1_500_000
}

const formatBytes = (bytes) => {
    if (bytes >= 1_048_576) return (bytes / 1_048_576).toFixed(1) + ' MB'
    if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB'
    return bytes + ' B'
}

convertButton.addEventListener('click', async () => {
    const file = videoInput.files?.[0]
    if (!file) {
        setStatus('Pick an MP4 file first.')
        return
    }

    const uuid = uuidInput.value.trim()
    if (!uuid) {
        setStatus('Enter a UUID first.')
        return
    }

    convertButton.disabled = true
    try {
        await convert(file, uuid)
    } catch (error) {
        console.error(error)
        setStatus('Error: ' + error.message)
    } finally {
        convertButton.disabled = false
    }
})
