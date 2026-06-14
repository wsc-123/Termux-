<?php
declare(strict_types=1);

require __DIR__ . '/common_db.php';

$captchaQuestion = guestbook_current_captcha();
$initialMessageLimit = 10;
$initialMessages = [];
$initialHasMore = false;
$initialLoadFailed = false;

try {
    $db = guestbook_open_db();
    $initialResult = guestbook_fetch_public_messages($db, $initialMessageLimit);
    $initialMessages = $initialResult['messages'];
    $initialHasMore = (bool) ($initialResult['has_more'] ?? false);
} catch (Throwable $e) {
    $initialLoadFailed = true;
}

$initialMessagesJson = json_encode(
    $initialMessages,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);

if (!is_string($initialMessagesJson)) {
    $initialMessagesJson = '[]';
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>留言板 | 彼岸尚有荣光在</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background:
                radial-gradient(circle at top, rgba(215, 185, 145, 0.22), transparent 38%),
                linear-gradient(180deg, #f8f3eb 0%, #f3ece1 48%, #efe7da 100%);
            color: #2f261d;
            font-family: "Microsoft YaHei", "PingFang SC", Arial, sans-serif;
        }
        a { color: inherit; }
        .page {
            width: min(1040px, calc(100% - 32px));
            margin: 0 auto;
            padding: 40px 0 64px;
        }
        .hero {
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(320px, 0.95fr);
            gap: 24px;
            align-items: stretch;
        }
        .panel {
            background: rgba(255, 251, 245, 0.88);
            border: 1px solid rgba(118, 91, 61, 0.14);
            border-radius: 24px;
            box-shadow: 0 20px 55px rgba(88, 62, 35, 0.1);
            backdrop-filter: blur(10px);
        }
        .intro {
            padding: 34px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 100%;
        }
        .eyebrow {
            font-size: 13px;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: #8c7157;
            margin-bottom: 16px;
        }
        h1 {
            margin: 0;
            font-size: clamp(2.1rem, 6vw, 3.3rem);
            line-height: 1.08;
            color: #1f1811;
        }
        .intro p {
            margin: 18px 0 0;
            line-height: 1.85;
            color: #5c4a39;
            font-size: 15px;
        }
        .intro-meta {
            margin-top: 28px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }
        .pill,
        .back-link {
            display: inline-flex;
            align-items: center;
            padding: 10px 14px;
            border-radius: 999px;
            font-size: 13px;
            text-decoration: none;
            border: 1px solid rgba(118, 91, 61, 0.16);
            background: rgba(255, 255, 255, 0.55);
        }
        .back-link:hover {
            transform: translateY(-1px);
            box-shadow: 0 10px 20px rgba(88, 62, 35, 0.08);
        }
        .form-panel {
            padding: 28px;
        }
        .form-panel h2,
        .list-panel h2 {
            margin: 0 0 8px;
            font-size: 1.25rem;
        }
        .muted {
            color: #7a6653;
            font-size: 14px;
            line-height: 1.7;
        }
        .status {
            min-height: 24px;
            margin: 14px 0 4px;
            font-size: 14px;
            color: #6a543e;
        }
        .status.error {
            color: #a23b31;
        }
        form {
            margin-top: 16px;
            display: grid;
            gap: 14px;
        }
        .field-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }
        label {
            display: block;
            font-size: 14px;
            font-weight: 600;
            color: #4a392a;
        }
        .hint {
            display: block;
            margin-top: 6px;
            font-weight: 400;
            color: #8a7662;
            font-size: 12px;
        }
        input,
        textarea {
            width: 100%;
            margin-top: 8px;
            border: 1px solid rgba(118, 91, 61, 0.18);
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.72);
            padding: 13px 15px;
            font: inherit;
            color: #2f261d;
        }
        input:focus,
        textarea:focus {
            outline: none;
            border-color: #b7834f;
            box-shadow: 0 0 0 4px rgba(183, 131, 79, 0.12);
        }
        textarea {
            min-height: 140px;
            resize: vertical;
        }
        .upload-box {
            margin-top: 8px;
            padding: 14px 15px;
            border: 1px dashed rgba(118, 91, 61, 0.24);
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.58);
        }
        .upload-box input[type="file"] {
            margin-top: 0;
            padding: 0;
            border: none;
            background: transparent;
            box-shadow: none;
        }
        .upload-box input[type="file"]:focus {
            box-shadow: none;
        }
        .image-preview {
            display: none;
            grid-template-columns: 160px minmax(0, 1fr);
            gap: 14px;
            align-items: start;
            margin-top: 14px;
        }
        .image-preview.is-visible {
            display: grid;
        }
        .image-preview img {
            width: 100%;
            aspect-ratio: 1 / 1;
            object-fit: cover;
            border-radius: 18px;
            border: 1px solid rgba(118, 91, 61, 0.14);
            background: rgba(255, 255, 255, 0.82);
        }
        .image-preview-meta {
            display: grid;
            gap: 10px;
            align-content: start;
        }
        .image-preview-name {
            font-size: 13px;
            line-height: 1.6;
            color: #7a6653;
            word-break: break-all;
        }
        .captcha-wrap {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 160px;
            gap: 14px;
            align-items: end;
        }
        .captcha-box {
            padding: 13px 15px;
            border-radius: 16px;
            border: 1px dashed rgba(118, 91, 61, 0.28);
            background: rgba(128, 95, 61, 0.06);
            color: #654b34;
            font-size: 15px;
        }
        .submit-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .submit-row small {
            color: #7a6653;
            line-height: 1.6;
        }
        button {
            border: none;
            border-radius: 999px;
            padding: 13px 22px;
            font: inherit;
            font-weight: 600;
            color: #fff;
            background: linear-gradient(135deg, #96653a 0%, #bf8350 100%);
            cursor: pointer;
            transition: transform 0.18s ease, box-shadow 0.18s ease, opacity 0.18s ease;
            box-shadow: 0 14px 24px rgba(150, 101, 58, 0.18);
        }
        button:hover {
            transform: translateY(-1px);
            box-shadow: 0 18px 30px rgba(150, 101, 58, 0.22);
        }
        button:disabled {
            opacity: 0.6;
            cursor: wait;
            transform: none;
            box-shadow: none;
        }
        .list-panel {
            margin-top: 24px;
            padding: 28px;
        }
        .list-header {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }
        .list-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        .button-secondary {
            color: #654b34;
            background: rgba(255, 255, 255, 0.7);
            border: 1px solid rgba(118, 91, 61, 0.18);
            box-shadow: none;
        }
        .button-secondary:hover {
            box-shadow: 0 10px 20px rgba(88, 62, 35, 0.08);
        }
        .message-list {
            display: grid;
            gap: 14px;
        }
        .message-card {
            padding: 18px 20px;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.72);
            border: 1px solid rgba(118, 91, 61, 0.12);
        }
        .message-top {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 10px;
        }
        .message-name {
            font-size: 16px;
            font-weight: 700;
            color: #332619;
        }
        .message-time {
            font-size: 12px;
            color: #8b7864;
        }
        .message-content {
            margin: 0;
            white-space: pre-wrap;
            line-height: 1.8;
            color: #4f3f31;
            word-break: break-word;
        }
        .message-image-link {
            display: block;
            margin-top: 14px;
        }
        .message-media {
            display: grid;
            gap: 10px;
            margin-top: 14px;
        }
        .image-load-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: fit-content;
            max-width: 100%;
            padding: 10px 14px;
            border-radius: 999px;
            text-decoration: none;
            color: #654b34;
            background: rgba(255, 255, 255, 0.72);
            border: 1px solid rgba(118, 91, 61, 0.18);
        }
        .image-load-link.is-loading {
            opacity: 0.7;
            pointer-events: none;
        }
        .message-image-hint {
            font-size: 12px;
            line-height: 1.6;
            color: #8a7662;
        }
        .message-image-wrap {
            min-height: 0;
        }
        .message-image {
            display: block;
            width: min(100%, 300px);
            border-radius: 18px;
            border: 1px solid rgba(118, 91, 61, 0.14);
            background: rgba(255, 255, 255, 0.9);
            box-shadow: 0 12px 24px rgba(88, 62, 35, 0.08);
        }
        .message-contact {
            margin-top: 12px;
            font-size: 13px;
            color: #7d6853;
        }
        .empty {
            padding: 28px 18px;
            text-align: center;
            color: #7a6653;
            border: 1px dashed rgba(118, 91, 61, 0.2);
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.44);
        }
        .list-status {
            min-height: 24px;
            margin-top: 14px;
            font-size: 14px;
            color: #6a543e;
        }
        .list-status.error {
            color: #a23b31;
        }
        @media (max-width: 860px) {
            .hero {
                grid-template-columns: 1fr;
            }
        }
        @media (max-width: 640px) {
            .page {
                width: min(100% - 20px, 1040px);
                padding: 20px 0 36px;
            }
            .intro,
            .form-panel,
            .list-panel {
                padding: 20px;
            }
            .field-row,
            .captcha-wrap {
                grid-template-columns: 1fr;
            }
            .image-preview.is-visible {
                grid-template-columns: 1fr;
            }
            h1 {
                font-size: 2rem;
            }
        }
    </style>
