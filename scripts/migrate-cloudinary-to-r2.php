<?php
/**
 * scripts/migrate-cloudinary-to-r2.php
 * Zero-Downtime Folder-Aware Media Migration CLI: Cloudinary -> Cloudflare R2
 *
 * Usage:
 *   php scripts/migrate-cloudinary-to-r2.php --dry-run
 *   php scripts/migrate-cloudinary-to-r2.php --dry-run --folder=king-david-grad-shoot
 *   php scripts/migrate-cloudinary-to-r2.php --execute
 *   php scripts/migrate-cloudinary-to-r2.php --execute --folder=king-david-grad-shoot --concurrency=5
 *   php scripts/migrate-cloudinary-to-r2.php --rollback=storage/migrations/r2_migration_rollback_YYYYMMDD_HHMMSS.json
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Forbidden: CLI execution only.\n");
}

@set_time_limit(0);
@ini_set('memory_limit', '512M');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/cloudinary_helper.php';
require_once __DIR__ . '/../includes/r2_helper.php';

// ---------------- CLI ARGUMENT PARSER ----------------
$isExecute = false;
$folderFilter = '';
$limit = 0;
$concurrency = 5;
$skipAdminApi = false;
$includeAllSiteMedia = false;
$rollbackFile = '';

foreach (array_slice($argv ?? [], 1) as $arg) {
    if ($arg === '--execute') {
        $isExecute = true;
    } elseif ($arg === '--dry-run') {
        $isExecute = false;
    } elseif ($arg === '--skip-admin-api') {
        $skipAdminApi = true;
    } elseif ($arg === '--include-all-site-media') {
        $includeAllSiteMedia = true;
    } elseif (preg_match('/^--folder=(.+)$/', $arg, $m)) {
        $folderFilter = trim($m[1]);
    } elseif (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $limit = max(0, (int) $m[1]);
    } elseif (preg_match('/^--concurrency=(\d+)$/', $arg, $m)) {
        $concurrency = max(1, min(10, (int) $m[1]));
    } elseif (preg_match('/^--rollback=(.+)$/', $arg, $m)) {
        $rollbackFile = trim($m[1]);
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Falhen Zero-Downtime Cloudinary -> Cloudflare R2 Migration Tool\n";
        echo "Flags:\n";
        echo "  --dry-run                  Preview folder | old_cloudinary_url -> new_r2_key (DEFAULT)\n";
        echo "  --execute                  Transfer original assets to R2, HEAD-verify, save rollback files & update DB\n";
        echo "  --folder=<substring>       Filter to a specific client folder slug/prefix\n";
        echo "  --limit=<N>                Max unique assets to process in this run\n";
        echo "  --concurrency=<1..10>      Parallel transfer limit (default: 5)\n";
        echo "  --skip-admin-api           Skip scanning Cloudinary Admin API for unindexed folder assets\n";
        echo "  --include-all-site-media   Also include non-client-gallery portfolio assets\n";
        echo "  --rollback=<manifest.json> Revert DB & sync-map URLs back to Cloudinary using saved rollback JSON\n";
        exit(0);
    }
}

// ---------------- ROLLBACK HANDLER ----------------
if ($rollbackFile !== '') {
    $resolvedPath = is_file($rollbackFile) ? $rollbackFile : (dirname(__DIR__) . '/' . ltrim($rollbackFile, '/'));
    if (!is_file($resolvedPath)) {
        fwrite(STDERR, "[ERROR] Rollback file not found: {$rollbackFile}\n");
        exit(1);
    }
    $manifest = json_decode((string) file_get_contents($resolvedPath), true);
    $mappings = $manifest['url_replacements'] ?? [];
    if (!is_array($mappings) || empty($mappings)) {
        fwrite(STDERR, "[ERROR] Rollback file contains no url_replacements.\n");
        exit(1);
    }
    // Invert old_url -> new_url into new_url -> old_url
    $reverseMap = [];
    foreach ($mappings as $oldU => $newU) {
        if ($oldU !== '' && $newU !== '') {
            $reverseMap[(string) $newU] = (string) $oldU;
        }
    }

    $settings = getSiteSettings(true);
    $portfolio = $settings['portfolio_items'] ?? [];
    $revertedRefs = 0;

    foreach ($portfolio as &$alb) {
        foreach (['image', 'cover'] as $singleField) {
            $cur = trim((string) ($alb[$singleField] ?? ''));
            if ($cur !== '' && isset($reverseMap[$cur])) {
                $alb[$singleField] = $reverseMap[$cur];
                $revertedRefs++;
            }
        }
        foreach (['gallery_photos', 'photos'] as $arrField) {
            if (!empty($alb[$arrField]) && is_array($alb[$arrField])) {
                foreach ($alb[$arrField] as &$pUrl) {
                    $trimmed = trim((string) $pUrl);
                    if ($trimmed !== '' && isset($reverseMap[$trimmed])) {
                        $pUrl = $reverseMap[$trimmed];
                        $revertedRefs++;
                    }
                }
                unset($pUrl);
            }
        }
    }
    unset($alb);

    saveSiteSettings(['portfolio_items' => $portfolio]);

    updateCloudinarySyncMapAtomic(function (&$map) use ($reverseMap) {
        $revertEntry = static function (&$entry) use ($reverseMap) {
            if (!is_array($entry)) {
                return;
            }
            $cur = (string) ($entry['cloudinary_url'] ?? '');
            if (!empty($entry['legacy_cloudinary_url'])) {
                $entry['cloudinary_url'] = $entry['legacy_cloudinary_url'];
                unset($entry['r2_url'], $entry['r2_key']);
                $entry['storage_provider'] = 'cloudinary';
            } elseif ($cur !== '' && isset($reverseMap[$cur])) {
                $entry['cloudinary_url'] = $reverseMap[$cur];
                unset($entry['r2_url'], $entry['r2_key']);
                $entry['storage_provider'] = 'cloudinary';
            }
        };
        if (!empty($map['by_folder']) && is_array($map['by_folder'])) {
            foreach ($map['by_folder'] as &$bucket) {
                if (is_array($bucket)) {
                    foreach ($bucket as &$e) {
                        $revertEntry($e);
                    }
                    unset($e);
                }
            }
            unset($bucket);
        }
        if (!empty($map['by_gdrive_id']) && is_array($map['by_gdrive_id'])) {
            foreach ($map['by_gdrive_id'] as &$e) {
                $revertEntry($e);
            }
            unset($e);
        }
        foreach ($map as $k => &$e) {
            if ($k === 'by_folder' || $k === 'by_gdrive_id') {
                continue;
            }
            $revertEntry($e);
        }
        unset($e);
    });

    echo "[ROLLBACK COMPLETE] Reverted {$revertedRefs} gallery URL reference(s) back to Cloudinary.\n";
    exit(0);
}

// ---------------- DISCOVERY: DB + SYNC MAP + CLOUDINARY ADMIN API ----------------
echo "========================================================================\n";
echo " FALHEN ZERO-DOWNTIME CLOUDINARY -> CLOUDFLARE R2 MIGRATION\n";
echo " Mode:        " . ($isExecute ? "LIVE EXECUTE (--execute)" : "DRY RUN (--dry-run, no writes)") . "\n";
echo " Concurrency: {$concurrency}\n";
if ($folderFilter !== '') {
    echo " Filter:      {$folderFilter}\n";
}
echo "========================================================================\n\n";

$settings = getSiteSettings(true);
$portfolioItems = is_array($settings['portfolio_items'] ?? null) ? $settings['portfolio_items'] : [];
$syncMap = readCloudinarySyncMap();

// Map r2_key => asset descriptor
$assetsByR2Key = [];
$alreadyR2Count = 0;

$registerCandidateUrl = static function (
    string $rawUrl,
    string $sourceKind,
    int $albumId = 0,
    string $albumSlug = '',
    string $field = ''
) use (&$assetsByR2Key, &$alreadyR2Count, $folderFilter) {
    $u = trim($rawUrl);
    if ($u === '') {
        return;
    }
    if (isR2Url($u)) {
        $alreadyR2Count++;
        return;
    }
    if (!isCloudinaryUrl($u)) {
        return;
    }
    if (function_exists('isPollutedLegacyCloudinaryUrl') && isPollutedLegacyCloudinaryUrl($u)) {
        return;
    }

    $fallbackFolder = $albumSlug !== '' ? ('falhen/client-galleries/' . $albumSlug) : 'falhen/client-galleries/misc';
    $parsed = parseCloudinaryAssetForR2($u, $fallbackFolder);
    if (empty($parsed['valid']) || $parsed['r2_key'] === '') {
        return;
    }

    if ($folderFilter !== '' && stripos($parsed['client_folder'], $folderFilter) === false && stripos($parsed['r2_key'], $folderFilter) === false) {
        return;
    }

    $r2Key = $parsed['r2_key'];
    if (!isset($assetsByR2Key[$r2Key])) {
        $assetsByR2Key[$r2Key] = [
            'r2_key'        => $r2Key,
            'client_folder' => $parsed['client_folder'],
            'filename'      => $parsed['filename'],
            'master_url'    => $parsed['master_url'],
            'public_id'     => $parsed['public_id'],
            'ext'           => $parsed['ext'],
            'raw_urls'      => [],
            'sources'       => [],
            'album_ids'     => [],
            'fields'        => [],
        ];
    }
    $assetsByR2Key[$r2Key]['raw_urls'][$u] = true;
    $assetsByR2Key[$r2Key]['raw_urls'][$parsed['master_url']] = true;
    $assetsByR2Key[$r2Key]['sources'][$sourceKind] = true;
    if ($albumId > 0) {
        $assetsByR2Key[$r2Key]['album_ids'][$albumId] = true;
    }
    if ($field !== '') {
        $assetsByR2Key[$r2Key]['fields'][$field] = true;
    }
};

// 1. Scan DB site_settings -> portfolio_items
foreach ($portfolioItems as $alb) {
    $mediaType = $alb['media_type'] ?? 'photo';
    if (!$includeAllSiteMedia && $mediaType !== 'photo') {
        continue;
    }
    $aid = (int) ($alb['id'] ?? 0);
    $aSlug = trim((string) ($alb['slug'] ?? generateSlug($alb['title'] ?? '')));

    foreach (['image', 'cover'] as $f) {
        if (!empty($alb[$f]) && is_string($alb[$f])) {
            $registerCandidateUrl($alb[$f], 'db:site_settings.portfolio_items', $aid, $aSlug, $f);
        }
    }
    foreach (['gallery_photos', 'photos'] as $af) {
        if (!empty($alb[$af]) && is_array($alb[$af])) {
            foreach ($alb[$af] as $pUrl) {
                if (is_string($pUrl)) {
                    $registerCandidateUrl($pUrl, 'db:site_settings.portfolio_items', $aid, $aSlug, $af);
                }
            }
        }
    }
}

// 2. Scan config/cloudinary_sync_map.json
$scanSyncEntry = static function ($entry) use ($registerCandidateUrl) {
    if (!is_array($entry) || empty($entry['cloudinary_url'])) {
        return;
    }
    $registerCandidateUrl(
        (string) $entry['cloudinary_url'],
        'disk:cloudinary_sync_map',
        (int) ($entry['album_id'] ?? 0),
        (string) ($entry['slug'] ?? ''),
        'sync_map'
    );
};
if (!empty($syncMap['by_folder']) && is_array($syncMap['by_folder'])) {
    foreach ($syncMap['by_folder'] as $bucket) {
        if (is_array($bucket)) {
            foreach ($bucket as $e) {
                $scanSyncEntry($e);
            }
        }
    }
}
if (!empty($syncMap['by_gdrive_id']) && is_array($syncMap['by_gdrive_id'])) {
    foreach ($syncMap['by_gdrive_id'] as $e) {
        $scanSyncEntry($e);
    }
}
foreach ($syncMap as $k => $e) {
    if ($k === 'by_folder' || $k === 'by_gdrive_id') {
        continue;
    }
    $scanSyncEntry($e);
}

// 3. Scan Cloudinary Admin API for any unindexed assets under falhen/client-galleries/
$adminApiDiscovered = 0;
if (!$skipAdminApi && function_exists('listCloudinaryResourcesByPrefix')) {
    $prefixToScan = 'falhen/client-galleries/';
    $remoteList = listCloudinaryResourcesByPrefix($prefixToScan, 15000);
    foreach ($remoteList as $res) {
        $secUrl = trim((string) ($res['secure_url'] ?? ''));
        if ($secUrl === '') {
            continue;
        }
        $beforeCount = count($assetsByR2Key);
        $registerCandidateUrl($secUrl, 'cloudinary:admin_api', 0, '', 'unindexed_folder_asset');
        if (count($assetsByR2Key) > $beforeCount) {
            $adminApiDiscovered++;
        }
    }
}

// Sort & optionally apply --limit
ksort($assetsByR2Key);
if ($limit > 0 && count($assetsByR2Key) > $limit) {
    $assetsByR2Key = array_slice($assetsByR2Key, 0, $limit, true);
}

// Group by client_folder for structured reporting
$groupedByFolder = [];
foreach ($assetsByR2Key as $r2Key => $asset) {
    $groupedByFolder[$asset['client_folder']][] = $asset;
}
ksort($groupedByFolder);

$totalUniqueAssets = count($assetsByR2Key);
$totalFolders = count($groupedByFolder);

if ($totalUniqueAssets === 0) {
    echo "No unmigrated Cloudinary assets matched" . ($alreadyR2Count > 0 ? " ({$alreadyR2Count} URL reference(s) already on R2)" : "") . ".\n";
    exit(0);
}

// ---------------- PRINT FOLDER MAPPING (DRY-RUN & EXECUTE PREVIEW) ----------------
foreach ($groupedByFolder as $folder => $items) {
    echo "=== Folder: {$folder} (" . count($items) . " " . (count($items) === 1 ? 'asset' : 'assets') . ") ===\n";
    foreach ($items as $it) {
        echo "{$it['client_folder']} | {$it['master_url']} -> {$it['r2_key']}\n";
    }
    echo "\n";
}

echo "------------------------------------------------------------------------\n";
echo sprintf(
    "Summary: %d client folder(s) | %d unique Cloudinary asset(s) | %d unindexed via Admin API | %d already on R2\n",
    $totalFolders,
    $totalUniqueAssets,
    $adminApiDiscovered,
    $alreadyR2Count
);
echo "------------------------------------------------------------------------\n";

if (!$isExecute) {
    echo "\n[DRY-RUN COMPLETE] Zero files uploaded and zero database rows changed.\n";
    echo "Run with --execute once R2_* environment variables are configured.\n";
    exit(0);
}

// ---------------- LIVE EXECUTION (--execute) ----------------
if (!isR2Configured()) {
    fwrite(
        STDERR,
        "\n[ERROR] Missing Cloudflare R2 configuration. Ensure R2_ACCOUNT_ID, R2_ACCESS_KEY_ID,\n"
        . "R2_SECRET_ACCESS_KEY, R2_BUCKET_NAME, and R2_PUBLIC_BASE_URL are set in .env.\n"
    );
    exit(1);
}

$migrationDir = dirname(__DIR__) . '/storage/migrations';
if (!is_dir($migrationDir)) {
    @mkdir($migrationDir, 0755, true);
}
$runStamp = date('Ymd_His');
$rollbackJsonPath = "{$migrationDir}/r2_migration_rollback_{$runStamp}.json";
$rollbackCsvPath  = "{$migrationDir}/r2_migration_rollback_{$runStamp}.csv";

/**
 * Download up to $concurrency Cloudinary master files in parallel to disk, with 3-attempt retry backoff.
 */
