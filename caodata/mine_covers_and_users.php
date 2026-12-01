<?php

declare(strict_types=1);
use Database\Seeders\CrawledCoursesSeeder;

/**
 * Audit caodata/courses.json cover images (keeping only courses with genuine raster cover images)
 * and mine real instructor & community student accounts into caodata/users.json + caodata/avatars/.
 */
$baseDir = dirname(__DIR__);
require_once $baseDir.'/vendor/autoload.php';

$caoDir = __DIR__;
$coursesJsonPath = $caoDir.'/courses.json';
$usersJsonPath = $caoDir.'/users.json';
$avatarsDir = $caoDir.'/avatars';
$thumbsDir = $caoDir.'/thumbnails';

if (! is_dir($avatarsDir)) {
    mkdir($avatarsDir, 0775, true);
}

$raw = json_decode((string) file_get_contents($coursesJsonPath), true);
if (! is_array($raw) || empty($raw['courses'])) {
    fwrite(STDERR, "Invalid or empty caodata/courses.json\n");
    exit(1);
}

$courses = $raw['courses'];

function httpGet(string $url, array $headers = []): array
{
    $ch = curl_init($url);
    $reqHeaders = array_merge([
        'Accept: text/html,application/json,application/xhtml+xml;q=0.9,*/*;q=0.8',
    ], $headers);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'LMSMini-CourseMiner/1.0 (+https://github.com)',
        CURLOPT_HTTPHEADER => $reqHeaders,
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    return [
        'code' => $code,
        'body' => is_string($body) ? $body : '',
        'content_type' => $contentType,
    ];
}

function viToAscii(string $text): string
{
    $map = [
        'à' => 'a', 'á' => 'a', 'ạ' => 'a', 'ả' => 'a', 'ã' => 'a', 'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ậ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ặ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a',
        'è' => 'e', 'é' => 'e', 'ẹ' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ệ' => 'e', 'ể' => 'e', 'ễ' => 'e',
        'ì' => 'i', 'í' => 'i', 'ị' => 'i', 'ỉ' => 'i', 'ĩ' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ọ' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ộ' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ợ' => 'o', 'ở' => 'o', 'ỡ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'ụ' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ự' => 'u', 'ử' => 'u', 'ữ' => 'u',
        'ỳ' => 'y', 'ý' => 'y', 'ỵ' => 'y', 'ỷ' => 'y', 'ỹ' => 'y',
        'đ' => 'd',
        'À' => 'a', 'Á' => 'a', 'Ạ' => 'a', 'Ả' => 'a', 'Ã' => 'a', 'Â' => 'a', 'Ầ' => 'a', 'Ấ' => 'a', 'Ậ' => 'a', 'Ẩ' => 'a', 'Ẫ' => 'a', 'Ă' => 'a', 'Ằ' => 'a', 'Ắ' => 'a', 'Ặ' => 'a', 'Ẳ' => 'a', 'Ẵ' => 'a',
        'È' => 'e', 'É' => 'e', 'Ẹ' => 'e', 'Ẻ' => 'e', 'Ẽ' => 'e', 'Ê' => 'e', 'Ề' => 'e', 'Ế' => 'e', 'Ệ' => 'e', 'Ể' => 'e', 'Ễ' => 'e',
        'Ì' => 'i', 'Í' => 'i', 'Ị' => 'i', 'Ỉ' => 'i', 'Ĩ' => 'i',
        'Ò' => 'o', 'Ó' => 'o', 'Ọ' => 'o', 'Ỏ' => 'o', 'Õ' => 'o', 'Ô' => 'o', 'Ồ' => 'o', 'Ố' => 'o', 'Ộ' => 'o', 'Ổ' => 'o', 'Ỗ' => 'o', 'Ơ' => 'o', 'Ờ' => 'o', 'Ớ' => 'o', 'Ợ' => 'o', 'Ở' => 'o', 'Ỡ' => 'o',
        'Ù' => 'u', 'Ú' => 'u', 'Ụ' => 'u', 'Ủ' => 'u', 'Ũ' => 'u', 'Ư' => 'u', 'Ừ' => 'u', 'Ứ' => 'u', 'Ự' => 'u', 'Ử' => 'u', 'Ữ' => 'u',
        'Ỳ' => 'y', 'Ý' => 'y', 'Ỵ' => 'y', 'Ỷ' => 'y', 'Ỹ' => 'y',
        'Đ' => 'd',
    ];
    $ascii = strtr($text, $map);
    if (function_exists('iconv')) {
        $conv = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $ascii);
        if (is_string($conv) && $conv !== '') {
            $ascii = $conv;
        }
    }

    return strtolower($ascii);
}

