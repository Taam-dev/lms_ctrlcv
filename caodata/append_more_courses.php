<?php

declare(strict_types=1);

/**
 * Append 50+ NEW Real Open Courses to caodata/courses.json & caodata/thumbnails/
 * Preserves all existing courses (52) and appends ~55-60 deduplicated new courses from:
 *  1. HowKteam remaining Vietnamese IT courses (howkteam.vn)
 *  2. The Odin Project Open Curriculum (10 Fullstack Tracks)
 *  3. MIT OpenCourseWare Lecture Video & Course Series (ocw.mit.edu)
 *  4. Microsoft Open-Source Curricula (Web Dev, ML, Data Science, Generative AI)
 */
set_time_limit(0);
ini_set('memory_limit', '768M');
if (function_exists('ob_implicit_flush')) {
    ob_implicit_flush(true);
}

$baseDir = __DIR__;
$thumbDir = $baseDir.DIRECTORY_SEPARATOR.'thumbnails';
$coursesJsonPath = $baseDir.DIRECTORY_SEPARATOR.'courses.json';

if (! is_dir($thumbDir)) {
    mkdir($thumbDir, 0777, true);
}

function httpGet(string $url, int $timeout = 18): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_LOW_SPEED_LIMIT => 100,
        CURLOPT_LOW_SPEED_TIME => 8,
        CURLOPT_USERAGENT => 'LMS-Mini-EducationalCrawler/1.0 (+https://lms-mini.local)',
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
function httpGetBatch(array $urls, int $concurrency = 8, int $timeout = 12, string $label = ''): array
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
                CURLOPT_LOW_SPEED_LIMIT => 100,
                CURLOPT_LOW_SPEED_TIME => 6,
                CURLOPT_USERAGENT => 'LMS-Mini-EducationalCrawler/1.0 (+https://lms-mini.local)',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$key] = $ch;
        }

        $batchStart = microtime(true);
        do {
            $status = curl_multi_exec($mh, $active);
            if ($active) {
                $rc = curl_multi_select($mh, 0.15);
                if ($rc === -1) {
                    usleep(10000);
                }
            }
            if ((microtime(true) - $batchStart) > ($timeout + 4)) {
                break;
            }
        } while ($active && ($status === CURLM_OK || $status === CURLM_CALL_MULTI_PERFORM));

        foreach ($handles as $key => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $content = curl_multi_getcontent($ch);
            $results[$key] = ($code >= 200 && $code < 300 && is_string($content) && $content !== '') ? $content : null;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }

        curl_multi_close($mh);
        if ($label !== '' && (($idx + 1) % 4 === 0 || ($idx + 1) === $totalChunks)) {
            echo "    [{$label}] batch ".($idx + 1)."/{$totalChunks}\n";
        }
        usleep(50000);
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

function copyLocalImage(string $srcPath, string $destBaseName, string $thumbDir): ?string
{
    if (! is_file($srcPath)) {
        return null;
    }
    $bin = file_get_contents($srcPath);
    if ($bin === false) {
        return null;
    }

    return saveBinaryImage($bin, $destBaseName, $thumbDir);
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

    foreach ($xpath->query('//script|//style|//iframe|//ins|//button|//form') as $node) {
        $node->parentNode?->removeChild($node);
    }
    foreach ($xpath->query('//*[contains(@class, "adsbygoogle") or contains(@class, "btn-download")]') as $node) {
        $node->parentNode?->removeChild($node);
    }

    $rawHtml = $dom->saveHTML() ?: $html;
    $rawHtml = preg_replace('/<\/(h[1-6]|p|div|li|tr|pre|blockquote)>/i', "</$1>\n", $rawHtml);
    $rawHtml = preg_replace('/<br\s*\/?>/i', "\n", $rawHtml);
    $rawHtml = preg_replace('/<li[^>]*>/i', '- ', $rawHtml);

    $text = cleanText(strip_tags($rawHtml));

    $cutMarkers = [
        "\nTải xuống\n",
        "\nNhằm phục vụ mục đích học tập Offline",
        "\nĐừng quên like và share",
    ];
    foreach ($cutMarkers as $marker) {
        $pos = mb_stripos($text, $marker);
        if ($pos !== false && $pos > 200) {
            $text = mb_substr($text, 0, $pos);
        }
    }

    $lines = array_map(fn (string $l) => preg_replace('/[ \t]+/', ' ', trim($l)), explode("\n", $text));
    $cleaned = implode("\n", $lines);
    $cleaned = preg_replace("/\n{3,}/", "\n\n", $cleaned);

    return trim($cleaned);
}

