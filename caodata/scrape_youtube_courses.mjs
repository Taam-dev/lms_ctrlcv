import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const OUT_FILE = path.join(__dirname, 'youtube_courses.json');
const TARGET_COUNT = Number(process.env.TARGET_YT_COURSES || 930);
const CONCURRENCY = 5;

const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

const QUERIES = [
    'học lập trình web html css full course',
    'học javascript cơ bản đến nâng cao',
    'học reactjs full course tiếng việt',
    'học php laravel tutorial full course',
    'python full course for beginners',
    'học python cơ bản toàn tập',
    'cấu trúc dữ liệu và giải thuật full course',
    'lập trình c++ cơ bản đến nâng cao',
    'java full course tutorial',
    'nodejs express mongodb full course',
    'sql mysql database full course',
    'typescript full course tutorial',
    'nextjs full course react',
    'vuejs 3 tutorial full course',
    'tailwindcss full course tutorial',
    'flutter dart full course mobile app',
    'android kotlin full course tutorial',
    'c# .net core full course',
    'docker kubernetes full course tutorial',
    'git github tutorial full course',
    'linux command line full course',
    'machine learning python full course',
    'deep learning pytorch tensorflow tutorial',
    'data analysis pandas numpy excel tutorial',
    'power bi data visualization full course',
    'cyber security ethical hacking full course',
    'aws cloud computing full course',
    'unity 3d c# game development tutorial',
    'figma ui ux design full course',
    'photoshop cơ bản đến nâng cao',
    'blender 3d beginner tutorial',
    'excel nâng cao hướng dẫn đầy đủ',
    'tiếng anh giao tiếp cho người đi làm',
    'ielts writing task 2 tutorial',
    'toán cao cấp giải tích đại số tuyến tính',
    'lập trình hướng đối tượng oop',
    'spring boot microservices tutorial',
    'golang go programming full course',
    'rust programming language full course',
    'graphql rest api backend tutorial',
    'redis caching system design tutorial',
    'software architecture clean code tutorial',
    'devops ci cd github actions tutorial',
    'selenium playwright automation testing tutorial',
    'chatgpt prompt engineering ai agent tutorial',
    'react native mobile app full course',
    'postgresql database administration tutorial',
    'premiere pro video editing full course',
    'tin học văn phòng word powerpoint',
    'angular full course tutorial',
    'ruby on rails full course',
    'swift ios app development full course',
    'embedded systems arduino esp32 tutorial',
    'computer networking ccna full course',
    'operating systems computer science course',
];

function sleep(ms) {
    return new Promise((r) => setTimeout(r, ms));
}