function makeSlug(string $text): string
{
    $clean = preg_replace('/^(?:prof\.?|dr\.?|mr\.?|ms\.?|ths\.?|ts\.?|pgs\.?)\s+/iu', '', trim($text)) ?? trim($text);
    $ascii = viToAscii($clean);
    $slug = preg_replace('/[^a-z0-9]+/', '.', $ascii) ?? '';
    $slug = trim($slug, '.');

    return $slug !== '' ? $slug : 'user';
}

function isValidRasterCover(string $absPath): bool
{
    if (! is_file($absPath)) {
        return false;
    }
    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    if ($ext === 'svg' || $ext === '') {
        return false;
    }
    $size = filesize($absPath);
    if ($size === false || $size < 5000) {
        return false;
    }
    $info = @getimagesize($absPath);
    if (! is_array($info)) {
        return false;
    }
    [$w, $h] = [$info[0] ?? 0, $info[1] ?? 0];
    if ($w < 250 || $h < 120) {
        return false;
    }
    // Reject ultra-thin divider banners such as 826x36
    if ($h < ($w * 0.22)) {
        return false;
    }

    return true;
}

function downloadImageFile(string $url, string $destWithoutExt): ?string
{
    if ($url === '' || str_contains($url, '/Content/images/avatar/avatar.png')) {
        return null;
    }

    foreach (['jpg', 'jpeg', 'png', 'webp'] as $tryExt) {
        $existing = $destWithoutExt.'.'.$tryExt;
        if (is_file($existing) && filesize($existing) > 800 && @getimagesize($existing) !== false) {
            return basename($existing);
        }
    }

    $res = httpGet($url);
    if ($res['code'] !== 200 || strlen($res['body']) < 800) {
        return null;
    }

    $imgInfo = @getimagesizefromstring($res['body']);
    if (! is_array($imgInfo)) {
        return null;
    }

    $mime = $imgInfo['mime'] ?? '';
    $ext = match ($mime) {
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        default => 'jpg',
    };

    $target = $destWithoutExt.'.'.$ext;
    file_put_contents($target, $res['body']);

    return basename($target);
}

function fetchMitProfessorAvatar(string $fullName): ?string
{
    $cleanName = trim((string) preg_replace('/^(?:Prof\.?|Dr\.?|Mr\.?|Ms\.?)\s+/iu', '', $fullName));
    if ($cleanName === '') {
        return null;
    }

    $slug = str_replace(' ', '_', $cleanName);
    $res = httpGet('https://en.wikipedia.org/api/rest_v1/page/summary/'.rawurlencode($slug));
    if ($res['code'] !== 200) {
        return null;
    }

    $data = json_decode($res['body'], true);
    if (! is_array($data) || empty($data['thumbnail']['source'])) {
        return null;
    }

    $context = strtolower(($data['description'] ?? '').' '.($data['extract'] ?? ''));
    if (! preg_match('/mit|massachusetts institute|professor|mathematician|computer scientist|economist|sloan|scientist|engineer/', $context)) {
        return null;
    }

    return (string) $data['thumbnail']['source'];
}

