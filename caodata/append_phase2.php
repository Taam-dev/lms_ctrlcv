<?php

declare(strict_types=1);

/**
 * Phase 2 Fast Course Scraper -> Appends Microsoft Open-Source Curricula & additional MIT OCW courses
 * cleanly into caodata/courses.json + caodata/thumbnails/ via lightweight raw HTTP fetches (no large tarballs).
 */
set_time_limit(0);
ini_set('memory_limit', '512M');
if (function_exists('ob_implicit_flush')) {
    ob_implicit_flush(true);
}

$baseDir = __DIR__;
$thumbDir = $baseDir.DIRECTORY_SEPARATOR.'thumbnails';
$coursesJsonPath = $baseDir.DIRECTORY_SEPARATOR.'courses.json';

if (! is_dir($thumbDir)) {
    mkdir($thumbDir, 0777, true);
}

// Clean up any leftover temp repo directories from earlier runs
foreach (glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'caodata_repos_*') ?: [] as $tmpD) {
    if (is_dir($tmpD)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tmpD, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($tmpD);
    }
}

function httpGet(string $url, int $timeout = 15): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_USERAGENT => 'LMS-Mini-EducationalCrawler/1.0',
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ($code >= 200 && $code < 300 && is_string($res) && $res !== '') ? $res : null;
}

/**
 * @param  array<int|string, string>  $urls
 * @return array<int|string, string|null>
 */
function httpGetBatch(array $urls, int $concurrency = 10, int $timeout = 12, string $label = ''): array
{
    $results = [];
    $chunks = array_chunk($urls, $concurrency, true);
    $totalChunks = count($chunks);

    foreach ($chunks as $idx => $chunk) {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($chunk as $key => $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_USERAGENT => 'LMS-Mini-EducationalCrawler/1.0',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }
        $start = microtime(true);
        do {
            $st = curl_multi_exec($mh, $active);
            if ($active) {
                if (curl_multi_select($mh, 0.15) === -1) {
                    usleep(10000);
                }
            }
            if ((microtime(true) - $start) > ($timeout + 4)) {
                break;
            }
        } while ($active && ($st === CURLM_OK || $st === CURLM_CALL_MULTI_PERFORM));

        foreach ($handles as $key => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $content = curl_multi_getcontent($ch);
            $results[$key] = ($code >= 200 && $code < 300 && is_string($content) && $content !== '') ? $content : null;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        if ($label !== '' && (($idx + 1) % 3 === 0 || ($idx + 1) === $totalChunks)) {
            echo "    [{$label}] batch ".($idx + 1)."/{$totalChunks}\n";
        }
        usleep(40000);
    }

    return $results;
}

function saveBinaryImage(string $bin, string $destBaseName, string $thumbDir): ?string
{
    if (strlen($bin) < 400) {
        return null;
    }
    $ext = 'jpg';
    if (str_starts_with($bin, "\x89PNG")) {
        $ext = 'png';
    } elseif (str_starts_with($bin, 'RIFF') && str_contains(substr($bin, 0, 16), 'WEBP')) {
        $ext = 'webp';
    } elseif (str_starts_with($bin, "\xFF\xD8\xFF")) {
        $ext = 'jpg';
    } elseif (str_contains(strtolower(substr($bin, 0, 250)), '<svg')) {
        $ext = 'svg';
    } elseif (str_contains(strtolower(substr($bin, 0, 300)), '<html') || str_contains(strtolower(substr($bin, 0, 300)), '<!doctype')) {
        return null;
    }

    $filename = $destBaseName.'.'.$ext;
    file_put_contents($thumbDir.DIRECTORY_SEPARATOR.$filename, $bin);

    return 'thumbnails/'.$filename;
}

function cleanText(?string $raw): string
{
    if ($raw === null) {
        return '';
    }
    $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $decoded = str_replace(["\u{00A0}", "\r\n", "\r"], [' ', "\n", "\n"], $decoded);

    return trim($decoded);
}

function htmlToReadableText(string $html): string
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    foreach ($xpath->query('//script|//style|//nav|//header|//footer|//button|//form') as $n) {
        $n->parentNode?->removeChild($n);
    }
    $main = $xpath->query('//main|//article|//*[contains(@class, "course-content")]')->item(0);
    $targetHtml = $main ? ($dom->saveHTML($main) ?: $html) : ($dom->saveHTML() ?: $html);
    $targetHtml = preg_replace('/<\/(h[1-6]|p|div|li|tr|pre|blockquote)>/i', "</$1>\n", $targetHtml);
    $targetHtml = preg_replace('/<br\s*\/?>/i', "\n", $targetHtml);
    $targetHtml = preg_replace('/<li[^>]*>/i', '- ', $targetHtml);
    $text = cleanText(strip_tags($targetHtml));
    $lines = array_map(fn (string $l) => preg_replace('/[ \t]+/', ' ', trim($l)), explode("\n", $text));
    $cleaned = implode("\n", $lines);

    return trim((string) preg_replace("/\n{3,}/", "\n\n", $cleaned));
}

