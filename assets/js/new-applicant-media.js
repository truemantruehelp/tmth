(() => {
    const form = document.getElementById('story-media-form');
    const progress = document.getElementById('story-upload-progress');
    const uploadStatus = document.getElementById('story-upload-status');
    const reviewSubmit = document.querySelector('button[name="action"][value="submit"]');

    if (form && window.XMLHttpRequest && uploadStatus) {
        form.addEventListener('submit', event => {
            event.preventDefault();
            const xhr = new XMLHttpRequest();
            xhr.open('POST', form.action || window.location.href, true);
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
                const response = new DOMParser().parseFromString(xhr.responseText, 'text/html');
                const serverError = response.querySelector('.notice.error');
                if (xhr.status >= 200 && xhr.status < 400 && !serverError) {
                    if (xhr.responseURL === window.location.href) window.location.reload();
                    else window.location.assign(xhr.responseURL);
                    return;
                }
                if (reviewSubmit) reviewSubmit.disabled = false;
                uploadStatus.textContent = serverError
                    ? serverError.textContent.trim()
                    : 'The server returned HTTP ' + xhr.status + '. Check the hosting PHP upload limits and error log. সার্ভার ত্রুটি HTTP ' + xhr.status + '।';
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
            xhr.send(new FormData(form));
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
