import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const DOCS_JSON = path.join(__dirname, 'documents.json');
const USERS_JSON = path.join(__dirname, 'users.json');
const COVERS_DIR = path.join(__dirname, 'covers');
const FILES_DIR = path.join(__dirname, 'files');
const AVATARS_DIR = path.join(__dirname, 'avatars');

fs.mkdirSync(COVERS_DIR, { recursive: true });
fs.mkdirSync(FILES_DIR, { recursive: true });
fs.mkdirSync(AVATARS_DIR, { recursive: true });

const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
const DEFAULT_PASSWORD = '12345678910tam';

function slugify(str) {
    return String(str || '')
        .normalize('NFKD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 64) || 'doc';
}

function sha256(buf) {
    return crypto.createHash('sha256').update(buf).digest('hex');
}

function sleep(ms) {
    return new Promise((r) => setTimeout(r, ms));
}

async function fetchBuffer(url, headers = {}, maxBytes = 8 * 1024 * 1024) {
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), 16000);
    try {
        const res = await fetch(url, {
            signal: ctrl.signal,
            redirect: 'follow',
            headers: { 'User-Agent': UA, ...headers },
        });
        if (!res.ok) return null;
        const lenHeader = Number(res.headers.get('content-length') || 0);
        if (lenHeader > maxBytes) return null;
        const ab = await res.arrayBuffer();
        if (ab.byteLength > maxBytes) return null;
        return {
            buf: Buffer.from(ab),
            contentType: (res.headers.get('content-type') || '').toLowerCase(),
        };
    } catch {
        return null;
    } finally {
        clearTimeout(timer);
    }
}

async function fetchJson(url, options = {}) {
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), 14000);
    try {
        const res = await fetch(url, {
            ...options,
            signal: ctrl.signal,
            headers: {
                'User-Agent': UA,
                Accept: 'application/json',
                ...(options.headers || {}),
            },
        });
        if (!res.ok) return null;
        return await res.json();
    } catch {
        return null;
    } finally {
        clearTimeout(timer);
    }
}

function detectImageExt(buf, contentType = '') {
    if (!buf || buf.length < 16) return null;
    if (buf[0] === 0x89 && buf[1] === 0x50 && buf[2] === 0x4E && buf[3] === 0x47) return 'png';
    if (buf[0] === 0xFF && buf[1] === 0xD8 && buf[2] === 0xFF) return 'jpg';
    if (buf.slice(0, 4).toString('ascii') === 'RIFF' && buf.slice(8, 12).toString('ascii') === 'WEBP') return 'webp';
    if (contentType.includes('png')) return 'png';
    if (contentType.includes('jpeg') || contentType.includes('jpg')) return 'jpg';
    return null;
}

function mapCategory(text) {
    const s = String(text || '').toLowerCase();
    if (/react|vue|angular|next|html|css|tailwind|web|frontend|javascript|typescript|node|php|laravel/.test(s)) {
        return /source|project|code|template|clone|ecommerce|dashboard|đồ án/.test(s)
            ? 'Source Code & Đồ án mẫu'
            : 'Lập trình Web';
    }
    if (/ai|machine learning|deep learning|pytorch|tensorflow|llm|nlp|data science|neural/.test(s)) {
        return 'Trí tuệ nhân tạo (AI)';
    }
    if (/sql|mysql|postgres|mongodb|redis|database|cơ sở dữ liệu/.test(s)) {
        return 'Cơ sở dữ liệu';
    }
    if (/docker|kubernetes|devops|aws|cloud|linux|ci\/cd|git|github/.test(s)) {
        return 'DevOps & Điện toán đám mây';
    }
    if (/security|hacking|pentest|ctf|crypt|bảo mật|owasp/.test(s)) {
        return 'An toàn thông tin & Bảo mật';
    }
    if (/flutter|kotlin|swift|android|ios|react native|mobile/.test(s)) {
        return 'Lập trình di động';
    }
    if (/interview|cheat|notes|slide|summary|roadmap|tổng hợp|ôn tập/.test(s)) {
        return /slide/.test(s) ? 'Slide & Bài giảng tóm tắt' : 'Đề thi & Đề cương ôn tập';
    }
    if (/book|ebook|pdf|giáo trình/.test(s)) {
        return 'Giáo trình & Sách Ebook';
    }
    return 'Khoa học máy tính';
}