function slugifyAscii(string $str): string
{
    $s = strtolower((string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $str));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);

    return trim((string) $s, '-') ?: 'course';
}

// Load current courses.json (already has 80 courses)
$existingPayload = json_decode((string) file_get_contents($coursesJsonPath), true);
$existingCourses = $existingPayload['courses'] ?? [];
$seenTitles = [];
$seenUrls = [];
foreach ($existingCourses as $ec) {
    $seenTitles[mb_strtolower(trim((string) ($ec['title'] ?? '')))] = true;
    $seenUrls[rtrim((string) ($ec['source_url'] ?? ''), '/')] = true;
}
echo 'Currently loaded courses: '.count($existingCourses)."\n";

$newCourses = [];
$thumbQueue = [];

$addCourse = function (array $course, string $thumbKey, ?string $thumbUrl = null) use (&$newCourses, &$seenTitles, &$seenUrls, &$thumbQueue): void {
    $tKey = mb_strtolower(trim((string) $course['title']));
    $uKey = rtrim((string) $course['source_url'], '/');
    if ($tKey === '' || isset($seenTitles[$tKey]) || ($uKey !== '' && isset($seenUrls[$uKey]))) {
        return;
    }
    if (empty($course['lessons']) || count($course['lessons']) < 2) {
        return;
    }
    $seenTitles[$tKey] = true;
    if ($uKey !== '') {
        $seenUrls[$uKey] = true;
    }
    $idx = count($newCourses);
    if (! empty($thumbUrl)) {
        $thumbQueue[$idx] = ['key' => $thumbKey, 'url' => $thumbUrl];
    }
    $newCourses[] = $course;
};

// =========================================================================
// 1. MICROSOFT OPEN-SOURCE CURRICULA (~20 courses via raw.githubusercontent)
// =========================================================================
echo "\n[1/2] Scraping Microsoft Open-Source Curricula via raw README links...\n";