echo "Step 1: Fixing known Microsoft 7-bank & checking AI lesson 4 cover...\n";
foreach ($courses as &$c) {
    if (($c['title'] ?? '') === '[Microsoft Web Dev] Xây dựng Ứng dụng Ngân hàng SPA') {
        $bankImgUrl = 'https://raw.githubusercontent.com/microsoft/Web-Dev-For-Beginners/main/7-bank-project/images/screen1.png';
        $saved = downloadImageFile($bankImgUrl, $thumbsDir.'/ms-microsoft-web-dev-for-beginners-7-bank-cover');
        if ($saved !== null) {
            $oldAbs = ! empty($c['thumbnail_local']) ? ($caoDir.'/'.$c['thumbnail_local']) : '';
            if ($oldAbs !== '' && is_file($oldAbs) && basename($oldAbs) !== $saved) {
                @unlink($oldAbs);
            }
            $c['thumbnail_remote'] = $bankImgUrl;
            $c['thumbnail_local'] = 'thumbnails/'.$saved;
            echo "  Upgraded 7-bank cover -> thumbnails/{$saved}\n";
        }
    }

    if (($c['title'] ?? '') === '[Microsoft AI] Thị giác Máy tính (CNN & Nhận diện Ảnh)') {
        $cvReadme = httpGet('https://raw.githubusercontent.com/microsoft/AI-For-Beginners/main/lessons/4-ComputerVision/README.md');
        if ($cvReadme['code'] === 200 && preg_match_all('/!\[[^\]]*\]\(([^)]+)\)/', $cvReadme['body'], $imgMatches)) {
            foreach ($imgMatches[1] as $imgRef) {
                if (preg_match('/sketchnote|cnn|conv|vision|banner/i', $imgRef) || ! str_contains($imgRef, 'http')) {
                    $resolved = str_starts_with($imgRef, 'http')
                        ? $imgRef
                        : 'https://raw.githubusercontent.com/microsoft/AI-For-Beginners/main/lessons/4-ComputerVision/'.ltrim($imgRef, './');
                    $saved = downloadImageFile($resolved, $thumbsDir.'/ms-microsoft-ai-for-beginners-cv-cover');
                    if ($saved !== null && isValidRasterCover($thumbsDir.'/'.$saved)) {
                        $c['thumbnail_remote'] = $resolved;
                        $c['thumbnail_local'] = 'thumbnails/'.$saved;
                        echo "  Upgraded MS AI Computer Vision cover -> thumbnails/{$saved}\n";
                        break;
                    }
                }
            }
        }
    }
}
unset($c);

echo "\nStep 2: Filtering courses to keep ONLY courses with valid raster covers...\n";
$keptCourses = [];
$droppedCourses = [];
foreach ($courses as $c) {
    $localRel = (string) ($c['thumbnail_local'] ?? '');
    $abs = $localRel !== '' ? ($caoDir.'/'.$localRel) : '';
    if ($abs !== '' && isValidRasterCover($abs)) {
        $keptCourses[] = $c;
    } else {
        $droppedCourses[] = [
            'title' => $c['title'] ?? '',
            'source' => $c['source'] ?? '',
            'thumb' => $localRel,
        ];
        if ($abs !== '' && is_file($abs)) {
            @unlink($abs);
        }
    }
}
echo '  Kept: '.count($keptCourses).' | Dropped (no real raster cover): '.count($droppedCourses)."\n";
foreach ($droppedCourses as $d) {
    echo "    - DROPPED [{$d['source']}] {$d['title']} ({$d['thumb']})\n";
}

$courses = $keptCourses;

echo "\nStep 3: Mining REAL GitHub instructors for Microsoft & Odin React...\n";
$githubLoginsToFetch = [
    'microsoft_web_1' => ['login' => 'jlooper', 'fallback_name' => 'Jen Looper', 'fallback_title' => 'Cloud Advocate Lead'],
    'microsoft_web_2' => ['login' => 'softchris', 'fallback_name' => 'Chris Noring', 'fallback_title' => 'Senior Cloud Advocate'],
    'microsoft_web_3' => ['login' => 'skytin1004', 'fallback_name' => 'Yohan Lasorsa', 'fallback_title' => 'Senior Cloud Advocate'],
    'microsoft_ml' => ['login' => 'jlooper', 'fallback_name' => 'Jen Looper', 'fallback_title' => 'Cloud Advocate Lead'],
    'microsoft_ds_1' => ['login' => 'leestott', 'fallback_name' => 'Lee Stott', 'fallback_title' => 'Principal Cloud Advocate'],
    'microsoft_ds_2' => ['login' => 'paladique', 'fallback_name' => 'Jasmine Greenaway', 'fallback_title' => 'Senior Cloud Advocate'],
    'microsoft_ai_1' => ['login' => 'shwars', 'fallback_name' => 'Dmitry Soshnikov', 'fallback_title' => 'Principal Cloud Advocate AI'],
    'microsoft_ai_2' => ['login' => 'BethanyJep', 'fallback_name' => 'Bethany Jepchumba', 'fallback_title' => 'Cloud Advocate AI'],
    'odin_react' => ['login' => 'KevinMulhern', 'fallback_name' => 'Kevin Mulhern', 'fallback_title' => 'Core Maintainer, The Odin Project'],
];

