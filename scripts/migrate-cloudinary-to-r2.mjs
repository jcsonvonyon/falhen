#!/usr/bin/env node
/**
 * scripts/migrate-cloudinary-to-r2.mjs
 * Node.js (v18+) Zero-Dependency Folder-Aware Migration CLI: Cloudinary -> Cloudflare R2
 * Uses native fetch + node:crypto AWS Signature V4 (S3 PutObject + HeadObject).
 *
 * Usage:
 *   node scripts/migrate-cloudinary-to-r2.mjs --dry-run
 *   node scripts/migrate-cloudinary-to-r2.mjs --execute
 */

import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT_DIR = path.resolve(__dirname, '..');

// Load .env if present
const envPath = path.join(ROOT_DIR, '.env');
if (fs.existsSync(envPath)) {
    for (const rawLine of fs.readFileSync(envPath, 'utf8').split(/\r?\n/)) {
        const line = rawLine.trim();
        if (!line || line.startsWith('#') || !line.includes('=')) continue;
        const eq = line.indexOf('=');
        const k = line.slice(0, eq).trim();
        let v = line.slice(eq + 1).trim();
        if ((v.startsWith('"') && v.endsWith('"')) || (v.startsWith("'") && v.endsWith("'"))) {
            v = v.slice(1, -1);
        }
        if (!(k in process.env)) process.env[k] = v;
    }
}

// Parse CLI flags
const args = process.argv.slice(2);
let isExecute = false;
let folderFilter = '';
let limit = 0;
let concurrency = 5;
let skipAdminApi = false;
let includeAllSiteMedia = false;

for (const arg of args) {
    if (arg === '--execute') isExecute = true;
    else if (arg === '--dry-run') isExecute = false;
    else if (arg === '--skip-admin-api') skipAdminApi = true;
    else if (arg === '--include-all-site-media') includeAllSiteMedia = true;
    else if (arg.startsWith('--folder=')) folderFilter = arg.slice('--folder='.length).trim();
    else if (arg.startsWith('--limit=')) limit = Math.max(0, parseInt(arg.slice('--limit='.length), 10) || 0);
    else if (arg.startsWith('--concurrency=')) concurrency = Math.max(1, Math.min(10, parseInt(arg.slice('--concurrency='.length), 10) || 5));
}

const R2_ACCOUNT_ID = (process.env.R2_ACCOUNT_ID || '').trim();
const R2_ACCESS_KEY_ID = (process.env.R2_ACCESS_KEY_ID || '').trim();
const R2_SECRET_ACCESS_KEY = (process.env.R2_SECRET_ACCESS_KEY || '').trim();
const R2_BUCKET_NAME = (process.env.R2_BUCKET_NAME || '').trim();
const R2_PUBLIC_BASE_URL = (process.env.R2_PUBLIC_BASE_URL || '').trim().replace(/\/+$/, '');