$msConfigs = [
    [
        'repo' => 'microsoft/Web-Dev-For-Beginners',
        'prefix' => '[Microsoft Web Dev]',
        'default_img' => 'https://raw.githubusercontent.com/microsoft/Web-Dev-For-Beginners/main/images/background.png',
        'prefer_vi' => true,
        'groups' => [
            '1-getting-started-lessons' => 'Nhập môn Phát triển Web & GitHub',
            '2-js-basics' => 'JavaScript Cơ bản & Lập trình Hàm',
            '3-terrarium' => 'Xây dựng Dự án Terrarium với HTML, CSS & DOM',
            '4-typing-game' => 'Lập trình Game Gõ Phím với JavaScript Events',
            '5-browser-extension' => 'Phát triển Browser Extension & Gọi Web API',
            '6-space-game' => 'Lập trình Game Không Gian trên HTML5 Canvas',
            '7-bank-project' => 'Xây dựng Ứng dụng Ngân hàng SPA & State',
        ],
    ],
    [
        'repo' => 'microsoft/ML-For-Beginners',
        'prefix' => '[Microsoft Machine Learning]',
        'default_img' => 'https://raw.githubusercontent.com/microsoft/ML-For-Beginners/main/images/ml-for-beginners-video-banner.png',
        'prefer_vi' => false,
        'groups' => [
            '1-Introduction' => 'Nhập môn Machine Learning & Đạo đức AI',
            '2-Regression' => 'Thuật toán Hồi quy (Regression) với Scikit-Learn',
            '3-Classification' => 'Thuật toán Phân loại (Classification) Thực chiến',
            '4-Clustering' => 'Phân cụm Dữ liệu Không giám sát (K-Means)',
            '5-NLP' => 'Xử lý Ngôn ngữ Tự nhiên (NLP) với Python',
            '6-TimeSeries' => 'Phân tích & Dự báo Chuỗi Thời gian (Time Series)',
            '7-Reinforcement' => 'Học tăng cường (Reinforcement Learning) Q-Learning',
        ],
    ],
    [
        'repo' => 'microsoft/Data-Science-For-Beginners',
        'prefix' => '[Microsoft Data Science]',
        'default_img' => 'https://raw.githubusercontent.com/microsoft/Data-Science-For-Beginners/main/sketchnotes/00-Title.png',
        'prefer_vi' => false,
        'groups' => [
            '1-Introduction' => 'Nhập môn Khoa học Dữ liệu & Xác suất Thống kê',
            '2-Working-With-Data' => 'Cơ sở dữ liệu Quan hệ, NoSQL & Python Data',
            '3-Data-Visualization' => 'Trực quan hóa Dữ liệu (Data Visualization)',
            '4-Data-Science-Lifecycle' => 'Vòng đời Phân tích & Truyền đạt Dữ liệu',
            '5-Data-Science-In-Cloud' => 'Khoa học Dữ liệu trên Đám mây Azure',
        ],
    ],
    [
        'repo' => 'microsoft/AI-For-Beginners',
        'prefix' => '[Microsoft AI]',
        'default_img' => 'https://raw.githubusercontent.com/microsoft/AI-For-Beginners/main/lessons/sketchnotes/ai-overview.png',
        'prefer_vi' => false,
        'groups' => [
            'lessons/1-Intro' => 'Tổng quan Trí tuệ Nhân tạo & Lịch sử AI',
            'lessons/2-Symbolic' => 'AI Biểu tượng & Hệ chuyên gia Tri thức',
            'lessons/3-NeuralNetworks' => 'Mạng Nơ-ron Nhân tạo (Perceptron & Backprop)',
            'lessons/4-ComputerVision' => 'Thị giác Máy tính (CNN & Nhận diện Ảnh)',
            'lessons/5-NLP' => 'Xử lý Ngôn ngữ Tự nhiên & Transformers',
        ],
    ],
    [
        'repo' => 'microsoft/generative-ai-for-beginners',
        'prefix' => '[Microsoft GenAI]',
        'default_img' => 'https://raw.githubusercontent.com/microsoft/generative-ai-for-beginners/main/01-introduction-to-genai/images/01-lesson-banner.png',
        'prefer_vi' => false,
        'groups' => [
            'track_foundations' => [
                'title' => 'Nhập môn Generative AI, LLMs & Prompt Engineering',
                'match' => ['01-introduction-to-genai', '02-exploring-and-comparing-different-llms', '03-using-generative-ai-responsibly', '04-prompt-engineering-fundamentals', '05-advanced-prompts'],
                'thumb' => 'https://raw.githubusercontent.com/microsoft/generative-ai-for-beginners/main/04-prompt-engineering-fundamentals/images/04-lesson-banner.png',
            ],
            'track_apps' => [
                'title' => 'Xây dựng Ứng dụng Chat, Search & Vector Database (RAG)',
                'match' => ['06-text-generation-apps', '07-building-chat-applications', '08-building-search-applications', '15-rag-and-vector-databases'],
                'thumb' => 'https://raw.githubusercontent.com/microsoft/generative-ai-for-beginners/main/07-building-chat-applications/images/07-lesson-banner.png',
            ],
            'track_agents' => [
                'title' => 'AI Agents, Function Calling & Triển khai Production',
                'match' => ['10-building-low-code-ai-applications', '11-integrating-with-function-calling', '12-designing-ux-for-ai-applications', '17-ai-agents'],
                'thumb' => 'https://raw.githubusercontent.com/microsoft/generative-ai-for-beginners/main/11-integrating-with-function-calling/images/11-lesson-banner.png',
            ],
        ],
    ],
];

