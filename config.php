<?php

declare(strict_types=1);

const CCTV_IP = '192.168.1.20';
const CCTV_USERNAME = 'vrc';
const CCTV_PASSWORD = 'vrc12345';
const CCTV_RTSP_PORT = 554;
const CCTV_STREAMS_DIR = __DIR__ . '/streams';

function getRtspUrl(int $channel): string
{
    return sprintf(
        'rtsp://%s:%s@%s:%d/cam/realmonitor?channel=%d&subtype=0',
        rawurlencode(CCTV_USERNAME),
        rawurlencode(CCTV_PASSWORD),
        CCTV_IP,
        CCTV_RTSP_PORT,
        $channel
    );
}