function downloadBatchWithRetry(array $batchAssets, string $tmpDir): array
{
    $results = [];
    $pending = $batchAssets;
    $backoffMs = [0, 600, 1800];

    for ($attempt = 0; $attempt < 3 && !empty($pending); $attempt++) {
        if ($backoffMs[$attempt] > 0) {
            usleep($backoffMs[$attempt] * 1000);
        }

        $mh = curl_multi_init();
        $handles = [];
        $fps = [];
        $files = [];

        foreach ($pending as $r2Key => $asset) {
            $tmpFile = $tmpDir . '/' . md5($r2Key . '_' . $attempt) . '.' . ($asset['ext'] ?: 'jpg');
            $fp = @fopen($tmpFile, 'wb');
            if (!$fp) {
                continue;
            }
            $fps[$r2Key] = $fp;
            $files[$r2Key] = $tmpFile;

            $ch = curl_init($asset['master_url']);
            curl_setopt_array($ch, [
                CURLOPT_FILE           => $fp,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 4,
                CURLOPT_TIMEOUT        => 90,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT      => 'FalhenR2Migrator/1.0',
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$r2Key] = $ch;
        }

        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.05);
            }
        } while ($running > 0 && $status === CURLM_OK);

        $nextPending = [];
        foreach ($handles as $r2Key => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $mime = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $err  = curl_error($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
            if (isset($fps[$r2Key])) {
                @fclose($fps[$r2Key]);
            }

            $tmpFile = $files[$r2Key];
            if ($code === 200 && is_file($tmpFile) && filesize($tmpFile) > 64) {
                $results[$r2Key] = [
                    'ok'        => true,
                    'file'      => $tmpFile,
                    'mime'      => $mime,
                    'bytes'     => (int) filesize($tmpFile),
                ];
            } else {
                @unlink($tmpFile);
                $results[$r2Key] = [
                    'ok'    => false,
                    'error' => "Cloudinary HTTP {$code}" . ($err !== '' ? ": {$err}" : ''),
                ];
                $nextPending[$r2Key] = $pending[$r2Key];
            }
        }
        curl_multi_close($mh);
        $pending = $nextPending;
    }

    return $results;
}

