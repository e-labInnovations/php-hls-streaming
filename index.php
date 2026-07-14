<?php

// List uploaded videos: every directory under videos/ is one video UUID
$videos = [];
$videosDir = __DIR__ . "/videos";

if (is_dir($videosDir)) {
    foreach (scandir($videosDir) as $entry) {
        if ($entry[0] !== "." && is_dir($videosDir . "/" . $entry)) {
            $videos[] = $entry;
        }
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>HLS Test</title>

    <!-- Plyr player + hls.js. The Quality menu is wired directly from the
         HLS renditions (Auto + 1080/720/480), so resolution switching works
         reliably regardless of the browser. -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/plyr@3/dist/plyr.css">
    <script src="https://cdn.jsdelivr.net/npm/hls.js@1"></script>
    <script src="https://cdn.jsdelivr.net/npm/plyr@3/dist/plyr.polyfilled.js"></script>

    <style>
        body{
            font-family:Arial,sans-serif;
            background:#111;
            color:#fff;
            padding:40px;
        }

        .plyr{
            width:900px;
            max-width:100%;
            margin-top:20px;
        }

        video{
            width:900px;
            max-width:100%;
            background:#000;
            display:block;
            margin-top:20px;
        }

        select,button{
            padding:10px;
            margin-right:10px;
        }

        input{
            width:100%;
            margin-top:15px;
            padding:10px;
            font-size:14px;
        }

        a{
            color:#8cf;
        }
    </style>
</head>

<body>

<h2>HLS Streaming Test</h2>

<p><a href="upload-video.php">Upload a new video</a></p>

<?php if (count($videos) === 0): ?>

<p>No videos uploaded yet.</p>

<?php else: ?>

<select id="videoSelect">
    <?php foreach ($videos as $video): ?>
    <option value="<?php echo htmlspecialchars($video); ?>"><?php echo htmlspecialchars($video); ?></option>
    <?php endforeach; ?>
</select>

<button id="playBtn">Play</button>
<button id="generateBtn">Generate URL</button>

<input
    id="urlBox"
    type="text"
    readonly
    placeholder="Generated signed URL will appear here..."
>

<video id="video" controls crossorigin playsinline></video>

<script>

const video=document.getElementById("video");
const select=document.getElementById("videoSelect");
const urlBox=document.getElementById("urlBox");

let hls=null;
let player=null;

async function generateUrl(){

    const response=await fetch(
        "generate.php?video="+encodeURIComponent(select.value)
    );

    const url=await response.text();

    urlBox.value=url;

    return url;
}

// Maps the chosen quality (0 = Auto) onto the matching hls.js level.
function updateQuality(newQuality){

    if(newQuality===0){
        hls.currentLevel=-1; // let ABR pick
        return;
    }

    hls.levels.forEach((level,index)=>{
        if(level.height===newQuality){
            hls.currentLevel=index;
        }
    });
}

function initPlyr(){

    // Auto (0) first, then each rendition height, highest first.
    const qualities=hls.levels.map((l)=>l.height).sort((a,b)=>b-a);
    qualities.unshift(0);

    player=new Plyr(video,{
        quality:{
            default:0,
            options:qualities,
            forced:true,
            onChange:updateQuality,
        },
        i18n:{
            qualityLabel:{0:"Auto"},
        },
    });

    // Reflect the auto-selected resolution in the "Auto" label.
    hls.on(Hls.Events.LEVEL_SWITCHED,(event,data)=>{
        const span=document.querySelector(
            ".plyr__menu__container [data-plyr='quality'][value='0'] span"
        );
        if(span){
            span.textContent=hls.autoLevelEnabled
                ? `Auto (${hls.levels[data.level].height}p)`
                : "Auto";
        }
    });
}

async function playVideo(){

    const url=await generateUrl();

    if(hls){
        hls.destroy();
    }
    if(player){
        player.destroy();
    }

    if(Hls.isSupported()){

        hls=new Hls();
        hls.loadSource(url);
        hls.attachMedia(video);

        // Build the Plyr quality menu once the renditions are known.
        hls.on(Hls.Events.MANIFEST_PARSED,initPlyr);

    }else{

        // Safari: native HLS. No manual level menu, but it plays.
        video.src=url;
        player=new Plyr(video);

    }

}

document.getElementById("playBtn").onclick=playVideo;

document.getElementById("generateBtn").onclick=generateUrl;

urlBox.onclick=function(){
    this.select();
    navigator.clipboard.writeText(this.value);
    alert("URL copied to clipboard!");
};

playVideo();

</script>

<?php endif; ?>

</body>
</html>