function slugifyAscii(string $str): string
{
    $trans = [
        'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a', 'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
        'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
        'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
        'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'đ' => 'd',
        'À' => 'a', 'Á' => 'a', 'Ạ' => 'a', 'Ả' => 'a', 'Ã' => 'a', 'Â' => 'a', 'Ầ' => 'a', 'Ấ' => 'a', 'Ậ' => 'a', 'Ẩ' => 'a', 'Ẫ' => 'a', 'Ă' => 'a', 'Ằ' => 'a', 'Ắ' => 'a', 'Ặ' => 'a', 'Ẳ' => 'a', 'Ẵ' => 'a',
        'È' => 'e', 'É' => 'e', 'Ẹ' => 'e', 'Ẻ' => 'e', 'Ẽ' => 'e', 'Ê' => 'e', 'Ề' => 'e', 'Ế' => 'e', 'Ệ' => 'e', 'Ể' => 'e', 'Ễ' => 'e',
        'Ì' => 'i', 'Í' => 'i', 'Ị' => 'i', 'Ỉ' => 'i', 'Ĩ' => 'i',
        'Ò' => 'o', 'Ó' => 'o', 'Ọ' => 'o', 'Ỏ' => 'o', 'Õ' => 'o', 'Ô' => 'o', 'Ồ' => 'o', 'Ố' => 'o', 'Ộ' => 'o', 'Ổ' => 'o', 'Ỗ' => 'o', 'Ơ' => 'o', 'Ờ' => 'o', 'Ớ' => 'o', 'Ợ' => 'o', 'Ở' => 'o', 'Ỡ' => 'o',
        'Ù' => 'u', 'Ú' => 'u', 'Ụ' => 'u', 'Ủ' => 'u', 'Ũ' => 'u', 'Ư' => 'u', 'Ừ' => 'u', 'Ứ' => 'u', 'Ự' => 'u', 'Ử' => 'u', 'Ữ' => 'u',
        'Ỳ' => 'y', 'Ý' => 'y', 'Ỵ' => 'y', 'Ỷ' => 'y', 'Ỹ' => 'y', 'Đ' => 'd',
    ];
    $s = strtolower(strtr($str, $trans));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);

    return trim((string) $s, '-') ?: 'course';
}

function downloadAndExtractGithubRepo(string $ownerRepo, string $branch = 'main'): ?string
{
    $tarUrl = "https://codeload.github.com/{$ownerRepo}/tar.gz/refs/heads/{$branch}";
    $slug = str_replace('/', '_', $ownerRepo);
    $tmpRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'caodata_repos_'.$slug.'_'.substr(md5((string) time()), 0, 6);
    if (! is_dir($tmpRoot)) {
        mkdir($tmpRoot, 0777, true);
    }
    $tarPath = $tmpRoot.DIRECTORY_SEPARATOR.'repo.tar.gz';

    $ch = curl_init($tarUrl);
    $fp = fopen($tarPath, 'wb');
    curl_setopt_array($ch, [
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_USERAGENT => 'LMS-Mini-EducationalCrawler/1.0',
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fp);

    if ($code < 200 || $code >= 300 || ! is_file($tarPath) || filesize($tarPath) < 1000) {
        return null;
    }

    $cmd = 'tar -xzf '.escapeshellarg($tarPath).' -C '.escapeshellarg($tmpRoot);
    @exec($cmd, $out, $ret);
    @unlink($tarPath);
    if ($ret !== 0) {
        return null;
    }

    foreach (scandir($tmpRoot) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..' && is_dir($tmpRoot.DIRECTORY_SEPARATOR.$entry)) {
            return $tmpRoot.DIRECTORY_SEPARATOR.$entry;
        }
    }

    return null;
}

function deleteDirRecursive(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $file) {
        $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
    }
    @rmdir($dir);
}

// Load existing courses.json
$existingPayload = file_exists($coursesJsonPath) ? json_decode((string) file_get_contents($coursesJsonPath), true) : [];
$existingCourses = $existingPayload['courses'] ?? [];
$seenTitles = [];
$seenUrls = [];
foreach ($existingCourses as $ec) {
    $seenTitles[mb_strtolower(trim((string) ($ec['title'] ?? '')))] = true;
    $seenUrls[rtrim((string) ($ec['source_url'] ?? ''), '/')] = true;
}

echo 'Loaded '.count($existingCourses)." existing courses from caodata/courses.json.\n";

$newCourses = [];
$thumbQueue = [];
$tempDirsToCleanup = [];