/**
 * PutObject + HEAD verification with 3-attempt exponential backoff retry.
 */
function putAndVerifyR2WithRetry(string $r2Key, string $localFile, string $contentType): array
{
    $delaysMs = [0, 500, 1500];
    $lastError = 'Unknown R2 PUT error';

    for ($attempt = 0; $attempt < 3; $attempt++) {
        if ($delaysMs[$attempt] > 0) {
            usleep($delaysMs[$attempt] * 1000);
        }
        $put = r2SignedRequest(
            'PUT',
            $r2Key,
            [
                'content-type'  => $contentType,
                'cache-control' => 'public, max-age=31536000, immutable',
            ],
            $localFile,
            true,
            120
        );
        if (!empty($put['success'])) {
            // Mandatory HEAD check before mutating DB!
            $head = r2HeadObject($r2Key);
            if (!empty($head['exists']) && (int) $head['content_length'] > 0) {
                return [
                    'ok'             => true,
                    'bytes'          => (int) $head['content_length'],
                    'content_type'   => $head['content_type'] ?: $contentType,
                    'etag'           => $head['etag'] ?? '',
                ];
            }
            $lastError = 'R2 HEAD verification failed (HTTP ' . ($head['status'] ?? 0) . ')';
        } else {
            $lastError = $put['message'] ?? ('R2 PUT HTTP ' . ($put['status'] ?? 0));
        }
    }

    return ['ok' => false, 'error' => $lastError];
}