function saveUniqueCover(buf, contentType, baseName, usedHashes) {
    if (!buf || buf.length < 5000) return null;
    const ext = detectImageExt(buf, contentType);
    if (!ext) return null;
    const hash = sha256(buf);
    if (usedHashes.has(hash)) return null;
    usedHashes.add(hash);

    const filename = `${baseName}.${ext}`;
    fs.writeFileSync(path.join(COVERS_DIR, filename), buf);
    return `covers/${filename}`;
}

async function saveAvatar(url, fileKey) {
    if (!url) return null;
    const res = await fetchBuffer(url, {}, 2 * 1024 * 1024);
    if (!res || res.buf.length < 600) return null;
    const ext = detectImageExt(res.buf, res.contentType) || 'jpg';
    const filename = `${fileKey}.${ext}`;
    fs.writeFileSync(path.join(AVATARS_DIR, filename), res.buf);
    return `avatars/${filename}`;
}

async function collectFilesForGithubRepo(owner, repo, branch) {
    const files = [];
    const safePrefix = slugify(`${owner}-${repo}`);
    const branchName = branch || 'main';

    // Check repo file tree for real PDF files
    const tree = await fetchJson(`https://api.github.com/repos/${owner}/${repo}/git/trees/${branchName}?recursive=1`);
    const treeItems = Array.isArray(tree?.tree) ? tree.tree : [];

    const pdfItems = treeItems
        .filter((item) => item.type === 'blob' && /\.pdf$/i.test(item.path) && (item.size || 0) > 1500 && (item.size || 0) < 6 * 1024 * 1024)
        .slice(0, 2);

    for (const pdfItem of pdfItems) {
        const rawUrl = `https://raw.githubusercontent.com/${owner}/${repo}/${branchName}/${pdfItem.path.split('/').map(encodeURIComponent).join('/')}`;
        const dl = await fetchBuffer(rawUrl, {}, 6 * 1024 * 1024);
        if (dl && dl.buf.length > 1200 && dl.buf.slice(0, 4).toString('ascii') === '%PDF') {
            const origName = path.basename(pdfItem.path);
            const destName = `gh-${safePrefix}-${slugify(origName.replace(/\.pdf$/i, ''))}.pdf`;
            fs.writeFileSync(path.join(FILES_DIR, destName), dl.buf);
            files.push({
                file_name: origName,
                local_path: `files/${destName}`,
                file_type: 'pdf',
                file_size: dl.buf.length,
            });
        }
    }

    // Download README.md or repo zip archive so repository resources are always downloadable
    if (files.length === 0) {
        const zipUrl = `https://codeload.github.com/${owner}/${repo}/zip/refs/heads/${branchName}`;
        const zipDl = await fetchBuffer(zipUrl, {}, 4 * 1024 * 1024);
        if (zipDl && zipDl.buf.length > 800 && zipDl.buf[0] === 0x50 && zipDl.buf[1] === 0x4B) {
            const destName = `gh-${safePrefix}.zip`;
            fs.writeFileSync(path.join(FILES_DIR, destName), zipDl.buf);
            files.push({
                file_name: `${repo}-${branchName}.zip`,
                local_path: `files/${destName}`,
                file_type: 'zip',
                file_size: zipDl.buf.length,
            });
        }
    }

    for (const mdName of ['README.md', 'readme.md']) {
        const rawUrl = `https://raw.githubusercontent.com/${owner}/${repo}/${branchName}/${mdName}`;
        const mdDl = await fetchBuffer(rawUrl, {}, 1024 * 1024);
        if (mdDl && mdDl.buf.length > 600) {
            const destName = `gh-${safePrefix}-readme.md`;
            fs.writeFileSync(path.join(FILES_DIR, destName), mdDl.buf);
            files.push({
                file_name: `${repo}-README.md`,
                local_path: `files/${destName}`,
                file_type: 'md',
                file_size: mdDl.buf.length,
            });
            break;
        }
    }

    return files;
}