$registerCourse = function (array $course, ?string $thumbUrl = null, ?string $thumbLocalAbs = null, string $thumbKey = '') use (&$newCourses, &$seenTitles, &$seenUrls, &$thumbQueue, $thumbDir): void {
    $titleKey = mb_strtolower(trim((string) $course['title']));
    $urlKey = rtrim((string) $course['source_url'], '/');
    if ($titleKey === '' || isset($seenTitles[$titleKey]) || ($urlKey !== '' && isset($seenUrls[$urlKey]))) {
        return;
    }
    if (empty($course['lessons']) || count($course['lessons']) < 2) {
        return;
    }

    $seenTitles[$titleKey] = true;
    if ($urlKey !== '') {
        $seenUrls[$urlKey] = true;
    }

    $idx = count($newCourses);
    if ($thumbLocalAbs !== null && $thumbKey !== '') {
        $localRel = copyLocalImage($thumbLocalAbs, $thumbKey, $thumbDir);
        if ($localRel !== null) {
            $course['thumbnail_local'] = $localRel;
        }
    }
    if (empty($course['thumbnail_local']) && ! empty($thumbUrl) && $thumbKey !== '') {
        $thumbQueue[$idx] = ['key' => $thumbKey, 'url' => $thumbUrl];
    }

    $newCourses[] = $course;
};

// =========================================================================
// 1. HOWKTEAM REMAINING VIETNAMESE COURSES (~14-15 courses)
// =========================================================================
echo "\n[1/4] Scraping remaining Vietnamese courses from HowKteam...\n";
$hkCourseUrls = [];
foreach (['https://howkteam.vn/learn', 'https://howkteam.vn/learn?page=2'] as $learnPage) {
    $html = httpGet($learnPage);
    if ($html && preg_match_all('/href=["\'](\/course\/[a-z0-9\-]+-(\d+))["\']/i', $html, $hm, PREG_SET_ORDER)) {
        foreach ($hm as $m) {
            $cid = (int) $m[2];
            $fullUrl = 'https://howkteam.vn'.$m[1];
            if (! isset($seenUrls[rtrim($fullUrl, '/')]) && ! isset($hkCourseUrls[$cid])) {
                $hkCourseUrls[$cid] = $fullUrl;
            }
        }
    }
}
echo '  Found '.count($hkCourseUrls)." new HowKteam courses to fetch.\n";