$tmpWorkDir = sys_get_temp_dir() . '/falhen_r2_mig_' . uniqid();
@mkdir($tmpWorkDir, 0755, true);

$uploadedCount = 0;
$skippedIdempotentCount = 0;
$failedCount = 0;
$verifiedUrlReplacements = []; // oldUrl => newR2PublicUrl
$rollbackRecords = [];

$batches = array_chunk($assetsByR2Key, $concurrency, true);
$processedSoFar = 0;

foreach ($batches as $batch) {
    $needDownload = [];

    // 1. Idempotency check: skip objects already verified in R2
    foreach ($batch as $r2Key => $asset) {
        $head = r2HeadObject($r2Key);
        if (!empty($head['exists']) && (int) $head['content_length'] > 0) {
            $processedSoFar++;
            $skippedIdempotentCount++;
            $newUrl = getR2PublicUrl($r2Key);
            foreach (array_keys($asset['raw_urls']) as $oldU) {
                $verifiedUrlReplacements[$oldU] = $newUrl;
            }
            $rollbackRecords[] = [
                'client_folder' => $asset['client_folder'],
                'album_ids'     => implode('|', array_keys($asset['album_ids'])),
                'fields'        => implode('|', array_keys($asset['fields'])),
                'old_url'       => $asset['master_url'],
                'new_url'       => $newUrl,
                'r2_key'        => $r2Key,
                'content_type'  => $head['content_type'] ?: detectMediaContentType($r2Key),
                'bytes'         => (int) $head['content_length'],
                'status'        => 'skipped_existing_verified',
                'migrated_at'   => date('c'),
            ];
            echo "[{$processedSoFar}/{$totalUniqueAssets}] [SKIP-EXISTING] {$r2Key} (HEAD 200, {$head['content_length']} bytes)\n";
        } else {
            $needDownload[$r2Key] = $asset;
        }
    }

    if (empty($needDownload)) {
        continue;
    }

    // 2. Parallel full-res download from Cloudinary (concurrency <= 5)
    $downloaded = downloadBatchWithRetry($needDownload, $tmpWorkDir);

    // 3. Upload to R2 with exact Content-Type + HEAD verification
    foreach ($needDownload as $r2Key => $asset) {
        $processedSoFar++;
        $dl = $downloaded[$r2Key] ?? ['ok' => false, 'error' => 'Download missing'];
        if (empty($dl['ok']) || empty($dl['file']) || !is_file($dl['file'])) {
            $failedCount++;
            fwrite(STDERR, "[{$processedSoFar}/{$totalUniqueAssets}] [FAIL-DOWNLOAD] {$asset['master_url']} -> {$dl['error']}\n");
            continue;
        }

        $exactMime = detectMediaContentType($dl['file'], (string) ($dl['mime'] ?? ''));
        $verifyRes = putAndVerifyR2WithRetry($r2Key, $dl['file'], $exactMime);
        @unlink($dl['file']);

        if (empty($verifyRes['ok'])) {
            $failedCount++;
            fwrite(STDERR, "[{$processedSoFar}/{$totalUniqueAssets}] [FAIL-R2] {$r2Key} -> {$verifyRes['error']}\n");
            continue;
        }

        $uploadedCount++;
        $newUrl = getR2PublicUrl($r2Key);
        foreach (array_keys($asset['raw_urls']) as $oldU) {
            $verifiedUrlReplacements[$oldU] = $newUrl;
        }
        $rollbackRecords[] = [
            'client_folder' => $asset['client_folder'],
            'album_ids'     => implode('|', array_keys($asset['album_ids'])),
            'fields'        => implode('|', array_keys($asset['fields'])),
            'old_url'       => $asset['master_url'],
            'new_url'       => $newUrl,
            'r2_key'        => $r2Key,
            'content_type'  => $verifyRes['content_type'],
            'bytes'         => $verifyRes['bytes'],
            'status'        => 'uploaded_and_verified',
            'migrated_at'   => date('c'),
        ];
        echo "[{$processedSoFar}/{$totalUniqueAssets}] [OK-VERIFIED] {$r2Key} ({$verifyRes['content_type']}, {$verifyRes['bytes']} bytes)\n";
    }
}

