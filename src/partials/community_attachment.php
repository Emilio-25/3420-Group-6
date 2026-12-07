<?php
$type = communityUploadType($post['FilePath']);
$attachmentUrl = 'community_media.php?id=' . (int) $post['MediaID'];
?>
<?php if ($type && str_starts_with($type, 'image/')): ?>
    <a href="<?= e($attachmentUrl) ?>" class="community-attachment"><img src="<?= e($attachmentUrl) ?>" alt="Screenshot shared by <?= e($post['Username']) ?>" loading="lazy"></a>
<?php elseif ($type): ?>
    <video class="community-attachment" src="<?= e($attachmentUrl) ?>" controls playsinline preload="metadata" aria-label="Clip shared by <?= e($post['Username']) ?>"></video>
<?php elseif ($post['FilePath'] !== ''): ?>
    <p class="community-legacy">Attachment: <?= e($post['FilePath']) ?></p>
<?php endif; ?>