async function fetchText(url, retries = 2) {
    for (let i = 0; i <= retries; i++) {
        const ctrl = new AbortController();
        const timer = setTimeout(() => ctrl.abort(), 12000);
        try {
            const res = await fetch(url, {
                signal: ctrl.signal,
                headers: {
                    'User-Agent': UA,
                    'Accept-Language': 'vi-VN,vi;q=0.9,en-US;q=0.8,en;q=0.7',
                },
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return await res.text();
        } catch (err) {
            if (i === retries) throw err;
            await sleep(400 * (i + 1));
        } finally {
            clearTimeout(timer);
        }
    }
}

async function fetchJsonPost(url, body, retries = 2) {
    for (let i = 0; i <= retries; i++) {
        const ctrl = new AbortController();
        const timer = setTimeout(() => ctrl.abort(), 12000);
        try {
            const res = await fetch(url, {
                method: 'POST',
                signal: ctrl.signal,
                headers: {
                    'Content-Type': 'application/json',
                    'User-Agent': UA,
                    'Accept-Language': 'vi-VN,vi;q=0.9,en-US;q=0.8,en;q=0.7',
                },
                body: JSON.stringify(body),
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return await res.json();
        } catch (err) {
            if (i === retries) throw err;
            await sleep(400 * (i + 1));
        } finally {
            clearTimeout(timer);
        }
    }
}

function normalizeUrl(u) {
    if (!u || typeof u !== 'string') return '';
    if (u.startsWith('//')) return 'https:' + u;
    return u;
}

function parseDurationSeconds(text) {
    if (!text) return 0;
    const parts = String(text).trim().split(':').map(Number);
    if (parts.some((n) => Number.isNaN(n))) return 0;
    if (parts.length === 3) return parts[0] * 3600 + parts[1] * 60 + parts[2];
    if (parts.length === 2) return parts[0] * 60 + parts[1];
    return parts[0] || 0;
}

function extractVideosFromSearchSection(contents) {
    const found = [];
    let contToken = null;
    for (const sec of contents || []) {
        const items = sec?.itemSectionRenderer?.contents || [];
        for (const item of items) {
            const v = item?.videoRenderer;
            if (!v?.videoId) continue;
            const durationText = v.lengthText?.simpleText || '';
            const secs = parseDurationSeconds(durationText);
            // Skip live streams (no duration) and ultra-short Shorts (< 120s)
            if (secs > 0 && secs < 120) continue;
            const chName = v.ownerText?.runs?.[0]?.text || '';
            const chId = v.ownerText?.runs?.[0]?.navigationEndpoint?.browseEndpoint?.browseId || '';
            const chAvatar = normalizeUrl(
                v.channelThumbnailSupportedRenderers?.channelThumbnailWithLinkRenderer?.thumbnail?.thumbnails?.slice(-1)?.[0]?.url || ''
            );
            found.push({
                videoId: v.videoId,
                title: (v.title?.runs || []).map((r) => r.text).join('').trim(),
                channelName: chName.trim(),
                channelId: chId.trim(),
                channelAvatar: chAvatar,
                durationText,
            });
        }
        if (sec?.continuationItemRenderer?.continuationEndpoint?.continuationCommand?.token) {
            contToken = sec.continuationItemRenderer.continuationEndpoint.continuationCommand.token;
        }
    }
    return { found, contToken };
}

async function discoverCandidates(seenIds, neededCandidates) {
    const candidates = [];

    for (const q of QUERIES) {
        if (candidates.length >= neededCandidates) break;
        try {
            let payload = {
                context: { client: { clientName: 'WEB', clientVersion: '2.20241126.01.00', hl: 'vi', gl: 'VN' } },
                query: q,
            };

            for (let page = 0; page < 4; page++) {
                if (candidates.length >= neededCandidates) break;
                const data = await fetchJsonPost('https://www.youtube.com/youtubei/v1/search', payload);
                let contents = [];
                if (page === 0) {
                    contents = data?.contents?.twoColumnSearchResultsRenderer?.primaryContents?.sectionListRenderer?.contents || [];
                } else {
                    const commands = data?.onResponseReceivedCommands || [];
                    for (const cmd of commands) {
                        const items = cmd?.appendContinuationItemsAction?.continuationItems || [];
                        contents = contents.concat(items);
                    }
                }

                const { found, contToken } = extractVideosFromSearchSection(contents);
                for (const item of found) {
                    if (!seenIds.has(item.videoId) && item.title) {
                        seenIds.add(item.videoId);
                        candidates.push(item);
                    }
                }

                if (!contToken) break;
                payload = {
                    context: { client: { clientName: 'WEB', clientVersion: '2.20241126.01.00', hl: 'vi', gl: 'VN' } },
                    continuation: contToken,
                };
                await sleep(120);
            }
        } catch (err) {
            console.warn('Search query failed:', q, err.message);
        }
    }

    return candidates;
}

async function scrapeVideoDetailsAndComments(candidate) {
    const watchUrl = `https://www.youtube.com/watch?v=${candidate.videoId}`;
    const initData = await fetchJsonPost('https://www.youtube.com/youtubei/v1/next', {
        context: { client: { clientName: 'WEB', clientVersion: '2.20241126.01.00', hl: 'vi', gl: 'VN' } },
        videoId: candidate.videoId,
    });

    const contents = initData?.contents?.twoColumnWatchNextResults?.results?.results?.contents || [];
    const primary = contents.find((c) => c.videoPrimaryInfoRenderer)?.videoPrimaryInfoRenderer;
    const secondary = contents.find((c) => c.videoSecondaryInfoRenderer)?.videoSecondaryInfoRenderer;
    const owner = secondary?.owner?.videoOwnerRenderer;

    const title = (primary?.title?.runs || []).map((r) => r.text).join('').trim() || candidate.title;
    const rawDesc = String(secondary?.attributedDescription?.content || '').trim();
    const channelName = owner?.title?.runs?.[0]?.text?.trim() || candidate.channelName;
    const channelId = owner?.navigationEndpoint?.browseEndpoint?.browseId || candidate.channelId || '';
    const channelAvatar = normalizeUrl(owner?.thumbnail?.thumbnails?.slice(-1)?.[0]?.url || candidate.channelAvatar || '');

    if (!title || !channelName || !channelAvatar) {
        return null;
    }

    const commentSection = contents.find((c) => c.itemSectionRenderer?.sectionIdentifier === 'comment-item-section');
    const commentToken = commentSection?.itemSectionRenderer?.contents?.[0]?.continuationItemRenderer?.continuationEndpoint?.continuationCommand?.token;
    if (!commentToken) return null;

    const nextRes = await fetchJsonPost('https://www.youtube.com/youtubei/v1/next', {
        context: { client: { clientName: 'WEB', clientVersion: '2.20241126.01.00', hl: 'vi', gl: 'VN' } },
        continuation: commentToken,
    });

    const mutations = nextRes?.frameworkUpdates?.entityBatchUpdate?.mutations || [];
    const distinctCommenters = new Set();
    const comments = [];

    for (const mut of mutations) {
        const c = mut?.payload?.commentEntityPayload;
        if (!c) continue;
        const authorName = String(c.author?.displayName || '').trim();
        const authorChannelId = String(c.author?.channelId || c.author?.channelUrl || '').trim();
        const authorAvatar = normalizeUrl(c.author?.avatarThumbnailUrl || '');
        const text = String(c.properties?.content?.content || '').replace(/\r\n/g, '\n').trim();

        if (!authorName || !authorAvatar || !text) continue;
        const dedupeKey = (authorChannelId || authorName).toLowerCase();
        if (distinctCommenters.has(dedupeKey)) continue;
        distinctCommenters.add(dedupeKey);

        comments.push({
            author_name: authorName,
            author_channel_id: authorChannelId || `cm_${Buffer.from(authorName).toString('hex').slice(0, 16)}`,
            author_avatar: authorAvatar,
            text: text.slice(0, 800),
        });

        if (comments.length >= 10) break;
    }

    if (comments.length < 5) {
        return null;
    }

    const cleanDesc = rawDesc
        ? rawDesc.split('\n').slice(0, 8).join('\n').slice(0, 900).trim()
        : `Video hướng dẫn: ${title} từ kênh ${channelName}.`;

    return {
        video_id: candidate.videoId,
        video_url: watchUrl,
        title,
        description: cleanDesc,
        thumbnail_url: `https://i.ytimg.com/vi/${candidate.videoId}/hqdefault.jpg`,
        channel_name: channelName,
        channel_id: channelId || `ch_${Buffer.from(channelName).toString('hex').slice(0, 16)}`,
        channel_avatar: channelAvatar,
        comments,
    };
}

async function main() {
    let existingCourses = [];
    if (fs.existsSync(OUT_FILE)) {
        try {
            const parsed = JSON.parse(fs.readFileSync(OUT_FILE, 'utf8'));
            if (Array.isArray(parsed.courses)) {
                existingCourses = parsed.courses;
            }
        } catch {
            existingCourses = [];
        }
    }

    const seenIds = new Set(existingCourses.map((c) => c.video_id));
    console.log(`Loaded ${existingCourses.length} existing YouTube courses. Target: ${TARGET_COUNT}`);

    if (existingCourses.length >= TARGET_COUNT) {
        console.log('Target already reached!');
        return;
    }

    const remainingNeeded = TARGET_COUNT - existingCourses.length;
    const candidates = await discoverCandidates(seenIds, Math.ceil(remainingNeeded * 3));
    console.log(`Discovered ${candidates.length} candidate videos.`);

    const results = [...existingCourses];
    let cursor = 0;
    let processed = 0;

    async function worker() {
        while (cursor < candidates.length && results.length < TARGET_COUNT) {
            const idx = cursor++;
            const cand = candidates[idx];
            processed++;
            try {
                const detail = await scrapeVideoDetailsAndComments(cand);
                if (detail && results.length < TARGET_COUNT) {
                    results.push(detail);
                    if (results.length % 20 === 0 || results.length === TARGET_COUNT) {
                        fs.writeFileSync(OUT_FILE, JSON.stringify({
                            generated_at: new Date().toISOString(),
                            total: results.length,
                            courses: results,
                        }, null, 2));
                        console.log(`Progress: ${results.length}/${TARGET_COUNT} saved (processed ${processed}/${candidates.length})`);
                    }
                }
            } catch {
                // Skip failed video silently
            }
            await sleep(60);
        }
    }

    await Promise.all(Array.from({ length: CONCURRENCY }, () => worker()));

    fs.writeFileSync(OUT_FILE, JSON.stringify({
        generated_at: new Date().toISOString(),
        total: results.length,
        courses: results,
    }, null, 2));

    console.log(`DONE! Total YouTube courses saved: ${results.length}`);
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