async function scrapeGithubDocuments(usedTitles, usedHashes, usersMap) {
    const queries = [
        'cheatsheet pdf stars:>300',
        'free programming books pdf stars:>500',
        'system design interview handbook stars:>800',
        'laravel source code project stars:>150',
        'react tailwind admin template stars:>400',
        'python machine learning notes stars:>300',
        'sql database cheat sheet stars:>100',
        'docker kubernetes cheatsheet stars:>150',
        'algorithms data structures pdf notes stars:>150',
        'computer science lecture notes pdf stars:>150',
    ];

    const repos = [];
    const seenRepo = new Set();

    for (const q of queries) {
        const data = await fetchJson(`https://api.github.com/search/repositories?q=${encodeURIComponent(q)}&sort=stars&order=desc&per_page=8`);
        for (const item of data?.items || []) {
            if (!item?.full_name || seenRepo.has(item.full_name)) continue;
            if (/goalkick|goalkeep/i.test(item.full_name + ' ' + (item.description || ''))) continue;
            seenRepo.add(item.full_name);
            repos.push(item);
        }
        await sleep(250);
    }

    console.log(`GitHub discovered ${repos.length} candidate repos.`);
    const docs = [];

    for (const repo of repos) {
        if (docs.length >= 35) break;
        const [owner, repoName] = repo.full_name.split('/');
        const title = `[GitHub] ${repo.name} — ${(repo.description || repo.full_name).slice(0, 75)}`;
        if (usedTitles.has(title.toLowerCase())) continue;

        // Fetch unique GitHub OG banner card
        const htmlRes = await fetchBuffer(repo.html_url, { Accept: 'text/html' }, 2 * 1024 * 1024);
        if (!htmlRes) continue;
        const htmlText = htmlRes.buf.toString('utf8');
        const ogMatch = htmlText.match(/<meta\s+(?:property="og:image"\s+content="([^"]+)"|content="([^"]+)"\s+property="og:image")/i);
        const ogUrl = (ogMatch?.[1] || ogMatch?.[2] || '').replace(/&amp;/g, '&');
        if (!ogUrl || ogUrl.endsWith('.svg')) continue;

        const imgRes = await fetchBuffer(ogUrl, {}, 4 * 1024 * 1024);
        const coverLocal = saveUniqueCover(imgRes?.buf, imgRes?.contentType, `gh-${slugify(repo.full_name)}`, usedHashes);
        if (!coverLocal) continue;

        const files = await collectFilesForGithubRepo(owner, repoName, repo.default_branch || 'main');
        if (files.length === 0) {
            fs.unlinkSync(path.join(__dirname, coverLocal));
            continue;
        }

        const ownerSlug = slugify(owner);
        const authorEmail = `gh_${ownerSlug}@lms.edu.vn`;
        if (!usersMap[authorEmail]) {
            const avatarLocal = await saveAvatar(repo.owner?.avatar_url, `gh-${ownerSlug}`);
            usersMap[authorEmail] = {
                name: owner,
                email: authorEmail,
                password: DEFAULT_PASSWORD,
                role: 'teacher',
                avatar_local: avatarLocal,
                avatar_remote: avatarLocal ? null : (repo.owner?.avatar_url || null),
            };
        }

        usedTitles.add(title.toLowerCase());
        docs.push({
            title,
            category: mapCategory(`${repo.name} ${repo.description || ''} ${(repo.topics || []).join(' ')}`),
            description: `${repo.description || repo.full_name}\n\nNguồn: GitHub Repository ${repo.full_name} (${repo.stargazers_count.toLocaleString()} stars). Tệp đính kèm gồm tài liệu/mã nguồn tải trực tiếp từ kho lưu trữ chính thức.`,
            author_name: owner,
            author_email: authorEmail,
            cover_local: coverLocal,
            is_featured: docs.length < 6,
            files,
        });
        console.log(`+ [GitHub ${docs.length}/35] ${repo.full_name} (${files.length} file)`);
        await sleep(150);
    }

    return docs;
}