if (! empty($hkCourseUrls)) {
    $overviewPages = httpGetBatch($hkCourseUrls, 8, 12, 'HK-NewOverview');
    $lectureListUrls = [];
    foreach ($hkCourseUrls as $cid => $u) {
        $lectureListUrls[$cid] = "https://howkteam.vn/learn/lecturelist?courseId={$cid}";
    }
    $lectureLists = httpGetBatch($lectureListUrls, 8, 12, 'HK-NewSyllabi');

    $hkMeta = [];
    $allLessonsToFetch = [];
    foreach ($hkCourseUrls as $cid => $cUrl) {
        $cHtml = $overviewPages[$cid] ?? null;
        $lHtml = $lectureLists[$cid] ?? null;
        if (! $cHtml || ! $lHtml) {
            continue;
        }
        preg_match_all('/<a[^>]+href=["\'](\/course\/[^"\']+-(\d+))["\'][^>]*>(.*?)<\/a>/is', $lHtml, $lm, PREG_SET_ORDER);
        if (count($lm) < 2) {
            continue;
        }
        $title = '';
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $cHtml, $h1)) {
            $title = cleanText(strip_tags($h1[1]));
        }
        if ($title === '' && preg_match('/property=["\']og:title["\'][^>]*content=["\']([^"\']+)/is', $cHtml, $ogT)) {
            $title = cleanText(explode('|', $ogT[1])[0]);
        }
        if ($title === '' || isset($seenTitles[mb_strtolower($title)])) {
            continue;
        }
        $desc = '';
        if (preg_match('/property=["\']og:description["\'][^>]*content=["\']([^"\']+)/is', $cHtml, $ogD)) {
            $desc = cleanText($ogD[1]);
        }
        if (mb_strlen($desc) < 40) {
            $desc .= ($desc !== '' ? "\n\n" : '').'Khóa học tiếng Việt miễn phí tổng hợp từ HowKteam gồm '.count($lm).' bài giảng có hệ thống.';
        }
        $imgUrl = null;
        if (preg_match('/property=["\']og:image["\'][^>]*content=["\']([^"\']+)/is', $cHtml, $ogI)) {
            $imgUrl = trim($ogI[1]);
        }
        $lessonsMeta = [];
        foreach (array_slice($lm, 0, 6) as $idx => $item) {
            $lId = (int) $item[2];
            $lTitle = cleanText(strip_tags($item[3]));
            $lTitle = preg_replace('/^\d+\.\s*/', '', $lTitle) ?: ('Bài học '.($idx + 1));
            $k = "{$cid}_{$lId}";
            $allLessonsToFetch[$k] = 'https://howkteam.vn'.$item[1];
            $lessonsMeta[] = ['key' => $k, 'id' => $lId, 'title' => $lTitle, 'url' => 'https://howkteam.vn'.$item[1]];
        }
        $hkMeta[$cid] = ['cid' => $cid, 'title' => $title, 'desc' => trim($desc), 'img' => $imgUrl, 'url' => $cUrl, 'lessons' => $lessonsMeta];
    }

    $lessonHtmls = httpGetBatch($allLessonsToFetch, 8, 12, 'HK-NewLessons');
    $qvUrls = [];
    foreach ($hkMeta as $meta) {
        foreach ($meta['lessons'] as $li) {
            $p = $lessonHtmls[$li['key']] ?? '';
            if (! preg_match('/youtube\.com\/embed\/([a-zA-Z0-9_-]{11})/i', $p)) {
                $qvUrls[$li['key']] = 'https://howkteam.vn/learn/quickviewlecturecontent/'.$li['id'];
            }
        }
    }
    $qvPages = ! empty($qvUrls) ? httpGetBatch($qvUrls, 8, 12, 'HK-NewTexts') : [];

    foreach ($hkMeta as $cid => $meta) {
        $lessons = [];
        foreach ($meta['lessons'] as $li) {
            $p = $lessonHtmls[$li['key']] ?? '';
            if (preg_match('/youtube\.com\/embed\/([a-zA-Z0-9_-]{11})/i', $p, $ym)) {
                $lessons[] = ['title' => $li['title'], 'type' => 'video', 'content' => 'https://www.youtube.com/watch?v='.$ym[1], 'source_url' => $li['url']];
            } else {
                $qv = $qvPages[$li['key']] ?? '';
                $txt = $qv ? htmlToReadableText($qv) : '';
                if (mb_strlen($txt) < 80) {
                    $txt = "Nội dung bài học: {$li['title']}\n\nThuộc khóa học: {$meta['title']}.\nXem bài gốc tại: {$li['url']}";
                }
                if (mb_strlen($txt) > 6500) {
                    $txt = mb_substr($txt, 0, 6500)."\n\n... (Xem đầy đủ tại nguồn gốc: {$li['url']})";
                }
                $lessons[] = ['title' => $li['title'], 'type' => 'text', 'content' => $txt, 'source_url' => $li['url']];
            }
        }
        $registerCourse([
            'source' => 'HowKteam',
            'language' => 'vi',
            'source_url' => $meta['url'],
            'license' => 'Public Free Education (HowKteam)',
            'teacher_name' => 'Đội ngũ HowKteam',
            'title' => $meta['title'],
            'description' => $meta['desc'],
            'price' => 0,
            'thumbnail_local' => null,
            'thumbnail_remote' => $meta['img'],
            'lessons' => $lessons,
        ], $meta['img'], null, 'hk-'.$cid.'-'.substr(slugifyAscii($meta['title']), 0, 32));
    }
}
echo '  New courses added so far: '.count($newCourses)."\n";