</head>
<body>
    <div class="page">
        <section class="hero">
            <article class="panel intro">
                <div>
                    <div class="eyebrow">Guestbook</div>
                    <h1>路过的人，留下一句话。</h1>
                    <p>这里不追求热闹，只想把偶然相遇的片刻留下来。昵称和联系方式都可以很轻，文字不用很长，真诚一点就够了。</p>
                    <p>留言公开显示，系统会记录 IP 和浏览器信息做频率限制与滥用过滤，但不会在页面上展示。</p>
                </div>
                <div class="intro-meta">
                    <a class="back-link" href="index.html">返回首页</a>
                    <span class="pill">每分钟最多 3 条</span>
                    <span class="pill">每天最多 20 条</span>
                </div>
            </article>

            <section class="panel form-panel">
                <h2>写下留言</h2>
                <p class="muted">昵称、内容和图片都会公开显示。联系方式选填，只建议留你愿意公开的内容。</p>
                <div class="status" id="statusText"></div>
                <form id="guestbookForm" novalidate enctype="multipart/form-data">
                    <div class="field-row">
                        <label>
                            昵称
                            <span class="hint">1-20 个字</span>
                            <input type="text" name="nickname" maxlength="20" placeholder="怎么称呼你" required>
                        </label>
                        <label>
                            联系方式
                            <span class="hint">选填，可公开显示</span>
                            <input type="text" name="contact" maxlength="120" placeholder="邮箱 / QQ / 微博等">
                        </label>
                    </div>

                    <label>
                        留言内容
                        <span class="hint">1-500 个字，不支持 HTML</span>
                        <textarea name="content" maxlength="500" placeholder="写下你此刻想说的话。" required></textarea>
                    </label>

                    <label>
                        配图
                        <span class="hint">选填，仅支持 JPG / PNG / GIF / WebP；大图会先在本地压缩，上传体积不超过 5MB</span>
                        <div class="upload-box">
                            <input type="file" name="image" id="imageInput" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp">
                            <div class="image-preview" id="imagePreview">
                                <img id="previewImage" alt="图片预览">
                                <div class="image-preview-meta">
                                    <div class="image-preview-name" id="previewMeta"></div>
                                    <button type="button" id="clearImageButton" hidden>移除图片</button>
                                </div>
                            </div>
                        </div>
                    </label>

                    <div class="captcha-wrap">
                        <div>
                            <label>
                                验证码
                                <span class="hint">答对右侧小题即可提交</span>
                                <input type="text" name="captcha" inputmode="numeric" placeholder="填写答案" required>
                            </label>
                        </div>
                        <div>
                            <div class="captcha-box" id="captchaQuestion"><?= htmlspecialchars($captchaQuestion, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>

                    <div class="submit-row">
                        <small>提交即代表你同意留言以公开形式展示。</small>
                        <button type="submit" id="submitButton">提交留言</button>
                    </div>
                </form>
            </section>
        </section>

        <section class="panel list-panel">
            <div class="list-header">
                <div>
                    <h2>最新留言</h2>
                </div>
                <div class="list-actions">
                    <button type="button" id="refreshButton" class="button-secondary">刷新列表</button>
                    <button type="button" id="loadMoreButton" class="button-secondary" hidden>再看 <?= $initialMessageLimit ?> 条</button>
                </div>
            </div>
            <div class="message-list" id="messageList">
                <?php if ($initialLoadFailed): ?>
                    <div class="empty">留言读取失败，请稍后点刷新重试。</div>
                <?php elseif ($initialMessages === []): ?>
                    <div class="empty">还没有公开留言，来写第一条吧。</div>
                <?php else: ?>
                    <div class="empty">正在整理最新留言...</div>
                <?php endif; ?>
            </div>
            <div class="list-status" id="listStatus" aria-live="polite"></div>
        </section>
    </div>

    <script>
        var form = document.getElementById('guestbookForm');
        var statusText = document.getElementById('statusText');
        var captchaQuestion = document.getElementById('captchaQuestion');
        var submitButton = document.getElementById('submitButton');
        var refreshButton = document.getElementById('refreshButton');
        var loadMoreButton = document.getElementById('loadMoreButton');
        var messageList = document.getElementById('messageList');
        var listStatus = document.getElementById('listStatus');
        var imageInput = document.getElementById('imageInput');
        var imagePreview = document.getElementById('imagePreview');
        var previewImage = document.getElementById('previewImage');
        var previewMeta = document.getElementById('previewMeta');
        var clearImageButton = document.getElementById('clearImageButton');
        var previewObjectUrl = '';
        var maxImageBytes = 5 * 1024 * 1024;
        var maxSourceImageBytes = 20 * 1024 * 1024;
        var imageCompressionTargetBytes = 1200 * 1024;
        var imageCompressionMaxSide = 1600;
        var defaultMessageLimit = <?php echo $initialMessageLimit; ?>;
        var currentMessageLimit = defaultMessageLimit;
        var hasMoreMessages = <?php echo $initialHasMore ? 'true' : 'false'; ?>;
        var initialMessages = <?php echo $initialMessagesJson; ?>;
        var initialLoadFailed = <?php echo $initialLoadFailed ? 'true' : 'false'; ?>;
        var preparedImageFile = null;
        var imageProcessingPromise = Promise.resolve();
        var imageSelectionToken = 0;

        function logVisit() {
            if (navigator.sendBeacon) {
                var ok = navigator.sendBeacon('log.php', new Blob([], { type: 'text/plain;charset=UTF-8' }));
                if (ok) {
                    return;
                }
            }

            fetch('log.php', {
                method: 'POST',
                keepalive: true
            }).catch(function() {});
        }

        function scheduleVisitLog() {
            function queueLog() {
                window.setTimeout(logVisit, 1500);
            }

            if (document.readyState === 'complete') {
                if (window.requestIdleCallback) {
                    window.requestIdleCallback(queueLog, { timeout: 2000 });
                } else {
                    queueLog();
                }
                return;
            }

            window.addEventListener('load', function() {
                if (window.requestIdleCallback) {
                    window.requestIdleCallback(queueLog, { timeout: 2000 });
                } else {
                    queueLog();
                }
            }, { once: true });
        }

        function setStatus(text, isError) {
            statusText.textContent = text || '';
            statusText.className = 'status' + (isError ? ' error' : '');
        }

        function setListStatus(text, isError) {
            listStatus.textContent = text || '';
            listStatus.className = 'list-status' + (isError ? ' error' : '');
        }

        function setCaptcha(question) {
            if (question) {
                captchaQuestion.textContent = question;
            }
            var captchaInput = form.elements.captcha;
            captchaInput.value = '';
            captchaInput.focus();
        }

        function revokePreviewUrl() {
            if (previewObjectUrl) {
                URL.revokeObjectURL(previewObjectUrl);
                previewObjectUrl = '';
            }
        }

        function sleep(ms) {
            return new Promise(function(resolve) {
                window.setTimeout(resolve, ms);
            });
        }

        function formatFileSize(bytes) {
            if (bytes >= 1024 * 1024) {
                return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
            }

            return Math.max(1, Math.round(bytes / 1024)) + ' KB';
        }

        function clearImageSelection() {
            imageInput.value = '';
            preparedImageFile = null;
            revokePreviewUrl();
            imagePreview.className = 'image-preview';
            previewImage.removeAttribute('src');
            previewMeta.textContent = '';
            clearImageButton.hidden = true;
        }

        function buildCompressedFileName(name, extension) {
            var baseName = name.replace(/\.[^.]+$/, '');
            return (baseName || 'guestbook-image') + '-optimized.' + extension;
        }

        function createPreparedUpload(blob, fileName) {
            try {
                return new File([blob], fileName, {
                    type: blob.type || 'application/octet-stream',
                    lastModified: Date.now()
                });
            } catch (error) {
                blob.name = fileName;
                blob.lastModified = Date.now();
                return blob;
            }
        }

        function loadImageElement(file) {
            return new Promise(function(resolve, reject) {
                var objectUrl = URL.createObjectURL(file);
                var image = new Image();

                image.onload = function() {
                    URL.revokeObjectURL(objectUrl);
                    resolve(image);
                };

                image.onerror = function() {
                    URL.revokeObjectURL(objectUrl);
                    reject(new Error('图片读取失败，请换一张图重试。'));
                };

                image.src = objectUrl;
            });
        }

        function fitImageDimensions(width, height, maxSide) {
            if (width <= maxSide && height <= maxSide) {
                return { width: width, height: height };
            }

            var scale = maxSide / Math.max(width, height);
            return {
                width: Math.max(1, Math.round(width * scale)),
                height: Math.max(1, Math.round(height * scale))
            };
        }

        function canvasToBlob(canvas, type, quality) {
            return new Promise(function(resolve) {
                canvas.toBlob(resolve, type, quality);
            });
        }

        async function prepareImageFile(file) {
            if (!file) {
                return { file: null, changed: false, originalSize: 0 };
            }

            if (file.size > maxSourceImageBytes) {
                throw new Error('原图不能超过 20MB，请换一张更小的图。');
            }

            if (file.type === 'image/gif') {
                if (file.size > maxImageBytes) {
                    throw new Error('GIF 不能超过 5MB。');
                }

                return { file: file, changed: false, originalSize: file.size };
            }

            if (!/^image\//.test(file.type)) {
                throw new Error('只能上传 JPG、PNG、GIF 或 WebP 图片。');
            }

            var image = await loadImageElement(file);
            var width = image.naturalWidth || image.width;
            var height = image.naturalHeight || image.height;
            var targetSize = fitImageDimensions(width, height, imageCompressionMaxSide);
            var needsResize = targetSize.width !== width || targetSize.height !== height;
            var needsCompression = file.size > imageCompressionTargetBytes || needsResize;

            if (!needsCompression) {
                if (file.size > maxImageBytes) {
                    throw new Error('图片不能超过 5MB。');
                }

                return { file: file, changed: false, originalSize: file.size };
            }

            var canvas = document.createElement('canvas');
            canvas.width = targetSize.width;
            canvas.height = targetSize.height;

            var context = canvas.getContext('2d');
            if (!context) {
                throw new Error('当前浏览器不支持图片处理，请换一张图重试。');
            }

            context.drawImage(image, 0, 0, targetSize.width, targetSize.height);

            var variants = [
                { type: 'image/webp', extension: 'webp' },
                { type: 'image/jpeg', extension: 'jpg' }
            ];
            var qualities = [0.86, 0.78, 0.7, 0.62];
            var bestBlob = null;
            var bestExtension = 'jpg';

            for (var i = 0; i < variants.length; i += 1) {
                for (var j = 0; j < qualities.length; j += 1) {
                    var blob = await canvasToBlob(canvas, variants[i].type, qualities[j]);

                    if (!blob || !blob.size) {
                        continue;
                    }

                    if (!bestBlob || blob.size < bestBlob.size) {
                        bestBlob = blob;
                        bestExtension = variants[i].extension;
                    }

                    if (blob.size <= imageCompressionTargetBytes) {
                        bestBlob = blob;
                        bestExtension = variants[i].extension;
                        break;
                    }
                }

                if (bestBlob && bestBlob.size <= imageCompressionTargetBytes) {
                    break;
                }
            }

            if (!bestBlob) {
                throw new Error('图片处理失败，请换一张图重试。');
            }

            if (bestBlob.size >= file.size && file.size <= maxImageBytes) {
                return { file: file, changed: false, originalSize: file.size };
            }

            if (bestBlob.size > maxImageBytes) {
                throw new Error('图片压缩后仍超过 5MB，请换一张更小的图。');
            }

            var optimizedFile = createPreparedUpload(bestBlob, buildCompressedFileName(file.name, bestExtension));

            return {
                file: optimizedFile,
                changed: true,
                originalSize: file.size
            };
        }

        async function updateImagePreview() {
            var token = ++imageSelectionToken;
            var file = imageInput.files && imageInput.files[0] ? imageInput.files[0] : null;

            revokePreviewUrl();
            preparedImageFile = null;

            if (!file) {
                imagePreview.className = 'image-preview';
                previewImage.removeAttribute('src');
                previewMeta.textContent = '';
                clearImageButton.hidden = true;
                return;
            }

            imagePreview.className = 'image-preview is-visible';
            previewImage.removeAttribute('src');
            previewMeta.textContent = '正在处理图片...';
            clearImageButton.hidden = false;
            setStatus('正在处理图片...', false);

            try {
                var result = await prepareImageFile(file);
                if (token !== imageSelectionToken) {
                    return;
                }

                preparedImageFile = result.file;

                if (!preparedImageFile) {
                    clearImageSelection();
                    return;
                }

                previewObjectUrl = URL.createObjectURL(preparedImageFile);
                previewImage.src = previewObjectUrl;
                previewImage.decoding = 'async';
                previewMeta.textContent = file.name + ' | 原图 ' + formatFileSize(result.originalSize);

                if (result.changed) {
                    previewMeta.textContent += ' | 上传 ' + formatFileSize(preparedImageFile.size);
                    setStatus('图片会先在本地压缩，再上传。', false);
                } else {
                    setStatus('', false);
                }
            } catch (error) {
                if (token !== imageSelectionToken) {
                    return;
                }

                clearImageSelection();
                setStatus(error.message || '图片处理失败，请换一张图重试。', true);
                return;
            }
        }

        function createImageMedia(message) {
            var media = document.createElement('div');
            media.className = 'message-media';

            var loadLink = document.createElement('a');
            loadLink.className = 'image-load-link';
            loadLink.href = message.image_url;
            loadLink.target = '_blank';
            loadLink.rel = 'noopener noreferrer';
            loadLink.textContent = message.image_size_text ? ('加载配图（约 ' + message.image_size_text + '）') : '加载配图';

            var hint = document.createElement('div');
            hint.className = 'message-image-hint';
            hint.textContent = '为了照顾手机端速度与流量，图片默认按需加载。';

            var imageWrap = document.createElement('div');
            imageWrap.className = 'message-image-wrap';

            loadLink.addEventListener('click', function(event) {
                if (loadLink.dataset.loaded === '1') {
                    return;
                }

                if (loadLink.dataset.loading === '1') {
                    event.preventDefault();
                    return;
                }

                event.preventDefault();
                loadLink.dataset.loading = '1';
                loadLink.className = 'image-load-link is-loading';
                loadLink.textContent = '正在加载配图...';

                var imageLink = document.createElement('a');
                imageLink.className = 'message-image-link';
                imageLink.href = message.image_url;
                imageLink.target = '_blank';
                imageLink.rel = 'noopener noreferrer';

                var image = document.createElement('img');
                image.className = 'message-image';
                image.alt = (message.nickname || '访客') + ' 上传的图片';
                image.loading = 'lazy';
                image.decoding = 'async';
                image.src = message.image_url;

                image.onerror = function() {
                    loadLink.dataset.loading = '';
                    loadLink.className = 'image-load-link';
                    loadLink.textContent = '配图加载失败，点此重试';
                    imageWrap.innerHTML = '';
                };

                image.onload = function() {
                    loadLink.dataset.loading = '';
                    loadLink.dataset.loaded = '1';
                    loadLink.className = 'image-load-link';
                    loadLink.textContent = '查看原图';
                };

                imageLink.appendChild(image);
                imageWrap.innerHTML = '';
                imageWrap.appendChild(imageLink);
            });

            media.appendChild(loadLink);
            media.appendChild(hint);
            media.appendChild(imageWrap);

            return media;
        }

        function createMessageCard(message) {
            var card = document.createElement('article');
            card.className = 'message-card';

            var top = document.createElement('div');
            top.className = 'message-top';

            var name = document.createElement('div');
            name.className = 'message-name';
            name.textContent = message.nickname;

            var time = document.createElement('div');
            time.className = 'message-time';
            time.textContent = message.created_at_text;

            top.appendChild(name);
            top.appendChild(time);

            var content = document.createElement('p');
            content.className = 'message-content';
            content.textContent = message.content;

            card.appendChild(top);
            card.appendChild(content);

            if (message.image_url) {
                card.appendChild(createImageMedia(message));
            }

            if (message.contact) {
                var contact = document.createElement('div');
                contact.className = 'message-contact';
                contact.textContent = '联系方式：' + message.contact;
                card.appendChild(contact);
            }

            return card;
        }

        function renderMessages(messages) {
            messageList.innerHTML = '';

            if (!messages || !messages.length) {
                var empty = document.createElement('div');
                empty.className = 'empty';
                empty.textContent = '还没有公开留言，来写第一条吧。';
                messageList.appendChild(empty);
                return;
            }

            messages.forEach(function(message) {
                messageList.appendChild(createMessageCard(message));
            });
        }

        function updateListControls(isLoading) {
            refreshButton.disabled = !!isLoading;
            loadMoreButton.disabled = !!isLoading;
            loadMoreButton.hidden = !hasMoreMessages;
        }

        async function fetchMessages(limit) {
            var lastError = null;

            for (var attempt = 1; attempt <= 2; attempt += 1) {
                try {
                    var response = await fetch('api/message_list.php?limit=' + encodeURIComponent(limit), { cache: 'no-store' });
                    var data = await response.json();

                    if (!response.ok || !data.ok) {
                        throw new Error(data.error || '留言加载失败');
                    }

                    return data;
                } catch (error) {
                    lastError = error;

                    if (attempt < 2) {
                        await sleep(450 * attempt);
                    }
                }
            }

            throw lastError || new Error('留言加载失败');
        }

        async function loadMessages(limit) {
            updateListControls(true);
            setListStatus('正在同步最新留言...', false);

            try {
                var data = await fetchMessages(limit);
                currentMessageLimit = limit;
                hasMoreMessages = !!data.has_more;
                renderMessages(data.messages);
                setListStatus('', false);
            } catch (error) {
                setListStatus(error.message || '留言读取失败，请稍后刷新重试。', true);
            } finally {
                updateListControls(false);
            }
        }

        form.addEventListener('submit', async function(event) {
            event.preventDefault();
            submitButton.disabled = true;
            setStatus('正在写入留言...', false);

            try {
                await imageProcessingPromise;

                var payload = new FormData(form);

                if (preparedImageFile) {
                    payload.set('image', preparedImageFile, preparedImageFile.name);
                } else {
                    payload.delete('image');
                }

                var response = await fetch('api/message_add.php', {
                    method: 'POST',
                    body: payload
                });
                var data = await response.json();

                if (data.captcha_question) {
                    setCaptcha(data.captcha_question);
                }

                if (!response.ok || !data.ok) {
                    throw new Error(data.error || '提交失败');
                }

                form.reset();
                preparedImageFile = null;
                updateImagePreview();
                setStatus('留言已写下。', false);
                await loadMessages(currentMessageLimit);
            } catch (error) {
                setStatus(error.message || '提交失败，请稍后再试。', true);
            } finally {
                submitButton.disabled = false;
            }
        });

        imageInput.addEventListener('change', function() {
            imageProcessingPromise = updateImagePreview();
        });

        clearImageButton.addEventListener('click', function() {
            imageSelectionToken += 1;
            clearImageSelection();
            setStatus('', false);
        });

        refreshButton.addEventListener('click', function() {
            loadMessages(currentMessageLimit);
        });

        loadMoreButton.addEventListener('click', function() {
            loadMessages(currentMessageLimit + defaultMessageLimit);
        });

        if (initialLoadFailed) {
            loadMessages(defaultMessageLimit);
        } else {
            renderMessages(initialMessages);
            updateListControls(false);
        }

        scheduleVisitLog();
    </script>
</body>
</html>
