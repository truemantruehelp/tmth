(() => {
    const form = document.getElementById('story-media-form');
    const progress = document.getElementById('story-upload-progress');
    const uploadStatus = document.getElementById('story-upload-status');
    const reviewSubmit = document.querySelector('button[name="action"][value="submit"]');

    async function optimizeApplicantPhoto(file) {
        const MAX_SOURCE_BYTES = 40 * 1024 * 1024;
        const MAX_SOURCE_PIXELS = 50_000_000;
        const MAX_OUTPUT_BYTES = 2 * 1024 * 1024;
        const acceptedTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!acceptedTypes.includes(file.type)) {
            throw new Error('Choose a JPEG, PNG or WebP photo. Choose a smaller image if your device cannot resize it.');
        }
        if (file.size > MAX_SOURCE_BYTES) {
            throw new Error('Each original photo must be 40 MB or smaller.');
        }

        let source;
        let fallbackUrl = null;
        try {
            if (window.createImageBitmap) {
                source = await window.createImageBitmap(file);
            } else {
                fallbackUrl = URL.createObjectURL(file);
                source = await new Promise((resolve, reject) => {
                    const image = new Image();
                    image.onload = () => resolve(image);
                    image.onerror = () => reject(new Error('The photo could not be opened by this browser.'));
                    image.src = fallbackUrl;
                });
            }
            const sourceWidth = source.width || source.naturalWidth;
            const sourceHeight = source.height || source.naturalHeight;
            if (!sourceWidth || !sourceHeight || sourceWidth * sourceHeight > MAX_SOURCE_PIXELS) {
                throw new Error('Each photo must be 50 megapixels or smaller.');
            }

            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d');
            if (!context) throw new Error('This browser cannot resize the photo. Try another browser or a smaller JPEG.');
            context.imageSmoothingEnabled = true;
            context.imageSmoothingQuality = 'high';

            for (const maxDimension of [1600, 1280, 1024]) {
                const scale = Math.min(1, maxDimension / Math.max(sourceWidth, sourceHeight));
                canvas.width = Math.max(1, Math.round(sourceWidth * scale));
                canvas.height = Math.max(1, Math.round(sourceHeight * scale));
                context.clearRect(0, 0, canvas.width, canvas.height);
                context.drawImage(source, 0, 0, canvas.width, canvas.height);
                for (const quality of [0.82, 0.74, 0.66]) {
                    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', quality));
                    if (blob && blob.size > 0 && blob.size <= MAX_OUTPUT_BYTES) {
                        return new File([blob], 'applicant-photo.jpg', {type: 'image/jpeg', lastModified: Date.now()});
                    }
                }
            }
            throw new Error('The photo could not be reduced below 2 MB. Choose another photo.');
        } catch (error) {
            if (error instanceof Error && /40 MB|50 megapixels|2 MB|JPEG, PNG|cannot resize|could not be reduced/i.test(error.message)) {
                throw error;
            }
            throw new Error('The photo could not be resized in this browser. Choose a JPEG, PNG or WebP photo, or use a smaller image.');
        } finally {
            if (source && typeof source.close === 'function') source.close();
            if (fallbackUrl) URL.revokeObjectURL(fallbackUrl);
        }
    }

    if (form && window.XMLHttpRequest && uploadStatus) {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const xhr = new XMLHttpRequest();
            const uploadUrl = form.getAttribute('action') || window.location.href;
            xhr.open('POST', uploadUrl, true);
            xhr.setRequestHeader('X-TMTH-Media-Upload', '1');
            if (reviewSubmit) reviewSubmit.disabled = true;
            xhr.upload.addEventListener('progress', uploadEvent => {
                if (!progress) return;
                progress.hidden = false;
                if (uploadEvent.lengthComputable) {
                    progress.value = Math.round((uploadEvent.loaded / uploadEvent.total) * 100);
                    uploadStatus.textContent = 'Uploading media: ' + progress.value + '%. আপলোড হচ্ছে।';
                } else {
                    uploadStatus.textContent = 'Uploading media… আপলোড হচ্ছে।';
                }
            });
            xhr.upload.addEventListener('load', () => {
                uploadStatus.textContent = 'File transfer complete. Keep this page open while the server validates and saves the media… ফাইল পাঠানো সম্পন্ন। সার্ভারে যাচাই ও সংরক্ষণ শেষ হওয়া পর্যন্ত অপেক্ষা করুন।';
            });
            xhr.addEventListener('load', () => {
                let result = null;
                try {
                    result = JSON.parse(xhr.responseText);
                } catch (error) {
                    result = null;
                }
                const response = new DOMParser().parseFromString(xhr.responseText, 'text/html');
                const serverError = response.querySelector('.notice.error');
                if (xhr.status >= 200 && xhr.status < 300 && result?.ok === true) {
                    uploadStatus.textContent = result.message || 'Media saved privately to the draft.';
                    window.location.reload();
                    return;
                }
                if (reviewSubmit) reviewSubmit.disabled = false;
                if (typeof result?.message === 'string') {
                    uploadStatus.textContent = result.message;
                } else if (serverError) {
                    uploadStatus.textContent = serverError.textContent.trim();
                } else {
                    const responseUrl = new URL(xhr.responseURL || uploadUrl, window.location.href);
                    uploadStatus.textContent = 'The server returned HTTP ' + xhr.status + ' for ' + responseUrl.pathname + '. Reopen the story from New Applicant Stories and try again. সার্ভার ত্রুটি HTTP ' + xhr.status + '।';
                }
            });
            xhr.addEventListener('error', () => {
                if (reviewSubmit) reviewSubmit.disabled = false;
                uploadStatus.textContent = 'Network error during upload. Check your connection and try again. নেটওয়ার্ক সমস্যা হয়েছে।';
            });
            xhr.addEventListener('abort', () => {
                if (reviewSubmit) reviewSubmit.disabled = false;
                uploadStatus.textContent = 'Upload cancelled. আপলোড বাতিল হয়েছে।';
            });
            uploadStatus.textContent = 'Preparing secure upload… নিরাপদ আপলোড প্রস্তুত হচ্ছে।';
            if (progress) {
                progress.hidden = false;
                progress.value = 0;
            }
            try {
                const payload = new FormData(form);
                const photoInput = form.querySelector('input[name="photos[]"]');
                const photos = Array.from(photoInput?.files || []);
                if (photos.length > 5) throw new Error('Choose up to five photos at a time.');
                if (photos.length) {
                    payload.delete('photos[]');
                    uploadStatus.textContent = 'Automatically resizing and compressing photos… ছবিগুলো স্বয়ংক্রিয়ভাবে ছোট করা হচ্ছে।';
                    for (let index = 0; index < photos.length; index++) {
                        uploadStatus.textContent = 'Optimizing photo ' + (index + 1) + ' of ' + photos.length + '… ছবি ছোট করা হচ্ছে।';
                        payload.append('photos[]', await optimizeApplicantPhoto(photos[index]));
                    }
                }
                xhr.send(payload);
            } catch (error) {
                if (reviewSubmit) reviewSubmit.disabled = false;
                uploadStatus.textContent = error instanceof Error ? error.message : 'The photo could not be prepared for upload.';
            }
        });
    }

    const preview = document.getElementById('story-camera-preview');
    const start = document.getElementById('story-start-recording');
    const stop = document.getElementById('story-stop-recording');
    const input = document.getElementById('story-video-file');
    const status = document.getElementById('story-recording-status');
    if (!preview || !start || !stop || !input || !status) return;

    let stream = null;
    let recorder = null;
    let chunks = [];
    let limitTimer = null;
    const MAX_SECONDS = 45;
    const MAX_BYTES = 8 * 1024 * 1024;

    const stopStream = () => {
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
        preview.srcObject = null;
        preview.hidden = true;
        window.clearTimeout(limitTimer);
        start.disabled = false;
        stop.disabled = true;
    };

    start.addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) {
            status.textContent = 'Camera recording is not supported here. Use the video file picker or try a supported mobile browser.';
            return;
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: {width: {ideal: 640, max: 640}, height: {ideal: 480, max: 480}, frameRate: {ideal: 20, max: 24}},
                audio: {echoCancellation: true, noiseSuppression: true, channelCount: 1}
            });
            preview.srcObject = stream;
            preview.hidden = false;
            const mimeType = ['video/webm;codecs=vp8,opus', 'video/webm', 'video/mp4']
                .find(type => MediaRecorder.isTypeSupported(type));
            if (!mimeType) throw new Error('No supported compressed video format is available.');
            chunks = [];
            recorder = new MediaRecorder(stream, {mimeType, videoBitsPerSecond: 450000, audioBitsPerSecond: 48000});
            recorder.addEventListener('dataavailable', event => {
                if (event.data?.size) chunks.push(event.data);
            });
            recorder.addEventListener('stop', () => {
                const blob = new Blob(chunks, {type: mimeType.split(';')[0]});
                if (!blob.size || blob.size > MAX_BYTES) {
                    status.textContent = 'The clip is over 8 MB. Record a shorter clip and try again.';
                    stopStream();
                    return;
                }
                const extension = mimeType.includes('mp4') ? 'mp4' : 'webm';
                const file = new File([blob], 'applicant-interview.' + extension, {type: mimeType.split(';')[0]});
                const transfer = new DataTransfer();
                transfer.items.add(file);
                input.files = transfer.files;
                status.textContent = 'Compressed clip ready (' + (blob.size / 1048576).toFixed(2) + ' MB). Submit the form to save it privately.';
                stopStream();
            }, {once: true});
            recorder.start(1000);
            start.disabled = true;
            stop.disabled = false;
            status.textContent = 'Recording started. Keep the interview under 45 seconds.';
            limitTimer = window.setTimeout(() => {
                if (recorder?.state === 'recording') recorder.stop();
            }, MAX_SECONDS * 1000);
        } catch (error) {
            stopStream();
            status.textContent = 'Camera could not start. Check camera permission or use the video file picker.';
        }
    });

    stop.addEventListener('click', () => {
        if (recorder?.state === 'recording') recorder.stop();
    });
    input.addEventListener('change', () => {
        if (!input.files?.length) return;
        const file = input.files[0];
        if (file.size > 25 * 1024 * 1024) {
            input.value = '';
            status.textContent = 'Choose a video smaller than 25 MB.';
            return;
        }
        const url = URL.createObjectURL(file);
        const probe = document.createElement('video');
        probe.preload = 'metadata';
        probe.onloadedmetadata = () => {
            URL.revokeObjectURL(url);
            if (probe.duration > MAX_SECONDS) {
                input.value = '';
                status.textContent = 'Choose or trim a video to 45 seconds or less.';
            } else {
                status.textContent = 'Video selected (' + (file.size / 1048576).toFixed(2) + ' MB). The server will compress it when FFmpeg is available.';
            }
        };
        probe.onerror = () => {
            URL.revokeObjectURL(url);
            status.textContent = 'Video selected. The server will validate and process it when saved.';
        };
        probe.src = url;
    });
    window.addEventListener('pagehide', stopStream);
})();