// =========================================================================
// 2. THE ODIN PROJECT OPEN CURRICULUM (10 Fullstack Tracks)
// =========================================================================
echo "\n[2/4] Downloading The Odin Project curriculum...\n";
$odinDir = downloadAndExtractGithubRepo('TheOdinProject/curriculum', 'main');
if ($odinDir) {
    $tempDirsToCleanup[] = dirname($odinDir);
    $odinTracks = [
        'foundations' => ['title' => '[The Odin Project] Foundations Web Development', 'desc' => 'Khóa học nhập môn phát triển Web mã nguồn mở: Git, HTML, CSS Flexbox, JavaScript cơ bản và tư duy lập trình.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/6/61/HTML5_logo_and_wordmark.svg'],
        'intermediate_html_css' => ['title' => '[The Odin Project] Intermediate HTML & CSS', 'desc' => 'Nắm vững HTML biểu mẫu, CSS Grid, Custom Properties, SVG và kỹ thuật thiết kế giao diện responsive chuyên nghiệp.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/d/d5/CSS3_logo_and_wordmark.svg'],
        'advanced_html_css' => ['title' => '[The Odin Project] Advanced HTML & CSS', 'desc' => 'Kỹ thuật Animation, Accessibility (a11y), Responsive Web Design nâng cao và tối ưu trải nghiệm người dùng.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/a/ab/Official_CSS_Logo.svg'],
        'javascript' => ['title' => '[The Odin Project] Fullstack JavaScript', 'desc' => 'Lập trình JavaScript hiện đại: OOP, Webpack/ES Modules, Async/Await, API, Jest Testing và Computer Science.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/9/99/Unofficial_JavaScript_logo_2.svg'],
        'react' => ['title' => '[The Odin Project] Modern React Development', 'desc' => 'Xây dựng ứng dụng SPA với React Hooks, State Management, React Router, Testing và kiến trúc Component.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/a/a7/React-icon.svg'],
        'nodeJS' => ['title' => '[The Odin Project] NodeJS & Express Backend', 'desc' => 'Phát triển Backend với Node.js, Express, Authentication, RESTful API, Prisma ORM và bảo mật web.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/d/d9/Node.js_logo.svg'],
        'databases' => ['title' => '[The Odin Project] Databases & SQL Fundamentals', 'desc' => 'Thiết kế cơ sở dữ liệu quan hệ, câu truy vấn SQL, Joins, Aggregation và quản trị dữ liệu hiệu quả.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/2/29/Postgresql_elephant.svg'],
        'git' => ['title' => '[The Odin Project] Git & GitHub Workflow', 'desc' => 'Thành thạo Git workflow, Branching, Merging, Pull Requests và quy trình làm việc nhóm chuyên nghiệp.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/e/e0/Git-logo.svg'],
        'ruby' => ['title' => '[The Odin Project] Ruby Programming Fundamentals', 'desc' => 'Lập trình hướng đối tượng với Ruby, Collections, Enumerables, File I/O, OOP và kiểm thử RSpec.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/7/73/Ruby_logo.svg'],
        'ruby_on_rails' => ['title' => '[The Odin Project] Ruby on Rails Web Framework', 'desc' => 'Xây dựng ứng dụng Web MVC hoàn chỉnh với Ruby on Rails, Active Record, Routing, Auth và API.', 'thumb' => 'https://upload.wikimedia.org/wikipedia/commons/6/62/Ruby_On_Rails_Logo.svg'],
    ];

    foreach ($odinTracks as $folder => $meta) {
        $folderPath = $odinDir.DIRECTORY_SEPARATOR.$folder;
        if (! is_dir($folderPath)) {
            continue;
        }
        $mdFiles = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folderPath, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === 'md' && ! str_contains(strtolower($f->getFilename()), 'readme')) {
                $mdFiles[] = $f->getPathname();
            }
        }
        sort($mdFiles);
        $lessons = [];
        foreach (array_slice($mdFiles, 0, 6) as $fp) {
            $md = (string) file_get_contents($fp);
            if (mb_strlen($md) < 120) {
                continue;
            }
            $relPath = str_replace(['\\', $odinDir.'/'], ['/', ''], str_replace('\\', '/', $fp));
            $lTitle = ucwords(str_replace(['_', '-'], ' ', pathinfo($fp, PATHINFO_FILENAME)));
            if (preg_match('/^###?\s+(.+)$/m', $md, $hm)) {
                $lTitle = cleanText(strip_tags($hm[1]));
            }
            $cleanedMd = trim(preg_replace('/\n{3,}/', "\n\n", $md));
            if (mb_strlen($cleanedMd) > 6000) {
                $cleanedMd = mb_substr($cleanedMd, 0, 6000)."\n\n... (Xem bài đầy đủ trên GitHub TheOdinProject)";
            }
            $lessons[] = [
                'title' => $lTitle,
                'type' => 'text',
                'content' => $cleanedMd,
                'source_url' => 'https://github.com/TheOdinProject/curriculum/blob/main/'.$relPath,
            ];
        }
        $registerCourse([
            'source' => 'The Odin Project',
            'language' => 'en',
            'source_url' => 'https://github.com/TheOdinProject/curriculum/tree/main/'.$folder,
            'license' => 'Open Source Curriculum (GitHub)',
            'teacher_name' => 'The Odin Project Community',
            'title' => $meta['title'],
            'description' => $meta['desc'],
            'price' => 0,
            'thumbnail_local' => null,
            'thumbnail_remote' => $meta['thumb'],
            'lessons' => $lessons,
        ], $meta['thumb'], null, 'odin-'.slugifyAscii($folder));
    }
}
echo '  New courses added after Odin Project: '.count($newCourses)."\n";