foreach ($msConfigs as $cfg) {
    $repo = $cfg['repo'];
    $rootMd = httpGet("https://raw.githubusercontent.com/{$repo}/main/README.md");
    if (! $rootMd) {
        continue;
    }

    preg_match_all('/\(([^)]*README\.md)\)/i', $rootMd, $linkMatches);
    $rawLinks = array_values(array_unique(array_filter($linkMatches[1], function (string $p) {
        return ! str_starts_with($p, 'http') && ! str_contains($p, 'translations/') && str_contains($p, '/');
    })));

    foreach ($cfg['groups'] as $groupKey => $groupInfo) {
        $isCustomTrack = is_array($groupInfo);
        $vnTitle = $isCustomTrack ? $groupInfo['title'] : $groupInfo;
        $prefixes = $isCustomTrack ? $groupInfo['match'] : [$groupKey];

        $matchedPaths = [];
        foreach ($rawLinks as $lnk) {
            $clean = ltrim($lnk, './');
            foreach ($prefixes as $px) {
                if (str_starts_with($clean, $px.'/') || $clean === $px.'/README.md') {
                    $matchedPaths[] = $clean;
                    break;
                }
            }
        }
        $matchedPaths = array_slice(array_values(array_unique($matchedPaths)), 0, 5);
        if (count($matchedPaths) < 2) {
            continue;
        }

        // Prepare raw fetch URLs (also check Vietnamese translation when prefer_vi)
        $fetchUrls = [];
        foreach ($matchedPaths as $idx => $p) {
            $fetchUrls[$idx.'_en'] = "https://raw.githubusercontent.com/{$repo}/main/{$p}";
            if ($cfg['prefer_vi']) {
                $dir = dirname($p);
                $fetchUrls[$idx.'_vi'] = "https://raw.githubusercontent.com/{$repo}/main/{$dir}/translations/README.vi.md";
            }
        }
        $fetched = httpGetBatch($fetchUrls, 10, 10, 'MS-Lessons');

        $lessons = [];
        $discoveredImg = $isCustomTrack ? ($groupInfo['thumb'] ?? null) : null;
        foreach ($matchedPaths as $idx => $p) {
            $md = ($cfg['prefer_vi'] && ! empty($fetched[$idx.'_vi'])) ? $fetched[$idx.'_vi'] : ($fetched[$idx.'_en'] ?? null);
            if (! $md || mb_strlen($md) < 120) {
                continue;
            }
            $dir = dirname($p);
            if ($discoveredImg === null && preg_match('/!\[[^\]]*\]\(([^)]+\.(?:png|jpg|jpeg))\)/i', $md, $im)) {
                $relImg = ltrim($im[1], './');
                if (! str_starts_with($relImg, 'http')) {
                    if (str_starts_with($relImg, '../sketchnotes') || str_contains($relImg, 'sketchnotes/')) {
                        $sub = substr($relImg, strpos($relImg, 'sketchnotes/'));
                        $discoveredImg = "https://raw.githubusercontent.com/{$repo}/main/{$sub}";
                    } elseif (str_starts_with($relImg, 'images/')) {
                        $discoveredImg = "https://raw.githubusercontent.com/{$repo}/main/{$dir}/{$relImg}";
                    }
                }
            }

            $lTitle = ucwords(str_replace(['_', '-'], ' ', basename($dir)));
            if (preg_match('/^#\s+(.+)$/m', $md, $hm)) {
                $lTitle = cleanText(strip_tags($hm[1]));
            }
            $cleanedMd = trim(preg_replace('/\n{3,}/', "\n\n", $md));
            if (mb_strlen($cleanedMd) > 6000) {
                $cleanedMd = mb_substr($cleanedMd, 0, 6000)."\n\n... (Xem bài đầy đủ trên GitHub {$repo})";
            }
            $lessons[] = [
                'title' => $lTitle,
                'type' => 'text',
                'content' => $cleanedMd,
                'source_url' => "https://github.com/{$repo}/blob/main/{$p}",
            ];
        }

        $finalThumbUrl = $discoveredImg ?: $cfg['default_img'];
        $courseUrl = $isCustomTrack
            ? "https://github.com/{$repo}/tree/main/{$prefixes[0]}"
            : "https://github.com/{$repo}/tree/main/{$groupKey}";

        $addCourse([
            'source' => 'Microsoft Open Curricula',
            'language' => $cfg['prefer_vi'] ? 'vi' : 'en',
            'source_url' => $courseUrl,
            'license' => 'MIT License (Microsoft)',
            'teacher_name' => 'Microsoft Cloud & AI Advocates',
            'title' => "{$cfg['prefix']} {$vnTitle}",
            'description' => "Giáo trình mã nguồn mở chính thức từ Microsoft ({$repo}) — Học phần: {$vnTitle}. Gồm ".count($lessons).' bài học lý thuyết và thực hành chi tiết.',
            'price' => 0,
            'thumbnail_local' => null,
            'thumbnail_remote' => $finalThumbUrl,
            'lessons' => $lessons,
        ], 'ms-'.substr(slugifyAscii($repo.'-'.$groupKey), 0, 38), $finalThumbUrl);
    }
}
echo '  New courses after Microsoft Curricula: '.count($newCourses)."\n";

