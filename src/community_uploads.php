<?php

const COMMUNITY_UPLOAD_LIMIT = 20 * 1024 * 1024;
const COMMUNITY_MEDIA_TYPES = [
    'jpg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'gif' => 'image/gif',
    'mp4' => 'video/mp4',
    'webm' => 'video/webm',
];

function communityUploadDirectory(): string
{
    return getenv('STATTRAX_UPLOAD_DIR') ?: dirname(__DIR__) . '/storage/community';
}

function communityUploadType(string $name): ?string
{
    if (!preg_match('/\A[a-f0-9]{32}\.([a-z0-9]+)\z/', $name, $parts)) {
        return null;
    }
    return COMMUNITY_MEDIA_TYPES[$parts[1]] ?? null;
}

function communitySaveUpload(?array $upload): string
{
    if ($upload === null || $upload['error'] === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if (in_array($upload['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        || $upload['size'] > COMMUNITY_UPLOAD_LIMIT) {
        throw new DomainException('Choose a file under the server upload limit.');
    }
    if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
        throw new DomainException('The upload failed. Please try again.');
    }
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    $extension = array_search($type, COMMUNITY_MEDIA_TYPES, true);
    if ($extension === false) {
        throw new DomainException('Choose a JPEG, PNG, WebP, GIF, MP4, or WebM file.');
    }
    $directory = communityUploadDirectory();
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the community upload directory.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file($upload['tmp_name'], $directory . '/' . $name)) {
        throw new RuntimeException('Could not store the community upload.');
    }
    return $name;
}

function communityDeleteUpload(string $name): void
{
    if (communityUploadType($name) !== null) {
        $path = communityUploadDirectory() . '/' . $name;
        if (is_file($path) && !@unlink($path)) {
            error_log('Could not remove community upload: ' . $name);
        }
    }
}