async function scrapeYoutubeResourceDocuments(usedTitles, usedHashes, usersMap) {
    const queries = [
        'share source code web laravel react github',
        'share tài liệu lập trình pdf github',
        'chia sẻ tài liệu học it thuật toán github',
        'free programming pdf ebook github download',
        'đồ án website bán hàng php reactjs share source code',
        'cheatsheet sql python javascript github download',
        'tài liệu machine learning deep learning github',
    ];

    const candidates = [];
    const seenVid = new Set();

    for (const q of queries) {
        const res = await fetchJson('https://www.youtube.com/youtubei/v1/search', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                context: { client: { clientName: 'WEB', clientVersion: '2.20241126.01.00', hl: 'vi', gl: 'VN' } },
                query: q,
            }),
        });
        const secs = res?.contents?.twoColumnSearchResultsRenderer?.primaryContents?.sectionListRenderer?.contents || [];
        for (const sec of secs) {
            for (const item of sec?.itemSectionRenderer?.contents || []) {
                const v = item?.videoRenderer;
                if (!v?.videoId || seenVid.has(v.videoId)) continue;
                seenVid.add(v.videoId);
                candidates.push({
                    videoId: v.videoId,
                    title: (v.title?.runs || []).map((r) => r.text).join('').trim(),
                    channelName: v.ownerText?.runs?.[0]?.text?.trim() || '',
                    channelAvatar: (v.channelThumbnailSupportedRenderers?.channelThumbnailWithLinkRenderer?.thumbnail?.thumbnails?.slice(-1)?.[0]?.url || '').replace(/^\/\//, 'https://'),
                });
            }
        }
        await sleep(150);
    }

    console.log(`YouTube discovered ${candidates.length} candidate document/source videos.`);
    const docs = [];

    for (const cand of candidates) {
        if (docs.length >= 25) break;
        if (!cand.title || usedTitles.has(cand.title.toLowerCase())) continue;
        if (/goalkick|goalkeep/i.test(cand.title)) continue;

        const nextData = await fetchJson('https://www.youtube.com/youtubei/v1/next', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                context: { client: { clientName: 'WEB', clientVersion: '2.20241126.01.00', hl: 'vi', gl: 'VN' } },
                videoId: cand.videoId,
            }),
        });

        const contents = nextData?.contents?.twoColumnWatchNextResults?.results?.results?.contents || [];
        const secondary = contents.find((c) => c.videoSecondaryInfoRenderer)?.videoSecondaryInfoRenderer;
        const owner = secondary?.owner?.videoOwnerRenderer;
        const desc = String(secondary?.attributedDescription?.content || '').trim();
        const chName = owner?.title?.runs?.[0]?.text?.trim() || cand.channelName;
        const chId = owner?.navigationEndpoint?.browseEndpoint?.browseId || slugify(chName);
        const chAvatar = (owner?.thumbnail?.thumbnails?.slice(-1)?.[0]?.url || cand.channelAvatar || '').replace(/^\/\//, 'https://');

        if (!chName || !desc) continue;

        // Find real GitHub repo link or direct PDF link in the YouTube description
        const ghMatch = desc.match(/https?:\/\/github\.com\/([A-Za-z0-9_.-]+)\/([A-Za-z0-9_.-]+)/i);
        const pdfMatch = desc.match(/https?:\/\/[^\s"'<>]+\.pdf(?:\?[^\s"'<>]+)?/i);

        let files = [];
        if (ghMatch) {
            const ownerName = ghMatch[1];
            const repoName = ghMatch[2].replace(/\.git$/i, '').replace(/[),.;]+$/, '');
            const repoMeta = await fetchJson(`https://api.github.com/repos/${ownerName}/${repoName}`);
            if (repoMeta?.default_branch) {
                files = await collectFilesForGithubRepo(ownerName, repoName, repoMeta.default_branch);
            }
        }
        if (files.length === 0 && pdfMatch) {
            const pdfDl = await fetchBuffer(pdfMatch[0], {}, 6 * 1024 * 1024);
            if (pdfDl && pdfDl.buf.length > 1500 && pdfDl.buf.slice(0, 4).toString('ascii') === '%PDF') {
                const destName = `yt-${cand.videoId}-resource.pdf`;
                fs.writeFileSync(path.join(FILES_DIR, destName), pdfDl.buf);
                files.push({
                    file_name: `${slugify(cand.title).slice(0, 40)}.pdf`,
                    local_path: `files/${destName}`,
                    file_type: 'pdf',
                    file_size: pdfDl.buf.length,
                });
            }
        }

        // Fall back to structured Markdown study resource card ONLY if it contains real external resource URLs
        if (files.length === 0) {
            const links = desc.match(/https?:\/\/[^\s"'<>]+/g) || [];
            if (links.length === 0) continue;
            const mdContent = `# ${cand.title}\n\n**Kênh chia sẻ:** ${chName}\n**Video YouTube:** https://www.youtube.com/watch?v=${cand.videoId}\n\n## Mô tả & Liên kết tài liệu\n\n${desc}\n`;
            const destName = `yt-${cand.videoId}-guide.md`;
            const buf = Buffer.from(mdContent, 'utf8');
            if (buf.length <= 520) continue;
            fs.writeFileSync(path.join(FILES_DIR, destName), buf);
            files.push({
                file_name: `${slugify(cand.title).slice(0, 45)}-notes.md`,
                local_path: `files/${destName}`,
                file_type: 'md',
                file_size: buf.length,
            });
        }

        const thumbRes = await fetchBuffer(`https://i.ytimg.com/vi/${cand.videoId}/hqdefault.jpg`, {}, 2 * 1024 * 1024);
        const coverLocal = saveUniqueCover(thumbRes?.buf, thumbRes?.contentType, `yt-${cand.videoId}`, usedHashes);
        if (!coverLocal) continue;

        const authorEmail = `ytdoc_${slugify(chId).slice(0, 40)}@lms.edu.vn`;
        if (!usersMap[authorEmail]) {
            const avatarLocal = await saveAvatar(chAvatar, `ytdoc-${slugify(chId).slice(0, 36)}`);
            usersMap[authorEmail] = {
                name: chName,
                email: authorEmail,
                password: DEFAULT_PASSWORD,
                role: 'teacher',
                avatar_local: avatarLocal,
                avatar_remote: avatarLocal ? null : (chAvatar || null),
            };
        }

        usedTitles.add(cand.title.toLowerCase());
        docs.push({
            title: cand.title.slice(0, 220),
            category: mapCategory(`${cand.title} ${desc}`),
            description: `${desc.split('\n').slice(0, 6).join('\n').slice(0, 700)}\n\nVideo hướng dẫn & chia sẻ tài liệu từ kênh ${chName} (YouTube).`,
            author_name: chName,
            author_email: authorEmail,
            cover_local: coverLocal,
            is_featured: docs.length < 4,
            files,
        });
        console.log(`+ [YouTube ${docs.length}/25] ${cand.title.slice(0, 60)}`);
        await sleep(120);
    }

    return docs;
}

async function main() {
    const existingDocsRaw = fs.existsSync(DOCS_JSON) ? JSON.parse(fs.readFileSync(DOCS_JSON, 'utf8')) : { documents: [] };
    const existingUsersRaw = fs.existsSync(USERS_JSON) ? JSON.parse(fs.readFileSync(USERS_JSON, 'utf8')) : { users: [] };

    const usersMap = {};
    for (const u of existingUsersRaw.users || []) {
        if (!u.email || /goalkick|goalkeep/i.test(u.email + ' ' + u.name)) continue;
        usersMap[u.email.toLowerCase()] = { ...u, password: DEFAULT_PASSWORD };
    }

    // Purge GoalKicker documents and old gk-* assets
    const keptDocs = [];
    const usedHashes = new Set();
    const usedTitles = new Set();

    for (const doc of existingDocsRaw.documents || []) {
        const combined = `${doc.title || ''} ${doc.description || ''} ${doc.author_email || ''} ${doc.cover_local || ''}`;
        if (/goalkick|goalkeep|\bgk-/i.test(combined)) {
            if (doc.cover_local && fs.existsSync(path.join(__dirname, doc.cover_local))) {
                fs.unlinkSync(path.join(__dirname, doc.cover_local));
            }
            for (const f of doc.files || []) {
                if (f.local_path && fs.existsSync(path.join(__dirname, f.local_path))) {
                    fs.unlinkSync(path.join(__dirname, f.local_path));
                }
            }
            continue;
        }

        if (doc.cover_local && fs.existsSync(path.join(__dirname, doc.cover_local))) {
            const buf = fs.readFileSync(path.join(__dirname, doc.cover_local));
            const h = sha256(buf);
            if (!usedHashes.has(h)) {
                usedHashes.add(h);
                usedTitles.add((doc.title || '').toLowerCase());
                keptDocs.push(doc);
            }
        }
    }

    console.log(`Kept ${keptDocs.length} clean non-GoalKicker documents with unique covers.`);

    const githubDocs = await scrapeGithubDocuments(usedTitles, usedHashes, usersMap);
    const youtubeDocs = await scrapeYoutubeResourceDocuments(usedTitles, usedHashes, usersMap);

    const finalDocs = [...keptDocs, ...githubDocs, ...youtubeDocs];

    fs.writeFileSync(USERS_JSON, JSON.stringify({
        default_password: DEFAULT_PASSWORD,
        users: Object.values(usersMap),
    }, null, 2));

    fs.writeFileSync(DOCS_JSON, JSON.stringify({
        generated_at: new Date().toISOString(),
        total: finalDocs.length,
        documents: finalDocs,
    }, null, 2));

    console.log(`DONE! Kept: ${keptDocs.length}, GitHub: ${githubDocs.length}, YouTube: ${youtubeDocs.length}, Total unique-cover docs: ${finalDocs.length}`);
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