// =========================================================================
// 2. ADDITIONAL MIT OPENCOURSEWARE COURSES (~10-15 courses via Lecture Notes & Video Galleries)
// =========================================================================
echo "\n[2/2] Scraping additional MIT OpenCourseWare courses (Video & Lecture Notes)...\n";
$mitDepts = [18, 15, 14, 8, 24, 7];
$mitRawMap = [];
foreach ($mitDepts as $dept) {
    $j = json_decode(httpGet("https://api.learn.mit.edu/api/v1/learning_resources/?platform=ocw&department={$dept}&resource_feature=Lecture+Notes&limit=10") ?? '', true);
    foreach ($j['results'] ?? [] as $item) {
        $u = rtrim((string) ($item['url'] ?? ''), '/');
        if ($u !== '' && ! isset($seenUrls[$u]) && ! isset($mitRawMap[$u])) {
            $mitRawMap[$u] = $item;
        }
    }
}
$mitRawMap = array_slice($mitRawMap, 0, 18, true);
$mitHomePages = httpGetBatch(array_combine(array_keys($mitRawMap), array_keys($mitRawMap)), 8, 12, 'MIT-NotesHome');

$noteSectionUrls = [];
foreach ($mitHomePages as $u => $html) {
    if (! $html) {
        continue;
    }
    preg_match_all('/href=["\']([^"\']*\/pages\/[^"\']+)["\']/i', $html, $pm);
    $cand = [];
    foreach ($pm[1] ?? [] as $p) {
        if (str_contains($p, 'privacy') || str_contains($p, 'accessibility') || str_ends_with($p, '/pages/')) {
            continue;
        }
        $full = str_starts_with($p, 'http') ? $p : 'https://ocw.mit.edu'.$p;
        $cand[$full] = $full;
        if (count($cand) >= 5) {
            break;
        }
    }
    foreach ($cand as $idx => $secUrl) {
        $noteSectionUrls[md5($u).'::'.$idx] = $secUrl;
    }
}