// Read Cloudinary fallback credentials from config/cloudinary.php if not in env
let cloudName = process.env.CLOUDINARY_CLOUD_NAME || '';
let cloudKey = process.env.CLOUDINARY_API_KEY || '';
let cloudSecret = process.env.CLOUDINARY_API_SECRET || '';
const cloudCfgPath = path.join(ROOT_DIR, 'config', 'cloudinary.php');
if ((!cloudName || !cloudKey || !cloudSecret) && fs.existsSync(cloudCfgPath)) {
    const phpSrc = fs.readFileSync(cloudCfgPath, 'utf8');
    const mName = phpSrc.match(/CLOUDINARY_CLOUD_NAME'.*?:\s*'([^']+)'/);
    const mKey = phpSrc.match(/CLOUDINARY_API_KEY'.*?:\s*'([^']+)'/);
    const mSec = phpSrc.match(/CLOUDINARY_API_SECRET'.*?:\s*'([^']+)'/);
    if (!cloudName && mName) cloudName = mName[1];
    if (!cloudKey && mKey) cloudKey = mKey[1];
    if (!cloudSecret && mSec) cloudSecret = mSec[1];
}

export function buildMediaKey(clientFolder, filename) {
    const rawFolder = String(clientFolder || '').replace(/\\/g, '/').replace(/\/+/g, '/').replace(/^\/|\/$/g, '');
    const cleanSegments = [];
    if (rawFolder) {
        for (const seg of rawFolder.split('/')) {
            const s = seg.trim();
            if (!s || s === '.' || s === '..') continue;
            const cleaned = s.replace(/\s+/g, '-').replace(/[^a-zA-Z0-9._-]/g, '-').replace(/-+/g, '-').replace(/^[-.]+|[-.]+$/g, '');
            if (cleaned) cleanSegments.push(cleaned);
        }
    }
    const baseFile = path.posix.basename(String(filename || 'asset.jpg').replace(/\\/g, '/'));
    const dotIdx = baseFile.lastIndexOf('.');
    const rawStem = dotIdx > 0 ? baseFile.slice(0, dotIdx) : baseFile;
    const rawExt = dotIdx > 0 ? baseFile.slice(dotIdx + 1).toLowerCase().replace(/[^a-z0-9]/g, '') : '';
    let stem = rawStem.trim().replace(/\s+/g, '-').replace(/[^a-zA-Z0-9._-]/g, '-').replace(/-+/g, '-').replace(/^[-.]+|[-.]+$/g, '');
    if (!stem) stem = 'asset';
    const cleanFile = rawExt ? `${stem}.${rawExt}` : stem;
    return cleanSegments.length > 0 ? `${cleanSegments.join('/')}/${cleanFile}` : cleanFile;
}

function isCloudinaryUrl(u) {
    return /res\.cloudinary\.com/i.test(String(u || ''));
}

function isR2Url(u) {
    const s = String(u || '').trim();
    if (!/^https?:\/\//i.test(s)) return false;
    if (R2_PUBLIC_BASE_URL && s.toLowerCase().startsWith(R2_PUBLIC_BASE_URL.toLowerCase() + '/')) return true;
    try {
        const h = new URL(s).hostname.toLowerCase();
        return h.endsWith('.r2.dev') || h.endsWith('.r2.cloudflarestorage.com');
    } catch {
        return false;
    }
}

function isPollutedLegacyUrl(u) {
    return /\/falhen\/client-galleries\/(?:gallery|general)\/(?:gallery|general)-\d+/i.test(String(u || ''));
}

function parseCloudinaryAsset(url, fallbackFolder = 'falhen/client-galleries/misc') {
    const m = String(url || '').trim().match(/res\.cloudinary\.com\/([^/]+)\/(image|video|raw)\/upload\/(.+)$/i);
    if (!m) return null;
    const [, cName, resType, tailRaw] = m;
    const tail = tailRaw.split('?')[0];
    const segments = tail.split('/').filter(Boolean);
    let versionSeg = '';
    let versionIdx = -1;
    for (let i = 0; i < segments.length; i++) {
        if (/^v\d+$/.test(segments[i])) {
            versionSeg = segments[i];
            versionIdx = i;
            break;
        }
    }
    let assetSegs = versionIdx >= 0 ? segments.slice(versionIdx + 1) : [...segments];
    if (versionIdx < 0) {
        while (assetSegs.length > 1 && /^(?:[a-z]{1,3}_[^,]+(?:,[a-z]{1,3}_[^,]+)*)$/i.test(assetSegs[0])) {
            assetSegs.shift();
        }
    }
    const decoded = assetSegs.map(s => decodeURIComponent(s));
    const lastSeg = decoded.pop() || 'asset.jpg';
    const dot = lastSeg.lastIndexOf('.');
    const stem = dot > 0 ? lastSeg.slice(0, dot) : lastSeg;
    const ext = dot > 0 ? lastSeg.slice(dot + 1).toLowerCase() : (resType.toLowerCase() === 'video' ? 'mp4' : 'jpg');
    const folderPath = decoded.length > 0 ? decoded.join('/') : fallbackFolder;
    const filename = `${stem}.${ext}`;
    const r2Key = buildMediaKey(folderPath, filename);
    const encodedPath = [...decoded, filename].map(encodeURIComponent).join('/');
    const masterUrl = `https://res.cloudinary.com/${cName}/${resType.toLowerCase()}/upload/${versionSeg ? versionSeg + '/' : ''}${encodedPath}`;
    return { masterUrl, clientFolder: folderPath, filename, ext, r2Key };
}

function detectContentType(filename, upstreamHeader = '') {
    const cleanHeader = String(upstreamHeader || '').split(';')[0].trim().toLowerCase();
    if (cleanHeader && cleanHeader !== 'application/octet-stream' && cleanHeader !== 'binary/octet-stream') {
        return cleanHeader;
    }
    const ext = path.extname(filename).replace('.', '').toLowerCase();
    const map = {
        jpg: 'image/jpeg',
        jpeg: 'image/jpeg',
        png: 'image/png',
        webp: 'image/webp',
        gif: 'image/gif',
        avif: 'image/avif',
        svg: 'image/svg+xml',
        mp4: 'video/mp4',
        mov: 'video/quicktime',
        webm: 'video/webm',
        pdf: 'application/pdf',
    };
    return map[ext] || 'image/jpeg';
}

// AWS SigV4 helpers for Cloudflare R2
function awsEncode(str, encodeSlash = true) {
    let out = encodeURIComponent(str).replace(/[!'()*]/g, c => '%' + c.charCodeAt(0).toString(16).toUpperCase());
    if (!encodeSlash) out = out.replace(/%2F/g, '/');
    return out;
}

function hmac(key, data) {
    return crypto.createHmac('sha256', key).update(data).digest();
}

function sha256Hex(bufOrStr) {
    return crypto.createHash('sha256').update(bufOrStr).digest('hex');
}

async function r2SignedFetch(method, objectKey, headers = {}, bodyBuffer = null) {
    const host = `${R2_ACCOUNT_ID}.r2.cloudflarestorage.com`;
    const now = new Date();
    const amzDate = now.toISOString().replace(/[:-]|\.\d{3}/g, '');
    const dateStamp = amzDate.slice(0, 8);
    const scope = `${dateStamp}/auto/s3/aws4_request`;
    const canonicalUri = `/${awsEncode(R2_BUCKET_NAME, true)}/${awsEncode(objectKey.replace(/^\/+/, ''), false)}`;
    const payloadHash = bodyBuffer ? sha256Hex(bodyBuffer) : sha256Hex('');

    const normHeaders = {
        host,
        'x-amz-content-sha256': payloadHash,
        'x-amz-date': amzDate,
    };
    for (const [k, v] of Object.entries(headers)) {
        normHeaders[k.toLowerCase()] = String(v).trim();
    }
    const sortedKeys = Object.keys(normHeaders).sort();
    const canonicalHeaders = sortedKeys.map(k => `${k}:${normHeaders[k]}\n`).join('');
    const signedHeaders = sortedKeys.join(';');

    const canonicalReq = [method, canonicalUri, '', canonicalHeaders, signedHeaders, payloadHash].join('\n');
    const stringToSign = ['AWS4-HMAC-SHA256', amzDate, scope, sha256Hex(canonicalReq)].join('\n');
    const signingKey = hmac(hmac(hmac(hmac(`AWS4${R2_SECRET_ACCESS_KEY}`, dateStamp), 'auto'), 's3'), 'aws4_request');
    const signature = crypto.createHmac('sha256', signingKey).update(stringToSign).digest('hex');

    const reqHeaders = { Authorization: `AWS4-HMAC-SHA256 Credential=${R2_ACCESS_KEY_ID}/${scope}, SignedHeaders=${signedHeaders}, Signature=${signature}` };
    for (const k of sortedKeys) {
        if (k !== 'host') reqHeaders[k] = normHeaders[k];
    }
    return fetch(`https://${host}${canonicalUri}`, {
        method,
        headers: reqHeaders,
        body: bodyBuffer,
    });
}

function getR2PublicUrl(key) {
    const encoded = key.split('/').filter(Boolean).map(encodeURIComponent).join('/');
    return `${R2_PUBLIC_BASE_URL}/${encoded}`;
}

async function listCloudinaryAdminPrefix(prefix) {
    if (!cloudName || !cloudKey || !cloudSecret) return [];
    const out = [];
    let nextCursor = '';
    const auth = Buffer.from(`${cloudKey}:${cloudSecret}`).toString('base64');
    for (let page = 0; page < 35; page++) {
        let u = `https://api.cloudinary.com/v1_1/${encodeURIComponent(cloudName)}/resources/image/upload?prefix=${encodeURIComponent(prefix)}&max_results=500`;
        if (nextCursor) u += `&next_cursor=${encodeURIComponent(nextCursor)}`;
        try {
            const resp = await fetch(u, { headers: { Authorization: `Basic ${auth}` } });
            if (!resp.ok) break;
            const data = await resp.json();
            if (Array.isArray(data.resources)) out.push(...data.resources);
            nextCursor = data.next_cursor || '';
            if (!nextCursor) break;
        } catch {
            break;
        }
    }
    return out;
}

async function main() {
    console.log('========================================================================');
    console.log(' FALHEN ZERO-DOWNTIME CLOUDINARY -> CLOUDFLARE R2 MIGRATION (Node CLI)');
    console.log(` Mode:        ${isExecute ? 'LIVE EXECUTE (--execute)' : 'DRY RUN (--dry-run, no writes)'}`);
    console.log(` Concurrency: ${concurrency}`);
    if (folderFilter) console.log(` Filter:      ${folderFilter}`);
    console.log('========================================================================\n');

    const settingsPath = path.join(ROOT_DIR, 'config', 'settings.json');
    const syncMapPath = path.join(ROOT_DIR, 'config', 'cloudinary_sync_map.json');
    const settings = fs.existsSync(settingsPath) ? JSON.parse(fs.readFileSync(settingsPath, 'utf8')) : {};
    const syncMap = fs.existsSync(syncMapPath) ? JSON.parse(fs.readFileSync(syncMapPath, 'utf8')) : {};
    const portfolio = Array.isArray(settings.portfolio_items) ? settings.portfolio_items : [];

    const assetsByKey = new Map();
    let alreadyR2Count = 0;

    const register = (rawUrl, source, albumId = 0, slug = '', field = '') => {
        const u = String(rawUrl || '').trim();
        if (!u) return;
        if (isR2Url(u)) { alreadyR2Count++; return; }
        if (!isCloudinaryUrl(u) || isPollutedLegacyUrl(u)) return;
        const parsed = parseCloudinaryAsset(u, slug ? `falhen/client-galleries/${slug}` : 'falhen/client-galleries/misc');
        if (!parsed || !parsed.r2Key) return;
        if (folderFilter && !parsed.clientFolder.toLowerCase().includes(folderFilter.toLowerCase()) && !parsed.r2Key.toLowerCase().includes(folderFilter.toLowerCase())) {
            return;
        }
        let item = assetsByKey.get(parsed.r2Key);
        if (!item) {
            item = { ...parsed, rawUrls: new Set(), sources: new Set(), albumIds: new Set(), fields: new Set() };
            assetsByKey.set(parsed.r2Key, item);
        }
        item.rawUrls.add(u);
        item.rawUrls.add(parsed.masterUrl);
        item.sources.add(source);
        if (albumId > 0) item.albumIds.add(albumId);
        if (field) item.fields.add(field);
    };

    for (const alb of portfolio) {
        if (!includeAllSiteMedia && (alb.media_type || 'photo') !== 'photo') continue;
        const aid = Number(alb.id || 0);
        const slug = String(alb.slug || '').trim();
        for (const sf of ['image', 'cover']) {
            if (typeof alb[sf] === 'string') register(alb[sf], 'settings.portfolio_items', aid, slug, sf);
        }
        for (const af of ['gallery_photos', 'photos']) {
            if (Array.isArray(alb[af])) {
                for (const p of alb[af]) register(p, 'settings.portfolio_items', aid, slug, af);
            }
        }
    }

    const scanEntry = e => {
        if (e && typeof e === 'object' && e.cloudinary_url) {
            register(e.cloudinary_url, 'cloudinary_sync_map', Number(e.album_id || 0), String(e.slug || ''), 'sync_map');
        }
    };
    if (syncMap.by_folder && typeof syncMap.by_folder === 'object') {
        for (const bucket of Object.values(syncMap.by_folder)) {
            if (bucket && typeof bucket === 'object') Object.values(bucket).forEach(scanEntry);
        }
    }
    if (syncMap.by_gdrive_id && typeof syncMap.by_gdrive_id === 'object') {
        Object.values(syncMap.by_gdrive_id).forEach(scanEntry);
    }
    for (const [k, v] of Object.entries(syncMap)) {
        if (k !== 'by_folder' && k !== 'by_gdrive_id') scanEntry(v);
    }

    let adminDiscovered = 0;
    if (!skipAdminApi) {
        const remote = await listCloudinaryAdminPrefix('falhen/client-galleries/');
        for (const r of remote) {
            if (!r.secure_url) continue;
            const before = assetsByKey.size;
            register(r.secure_url, 'cloudinary_admin_api', 0, '', 'unindexed_folder_asset');
            if (assetsByKey.size > before) adminDiscovered++;
        }
    }

    let sortedAssets = Array.from(assetsByKey.values()).sort((a, b) => a.r2Key.localeCompare(b.r2Key));
    if (limit > 0 && sortedAssets.length > limit) sortedAssets = sortedAssets.slice(0, limit);

    const byFolder = new Map();
    for (const a of sortedAssets) {
        if (!byFolder.has(a.clientFolder)) byFolder.set(a.clientFolder, []);
        byFolder.get(a.clientFolder).push(a);
    }

    for (const [folder, list] of byFolder.entries()) {
        console.log(`=== Folder: ${folder} (${list.length} ${list.length === 1 ? 'asset' : 'assets'}) ===`);
        for (const it of list) {
            console.log(`${it.clientFolder} | ${it.masterUrl} -> ${it.r2Key}`);
        }
        console.log('');
    }

    console.log('------------------------------------------------------------------------');
    console.log(`Summary: ${byFolder.size} client folder(s) | ${sortedAssets.length} unique Cloudinary asset(s) | ${adminDiscovered} unindexed via Admin API | ${alreadyR2Count} already on R2`);
    console.log('------------------------------------------------------------------------');

    if (!isExecute) {
        console.log('\n[DRY-RUN COMPLETE] Zero files uploaded and zero database/config rows changed.');
        console.log('Note: On cPanel SSH production, run `php scripts/migrate-cloudinary-to-r2.php --execute` to update live MySQL site_settings directly.');
        return;
    }

    if (!R2_ACCOUNT_ID || !R2_ACCESS_KEY_ID || !R2_SECRET_ACCESS_KEY || !R2_BUCKET_NAME || !R2_PUBLIC_BASE_URL) {
        console.error('\n[ERROR] Missing R2_* environment variables (R2_ACCOUNT_ID, R2_ACCESS_KEY_ID, R2_SECRET_ACCESS_KEY, R2_BUCKET_NAME, R2_PUBLIC_BASE_URL).');
        process.exit(1);
    }

    const verifiedMap = new Map();
    const rollbackRows = [];
    let uploaded = 0;
    let skipped = 0;
    let failed = 0;
    let cursor = 0;

    async function worker() {
        while (cursor < sortedAssets.length) {
            const idx = cursor++;
            const asset = sortedAssets[idx];
            const tag = `[${idx + 1}/${sortedAssets.length}]`;
            try {
                // 1. Idempotency HEAD check
                const headBefore = await r2SignedFetch('HEAD', asset.r2Key);
                const lenBefore = Number(headBefore.headers.get('content-length') || 0);
                if (headBefore.status === 200 && lenBefore > 0) {
                    skipped++;
                    const newUrl = getR2PublicUrl(asset.r2Key);
                    asset.rawUrls.forEach(u => verifiedMap.set(u, newUrl));
                    rollbackRows.push({ folder: asset.clientFolder, oldUrl: asset.masterUrl, newUrl, r2Key: asset.r2Key, mime: headBefore.headers.get('content-type') || '', bytes: lenBefore, status: 'skipped_existing' });
                    console.log(`${tag} [SKIP-EXISTING] ${asset.r2Key} (${lenBefore} bytes)`);
                    continue;
                }

                // 2. Download original master with 3 retries
                let buf = null;
                let upstreamMime = '';
                for (let att = 0; att < 3; att++) {
                    if (att > 0) await new Promise(r => setTimeout(r, att * 800));
                    const dlResp = await fetch(asset.masterUrl);
                    if (dlResp.ok) {
                        upstreamMime = dlResp.headers.get('content-type') || '';
                        buf = Buffer.from(await dlResp.arrayBuffer());
                        if (buf.length > 64) break;
                    }
                    buf = null;
                }
                if (!buf) throw new Error('Failed to download master asset from Cloudinary');

                // 3. Upload to R2 + mandatory HEAD verification
                const mime = detectContentType(asset.filename, upstreamMime);
                let verified = false;
                for (let att = 0; att < 3; att++) {
                    if (att > 0) await new Promise(r => setTimeout(r, att * 700));
                    const putResp = await r2SignedFetch('PUT', asset.r2Key, {
                        'content-type': mime,
                        'cache-control': 'public, max-age=31536000, immutable',
                    }, buf);
                    if (putResp.ok) {
                        const headAfter = await r2SignedFetch('HEAD', asset.r2Key);
                        const lenAfter = Number(headAfter.headers.get('content-length') || 0);
                        if (headAfter.status === 200 && lenAfter > 0) {
                            verified = true;
                            break;
                        }
                    }
                }
                if (!verified) throw new Error('R2 PUT or post-upload HEAD verification failed');

                uploaded++;
                const newUrl = getR2PublicUrl(asset.r2Key);
                asset.rawUrls.forEach(u => verifiedMap.set(u, newUrl));
                rollbackRows.push({ folder: asset.clientFolder, oldUrl: asset.masterUrl, newUrl, r2Key: asset.r2Key, mime, bytes: buf.length, status: 'uploaded_verified' });
                console.log(`${tag} [OK-VERIFIED] ${asset.r2Key} (${mime}, ${buf.length} bytes)`);
            } catch (err) {
                failed++;
                console.error(`${tag} [FAILED] ${asset.r2Key}: ${err.message}`);
            }
        }
    }

    await Promise.all(Array.from({ length: Math.min(concurrency, sortedAssets.length) }, () => worker()));

    if (verifiedMap.size > 0) {
        const migDir = path.join(ROOT_DIR, 'storage', 'migrations');
        fs.mkdirSync(migDir, { recursive: true });
        const stamp = new Date().toISOString().replace(/[:.]/g, '-').slice(0, 19);
        const rbJson = path.join(migDir, `r2_migration_rollback_${stamp}.json`);
        const rbCsv = path.join(migDir, `r2_migration_rollback_${stamp}.csv`);
        fs.writeFileSync(rbJson, JSON.stringify({
            generated_at: new Date().toISOString(),
            url_replacements: Object.fromEntries(verifiedMap.entries()),
            records: rollbackRows,
        }, null, 2));
        const csvLines = ['client_folder,old_url,new_url,r2_key,content_type,bytes,status'];
        for (const r of rollbackRows) {
            csvLines.push([r.folder, r.oldUrl, r.newUrl, r.r2Key, r.mime, r.bytes, r.status].map(v => `"${String(v).replace(/"/g, '""')}"`).join(','));
        }
        fs.writeFileSync(rbCsv, csvLines.join('\n') + '\n');
        console.log(`\nRollback JSON saved: ${rbJson}`);
        console.log(`Rollback CSV saved:  ${rbCsv}`);
    }

    console.log(`\nDone — Uploaded: ${uploaded}, Skipped existing: ${skipped}, Failed: ${failed}`);
    if (failed > 0) process.exit(2);
}

main().catch(err => {
    console.error('[FATAL]', err);
    process.exit(1);
});
