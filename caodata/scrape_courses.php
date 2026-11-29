<?php

declare(strict_types=1);

/**
 * Free Courses Scraper -> caodata/courses.json + caodata/thumbnails/
 * Sources:
 *  1. HowKteam (https://howkteam.vn/learn) - Vietnamese IT courses
 *  2. MIT OpenCourseWare (https://api.learn.mit.edu / https://ocw.mit.edu) - Open CC-BY-NC-SA CS/AI courses
 *  3. The Odin Project Open Curriculum (https://github.com/TheOdinProject/curriculum)
 */
set_time_limit(0);
ini_set('memory_limit', '512M');
if (function_exists('ob_implicit_flush')) {
    ob_implicit_flush(true);
}

$baseDir = __DIR__;
$thumbDir = $baseDir.DIRECTORY_SEPARATOR.'thumbnails';
if (! is_dir($thumbDir)) {
    mkdir($thumbDir, 0777, true);
}

function httpGet(string $url, int $timeout = 12): ?string
{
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
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ($code >= 200 && $code < 300 && is_string($res) && $res !== '') ? $res : null;
}

/**
 * Polite bounded multi-curl batch fetcher with strict wall-clock guard.
 *
 * @param  array<int|string, string>  $urls
 * @return array<int|string, string|null>
 */
function httpGetBatch(array $urls, int $concurrency = 6, int $timeout = 10, string $label = ''): array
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
                CURLOPT_CONNECTTIMEOUT => 5,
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
        if ($label !== '' && (($idx + 1) % 5 === 0 || ($idx + 1) === $totalChunks)) {
            echo "    [{$label}] batch ".($idx + 1)."/{$totalChunks}\n";
        }
        usleep(60000);
    }

    return $results;
}