// =========================================================================
// 3. MIT OPENCOURSEWARE (~20 Real University Courses with Video Lectures)
// =========================================================================
echo "\n[3/4] Scraping MIT OpenCourseWare courses...\n";
$mitDepts = [18, 15, 14, 8, 1, 2];
$mitRawMap = [];
foreach ($mitDepts as $dept) {
    $j = json_decode(httpGet("https://api.learn.mit.edu/api/v1/learning_resources/?platform=ocw&department={$dept}&resource_feature=Lecture+Videos&limit=12") ?? '', true);
    foreach ($j['results'] ?? [] as $item) {
        $u = rtrim((string) ($item['url'] ?? ''), '/');
        if ($u !== '' && ! isset($seenUrls[$u]) && ! isset($mitRawMap[$u])) {
            $mitRawMap[$u] = $item;
        }
    }
}
$mitRawMap = array_slice($mitRawMap, 0, 28, true);
echo '  Probing '.count($mitRawMap)." MIT OCW candidate courses...\n";

$mitHomePages = httpGetBatch(array_combine(array_keys($mitRawMap), array_keys($mitRawMap)), 8, 12, 'MIT-Home');
$galleryUrls = [];
foreach ($mitHomePages as $u => $html) {
    if (! $html) {
        continue;
    }
    if (preg_match('/href=["\']([^"\']*\/video_galleries\/[^"\']+)["\']/i', $html, $gm)) {
        $gPath = $gm[1];
        $galleryUrls[$u] = str_starts_with($gPath, 'http') ? $gPath : 'https://ocw.mit.edu'.$gPath;
    }
}
$galleryPages = ! empty($galleryUrls) ? httpGetBatch($galleryUrls, 8, 12, 'MIT-Galleries') : [];

$videoJsonUrls = [];
$mitVideoMap = [];
foreach ($galleryPages as $u => $gHtml) {
    if (! $gHtml) {
        continue;
    }
    preg_match_all('/<a[^>]+href=["\']([^"\']*\/resources\/[^"\']+)["\'][^>]*>(.*?)<\/a>/is', $gHtml, $vm, PREG_SET_ORDER);
    $unique = [];
    foreach ($vm as $v) {
        $p = $v[1];
        if (! isset($unique[$p])) {
            $unique[$p] = cleanText(strip_tags($v[2]));
        }
        if (count($unique) >= 6) {
            break;
        }
    }
    foreach ($unique as $rPath => $vTitle) {
        $fullRes = str_starts_with($rPath, 'http') ? rtrim($rPath, '/') : 'https://ocw.mit.edu'.rtrim($rPath, '/');
        $vk = md5($u).'::'.md5($fullRes);
        $videoJsonUrls[$vk] = $fullRes.'/data.json';
        $mitVideoMap[$u][] = ['vkey' => $vk, 'title' => $vTitle ?: 'Lecture Video', 'url' => $fullRes];
    }
}
$videoJsonRes = ! empty($videoJsonUrls) ? httpGetBatch($videoJsonUrls, 8, 12, 'MIT-Videos') : [];

foreach ($mitRawMap as $u => $item) {
    $lessons = [];
    foreach ($mitVideoMap[$u] ?? [] as $vItem) {
        $data = json_decode($videoJsonRes[$vItem['vkey']] ?? '', true);
        $ytId = $data['youtube_id'] ?? $data['video_metadata']['youtube_id'] ?? null;
        if ($ytId && preg_match('/^[a-zA-Z0-9_-]{11}$/', $ytId)) {
            $lessons[] = [
                'title' => cleanText($data['title'] ?? $vItem['title']),
                'type' => 'video',
                'content' => 'https://www.youtube.com/watch?v='.$ytId,
                'source_url' => $vItem['url'],
            ];
        }
    }
    if (count($lessons) < 2) {
        continue;
    }
    $title = cleanText($item['title']);
    $instructor = $item['runs'][0]['instructors'][0]['full_name'] ?? 'MIT OpenCourseWare Faculty';
    $imgUrl = $item['image']['url'] ?? null;
    $desc = cleanText($item['description'] ?? '')."\n\nNguồn: MIT OpenCourseWare (Giấy phép mở CC BY-NC-SA 4.0) - Giảng viên: {$instructor}.";
    $registerCourse([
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
    ], $imgUrl, null, 'mit-'.$item['id'].'-'.substr(slugifyAscii($title), 0, 28));
}
echo '  New courses added after MIT OCW: '.count($newCourses)."\n";

