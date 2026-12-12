// =============================================================================
// SHARED QR SCANNER HELPER (LIVE CAMERA + MOBILE HTTP CAMERA CAPTURE FALLBACK)
// =============================================================================
window.DrishyaQrScanner = (() => {
    /**
     * Checks whether browser allows live WebRTC video (HTTPS or localhost).
     */
    const canStreamLiveCamera = () =>
        Boolean(window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);

    /**
     * Resizes/crops an image file onto a canvas and converts it into a File
     * so high-megapixel mobile camera photos decode reliably with Html5Qrcode.
     */
    const renderCanvasFile = (img, maxEdge, centerCropRatio = 1) =>
        new Promise((resolve, reject) => {
            const srcW = img.naturalWidth || img.width;
            const srcH = img.naturalHeight || img.height;
            if (!srcW || !srcH) {
                reject(new Error('Invalid image dimensions'));
                return;
            }

            const cropW = Math.round(srcW * centerCropRatio);
            const cropH = Math.round(srcH * centerCropRatio);
            const sx = Math.round((srcW - cropW) / 2);
            const sy = Math.round((srcH - cropH) / 2);

            const scale = Math.min(1, maxEdge / Math.max(cropW, cropH));
            const dstW = Math.max(1, Math.round(cropW * scale));
            const dstH = Math.max(1, Math.round(cropH * scale));

            const canvas = document.createElement('canvas');
            canvas.width = dstW;
            canvas.height = dstH;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, dstW, dstH);
            ctx.drawImage(img, sx, sy, cropW, cropH, 0, 0, dstW, dstH);

            canvas.toBlob((blob) => {
                if (!blob) {
                    reject(new Error('Canvas conversion failed'));
                    return;
                }
                resolve(new File([blob], 'qr-capture.png', { type: 'image/png' }));
            }, 'image/png');
        });

    const loadImageFromFile = (file) =>
        new Promise((resolve, reject) => {
            const url = URL.createObjectURL(file);
            const img = new Image();
            img.onload = () => {
                URL.revokeObjectURL(url);
                resolve(img);
            };
            img.onerror = () => {
                URL.revokeObjectURL(url);
                reject(new Error('Could not read camera photo'));
            };
            img.src = url;
        });

    /**
     * Multi-pass QR decoder for phone camera captures and gallery screenshots.
     */
    const decodeImageFile = async (file, containerId) => {
        if (typeof Html5Qrcode === 'undefined') {
            throw new Error('QR decoder script is not loaded.');
        }

        const hostId = containerId + '_file_tmp';
        let host = document.getElementById(hostId);
        if (!host) {
            host = document.createElement('div');
            host.id = hostId;
            host.className = 'd-none';
            document.body.appendChild(host);
        }

        const reader = new Html5Qrcode(hostId, false);
        try {
            return await reader.scanFile(file, false);
        } catch (_firstErr) {
            const img = await loadImageFromFile(file);
            const attempts = [
                await renderCanvasFile(img, 1200, 1),
                await renderCanvasFile(img, 800, 1),
                await renderCanvasFile(img, 900, 0.65),
            ];
            for (const candidate of attempts) {
                try {
                    return await reader.scanFile(candidate, false);
                } catch (_retryErr) {
                    // Try next scale/crop pass
                }
            }
            throw new Error('No QR code detected in the photo. Hold steady with good lighting and keep the QR code centered.');
        } finally {
            try {
                reader.clear();
            } catch (_e) {
                // ignore
            }
        }
    };

    /**
     * Starts live camera video scanner with rear-camera preference and automatic fallback.
     */
    const startLive = async (containerId, onDecoded, qrboxSize = 230) => {
        if (typeof Html5Qrcode === 'undefined') {
            throw new Error('QR decoder script failed to load.');
        }

        const scanner = new Html5Qrcode(containerId);
        let lastText = '';
        let lastTime = 0;

        const handleDecode = (txt) => {
            const now = Date.now();
            if (txt === lastText && now - lastTime < 2500) {
                return;
            }
            lastText = txt;
            lastTime = now;
            onDecoded(txt);
        };

        try {
            await scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: qrboxSize }, handleDecode);
            return scanner;
        } catch (_envErr) {
            const cameras = await Html5Qrcode.getCameras();
            if (!cameras || cameras.length === 0) {
                throw new Error('No camera device detected on this device.');
            }
            const preferred = cameras.find((c) => /back|rear|environment/i.test(c.label)) || cameras[0];
            await scanner.start(preferred.id, { fps: 10, qrbox: qrboxSize }, handleDecode);
            return scanner;
        }
    };

    return { canStreamLiveCamera, decodeImageFile, startLive };
})();