function saveBinaryImage(string $bin, string $destBaseName, string $thumbDir): ?string
{
    if (strlen($bin) < 500) {
        return null;
    }

    $ext = 'jpg';
    if (str_starts_with($bin, "\x89PNG")) {
        $ext = 'png';
    } elseif (str_starts_with($bin, 'RIFF') && str_contains(substr($bin, 0, 16), 'WEBP')) {
        $ext = 'webp';
    } elseif (str_starts_with($bin, "\xFF\xD8\xFF")) {
        $ext = 'jpg';
    } elseif (str_contains(strtolower(substr($bin, 0, 200)), '<svg')) {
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

$allCourses = [];
$seenTitles = [];
$thumbDownloadQueue = [];

echo "[1/3] Scraping Vietnamese courses from HowKteam...\n";
$hkLearnHtml = httpGet('https://howkteam.vn/learn');
if ($hkLearnHtml) {
    preg_match_all('/href=["\'](\/course\/[a-z0-9\-]+-(\d+))["\']/i', $hkLearnHtml, $hkMatches, PREG_SET_ORDER);
    $hkCourseUrls = [];
    foreach ($hkMatches as $m) {
        $cid = (int) $m[2];
        if (! isset($hkCourseUrls[$cid])) {
            $hkCourseUrls[$cid] = 'https://howkteam.vn'.$m[1];
        }
        if (count($hkCourseUrls) >= 52) {
            break;
        }
    }
    echo '  Discovered '.count($hkCourseUrls)." HowKteam courses.\n";

    $overviewPages = httpGetBatch($hkCourseUrls, 8, 10, 'HK-Overview');
    $lectureListUrls = [];
    foreach ($hkCourseUrls as $cid => $url) {
        $lectureListUrls[$cid] = "https://howkteam.vn/learn/lecturelist?courseId={$cid}";
    }
    $lectureLists = httpGetBatch($lectureListUrls, 8, 10, 'HK-Syllabi');

    $hkParsedMeta = [];
    $allLessonUrlsToFetch = [];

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

        // Fetch up to 6 representative lessons per course cleanly
        $lessonSlice = array_slice($lm, 0, 6);
        $lessonsMeta = [];
        foreach ($lessonSlice as $idx => $item) {
            $lPath = $item[1];
            $lId = (int) $item[2];
            $lTitle = cleanText(strip_tags($item[3]));
            $lTitle = preg_replace('/^\d+\.\s*/', '', $lTitle);
            if ($lTitle === '') {
                $lTitle = 'Bài học '.($idx + 1);
            }
            $key = "{$cid}_{$lId}";
            $allLessonUrlsToFetch[$key] = 'https://howkteam.vn'.$lPath;
            $lessonsMeta[] = [
                'key' => $key,
                'id' => $lId,
                'title' => $lTitle,
                'url' => 'https://howkteam.vn'.$lPath,
            ];
        }

        $seenTitles[mb_strtolower($title)] = true;
        $hkParsedMeta[$cid] = [
            'cid' => $cid,
            'title' => $title,
            'description' => trim($desc),
            'image_url' => $imgUrl,
            'source_url' => $cUrl,
            'lessons_meta' => $lessonsMeta,
        ];
    }

    echo '  Fetching '.count($allLessonUrlsToFetch)." HowKteam lesson pages...\n";
    $lessonHtmlPages = httpGetBatch($allLessonUrlsToFetch, 8, 10, 'HK-Lessons');

    $quickViewUrls = [];
    foreach ($hkParsedMeta as $cid => $meta) {
        foreach ($meta['lessons_meta'] as $lmItem) {
            $page = $lessonHtmlPages[$lmItem['key']] ?? '';
            if (! preg_match('/youtube\.com\/embed\/([a-zA-Z0-9_-]{11})/i', $page)) {
                $quickViewUrls[$lmItem['key']] = 'https://howkteam.vn/learn/quickviewlecturecontent/'.$lmItem['id'];
            }
        }
    }
    echo '  Fetching '.count($quickViewUrls)." HowKteam text-only lesson bodies...\n";
    $quickViewPages = ! empty($quickViewUrls) ? httpGetBatch($quickViewUrls, 8, 10, 'HK-Texts') : [];

    foreach ($hkParsedMeta as $cid => $meta) {
        $lessons = [];
        foreach ($meta['lessons_meta'] as $lmItem) {
            $page = $lessonHtmlPages[$lmItem['key']] ?? '';
            if (preg_match('/youtube\.com\/embed\/([a-zA-Z0-9_-]{11})/i', $page, $ym)) {
                $lessons[] = [
                    'title' => $lmItem['title'],
                    'type' => 'video',
                    'content' => 'https://www.youtube.com/watch?v='.$ym[1],
                    'source_url' => $lmItem['url'],
                ];
            } else {
                $qv = $quickViewPages[$lmItem['key']] ?? '';
                $textBody = $qv ? htmlToReadableText($qv) : '';
                if (mb_strlen($textBody) < 80) {
                    $textBody = "Nội dung bài học: {$lmItem['title']}\n\nThuộc khóa học: {$meta['title']}.\nXem bài gốc tại: {$lmItem['url']}";
                }
                if (mb_strlen($textBody) > 6500) {
                    $textBody = mb_substr($textBody, 0, 6500)."\n\n... (Xem đầy đủ tại nguồn gốc: {$lmItem['url']})";
                }
                $lessons[] = [
                    'title' => $lmItem['title'],
                    'type' => 'text',
                    'content' => $textBody,
                    'source_url' => $lmItem['url'],
                ];
            }
        }

        if (empty($lessons)) {
            continue;
        }

        $courseIdx = count($allCourses);
        $thumbKey = 'hk-'.$cid.'-'.substr(slugifyAscii($meta['title']), 0, 35);
        if (! empty($meta['image_url'])) {
            $thumbDownloadQueue[$courseIdx] = ['key' => $thumbKey, 'url' => $meta['image_url']];
        }

        $allCourses[] = [
            'source' => 'HowKteam',
            'language' => 'vi',
            'source_url' => $meta['source_url'],
            'license' => 'Public Free Education (HowKteam)',
            'teacher_name' => 'Đội ngũ HowKteam',
            'title' => $meta['title'],
            'description' => $meta['description'],
            'price' => 0,
            'thumbnail_local' => null,
            'thumbnail_remote' => $meta['image_url'],
            'lessons' => $lessons,
        ];
    }
    echo '  Collected '.count($allCourses)." valid HowKteam courses.\n";
}

echo "[2/3] Scraping MIT OpenCourseWare CS/AI courses...\n";
$mitListJson = httpGet('https://api.learn.mit.edu/api/v1/learning_resources/?platform=ocw&department=6&resource_feature=Lecture+Videos&limit=25');
$mitItems = json_decode($mitListJson ?? '', true)['results'] ?? [];

$vgUrls = [];
$mitCandidates = [];
foreach ($mitItems as $item) {
    if (count($mitCandidates) >= 15) {
        break;
    }
    $title = trim((string) ($item['title'] ?? ''));
    if ($title === '' || isset($seenTitles[mb_strtolower($title)])) {
        continue;
    }
    $courseUrl = rtrim((string) ($item['url'] ?? ''), '/');
    if ($courseUrl === '') {
        continue;
    }
    $idKey = (string) $item['id'];
    $mitCandidates[$idKey] = $item;
    $vgUrls[$idKey] = $courseUrl.'/video_galleries/lecture-videos/';
}

$vgPages = ! empty($vgUrls) ? httpGetBatch($vgUrls, 6, 10, 'MIT-Galleries') : [];
$videoDataJsonUrls = [];
$mitCourseVideoMap = [];

foreach ($vgPages as $idKey => $vgHtml) {
    if (! $vgHtml) {
        continue;
    }
    preg_match_all('/<a[^>]+href=["\']([^"\']*\/resources\/[^"\']+)["\'][^>]*>(.*?)<\/a>/is', $vgHtml, $vm, PREG_SET_ORDER);
    $uniqueRes = [];
    foreach ($vm as $v) {
        $path = $v[1];
        if (! isset($uniqueRes[$path])) {
            $uniqueRes[$path] = cleanText(strip_tags($v[2]));
        }
        if (count($uniqueRes) >= 6) {
            break;
        }
    }
    foreach ($uniqueRes as $rPath => $vTitle) {
        $fullResUrl = str_starts_with($rPath, 'http') ? rtrim($rPath, '/') : 'https://ocw.mit.edu'.rtrim($rPath, '/');
        $vKey = $idKey.'::'.md5($fullResUrl);
        $videoDataJsonUrls[$vKey] = $fullResUrl.'/data.json';
        $mitCourseVideoMap[$idKey][] = [
            'vkey' => $vKey,
            'title' => $vTitle ?: 'Lecture Video',
            'url' => $fullResUrl,
        ];
    }
}

$videoJsonRes = ! empty($videoDataJsonUrls) ? httpGetBatch($videoDataJsonUrls, 8, 10, 'MIT-Videos') : [];

foreach ($mitCandidates as $idKey => $item) {
    $vList = $mitCourseVideoMap[$idKey] ?? [];
    $lessons = [];
    foreach ($vList as $vItem) {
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
    $seenTitles[mb_strtolower($title)] = true;
    $instructor = $item['runs'][0]['instructors'][0]['full_name'] ?? 'MIT Faculty';
    $imgUrl = $item['image']['url'] ?? null;
    $desc = cleanText($item['description'] ?? '')."\n\nNguồn: MIT OpenCourseWare (Giấy phép mở CC BY-NC-SA 4.0) - Giảng viên: {$instructor}.";

    $courseIdx = count($allCourses);
    $thumbKey = 'mit-'.$idKey.'-'.substr(slugifyAscii($title), 0, 32);
    if (! empty($imgUrl)) {
        $thumbDownloadQueue[$courseIdx] = ['key' => $thumbKey, 'url' => $imgUrl];
    }

    $allCourses[] = [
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
    ];
}
echo '  Total courses after MIT OCW: '.count($allCourses)."\n";

echo "[3/3] Scraping The Odin Project Open Curriculum (GitHub)...\n";
$odinTracks = [
    'foundations' => ['title' => '[The Odin Project] Foundations Web Development', 'desc' => 'Khóa học nhập môn phát triển Web mã nguồn mở: Git, HTML, CSS Flexbox, JavaScript cơ bản và tư duy lập trình.', 'teacher' => 'The Odin Project Community'],
    'intermediate_html_css' => ['title' => '[The Odin Project] Intermediate HTML & CSS', 'desc' => 'Nắm vững HTML biểu mẫu, CSS Grid, Custom Properties, SVG và kỹ thuật thiết kế giao diện responsive chuyên nghiệp.', 'teacher' => 'The Odin Project Community'],
    'advanced_html_css' => ['title' => '[The Odin Project] Advanced HTML & CSS', 'desc' => 'Kỹ thuật Animation, Accessibility (a11y), Responsive Web Design nâng cao và tối ưu trải nghiệm người dùng.', 'teacher' => 'The Odin Project Community'],
    'javascript' => ['title' => '[The Odin Project] Fullstack JavaScript', 'desc' => 'Lập trình JavaScript hiện đại: OOP, Webpack/ES Modules, Async/Await, API, Jest Testing và Computer Science.', 'teacher' => 'The Odin Project Community'],
    'react' => ['title' => '[The Odin Project] Modern React Development', 'desc' => 'Xây dựng ứng dụng SPA với React Hooks, State Management, React Router, Testing và kiến trúc Component.', 'teacher' => 'The Odin Project Community'],
    'nodeJS' => ['title' => '[The Odin Project] NodeJS & Express Backend', 'desc' => 'Phát triển Backend với Node.js, Express, Authentication, RESTful API, Prisma ORM và bảo mật web.', 'teacher' => 'The Odin Project Community'],
    'databases' => ['title' => '[The Odin Project] Databases & SQL Fundamentals', 'desc' => 'Thiết kế cơ sở dữ liệu quan hệ, câu truy vấn SQL, Joins, Aggregation và quản trị dữ liệu hiệu quả.', 'teacher' => 'The Odin Project Community'],
    'git' => ['title' => '[The Odin Project] Git & GitHub Workflow', 'desc' => 'Thành thạo Git workflow, Branching, Merging, Pull Requests và quy trình làm việc nhóm chuyên nghiệp.', 'teacher' => 'The Odin Project Community'],
];

$odinTreeJson = httpGet('https://api.github.com/repos/TheOdinProject/curriculum/git/trees/main?recursive=1');
$odinTree = json_decode($odinTreeJson ?? '', true)['tree'] ?? [];

$odinFilesToFetch = [];
$odinTrackFiles = [];
foreach ($odinTracks as $folder => $meta) {
    $matched = [];
    foreach ($odinTree as $node) {
        if (($node['type'] ?? '') === 'blob' && str_starts_with($node['path'], $folder.'/') && str_ends_with($node['path'], '.md') && ! str_contains(strtolower($node['path']), 'readme')) {
            $matched[] = $node['path'];
        }
    }
    $matched = array_slice($matched, 0, 6);
    foreach ($matched as $path) {
        $rawUrl = 'https://raw.githubusercontent.com/TheOdinProject/curriculum/main/'.$path;
        $k = $folder.'::'.basename($path);
        $odinFilesToFetch[$k] = $rawUrl;
        $odinTrackFiles[$folder][] = ['key' => $k, 'path' => $path, 'url' => $rawUrl];
    }
}

$odinRawMd = ! empty($odinFilesToFetch) ? httpGetBatch($odinFilesToFetch, 8, 10, 'Odin-MD') : [];

foreach ($odinTracks as $folder => $meta) {
    $lessons = [];
    foreach ($odinTrackFiles[$folder] ?? [] as $fInfo) {
        $md = $odinRawMd[$fInfo['key']] ?? '';
        if (mb_strlen($md) < 100) {
            continue;
        }
        $lessonTitle = ucwords(str_replace(['_', '-'], ' ', pathinfo($fInfo['path'], PATHINFO_FILENAME)));
        if (preg_match('/^###?\s+(.+)$/m', $md, $hm)) {
            $lessonTitle = trim($hm[1]);
        }
        $cleanedMd = trim(preg_replace('/\n{3,}/', "\n\n", $md));
        if (mb_strlen($cleanedMd) > 6500) {
            $cleanedMd = mb_substr($cleanedMd, 0, 6500)."\n\n... (Xem bài đầy đủ trên GitHub TheOdinProject)";
        }
        $lessons[] = [
            'title' => $lessonTitle,
            'type' => 'text',
            'content' => $cleanedMd,
            'source_url' => 'https://github.com/TheOdinProject/curriculum/blob/main/'.$fInfo['path'],
        ];
    }

    if (empty($lessons)) {
        continue;
    }

    $allCourses[] = [
        'source' => 'The Odin Project',
        'language' => 'en',
        'source_url' => 'https://github.com/TheOdinProject/curriculum/tree/main/'.$folder,
        'license' => 'Open Source Curriculum (GitHub)',
        'teacher_name' => $meta['teacher'],
        'title' => $meta['title'],
        'description' => $meta['desc'],
        'price' => 0,
        'thumbnail_local' => null,
        'thumbnail_remote' => 'https://www.theodinproject.com/assets/og-logo-dc2c719e.png',
        'lessons' => $lessons,
    ];
}

echo '  Downloading '.count($thumbDownloadQueue)." course thumbnails locally...\n";
$thumbUrlsMap = [];
foreach ($thumbDownloadQueue as $cIdx => $tInfo) {
    $thumbUrlsMap[$cIdx] = $tInfo['url'];
}
$thumbBinaries = ! empty($thumbUrlsMap) ? httpGetBatch($thumbUrlsMap, 8, 10, 'Thumbnails') : [];
foreach ($thumbBinaries as $cIdx => $bin) {
    if ($bin !== null) {
        $localPath = saveBinaryImage($bin, $thumbDownloadQueue[$cIdx]['key'], $thumbDir);
        if ($localPath !== null) {
            $allCourses[$cIdx]['thumbnail_local'] = $localPath;
        }
    }
}

$outputPayload = [
    'crawled_at' => date('c'),
    'total_courses' => count($allCourses),
    'total_lessons' => array_sum(array_map(fn ($c) => count($c['lessons']), $allCourses)),
    'sources' => [
        ['name' => 'HowKteam', 'url' => 'https://howkteam.vn/learn'],
        ['name' => 'MIT OpenCourseWare', 'url' => 'https://ocw.mit.edu/'],
        ['name' => 'The Odin Project', 'url' => 'https://github.com/TheOdinProject/curriculum'],
    ],
    'courses' => $allCourses,
];

file_put_contents(
    $baseDir.DIRECTORY_SEPARATOR.'courses.json',
    json_encode($outputPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
);

echo "DONE! Saved {$outputPayload['total_courses']} courses and {$outputPayload['total_lessons']} lessons into caodata/courses.json\n";