// =========================================================================
// 4. MICROSOFT OPEN-SOURCE CURRICULA (Web Dev, ML, Data Science, GenAI)
// =========================================================================
echo "\n[4/4] Scraping Microsoft Open-Source Curricula...\n";
$msRepos = [
    [
        'repo' => 'microsoft/Web-Dev-For-Beginners',
        'prefix' => '[Microsoft Web Dev]',
        'prefer_vi' => true,
        'modules' => [
            '1-getting-started-lessons' => 'Nhập môn Phát triển Web & Công cụ Lập trình',
            '2-js-basics' => 'JavaScript Cơ bản & Cấu trúc Điều khiển',
            '3-terrarium' => 'Xây dựng Terrarium Tương tác với HTML/CSS & DOM',
            '4-typing-game' => 'Lập trình Game Gõ Phím với JavaScript Events',
            '5-browser-extension' => 'Phát triển Browser Extension & Gọi API Web',
            '6-space-game' => 'Lập trình Game Không Gian với HTML5 Canvas',
            '7-bank-project' => 'Xây dựng Ứng dụng Ngân hàng SPA & Routing',
        ],
    ],
    [
        'repo' => 'microsoft/ML-For-Beginners',
        'prefix' => '[Microsoft Machine Learning]',
        'prefer_vi' => false,
        'modules' => [
            '1-Introduction' => 'Nhập môn Machine Learning & Lịch sử AI',
            '2-Regression' => 'Thuật toán Hồi quy (Regression) với Scikit-Learn',
            '3-Classification' => 'Thuật toán Phân loại (Classification) Thực chiến',
            '4-Clustering' => 'Phân cụm Dữ liệu (Clustering) K-Means',
            '5-NLP' => 'Xử lý Ngôn ngữ Tự nhiên (NLP) với Python',
            '6-TimeSeries' => 'Phân tích & Dự báo Chuỗi Thời gian (Time Series)',
            '7-Reinforcement' => 'Học tăng cường (Reinforcement Learning) Q-Learning',
        ],
    ],
    [
        'repo' => 'microsoft/Data-Science-For-Beginners',
        'prefix' => '[Microsoft Data Science]',
        'prefer_vi' => false,
        'modules' => [
            '1-Introduction' => 'Nhập môn Khoa học Dữ liệu & Đạo đức Dữ liệu',
            '2-Working-With-Data' => 'Làm việc với Cơ sở dữ liệu & Python DataFrames',
            '3-Data-Visualization' => 'Trực quan hóa Dữ liệu (Data Visualization)',
            '4-Data-Science-Lifecycle' => 'Vòng đời Dự án Khoa học Dữ liệu',
            '5-Data-Science-In-Cloud' => 'Khoa học Dữ liệu trên Nền tảng Đám mây',
        ],
    ],
];