$githubProfiles = [];
foreach ($githubLoginsToFetch as $meta) {
    $login = $meta['login'];
    if (isset($githubProfiles[$login])) {
        continue;
    }
    $ghRes = httpGet("https://api.github.com/users/{$login}");
    $ghData = ($ghRes['code'] === 200) ? json_decode($ghRes['body'], true) : null;
    $rawGhName = is_array($ghData) && ! empty($ghData['name']) ? trim((string) $ghData['name']) : '';
    $realName = ($rawGhName !== '' && str_contains($rawGhName, ' ') && ! str_contains(mb_strtolower($rawGhName), 'pikach'))
        ? $rawGhName
        : $meta['fallback_name'];
    $avatarRemote = is_array($ghData) && ! empty($ghData['avatar_url'])
        ? (string) $ghData['avatar_url']
        : "https://avatars.githubusercontent.com/{$login}";
    $profileUrl = "https://github.com/{$login}";
    $slug = makeSlug($realName);
    $avatarSaved = downloadImageFile($avatarRemote, $avatarsDir.'/gh-'.$slug);
    $githubProfiles[$login] = [
        'name' => $realName,
        'login' => $login,
        'source_url' => $profileUrl,
        'avatar_remote' => $avatarRemote,
        'avatar_local' => $avatarSaved ? ('avatars/'.$avatarSaved) : null,
    ];
    echo "  GitHub user {$login} => {$realName} (avatar=".($avatarSaved ?? 'none').")\n";
    usleep(120000);
}

echo "\nStep 4: Mining REAL instructors & community commenters from HowKteam (64 courses)...\n";
$howkCache = [];
$howkCommenters = [];

