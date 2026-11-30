<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require __DIR__ . '/config.php';

function isProcessRunning(int $pid): bool
{
    if ($pid <= 0 || !is_dir('/proc/' . $pid)) {
        return false;
    }

    $status = @file_get_contents('/proc/' . $pid . '/stat');
    return $status !== false && !preg_match('/\) Z /', $status);
}

$channel = (int) ($_GET['channel'] ?? 0);
if ($channel < 1 || $channel > 4) {
    http_response_code(400);
    echo json_encode(['status' => false, 'error' => 'Channel must be between 1 and 4.']);
    exit;
}

$channelDir = CCTV_STREAMS_DIR . '/channel' . $channel;
$playlist = $channelDir . '/index.m3u8';
$pidFile = $channelDir . '/ffmpeg.pid';
$logFile = $channelDir . '/ffmpeg.log';

if (!is_dir($channelDir) && !mkdir($channelDir, 0775, true) && !is_dir($channelDir)) {
    http_response_code(500);
    echo json_encode(['status' => false, 'error' => 'Unable to create stream directory.']);
    exit;
}

$running = false;
if (is_file($pidFile)) {
    $pid = (int) trim((string) file_get_contents($pidFile));
    $running = isProcessRunning($pid);
    if (!$running) {
        @unlink($pidFile);
    }
}

if (!$running && !is_file($playlist)) {
    if (!is_executable('/usr/bin/ffmpeg')) {
        http_response_code(500);
        echo json_encode(['status' => false, 'error' => 'FFmpeg was not found at /usr/bin/ffmpeg.']);
        exit;
    }

    $rtspUrl = escapeshellarg(getRtspUrl($channel));
    $playlistArg = escapeshellarg($playlist);
    $logArg = escapeshellarg($logFile);
    $pidCommand = sprintf(
        'nohup /usr/bin/ffmpeg -hide_banner -loglevel warning -rw_timeout 5000000 -rtsp_transport tcp -i %s -map 0:v:0 -map 0:a? -c:v copy -c:a aac -f hls -hls_time 2 -hls_list_size 3 -hls_flags delete_segments %s > %s 2>&1 & echo $!',
        $rtspUrl,
        $playlistArg,
        $logArg
    );

    $newPid = trim((string) shell_exec($pidCommand));
    if ($newPid === '' || !ctype_digit($newPid)) {
        http_response_code(500);
        echo json_encode(['status' => false, 'error' => 'FFmpeg could not be started.']);
        exit;
    }
    file_put_contents($pidFile, $newPid, LOCK_EX);

    for ($attempt = 0; $attempt < 6 && !is_file($playlist); $attempt++) {
        usleep(500000);
    }

    if (!is_file($playlist)) {
        $error = trim((string) @file_get_contents($logFile));
        @unlink($pidFile);
        http_response_code(502);
        echo json_encode(['status' => false, 'error' => $error !== '' ? $error : 'FFmpeg could not connect to the camera.']);
        exit;
    }
}

    if (!is_file($playlist)) {
    http_response_code(502);
        echo json_encode(['status' => false, 'error' => 'FFmpeg is running, but the HLS playlist is not ready yet.']);
    exit;
}

$stream = 'streams/channel' . $channel . '/index.m3u8';
echo json_encode(['status' => true, 'stream' => $stream]);