@rmdir($tmpWorkDir);

// 4. Write Rollback JSON & CSV Manifests BEFORE mutating the database
if (!empty($verifiedUrlReplacements)) {
    $jsonPayload = [
        'generated_at'     => date('c'),
        'r2_bucket'        => R2_BUCKET_NAME,
        'r2_public_base'   => R2_PUBLIC_BASE_URL,
        'uploaded_count'   => $uploadedCount,
        'idempotent_count' => $skippedIdempotentCount,
        'failed_count'     => $failedCount,
        'url_replacements' => $verifiedUrlReplacements,
        'records'          => $rollbackRecords,
    ];
    file_put_contents($rollbackJsonPath, json_encode($jsonPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);

    $csvFp = fopen($rollbackCsvPath, 'wb');
    if ($csvFp) {
        fputcsv($csvFp, ['client_folder', 'album_ids', 'fields', 'old_url', 'new_url', 'r2_key', 'content_type', 'bytes', 'status', 'migrated_at']);
        foreach ($rollbackRecords as $rec) {
            fputcsv($csvFp, [
                $rec['client_folder'],
                $rec['album_ids'],
                $rec['fields'],
                $rec['old_url'],
                $rec['new_url'],
                $rec['r2_key'],
                $rec['content_type'],
                $rec['bytes'],
                $rec['status'],
                $rec['migrated_at'],
            ]);
        }
        fclose($csvFp);
    }

    // 5. Mutate DB site_settings.portfolio_items ONLY for HEAD-verified R2 assets
    $freshSettings = getSiteSettings(true);
    $freshPortfolio = is_array($freshSettings['portfolio_items'] ?? null) ? $freshSettings['portfolio_items'] : [];
    $dbUrlUpdates = 0;

    $resolveVerifiedReplacement = static function (string $u) use ($verifiedUrlReplacements): ?string {
        $trimmed = trim($u);
        if ($trimmed === '') {
            return null;
        }
        if (isset($verifiedUrlReplacements[$trimmed])) {
            return $verifiedUrlReplacements[$trimmed];
        }
        if (isCloudinaryUrl($trimmed)) {
            $p = parseCloudinaryAssetForR2($trimmed);
            if (!empty($p['valid']) && isset($verifiedUrlReplacements[$p['master_url']])) {
                return $verifiedUrlReplacements[$p['master_url']];
            }
        }
        return null;
    };

    foreach ($freshPortfolio as &$alb) {
        $mediaType = $alb['media_type'] ?? 'photo';
        if (!$includeAllSiteMedia && $mediaType !== 'photo') {
            continue;
        }
        foreach (['image', 'cover'] as $sf) {
            if (!empty($alb[$sf]) && is_string($alb[$sf])) {
                $rep = $resolveVerifiedReplacement($alb[$sf]);
                if ($rep !== null && $rep !== $alb[$sf]) {
                    $alb[$sf] = $rep;
                    $dbUrlUpdates++;
                }
            }
        }
        foreach (['gallery_photos', 'photos'] as $af) {
            if (!empty($alb[$af]) && is_array($alb[$af])) {
                foreach ($alb[$af] as &$pUrl) {
                    if (is_string($pUrl)) {
                        $rep = $resolveVerifiedReplacement($pUrl);
                        if ($rep !== null && $rep !== $pUrl) {
                            $pUrl = $rep;
                            $dbUrlUpdates++;
                        }
                    }
                }
                unset($pUrl);
            }
        }
    }
    unset($alb);

    if ($dbUrlUpdates > 0) {
        saveSiteSettings(['portfolio_items' => $freshPortfolio]);
    }

    // 6. Update config/cloudinary_sync_map.json atomically (preserving legacy_cloudinary_url for rollback)
    $syncMapUpdates = 0;
    updateCloudinarySyncMapAtomic(function (&$map) use ($resolveVerifiedReplacement, &$syncMapUpdates) {
        $migrateEntry = static function (&$entry) use ($resolveVerifiedReplacement, &$syncMapUpdates) {
            if (!is_array($entry) || empty($entry['cloudinary_url'])) {
                return;
            }
            $cur = (string) $entry['cloudinary_url'];
            $rep = $resolveVerifiedReplacement($cur);
            if ($rep !== null && $rep !== $cur) {
                if (empty($entry['legacy_cloudinary_url'])) {
                    $entry['legacy_cloudinary_url'] = $cur;
                }
                $entry['cloudinary_url'] = $rep;
                $entry['r2_url'] = $rep;
                $entry['r2_key'] = extractR2KeyFromUrl($rep);
                $entry['storage_provider'] = 'r2';
                $syncMapUpdates++;
            }
        };

        if (!empty($map['by_folder']) && is_array($map['by_folder'])) {
            foreach ($map['by_folder'] as &$bucket) {
                if (is_array($bucket)) {
                    foreach ($bucket as &$e) {
                        $migrateEntry($e);
                    }
                    unset($e);
                }
            }
            unset($bucket);
        }
        if (!empty($map['by_gdrive_id']) && is_array($map['by_gdrive_id'])) {
            foreach ($map['by_gdrive_id'] as &$e) {
                $migrateEntry($e);
            }
            unset($e);
        }
        foreach ($map as $k => &$e) {
            if ($k === 'by_folder' || $k === 'by_gdrive_id') {
                continue;
            }
            $migrateEntry($e);
        }
        unset($e);
    });

    echo "\n========================================================================\n";
    echo " MIGRATION COMPLETE\n";
    echo " Uploaded & HEAD-Verified: {$uploadedCount}\n";
    echo " Skipped (Already in R2):  {$skippedIdempotentCount}\n";
    echo " Failed (Left untouched):  {$failedCount}\n";
    echo " DB URL Fields Updated:    {$dbUrlUpdates}\n";
    echo " Sync-Map Entries Updated: {$syncMapUpdates}\n";
    echo " Rollback JSON:            {$rollbackJsonPath}\n";
    echo " Rollback CSV:             {$rollbackCsvPath}\n";
    echo "========================================================================\n";
} else {
    echo "\n[NO UPDATES] No assets were verified in R2; database was not modified.\n";
}

exit($failedCount > 0 ? 2 : 0);