foreach ($courses as &$c) {
    $src = (string) ($c['source'] ?? '');
    if ($src !== 'HowKteam') {
        continue;
    }
    $url = (string) ($c['source_url'] ?? '');
    if ($url === '') {
        continue;
    }

    if (! isset($howkCache[$url])) {
        $res = httpGet($url);
        $howkCache[$url] = $res;
        usleep(120000);
    } else {
        $res = $howkCache[$url];
    }

    $authors = [];
    if ($res['code'] === 200 && $res['body'] !== '') {
        $html = $res['body'];

        // 1) Parse Tác giả/Dịch giả block: useravatar-edit-container
        if (preg_match('/useravatar-edit-container[^>]*>(.*?)<\/div>/isu', $html, $block)) {
            if (preg_match_all('/<a[^>]+href="(\/users\/([^"\/?#]+))"[^>]*class="[^"]*useravatar-edit[^"]*"[^>]*>(.*?)<\/a>/isu', $block[1], $am, PREG_SET_ORDER)) {
                foreach ($am as $match) {
                    $uuid = trim($match[2]);
                    $inner = $match[3];
                    $name = '';
                    if (preg_match('/<span[^>]*>(.*?)<\/span>/isu', $inner, $sm)) {
                        $name = html_entity_decode(strip_tags($sm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
                    }
                    $avatar = '';
                    if (preg_match('/<img[^>]+src="([^"]+)"/iu', $inner, $im)) {
                        $avatar = html_entity_decode(trim($im[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                    if ($name !== '') {
                        $authors[] = [
                            'uuid' => $uuid,
                            'name' => $name,
                            'source_url' => 'https://howkteam.vn/users/'.$uuid,
                            'avatar_remote' => str_starts_with($avatar, 'http') ? $avatar : '',
                        ];
                    }
                }
            }
        }

        // 2) Fallback: primary course owner link (.link-effect font-w600 text-primary)
        if (empty($authors) && preg_match('/<a[^>]+class="[^"]*link-effect[^"]*font-w600[^"]*"[^>]+href="(\/users\/([^"\/?#]+))"[^>]*>(.*?)<\/a>/isu', $html, $fm)) {
            $name = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($fm[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
            if ($name !== '') {
                $authors[] = [
                    'uuid' => trim($fm[2]),
                    'name' => $name,
                    'source_url' => 'https://howkteam.vn/users/'.trim($fm[2]),
                    'avatar_remote' => '',
                ];
            }
        }

        // 3) Collect real commenters as student accounts (prioritizing ones with Cloudinary avatars)
        if (preg_match_all('/<a[^>]+href="(\/users\/([^"\/?#]+))"[^>]*>\s*<img[^>]+class="[^"]*avatar[^"]*"[^>]+src="([^"]+)"[^>]*>\s*<\/a>.*?<a[^>]+class="comment-author-name"[^>]+href="\/users\/\2"[^>]*>(.*?)<\/a>/isu', $html, $cm, PREG_SET_ORDER)) {
            foreach ($cm as $cMatch) {
                $cUuid = trim($cMatch[2]);
                $cAvatar = html_entity_decode(trim($cMatch[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $cName = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($cMatch[4]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
                if ($cName !== '' && mb_strlen($cName) >= 2 && mb_strlen($cName) <= 60) {
                    $isRealAvatar = str_starts_with($cAvatar, 'http') && ! str_contains($cAvatar, 'avatar.png');
                    if (! isset($howkCommenters[$cUuid]) || ($isRealAvatar && empty($howkCommenters[$cUuid]['avatar_remote']))) {
                        $howkCommenters[$cUuid] = [
                            'uuid' => $cUuid,
                            'name' => $cName,
                            'source_url' => 'https://howkteam.vn/users/'.$cUuid,
                            'avatar_remote' => $isRealAvatar ? $cAvatar : '',
                        ];
                    }
                }
            }
        }
    }

    // Always check lesson text "Tạo bởi ..." for specific named authors too
    foreach ($c['lessons'] ?? [] as $l) {
        if (preg_match('/Tạo bởi\s+([^\r\n]+)/u', $l['content'] ?? '', $lm)) {
            $lName = trim($lm[1]);
            if ($lName !== '' && mb_strlen($lName) <= 50) {
                $authors[] = [
                    'uuid' => '',
                    'name' => $lName,
                    'source_url' => $url,
                    'avatar_remote' => '',
                ];
                break;
            }
        }
    }

    // Prefer specific individual author over generic Kteam/HowKteam/K9 when a specific author is present
    $chosen = null;
    foreach ($authors as $a) {
        $lower = mb_strtolower($a['name']);
        if (! in_array($lower, ['kteam', 'howkteam', 'k9', 'đội ngũ howkteam'], true)) {
            $chosen = $a;
            break;
        }
    }
    if ($chosen === null) {
        foreach ($authors as $a) {
            if (strcasecmp($a['name'], 'Kteam') !== 0 && ! str_contains(mb_strtolower($a['name']), 'đội ngũ howkteam')) {
                $chosen = $a;
                break;
            }
        }
    }
    if ($chosen === null && ! empty($authors)) {
        $chosen = $authors[0];
    }

    if ($chosen !== null) {
        $c['teacher_name'] = $chosen['name'];
        $c['teacher_source_url'] = $chosen['source_url'];
        $c['_teacher_avatar_remote'] = $chosen['avatar_remote'];
        $c['_teacher_external_id'] = $chosen['uuid'];
        echo "  [HK] {$c['title']} => {$chosen['name']}\n";
    } else {
        echo "  [HK] {$c['title']} => (kept fallback: {$c['teacher_name']})\n";
    }
}
unset($c);

echo "\nStep 5: Assigning real GitHub/MIT instructors & building unified caodata/users.json...\n";
$usersByKey = [];
$usedEmails = [];

$registerUser = function (array $info) use (&$usersByKey, &$usedEmails, $avatarsDir): array {
    $name = trim(preg_replace('/\s+/u', ' ', $info['name']) ?? '');
    $role = $info['role'] ?? 'teacher';
    $source = $info['source'] ?? 'LMS';
    $key = $role.'::'.mb_strtolower($name);

    if (isset($usersByKey[$key])) {
        // Upgrade avatar if previously null and now available
        if (empty($usersByKey[$key]['avatar_local']) && ! empty($info['avatar_remote'])) {
            $slug = makeSlug($name);
            $saved = downloadImageFile($info['avatar_remote'], $avatarsDir.'/'.$role.'-'.$slug);
            if ($saved !== null) {
                $usersByKey[$key]['avatar_remote'] = $info['avatar_remote'];
                $usersByKey[$key]['avatar_local'] = 'avatars/'.$saved;
            }
        }

        return $usersByKey[$key];
    }

    $baseLocal = makeSlug($name);
    if ($role === 'student') {
        $baseLocal = 'hv.'.$baseLocal;
    }
    $email = $baseLocal.'@lms.edu.vn';
    $suffix = 2;
    while (isset($usedEmails[$email])) {
        $email = $baseLocal.$suffix.'@lms.edu.vn';
        $suffix++;
    }
    $usedEmails[$email] = true;

    $avatarLocal = $info['avatar_local'] ?? null;
    $avatarRemote = $info['avatar_remote'] ?? null;
    if (empty($avatarLocal) && ! empty($avatarRemote)) {
        $saved = downloadImageFile($avatarRemote, $avatarsDir.'/'.$role.'-'.$baseLocal);
        if ($saved !== null) {
            $avatarLocal = 'avatars/'.$saved;
        }
    }

    $user = [
        'name' => $name,
        'email' => $email,
        'password' => '12345678910tam',
        'role' => $role,
        'source' => $source,
        'source_url' => $info['source_url'] ?? null,
        'avatar_remote' => $avatarRemote ?: null,
        'avatar_local' => $avatarLocal ?: null,
    ];
    $usersByKey[$key] = $user;

    return $user;
};

// Map Microsoft & Odin courses to real GitHub Advocates / Maintainers
$msCourseIndex = 0;
foreach ($courses as &$c) {
    $src = (string) ($c['source'] ?? '');
    $title = (string) ($c['title'] ?? '');

    if ($src === 'Microsoft Open Curricula') {
        if (str_contains($title, '[Microsoft Web Dev]')) {
            $pool = [$githubProfiles['jlooper'], $githubProfiles['softchris'], $githubProfiles['skytin1004']];
            $pick = $pool[$msCourseIndex % count($pool)];
        } elseif (str_contains($title, '[Microsoft Machine Learning]')) {
            $pick = $githubProfiles['jlooper'];
        } elseif (str_contains($title, '[Microsoft Data Science]')) {
            $pool = [$githubProfiles['leestott'], $githubProfiles['paladique']];
            $pick = $pool[$msCourseIndex % count($pool)];
        } else {
            $pool = [$githubProfiles['shwars'], $githubProfiles['BethanyJep']];
            $pick = $pool[$msCourseIndex % count($pool)];
        }
        $msCourseIndex++;
        $c['teacher_name'] = $pick['name'];
        $c['teacher_source_url'] = $pick['source_url'];
        $c['_teacher_avatar_remote'] = $pick['avatar_remote'];
        $c['_teacher_avatar_local'] = $pick['avatar_local'];
    } elseif ($src === 'The Odin Project') {
        $pick = $githubProfiles['KevinMulhern'];
        $c['teacher_name'] = $pick['name'];
        $c['teacher_source_url'] = $pick['source_url'];
        $c['_teacher_avatar_remote'] = $pick['avatar_remote'];
        $c['_teacher_avatar_local'] = $pick['avatar_local'];
    } elseif ($src === 'MIT OpenCourseWare') {
        $mitAvatar = fetchMitProfessorAvatar((string) ($c['teacher_name'] ?? ''));
        if ($mitAvatar !== null) {
            $c['_teacher_avatar_remote'] = $mitAvatar;
            echo "  [MIT] {$c['teacher_name']} => Wikipedia avatar found\n";
        }
    }

    // Register teacher user
    $teacherUser = $registerUser([
        'name' => (string) ($c['teacher_name'] ?? 'Giảng viên LMS'),
        'role' => 'teacher',
        'source' => $src,
        'source_url' => $c['teacher_source_url'] ?? ($c['source_url'] ?? null),
        'avatar_remote' => $c['_teacher_avatar_remote'] ?? null,
        'avatar_local' => $c['_teacher_avatar_local'] ?? null,
    ]);

    $c['title'] = preg_replace('/\s+/u', ' ', CrawledCoursesSeeder::sanitizePlainText((string) ($c['title'] ?? ''))) ?? '';
    $c['description'] = CrawledCoursesSeeder::sanitizePlainText((string) ($c['description'] ?? ''));

    $c['teacher_email'] = $teacherUser['email'];
    $c['teacher_avatar_local'] = $teacherUser['avatar_local'];
    unset($c['_teacher_avatar_remote'], $c['_teacher_avatar_local'], $c['_teacher_external_id']);
}
unset($c);

// Register mined real HowKteam commenters as student users (with real avatars first)
$teacherNamesLower = [];
foreach ($usersByKey as $u) {
    $teacherNamesLower[mb_strtolower($u['name'])] = true;
}

uasort($howkCommenters, function (array $a, array $b): int {
    $aHas = ! empty($a['avatar_remote']) ? 1 : 0;
    $bHas = ! empty($b['avatar_remote']) ? 1 : 0;

    return $bHas <=> $aHas;
});

$studentCount = 0;
foreach ($howkCommenters as $cm) {
    if (isset($teacherNamesLower[mb_strtolower($cm['name'])])) {
        continue;
    }
    $registerUser([
        'name' => $cm['name'],
        'role' => 'student',
        'source' => 'HowKteam Community',
        'source_url' => $cm['source_url'],
        'avatar_remote' => $cm['avatar_remote'] ?: null,
    ]);
    $studentCount++;
    if ($studentCount >= 20) {
        break;
    }
}

$usersList = array_values($usersByKey);
$totalLessons = array_sum(array_map(fn (array $c): int => count($c['lessons'] ?? []), $courses));
$sourceCounts = [];
foreach ($courses as $c) {
    $s = (string) ($c['source'] ?? 'Other');
    $sourceCounts[$s] = ($sourceCounts[$s] ?? 0) + 1;
}

$updatedCoursesPayload = [
    'crawled_at' => date('c'),
    'total_courses' => count($courses),
    'total_lessons' => $totalLessons,
    'sources' => array_keys($sourceCounts),
    'source_counts' => $sourceCounts,
    'courses' => array_values($courses),
];

$usersPayload = [
    'mined_at' => date('c'),
    'default_password' => '12345678910tam',
    'total_users' => count($usersList),
    'teachers_count' => count(array_filter($usersList, fn (array $u): bool => $u['role'] === 'teacher')),
    'students_count' => count(array_filter($usersList, fn (array $u): bool => $u['role'] === 'student')),
    'users' => $usersList,
];

file_put_contents($coursesJsonPath, json_encode($updatedCoursesPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
file_put_contents($usersJsonPath, json_encode($usersPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

echo "\n=== SUMMARY ===\n";
echo 'Total courses kept (all with verified raster covers): '.count($courses)."\n";
echo 'Total lessons: '.$totalLessons."\n";
echo 'Source breakdown: '.json_encode($sourceCounts, JSON_UNESCAPED_UNICODE)."\n";
echo "Total mined users: {$usersPayload['total_users']} (teachers={$usersPayload['teachers_count']}, students={$usersPayload['students_count']})\n";
echo "All mined users assigned default password: 12345678910tam\n";
