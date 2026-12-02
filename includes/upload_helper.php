<?php
/**
 * Image Upload Helper for Store & Product Photos
 */

function handleImageUpload(array $file, string $subDir, ?string &$error = null): ?string {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload failed with error code ' . (int)$file['error'] . '.';
        return null;
    }

    $maxBytes = 5 * 1024 * 1024; // 5 MB
    if ($file['size'] > $maxBytes) {
        $error = 'Image must be smaller than 5 MB.';
        return null;
    }

    $imgInfo = @getimagesize($file['tmp_name']);
    if ($imgInfo === false) {
        $error = 'Uploaded file is not a valid image.';
        return null;
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    $mime = $imgInfo['mime'] ?? '';
    if (!isset($allowedMime[$mime])) {
        $error = 'Only JPG, PNG, WebP, and GIF images are allowed.';
        return null;
    }

    $ext = $allowedMime[$mime];
    $safeDir = trim($subDir, '/\\');
    $targetDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $safeDir;

    if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true)) {
        $error = 'Could not create upload directory.';
        return null;
    }

    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        $error = 'Failed to save uploaded image.';
        return null;
    }

    return 'uploads/' . $safeDir . '/' . $filename;
}

function deleteLocalUpload(?string $relativePath): void {
    if (!$relativePath || preg_match('#^https?://#i', $relativePath)) {
        return;
    }
    if (strpos($relativePath, 'uploads/') !== 0) {
        return;
    }
    $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function handleVideoUpload(array $file, string $subDir, ?string &$error = null): ?string {
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Video upload failed with error code ' . (int)$file['error'] . '.';
        return null;
    }

    $maxBytes = 25 * 1024 * 1024; // 25 MB
    if ($file['size'] > $maxBytes) {
        $error = 'Video must be smaller than 25 MB.';
        return null;
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowedExt = ['mp4', 'webm', 'ogg'];
    if (!in_array($ext, $allowedExt, true)) {
        $error = 'Only MP4, WebM, and OGG videos are allowed.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMime = ['video/mp4', 'video/webm', 'video/ogg', 'application/octet-stream'];
    if (!in_array($mime, $allowedMime, true)) {
        $error = 'Uploaded file is not a valid video.';
        return null;
    }

    $safeDir = trim($subDir, '/\\');
    $targetDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $safeDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0775, true)) {
        $error = 'Could not create video upload directory.';
        return null;
    }

    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    $destPath = $targetDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        $error = 'Failed to save uploaded video.';
        return null;
    }

    return 'uploads/' . $safeDir . '/' . $filename;
}

function handleMultiImageUploads(array $files, string $subDir, array &$errors = []): array {
    $saved = [];
    if (empty($files['name']) || !is_array($files['name'])) {
        return $saved;
    }

    $count = count($files['name']);
    for ($i = 0; $i < $count; $i++) {
        if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $single = [
            'name'     => $files['name'][$i],
            'type'     => $files['type'][$i] ?? '',
            'tmp_name' => $files['tmp_name'][$i] ?? '',
            'error'    => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $files['size'][$i] ?? 0,
        ];
        $err = null;
        $path = handleImageUpload($single, $subDir, $err);
        if ($err) {
            $errors[] = $single['name'] . ': ' . $err;
        } elseif ($path) {
            $saved[] = $path;
        }
    }
    return $saved;
}