$secPages = ! empty($noteSectionUrls) ? httpGetBatch($noteSectionUrls, 10, 10, 'MIT-Pages') : [];
foreach ($mitRawMap as $u => $item) {
    $lessons = [];
    $prefix = md5($u).'::';
    foreach ($secPages as $k => $secHtml) {
        if (! str_starts_with((string) $k, $prefix) || ! $secHtml) {
            continue;
        }
        $secUrl = $noteSectionUrls[$k];
        $lTitle = ucwords(str_replace('-', ' ', basename(rtrim($secUrl, '/'))));
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $secHtml, $h1)) {
            $t = cleanText(strip_tags($h1[1]));
            if ($t !== '' && strlen($t) < 120) {
                $lTitle = $t;
            }
        }
        $text = htmlToReadableText($secHtml);
        if (mb_strlen($text) < 100) {
            continue;
        }
        if (mb_strlen($text) > 5500) {
            $text = mb_substr($text, 0, 5500)."\n\n... (Xem thêm tại: {$secUrl})";
        }
        $lessons[] = [
            'title' => $lTitle,
            'type' => 'text',
            'content' => $text,
            'source_url' => $secUrl,
        ];
    }

    if (count($lessons) < 2) {
        continue;
    }

    $title = cleanText($item['title']);
    $instructor = $item['runs'][0]['instructors'][0]['full_name'] ?? 'MIT OpenCourseWare Faculty';
    $imgUrl = $item['image']['url'] ?? null;
    $desc = cleanText($item['description'] ?? '')."\n\nNguồn: MIT OpenCourseWare (Giấy phép mở CC BY-NC-SA 4.0) - Giảng viên: {$instructor}.";
    $addCourse([
        'source' => 'MIT OpenCourseWare',
        'language' => 'en',
        'source_url' => $item['url'],
        'license' => 'CC BY-NC-SA 4.0',
        'teacher_name' => $instructor,
        'title' => '[MIT OCW] '.$title,
        'description' => trim($desc),
        'price' => 0,
        'thumbnail_local' => null,
        'thumbnail_remote' => $imgUrl,
        'lessons' => $lessons,
    ], 'mit-'.$item['id'].'-'.substr(slugifyAscii($title), 0, 28), $imgUrl);

    if ((count($existingCourses) + count($newCourses)) >= 112) {
        break;
    }
}

// Download thumbnails
echo "\nDownloading ".count($thumbQueue)." thumbnails locally...\n";
$thumbUrls = array_map(fn ($x) => $x['url'], $thumbQueue);
$thumbBins = ! empty($thumbUrls) ? httpGetBatch($thumbUrls, 10, 12, 'Thumbs-Phase2') : [];
foreach ($thumbBins as $idx => $bin) {
    if ($bin !== null) {
        $localPath = saveBinaryImage($bin, $thumbQueue[$idx]['key'], $thumbDir);
        if ($localPath !== null) {
            $newCourses[$idx]['thumbnail_local'] = $localPath;
        }
    }
}

$mergedCourses = array_merge($existingCourses, $newCourses);
$outputPayload = [
    'crawled_at' => date('c'),
    'total_courses' => count($mergedCourses),
    'total_lessons' => array_sum(array_map(fn ($c) => count($c['lessons'] ?? []), $mergedCourses)),
    'sources' => [
        ['name' => 'HowKteam', 'url' => 'https://howkteam.vn/learn'],
        ['name' => 'MIT OpenCourseWare', 'url' => 'https://ocw.mit.edu/'],
        ['name' => 'The Odin Project', 'url' => 'https://github.com/TheOdinProject/curriculum'],
        ['name' => 'Microsoft Open Curricula', 'url' => 'https://github.com/microsoft/Web-Dev-For-Beginners'],
    ],
    'courses' => $mergedCourses,
];

file_put_contents(
    $coursesJsonPath,
    json_encode($outputPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
);

echo "\nDONE Phase 2! Added ".count($newCourses)." courses. Grand total in caodata/courses.json: {$outputPayload['total_courses']} courses ({$outputPayload['total_lessons']} lessons).\n";