foreach ($msRepos as $repoCfg) {
    $repoDir = downloadAndExtractGithubRepo($repoCfg['repo'], 'main');
    if (! $repoDir) {
        echo "  Failed to extract {$repoCfg['repo']}\n";

        continue;
    }
    $tempDirsToCleanup[] = dirname($repoDir);

    // Gather fallback sketchnotes/images inside repo
    $repoImages = [];
    $imgIt = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($repoDir, RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($imgIt as $f) {
        if ($f->isFile() && preg_match('/^(png|jpg|jpeg)$/i', $f->getExtension())) {
            $pLower = strtolower($f->getPathname());
            if ((str_contains($pLower, 'sketchnote') || str_contains($pLower, 'banner') || str_contains($pLower, 'title') || str_contains($pLower, 'images')) && filesize($f->getPathname()) >= 8000) {
                $repoImages[] = $f->getPathname();
            }
        }
    }
    sort($repoImages);

    $modIdx = 0;
    foreach ($repoCfg['modules'] as $modFolder => $vnTitle) {
        $modPath = $repoDir.DIRECTORY_SEPARATOR.$modFolder;
        if (! is_dir($modPath)) {
            continue;
        }

        // Collect lessons inside module (prefer Vietnamese translations if present)
        $lessonDirs = [];
        foreach (scandir($modPath) ?: [] as $sub) {
            if ($sub !== '.' && $sub !== '..' && is_dir($modPath.DIRECTORY_SEPARATOR.$sub) && preg_match('/^\d/', $sub)) {
                $lessonDirs[] = $modPath.DIRECTORY_SEPARATOR.$sub;
            }
        }
        sort($lessonDirs);

        $lessons = [];
        $moduleImg = null;
        foreach (array_slice($lessonDirs, 0, 5) as $lDir) {
            $mdFile = null;
            if ($repoCfg['prefer_vi']) {
                $viPath = $lDir.DIRECTORY_SEPARATOR.'translations'.DIRECTORY_SEPARATOR.'README.vi.md';
                if (is_file($viPath)) {
                    $mdFile = $viPath;
                }
            }
            if (! $mdFile && is_file($lDir.DIRECTORY_SEPARATOR.'README.md')) {
                $mdFile = $lDir.DIRECTORY_SEPARATOR.'README.md';
            }
            if (! $mdFile) {
                continue;
            }

            $md = (string) file_get_contents($mdFile);
            if (mb_strlen($md) < 150) {
                continue;
            }

            // Look for image inside lesson folder
            if ($moduleImg === null) {
                $lImgDir = $lDir.DIRECTORY_SEPARATOR.'images';
                if (is_dir($lImgDir)) {
                    foreach (scandir($lImgDir) ?: [] as $imgFile) {
                        if (preg_match('/\.(png|jpg|jpeg)$/i', $imgFile) && filesize($lImgDir.DIRECTORY_SEPARATOR.$imgFile) >= 8000) {
                            $moduleImg = $lImgDir.DIRECTORY_SEPARATOR.$imgFile;
                            break;
                        }
                    }
                }
            }

            $lTitle = ucwords(str_replace(['_', '-'], ' ', basename($lDir)));
            if (preg_match('/^#\s+(.+)$/m', $md, $hm)) {
                $lTitle = cleanText(strip_tags($hm[1]));
            }
            $cleanedMd = trim(preg_replace('/\n{3,}/', "\n\n", $md));
            if (mb_strlen($cleanedMd) > 6000) {
                $cleanedMd = mb_substr($cleanedMd, 0, 6000)."\n\n... (Xem bài đầy đủ trên GitHub {$repoCfg['repo']})";
            }
            $relMd = str_replace(['\\', $repoDir.'/'], ['/', ''], str_replace('\\', '/', $mdFile));
            $lessons[] = [
                'title' => $lTitle,
                'type' => 'text',
                'content' => $cleanedMd,
                'source_url' => "https://github.com/{$repoCfg['repo']}/blob/main/{$relMd}",
            ];
        }

        if (count($lessons) < 2) {
            continue;
        }

        if ($moduleImg === null && ! empty($repoImages)) {
            $moduleImg = $repoImages[$modIdx % count($repoImages)];
        }
        $modIdx++;

        $courseTitle = "{$repoCfg['prefix']} {$vnTitle}";
        $sourceUrl = "https://github.com/{$repoCfg['repo']}/tree/main/{$modFolder}";
        $thumbKey = 'ms-'.substr(slugifyAscii($repoCfg['repo'].'-'.$modFolder), 0, 42);

        $registerCourse([
            'source' => 'Microsoft Open Curricula',
            'language' => $repoCfg['prefer_vi'] ? 'vi' : 'en',
            'source_url' => $sourceUrl,
            'license' => 'MIT License (Microsoft)',
            'teacher_name' => 'Microsoft Cloud & AI Advocates',
            'title' => $courseTitle,
            'description' => "Giáo trình mã nguồn mở chính thức từ Microsoft ({$repoCfg['repo']}) — Học phần: {$vnTitle}. Bao gồm ".count($lessons).' bài giảng lý thuyết và thực hành chi tiết.',
            'price' => 0,
            'thumbnail_local' => null,
            'thumbnail_remote' => "https://raw.githubusercontent.com/{$repoCfg['repo']}/main/sketchnotes/00-Title.png",
            'lessons' => $lessons,
        ], null, $moduleImg, $thumbKey);
    }
}
echo '  Total NEW courses collected: '.count($newCourses)."\n";

// Download remote thumbnails queued for HowKteam / Odin / MIT OCW
echo "\nDownloading ".count($thumbQueue)." remote course thumbnails locally...\n";
$thumbUrls = array_map(fn ($x) => $x['url'], $thumbQueue);
$thumbBins = ! empty($thumbUrls) ? httpGetBatch($thumbUrls, 8, 12, 'New-Thumbs') : [];
foreach ($thumbBins as $idx => $bin) {
    if ($bin !== null) {
        $localPath = saveBinaryImage($bin, $thumbQueue[$idx]['key'], $thumbDir);
        if ($localPath !== null) {
            $newCourses[$idx]['thumbnail_local'] = $localPath;
        }
    }
}

foreach ($tempDirsToCleanup as $d) {
    deleteDirRecursive($d);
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

echo "\nDONE! Appended ".count($newCourses)." NEW courses. Total courses in caodata/courses.json: {$outputPayload['total_courses']} ({$outputPayload['total_lessons']} lessons).\n";
