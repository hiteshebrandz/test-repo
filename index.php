<?php

declare(strict_types=1);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CCTV Viewer</title>
    <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
    <style>
        :root { color-scheme: dark; --bg: #0b1016; --panel: #131b24; --border: #263442; --text: #e7edf3; --muted: #8d9baa; --accent: #38d39f; --danger: #ff6b6b; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; padding: 24px; background: var(--bg); color: var(--text); font: 15px/1.4 system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        main { max-width: 1400px; margin: 0 auto; }
        header { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
        h1 { margin: 0; font-size: 24px; letter-spacing: .02em; }
        .state { color: var(--muted); font-size: 13px; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        .camera { overflow: hidden; background: var(--panel); border: 1px solid var(--border); border-radius: 8px; }
        .camera-head { display: flex; align-items: center; justify-content: space-between; padding: 12px 14px; border-bottom: 1px solid var(--border); }
        .camera-title { font-weight: 650; }
        .live { display: inline-flex; align-items: center; gap: 6px; color: var(--accent); font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .live::before { width: 7px; height: 7px; border-radius: 50%; background: currentColor; content: ""; }
        .live.offline { color: var(--danger); }
        .screen { position: relative; aspect-ratio: 16 / 9; background: #05080b; }
        video { display: block; width: 100%; height: 100%; object-fit: contain; }
        .message { position: absolute; inset: 0; display: grid; place-items: center; padding: 20px; color: var(--muted); text-align: center; pointer-events: none; }
        .message.hidden { display: none; }
        .controls { display: flex; justify-content: flex-end; gap: 8px; padding: 10px 14px; }
        button { border: 1px solid var(--border); border-radius: 5px; padding: 7px 11px; background: #1a2631; color: var(--text); cursor: pointer; font: inherit; }
        button:hover { border-color: #4b6275; background: #22313e; }
        @media (max-width: 700px) { body { padding: 14px; } .grid { grid-template-columns: 1fr; gap: 12px; } header { align-items: flex-start; flex-direction: column; } }
    </style>
</head>
<body>
<main>
    <header>
        <h1>CCTV Viewer</h1>
        <div class="state">4-channel monitoring</div>
    </header>
    <section class="grid" aria-label="CCTV cameras">
        <?php for ($channel = 1; $channel <= 4; $channel++): ?>
            <article class="camera" data-channel="<?= $channel ?>">
                <div class="camera-head">
                    <div class="camera-title">Camera <?= $channel ?></div>
                    <div class="live" data-live>Connecting</div>
                </div>
                <div class="screen">
                    <video playsinline muted controls></video>
                    <div class="message" data-message>Loading camera <?= $channel ?>...</div>
                </div>
                <div class="controls">
                    <button type="button" data-reload>Reload</button>
                    <button type="button" data-fullscreen>Fullscreen</button>
                </div>
            </article>
        <?php endfor; ?>
    </section>
</main>
<script>
    function setMessage(card, text, visible) {
        const message = card.querySelector('[data-message]');
        message.textContent = text;
        message.classList.toggle('hidden', !visible);
    }

    function loadCamera(card) {
        const channel = card.dataset.channel;
        const video = card.querySelector('video');
        const live = card.querySelector('[data-live]');
        const reload = card.querySelector('[data-reload]');
        const previousHls = card.hls;
        if (previousHls) previousHls.destroy();
        video.removeAttribute('src');
        video.load();
        live.textContent = 'Connecting';
        live.classList.remove('offline');
        reload.disabled = true;
        setMessage(card, 'Loading camera ' + channel + '...', true);

        fetch('start-stream.php?channel=' + encodeURIComponent(channel), { cache: 'no-store' })
            .then(response => response.json().then(data => ({ ok: response.ok, data })))
            .then(result => {
                if (!result.ok || !result.data.status) throw new Error(result.data.error || 'Stream unavailable');
                const streamUrl = result.data.stream + '?v=' + Date.now();
                if (video.canPlayType('application/vnd.apple.mpegurl')) {
                    video.src = streamUrl;
                    video.addEventListener('loadedmetadata', () => video.play().catch(() => {}), { once: true });
                } else if (window.Hls && Hls.isSupported()) {
                    const hls = new Hls();
                    card.hls = hls;
                    hls.loadSource(streamUrl);
                    hls.attachMedia(video);
                    hls.on(Hls.Events.MANIFEST_PARSED, () => video.play().catch(() => {}));
                    hls.on(Hls.Events.ERROR, (event, data) => {
                        if (data.fatal) showOffline(card, 'Stream offline');
                    });
                } else {
                    throw new Error('This browser cannot play HLS.');
                }
                live.textContent = 'Live';
                setMessage(card, '', false);
            })
            .catch(error => showOffline(card, error.message))
            .finally(() => { reload.disabled = false; });
    }

    function showOffline(card, message) {
        const live = card.querySelector('[data-live]');
        live.textContent = 'Offline';
        live.classList.add('offline');
        setMessage(card, message || 'Stream offline', true);
    }

    document.querySelectorAll('.camera').forEach(card => {
        card.querySelector('[data-reload]').addEventListener('click', () => loadCamera(card));
        card.querySelector('[data-fullscreen]').addEventListener('click', () => {
            const screen = card.querySelector('.screen');
            if (document.fullscreenElement) document.exitFullscreen();
            else screen.requestFullscreen?.();
        });
        loadCamera(card);
    });
</script>
</body>
</html>
