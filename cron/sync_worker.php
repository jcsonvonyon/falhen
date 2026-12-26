<?php
/**
 * cron/sync_worker.php
 * Falhen Productions — Headless Cloudinary Background Synchronization Worker
 * Security: CLI-only (or internal PHP include via FALHEN_INTERNAL_WORKER constant).
 */

@ignore_user_abort(true);
@set_time_limit(900);
ini_set('memory_limit', '512M');

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/cloudinary.php';
require_once __DIR__ . '/../includes/cloudinary_helper.php';

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$isCli = (PHP_SAPI === 'cli');
$isInternal = defined('FALHEN_INTERNAL_WORKER') && FALHEN_INTERNAL_WORKER === true;

if (!$isCli && !$isInternal) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Forbidden: CLI execution only.\n");
}

if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

$jobId = $isCli
    ? trim((string) ($argv[1] ?? ''))
    : trim((string) ($GLOBALS['FALHEN_INTERNAL_JOB_ID'] ?? ''));

// Strict job ID format validation (prevents injection / XSS)
if ($jobId !== '' && !preg_match('/^sync_[a-f0-9]{10}$/', $jobId)) {
    exit("Invalid Job ID format.\n");
}

$jobsFile = __DIR__ . '/../config/cloudinary_sync_jobs.json';
if (!file_exists($jobsFile)) {
    exit("No active sync jobs found.\n");
}

$updateJobAtomic = function (string $targetJobId, callable $mutator) use ($jobsFile): ?array {
    $fp = @fopen($jobsFile, 'c+');
    if (!$fp) return null;
    @flock($fp, LOCK_EX);
    @rewind($fp);
    $allJobs = @json_decode((string)stream_get_contents($fp), true);
    if (!is_array($allJobs)) $allJobs = [];
    if (empty($allJobs[$targetJobId])) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
        return null;
    }
    $mutator($allJobs[$targetJobId]);
    @ftruncate($fp, 0);
    @rewind($fp);
    @fwrite($fp, json_encode($allJobs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    @fflush($fp);
    @flock($fp, LOCK_UN);
    @fclose($fp);
    return $allJobs[$targetJobId];
};

$jobs = @json_decode(file_get_contents($jobsFile), true) ?: [];
if ($jobId === '') {
    foreach ($jobs as $id => $j) {
        if (($j['status'] ?? '') === 'queued' || ($j['status'] ?? '') === 'processing') {
            $jobId = $id;
            break;
        }
    }
}

if ($jobId === '' || empty($jobs[$jobId])) {
    exit("Sync job not found or already completed.\n");
}

$job = $updateJobAtomic($jobId, function (&$j) {
    $j['status'] = 'processing';
    $j['updated_at'] = date('c');
});
if (!$job) {
    exit("Sync job could not be locked.\n");
}

$slug = $job['slug'] ?? 'gallery';
$albumId = (int) ($job['album_id'] ?? 0);
$driveFolderId = trim((string)($job['drive_folder_id'] ?? ''));
$forceRefresh = !empty($job['force_refresh']);
$photos = $job['photos'] ?? [];
$total = count($photos);
$syncedPhotos = $job['synced_photos'] ?? [];
$processed = count($syncedPhotos);

echo "[" . date('Y-m-d H:i:s') . "] Background Sync Worker started for Job [{$jobId}] (Folder: " . ($driveFolderId ?: 'direct') . ") — Total: {$total}\n";

foreach (array_slice($photos, $processed) as $rawPhoto) {
    $currIdx = $processed + 1;
    $syncRes = syncSinglePhotoToCloudinary($rawPhoto, $slug, $currIdx, $driveFolderId, $forceRefresh);
    $syncedPhotos[] = (!empty($syncRes['success']) && !empty($syncRes['url'])) ? $syncRes['url'] : $rawPhoto;

    $processed++;
    $pct = ($total > 0) ? min(100, round(($processed / $total) * 100)) : 100;

    if ($processed % 4 === 0 || $processed === $total) {
        $updateJobAtomic($jobId, function (&$j) use ($processed, $pct, $syncedPhotos) {
            $j['processed'] = $processed;
            $j['percent'] = $pct;
            $j['synced_photos'] = $syncedPhotos;
            $j['updated_at'] = date('c');
        });
        echo "Progress: {$processed}/{$total} ({$pct}%)\n";
    }

    usleep(80000);
}

$updateJobAtomic($jobId, function (&$j) use ($processed, $syncedPhotos) {
    $j['status'] = 'completed';
    $j['processed'] = $processed;
    $j['percent'] = 100;
    $j['synced_photos'] = $syncedPhotos;
    $j['completed_at'] = date('c');
    $j['updated_at'] = date('c');
});

if ($albumId > 0 && !empty($syncedPhotos)) {
    $settings = getSiteSettings();
    $portfolioItems = $settings['portfolio_items'] ?? [];
    $updated = false;

    foreach ($portfolioItems as &$pItem) {
        if ((int) ($pItem['id'] ?? 0) === $albumId) {
            $pItem['gallery_photos'] = array_values(array_unique($syncedPhotos));
            if (empty($pItem['image']) && !empty($pItem['gallery_photos'][0])) {
                $pItem['image'] = $pItem['gallery_photos'][0];
            }
            $pItem['photosCount'] = count($pItem['gallery_photos']);
            $updated = true;
            break;
        }
    }
    unset($pItem);

    if ($updated) {
        saveSiteSettings(['portfolio_items' => $portfolioItems]);
        // Invalidate any stale ZIP archive cache for this album (local disk + Cloudflare R2)
        $archiveDir = __DIR__ . '/../storage/archives';
        if (is_dir($archiveDir)) {
            foreach (glob($archiveDir . '/falhen_gallery_album_' . $albumId . '_*.zip') ?: [] as $zf) {
                @unlink($zf);
            }
        }
        if (function_exists('r2PrunePrefixExcept') && function_exists('isR2Configured') && isR2Configured()) {
            r2PrunePrefixExcept('falhen/client-archives/album-' . $albumId . '/', '');
        }
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Background Sync Worker completed Job [{$jobId}].\n";
