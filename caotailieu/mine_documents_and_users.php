<?php

declare(strict_types=1);

/**
 * Expand caotailieu/documents.json with additional open textbooks and GoalKicker PDFs,
 * filter strictly to documents with verified raster covers, sanitize text descriptions,
 * and mine real author accounts into caotailieu/users.json + caotailieu/avatars/.
 */
set_time_limit(0);
ini_set('memory_limit', '512M');

$baseDir = dirname(__DIR__);
require_once $baseDir.'/vendor/autoload.php';

use Database\Seeders\CrawledCoursesSeeder;

$caoDocDir = __DIR__;
$docsJsonPath = $caoDocDir.'/documents.json';
$usersJsonPath = $caoDocDir.'/users.json';
$coversDir = $caoDocDir.'/covers';
$filesDir = $caoDocDir.'/files';
$avatarsDir = $caoDocDir.'/avatars';

foreach ([$coversDir, $filesDir, $avatarsDir] as $dir) {
    if (! is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
}

$raw = json_decode((string) file_get_contents($docsJsonPath), true);
$existingDocs = is_array($raw['documents'] ?? null) ? $raw['documents'] : [];

function docHttpGet(string $url, int $timeout = 45): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'LMSMini-DocMiner/1.0 (+https://github.com)',
    ]);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['code' => $code, 'body' => is_string($body) ? $body : ''];
}

function docAsciiSlug(string $text): string
{
    $map = [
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
    $clean = preg_replace('/^(?:prof\.?|dr\.?|mr\.?|ms\.?|ths\.?|ts\.?|pgs\.?)\s+/iu', '', trim($text)) ?? trim($text);
    $ascii = strtr($clean, $map);
    $slug = preg_replace('/[^a-z0-9]+/', '.', strtolower($ascii)) ?? '';

    return trim($slug, '.') ?: 'author';
}

function isValidRasterDocCover(string $absPath): bool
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
    $w = (int) ($info[0] ?? 0);
    $h = (int) ($info[1] ?? 0);

    return $w >= 200 && $h >= 200;
}

function saveRasterImage(string $url, string $destWithoutExt, int $minSize = 1000): ?string
{
    if ($url === '') {
        return null;
    }

    foreach (['jpg', 'jpeg', 'png', 'webp'] as $tryExt) {
        $existing = $destWithoutExt.'.'.$tryExt;
        if (is_file($existing) && filesize($existing) >= $minSize && @getimagesize($existing) !== false) {
            return basename($existing);
        }
    }

    $res = docHttpGet($url, 30);
    if ($res['code'] !== 200 || strlen($res['body']) < $minSize) {
        return null;
    }
    $info = @getimagesizefromstring($res['body']);
    if (! is_array($info)) {
        return null;
    }
    $ext = match ($info['mime'] ?? '') {
        'image/png' => 'png',
        'image/webp' => 'webp',
        default => 'jpg',
    };
    $target = $destWithoutExt.'.'.$ext;
    file_put_contents($target, $res['body']);

    return basename($target);
}

function downloadPdfBinary(string $url, string $destPath, int $maxBytes = 32 * 1024 * 1024): ?int
{
    if (is_file($destPath) && filesize($destPath) > 20000) {
        return (int) filesize($destPath);
    }

    $res = docHttpGet($url, 120);
    if ($res['code'] !== 200 || ! str_starts_with($res['body'], '%PDF')) {
        return null;
    }
    $len = strlen($res['body']);
    if ($len < 20000 || $len > $maxBytes) {
        return null;
    }
    file_put_contents($destPath, $res['body']);

    return $len;
}

function fetchAcademicAvatarUrl(string $fullName): ?string
{
    $clean = trim((string) preg_replace('/^(?:Prof\.?|Dr\.?)\s+/iu', '', $fullName));
    if ($clean === '') {
        return null;
    }
    $res = docHttpGet('https://en.wikipedia.org/api/rest_v1/page/summary/'.rawurlencode(str_replace(' ', '_', $clean)), 10);
    if ($res['code'] !== 200) {
        return null;
    }
    $data = json_decode($res['body'], true);
    if (! is_array($data) || empty($data['thumbnail']['source'])) {
        return null;
    }
    $ctx = strtolower(($data['description'] ?? '').' '.($data['extract'] ?? ''));
    if (! preg_match('/professor|economist|mathematician|computer|statistic|university|author|educator|mit|college/', $ctx)) {
        return null;
    }

    return (string) $data['thumbnail']['source'];
}

$docsByUrl = [];
foreach ($existingDocs as $d) {
    $docsByUrl[(string) ($d['source_url'] ?? $d['title'])] = $d;
}

echo "Step 1: Enriching VOER Việt Nam documents with real author info...\n";
foreach ($docsByUrl as &$doc) {
    if (! str_contains((string) ($doc['source'] ?? ''), 'VOER')) {
        continue;
    }
    $url = (string) ($doc['source_url'] ?? '');
    $html = docHttpGet($url, 20)['body'];
    $authorName = '';
    $profileUrl = $url;
    if (preg_match('/href="(https:\/\/voer\.edu\.vn\/profile\/\d+)"/i', $html, $pm)) {
        $profileUrl = $pm[1];
    }
    if (preg_match('/<a[^>]+class="[^"]*author-name[^"]*"[^>]*>(.*?)<\/a>/isu', $html, $am)) {
        $cand = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($am[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
        if ($cand !== '' && ! str_contains(mb_strtolower($cand), 'cập nhật')) {
            $authorName = $cand;
        }
    }
    if ($authorName === '' && $profileUrl !== $url) {
        $pHtml = docHttpGet($profileUrl, 15)['body'];
        if (preg_match('/Họ và tên\s*:?\s*([^\n<]{2,60})/iu', strip_tags($pHtml), $hm)) {
            $cand = trim($hm[1]);
            if ($cand !== '' && ! str_contains(mb_strtolower($cand), 'email')) {
                $authorName = $cand;
            }
        }
    }
    $doc['author_name'] = $authorName !== '' ? $authorName : 'Cộng đồng VOER Việt Nam';
    $doc['author_source_url'] = $profileUrl;
    echo "  [VOER] {$doc['title']} => {$doc['author_name']}\n";
}
unset($doc);

echo "\nStep 2: Upgrading existing OpenStax SVG covers to real JPG covers & adding new OpenStax books...\n";
$openStaxTargets = [
    [
        'slug' => 'introduction-python-programming',
        'title' => '[OpenStax] Introduction to Python Programming',
        'category' => 'Trí tuệ nhân tạo (AI)',
        'featured' => true,
        'desc' => "Giáo trình Nhập môn Lập trình Python chuẩn đại học từ OpenStax (Rice University).\n- Biến, hàm, vòng lặp, danh sách, từ điển và lập trình hướng đối tượng\n- Xử lý dữ liệu, file và thực hành thuật toán cơ bản\n- Giấy phép mở CC BY 4.0.",
    ],
    [
        'slug' => 'principles-macroeconomics-ap-courses',
        'title' => '[OpenStax] Principles of Macroeconomics (AP Edition)',
        'category' => 'Giáo trình & Sách Ebook',
        'featured' => false,
        'desc' => "Giáo trình Kinh tế Vĩ mô chuẩn đại học từ OpenStax (Rice University).\n- Tăng trưởng kinh tế, GDP, lạm phát, thất nghiệp và chính sách tiền tệ\n- Thương mại quốc tế và cân bằng kinh tế vĩ mô.",
    ],
    [
        'slug' => 'principles-microeconomics-ap-courses',
        'title' => '[OpenStax] Principles of Microeconomics (AP Edition)',
        'category' => 'Giáo trình & Sách Ebook',
        'featured' => false,
        'desc' => "Giáo trình Kinh tế Vi mô chuẩn đại học từ OpenStax (Rice University).\n- Cung cầu, độ co giãn, hành vi người tiêu dùng và tối ưu chi phí sản xuất\n- Cấu trúc thị trường cạnh tranh và độc quyền.",
    ],
    [
        'slug' => 'business-law-i-essentials-2e',
        'title' => '[OpenStax] Business Law I Essentials (2nd Edition)',
        'category' => 'Giáo trình & Sách Ebook',
        'featured' => false,
        'desc' => "Giáo trình Luật Kinh doanh & Sở hữu trí tuệ từ OpenStax (Rice University).\n- Hợp đồng, trách nhiệm pháp lý, đạo đức doanh nghiệp và luật công nghệ\n- Giấy phép mở CC BY 4.0.",
    ],
    [
        'slug' => 'introductory-business-statistics-2e',
        'title' => '[OpenStax] Introductory Business Statistics (2nd Edition)',
        'category' => 'Khoa học máy tính',
        'featured' => true,
        'desc' => "Giáo trình Thống kê Kinh doanh & Phân tích Dữ liệu từ OpenStax (Rice University).\n- Thống kê mô tả, xác suất, phân phối chuẩn, kiểm định giả thuyết và hồi quy tuyến tính\n- Giấy phép mở CC BY 4.0.",
    ],
    [
        'slug' => 'introductory-statistics-2e',
        'title' => '[OpenStax] Introductory Statistics (2nd Edition)',
        'category' => 'Trí tuệ nhân tạo (AI)',
        'featured' => false,
        'desc' => "Giáo trình Xác suất Thống kê nền tảng cho Khoa học Dữ liệu & AI từ OpenStax.\n- Lấy mẫu dữ liệu, khoảng tin cậy, kiểm định Chi-square, ANOVA và hồi quy\n- Giấy phép mở CC BY 4.0.",
    ],
    [
        'slug' => 'principles-microeconomics-3e',
        'title' => '[OpenStax] Principles of Microeconomics (3rd Edition)',
        'category' => 'Giáo trình & Sách Ebook',
        'featured' => false,
        'desc' => "Ấn bản mới nhất giáo trình Kinh tế Vi mô 3e từ OpenStax (Rice University).\n- Phân tích thị trường lao động, thông tin bất cân xứng và kinh tế công\n- Giấy phép mở CC BY 4.0.",
    ],
];

foreach ($openStaxTargets as $osCfg) {
    $slug = $osCfg['slug'];
    $listJson = json_decode(docHttpGet("https://openstax.org/apps/cms/api/v2/pages/?type=books.Book&slug={$slug}", 20)['body'], true);
    $id = $listJson['items'][0]['id'] ?? null;
    if (! $id) {
        echo "  [OpenStax] SKIP {$slug} (id missing)\n";

        continue;
    }
    $detail = json_decode(docHttpGet("https://openstax.org/apps/cms/api/v2/pages/{$id}/", 20)['body'], true);
    $promoUrl = (string) ($detail['promote_image']['meta']['download_url'] ?? '');
    $pdfUrl = (string) ($detail['high_resolution_pdf_url'] ?? ($detail['pdf_url'] ?? ''));
    if ($promoUrl === '' || $pdfUrl === '') {
        echo "  [OpenStax] SKIP {$slug} (missing promo cover or PDF)\n";

        continue;
    }

    $coverFile = saveRasterImage($promoUrl, $coversDir.'/os-'.$slug, 5000);
    if ($coverFile === null || ! isValidRasterDocCover($coversDir.'/'.$coverFile)) {
        echo "  [OpenStax] SKIP {$slug} (invalid raster cover)\n";

        continue;
    }

    $pdfName = $slug.'.pdf';
    $pdfPath = $filesDir.'/'.$pdfName;
    $pdfBytes = downloadPdfBinary($pdfUrl, $pdfPath, 32 * 1024 * 1024);
    if ($pdfBytes === null) {
        echo "  [OpenStax] SKIP {$slug} (PDF failed or oversized)\n";

        continue;
    }

    // Pick senior author (rotate index 1 on AP microeconomics so Macroeconomics & Microeconomics highlight distinct co-authors)
    $authors = $detail['authors'] ?? [];
    $authorIdx = ($slug === 'principles-microeconomics-ap-courses' && isset($authors[1])) ? 1 : 0;
    $authorName = trim((string) ($authors[$authorIdx]['value']['name'] ?? 'OpenStax Faculty'));
    $detailsUrl = "https://openstax.org/details/books/{$slug}";

    // Clean up old SVG cover if previously used
    foreach (glob($coversDir.'/os-*.svg') ?: [] as $oldSvg) {
        @unlink($oldSvg);
    }

    $docsByUrl[$detailsUrl] = [
        'source' => 'OpenStax (Rice University)',
        'source_url' => $detailsUrl,
        'license' => 'CC BY 4.0 OpenStax',
        'title' => $osCfg['title'],
        'category' => $osCfg['category'],
        'description' => $osCfg['desc'],
        'author_name' => $authorName,
        'author_source_url' => $detailsUrl,
        'cover_local' => 'covers/'.$coverFile,
        'is_featured' => $osCfg['featured'],
        'files' => [
            [
                'file_name' => $pdfName,
                'local_path' => 'files/'.$pdfName,
                'file_type' => 'pdf',
                'file_size' => $pdfBytes,
            ],
        ],
    ];
    echo "  [OpenStax] OK {$osCfg['title']} | author={$authorName} | cover={$coverFile} | ".round($pdfBytes / 1048576, 2)." MB\n";
}

echo "\nStep 3: Mining Open-Access Books with Named Authors (Green Tea Press, Pro Git, PY4E)...\n";
$githubAvatars = [];
foreach (['AllenDowney' => 'Allen B. Downey', 'schacon' => 'Scott Chacon', 'csev' => 'Charles Severance'] as $ghUser => $fallbackName) {
    $gData = json_decode(docHttpGet("https://api.github.com/users/{$ghUser}", 15)['body'], true);
    $ghAvatar = is_array($gData) && ! empty($gData['avatar_url'])
        ? (string) $gData['avatar_url']
        : "https://avatars.githubusercontent.com/{$ghUser}";
    $ghName = is_array($gData) && ! empty($gData['name']) ? trim((string) $gData['name']) : $fallbackName;
    $savedAv = saveRasterImage($ghAvatar, $avatarsDir.'/gh-'.docAsciiSlug($ghName), 800);
    $githubAvatars[$ghUser] = [
        'name' => $ghName,
        'source_url' => "https://github.com/{$ghUser}",
        'avatar_local' => $savedAv ? ('avatars/'.$savedAv) : null,
        'avatar_remote' => $ghAvatar,
    ];
    echo "  GitHub author {$ghUser} => {$ghName} (avatar=".($savedAv ?? 'none').")\n";
}

$curatedOpenBooks = [
    [
        'source' => 'Green Tea Press',
        'source_url' => 'https://greenteapress.com/wp/think-python-2e/',
        'license' => 'CC BY-NC 3.0 (Allen B. Downey)',
        'title' => '[Green Tea Press] Think Python 2e — Tư duy Lập trình Python',
        'category' => 'Trí tuệ nhân tạo (AI)',
        'featured' => true,
        'author_name' => $githubAvatars['AllenDowney']['name'],
        'author_source_url' => $githubAvatars['AllenDowney']['source_url'],
        'author_avatar_local' => $githubAvatars['AllenDowney']['avatar_local'],
        'cover_url' => 'https://greenteapress.com/thinkpython2/think_python2_medium.jpg',
        'cover_slug' => 'gtp-think-python-2e',
        'pdf_url' => 'https://greenteapress.com/thinkpython2/thinkpython2.pdf',
        'pdf_name' => 'ThinkPython2e.pdf',
        'desc' => "Cuốn sách kinh điển dạy tư duy khoa học máy tính thông qua ngôn ngữ Python của GS. Allen B. Downey.\n- Biến, biểu thức, đệ quy, cấu trúc dữ liệu, hướng đối tượng và phân tích thuật toán\n- Phù hợp cho người mới bắt đầu lẫn sinh viên CNTT.",
    ],
    [
        'source' => 'Green Tea Press',
        'source_url' => 'https://greenteapress.com/wp/think-java-2e/',
        'license' => 'CC BY-NC-SA 3.0 (Allen B. Downey & Chris Mayfield)',
        'title' => '[Green Tea Press] Think Java 2e — Tư duy Lập trình & OOP Java',
        'category' => 'Khoa học máy tính',
        'featured' => false,
        'author_name' => 'Chris Mayfield',
        'author_source_url' => 'https://greenteapress.com/wp/think-java-2e/',
        'cover_url' => 'https://greenteapress.com/wp/wp-content/uploads/2020/06/think_java_covr_large-229x300.png',
        'cover_slug' => 'gtp-think-java-2e',
        'pdf_url' => 'https://greenteapress.com/thinkjava7/thinkjava2.pdf',
        'pdf_name' => 'ThinkJava2e.pdf',
        'desc' => "Giáo trình nhập môn Java theo hướng phát triển tư duy giải quyết vấn đề và lập trình hướng đối tượng.\n- Biến, phương thức, mảng, chuỗi, lớp và thiết kế hướng đối tượng\n- Đồng tác giả: Chris Mayfield & Allen B. Downey.",
    ],
    [
        'source' => 'Green Tea Press',
        'source_url' => 'https://greenteapress.com/wp/think-stats-2e/',
        'license' => 'CC BY-NC-SA 3.0 (Allen B. Downey)',
        'title' => '[Green Tea Press] Think Stats 2e — Xác suất & Thống kê bằng Python',
        'category' => 'Trí tuệ nhân tạo (AI)',
        'featured' => true,
        'author_name' => $githubAvatars['AllenDowney']['name'],
        'author_source_url' => $githubAvatars['AllenDowney']['source_url'],
        'author_avatar_local' => $githubAvatars['AllenDowney']['avatar_local'],
        'cover_url' => 'https://greenteapress.com/thinkstats2/thinkstats2cover.jpg',
        'cover_slug' => 'gtp-think-stats-2e',
        'pdf_url' => 'https://greenteapress.com/thinkstats2/thinkstats2.pdf',
        'pdf_name' => 'ThinkStats2e.pdf',
        'desc' => "Tài liệu thực hành phân tích dữ liệu và thống kê ứng dụng trực tiếp bằng mã nguồn Python.\n- Phân phối xác suất, kiểm định giả thuyết, ước lượng và phân tích hồi quy\n- Phù hợp cho Khoa học Dữ liệu và Machine Learning.",
    ],
    [
        'source' => 'Green Tea Press',
        'source_url' => 'https://greenteapress.com/wp/think-complexity-2e/',
        'license' => 'CC BY-NC-SA 3.0 (Allen B. Downey)',
        'title' => '[Green Tea Press] Think Complexity 2e — Đồ thị & Hệ thống Phức tạp',
        'category' => 'Khoa học máy tính',
        'featured' => false,
        'author_name' => $githubAvatars['AllenDowney']['name'],
        'author_source_url' => $githubAvatars['AllenDowney']['source_url'],
        'author_avatar_local' => $githubAvatars['AllenDowney']['avatar_local'],
        'cover_url' => 'https://greenteapress.com/wp/wp-content/uploads/2018/09/think_complexity_2e.jpg',
        'cover_slug' => 'gtp-think-complexity-2e',
        'pdf_url' => 'https://greenteapress.com/complexity2/thinkcomplexity2.pdf',
        'pdf_name' => 'ThinkComplexity2e.pdf',
        'desc' => "Khám phá mô hình hóa hệ thống phức tạp, lý thuyết đồ thị, Cellular Automata và thuật toán mô phỏng bằng Python.\n- Đồ thị Small-World, Scale-Free Networks và Agent-Based Models.",
    ],
    [
        'source' => 'Green Tea Press',
        'source_url' => 'https://greenteapress.com/wp/think-dsp/',
        'license' => 'CC BY-NC-SA 3.0 (Allen B. Downey)',
        'title' => '[Green Tea Press] Think DSP — Xử lý Tín hiệu Số với Python',
        'category' => 'Khoa học máy tính',
        'featured' => false,
        'author_name' => $githubAvatars['AllenDowney']['name'],
        'author_source_url' => $githubAvatars['AllenDowney']['source_url'],
        'author_avatar_local' => $githubAvatars['AllenDowney']['avatar_local'],
        'cover_url' => 'https://greenteapress.com/wp/wp-content/uploads/2016/01/think_dsp_cover-229x300.jpg',
        'cover_slug' => 'gtp-think-dsp',
        'pdf_url' => 'https://greenteapress.com/thinkdsp/thinkdsp.pdf',
        'pdf_name' => 'ThinkDSP.pdf',
        'desc' => "Giáo trình Xử lý Tín hiệu Số (Digital Signal Processing) trực quan sử dụng Python, NumPy và SciPy.\n- Phân tích phổ FFT, lọc tín hiệu, tương quan và biến đổi DCT.",
    ],
    [
        'source' => 'Git SCM Open Book',
        'source_url' => 'https://git-scm.com/book/en/v2',
        'license' => 'CC BY-NC-SA 3.0 (Scott Chacon & Ben Straub)',
        'title' => '[Pro Git 2e] Làm chủ Git & Quy trình Quản lý Mã nguồn Toàn tập',
        'category' => 'DevOps & Điện toán đám mây',
        'featured' => true,
        'author_name' => $githubAvatars['schacon']['name'],
        'author_source_url' => $githubAvatars['schacon']['source_url'],
        'author_avatar_local' => $githubAvatars['schacon']['avatar_local'],
        'cover_url' => 'https://git-scm.com/images/progit2.png',
        'cover_slug' => 'book-pro-git-2e',
        'pdf_url' => 'https://github.com/progit/progit2/releases/download/2.1.450/progit.pdf',
        'pdf_name' => 'ProGit2ndEdition.pdf',
        'desc' => "Ấn bản đầy đủ sách Pro Git 2nd Edition của Scott Chacon & Ben Straub.\n- Cơ chế lưu trữ Git Internals, Branching, Rebasing, Submodules và CI/CD workflow.",
    ],
    [
        'source' => 'PY4E Open Textbook',
        'source_url' => 'https://www.py4e.com/book',
        'license' => 'CC BY-NC-SA 3.0 (Dr. Charles Severance)',
        'title' => '[PY4E] Python for Everybody — Xử lý Dữ liệu & Web APIs',
        'category' => 'Lập trình Web',
        'featured' => true,
        'author_name' => $githubAvatars['csev']['name'],
        'author_source_url' => $githubAvatars['csev']['source_url'],
        'author_avatar_local' => $githubAvatars['csev']['avatar_local'],
        'cover_url' => 'https://www.py4e.com/cover3.png',
        'cover_slug' => 'book-py4e-pythonlearn',
        'pdf_url' => 'https://do1.dr-chuck.com/pythonlearn/EN_us/pythonlearn.pdf',
        'pdf_name' => 'PythonForEverybody.pdf',
        'desc' => "Giáo trình Python for Everybody (University of Michigan) do TS. Charles Severance biên soạn.\n- Lập trình Python cơ bản, Regex, HTTP, JSON/XML Web Services và SQLite.",
    ],
];

foreach ($curatedOpenBooks as $bk) {
    $coverFile = saveRasterImage($bk['cover_url'], $coversDir.'/'.$bk['cover_slug'], 5000);
    if ($coverFile === null || ! isValidRasterDocCover($coversDir.'/'.$coverFile)) {
        echo "  [OpenBook] SKIP {$bk['title']} (cover invalid)\n";

        continue;
    }
    $pdfBytes = downloadPdfBinary($bk['pdf_url'], $filesDir.'/'.$bk['pdf_name'], 32 * 1024 * 1024);
    if ($pdfBytes === null) {
        echo "  [OpenBook] SKIP {$bk['title']} (pdf download failed)\n";

        continue;
    }

    $docsByUrl[$bk['source_url']] = [
        'source' => $bk['source'],
        'source_url' => $bk['source_url'],
        'license' => $bk['license'],
        'title' => $bk['title'],
        'category' => $bk['category'],
        'description' => $bk['desc'],
        'author_name' => $bk['author_name'],
        'author_source_url' => $bk['author_source_url'],
        'author_avatar_local' => $bk['author_avatar_local'] ?? null,
        'cover_local' => 'covers/'.$coverFile,
        'is_featured' => $bk['featured'],
        'files' => [
            [
                'file_name' => $bk['pdf_name'],
                'local_path' => 'files/'.$bk['pdf_name'],
                'file_type' => 'pdf',
                'file_size' => $pdfBytes,
            ],
        ],
    ];
    echo "  [OpenBook] OK {$bk['title']} | ".round($pdfBytes / 1048576, 2)." MB\n";
}

echo "\nStep 4: Expanding GoalKicker Free Programming Books (with 350x495 PNG covers)...\n";
$additionalGoalKicker = [
    ['folder' => 'TypeScriptBook', 'title' => 'Tài liệu TypeScript Nâng cao (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => true, 'desc' => "Hệ thống kiểu tĩnh (Static Typing) cho JavaScript quy mô lớn với TypeScript.\n- Interfaces, Generics, Decorators, Utility Types\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'NodeJSBook', 'title' => 'Giáo trình Node.js Backend & Express (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => true, 'desc' => "Xây dựng ứng dụng Backend hiệu năng cao và REST API với Node.js.\n- Event Loop, Streams, Express, Authentication & WebSockets\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'MongoDBBook', 'title' => 'Cơ sở dữ liệu NoSQL MongoDB Toàn tập (GoalKicker PDF)', 'category' => 'Cơ sở dữ liệu', 'featured' => false, 'desc' => "Hướng dẫn thiết kế Document Schema, Aggregation Pipeline và tối ưu Index trên MongoDB.\n- CRUD, Replication, Sharding & Performance Tuning\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'PostgreSQLBook', 'title' => 'Quản trị & Truy vấn PostgreSQL Nâng cao (GoalKicker PDF)', 'category' => 'Cơ sở dữ liệu', 'featured' => false, 'desc' => "Khai thác sức mạnh PostgreSQL với JSONB, CTE, Window Functions và PL/pgSQL.\n- Indexing, Transactions & Backup\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'KotlinBook', 'title' => 'Cẩm nang Lập trình Kotlin Hiện đại (GoalKicker PDF)', 'category' => 'Lập trình di động', 'featured' => false, 'desc' => "Tổng hợp kiến thức Kotlin cho phát triển Android và Backend JVM.\n- Null Safety, Coroutines, Extension Functions & DSL\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'SwiftBook', 'title' => 'Giáo trình Lập trình iOS với Swift (GoalKicker PDF)', 'category' => 'Lập trình di động', 'featured' => false, 'desc' => "Tài liệu ngôn ngữ Swift từ cơ bản đến nâng cao cho ứng dụng iOS/macOS.\n- Optionals, Protocols, Generics & ARC Memory Management\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'BashBook', 'title' => 'Cẩm nang Bash Shell Scripting & Linux CLI (GoalKicker PDF)', 'category' => 'DevOps & Điện toán đám mây', 'featured' => true, 'desc' => "Tự động hóa tác vụ hệ thống Linux và DevOps với Bash Scripting.\n- Pipes, Regex, Process Control, Awk/Sed & Shell Functions\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'PowerShellBook', 'title' => 'Quản trị Hệ thống Windows với PowerShell (GoalKicker PDF)', 'category' => 'DevOps & Điện toán đám mây', 'featured' => false, 'desc' => "Hướng dẫn tự động hóa quản trị Windows Server và Active Directory bằng PowerShell.\n- Cmdlets, Pipelines, Modules & Remote Scripting\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'CBook', 'title' => 'Giáo trình Ngôn ngữ Lập trình C Chuẩn (GoalKicker PDF)', 'category' => 'Khoa học máy tính', 'featured' => false, 'desc' => "Kiến thức cốt lõi về lập trình hệ thống, con trỏ và cấp phát bộ nhớ động trong C.\n- Pointers, Structs, File I/O & Bitwise Operations\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'SpringFrameworkBook', 'title' => 'Phát triển Java Enterprise với Spring Framework (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => false, 'desc' => "Tài liệu Spring IoC Container, Dependency Injection, Spring MVC và Spring Data.\n- Xây dựng ứng dụng web doanh nghiệp với Java Spring\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'ReactNativeBook', 'title' => 'Xây dựng Ứng dụng Đa nền tảng React Native (GoalKicker PDF)', 'category' => 'Lập trình di động', 'featured' => false, 'desc' => "Hướng dẫn thiết kế giao diện di động iOS/Android với React Native.\n- Native Modules, Navigation, AsyncStorage & Animations\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'RBook', 'title' => 'Phân tích Dữ liệu & Thống kê với Ngôn ngữ R (GoalKicker PDF)', 'category' => 'Trí tuệ nhân tạo (AI)', 'featured' => false, 'desc' => "Tổng hợp kỹ thuật xử lý DataFrame, trực quan hóa ggplot2 và mô hình hóa bằng R.\n- RStudio, dplyr, thống kê suy luận và Machine Learning\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'MATLABBook', 'title' => 'Tính toán Khoa học & Ma trận với MATLAB (GoalKicker PDF)', 'category' => 'Trí tuệ nhân tạo (AI)', 'featured' => false, 'desc' => "Tài liệu xử lý ma trận, đồ thị kỹ thuật và mô phỏng thuật toán bằng MATLAB.\n- Linear Algebra, Vectorization & Signal Processing\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'MicrosoftSQLServerBook', 'title' => 'Quản trị & Tối ưu Microsoft SQL Server (GoalKicker PDF)', 'category' => 'Cơ sở dữ liệu', 'featured' => false, 'desc' => "Hướng dẫn viết T-SQL hiệu năng cao, Stored Procedures và thiết kế Index trên SQL Server.\n- Execution Plans, Triggers & Transactions\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'jQueryBook', 'title' => 'Cẩm nang Thao tác DOM & AJAX với jQuery (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => false, 'desc' => "Tài liệu tổng hợp về Selectors, Events, Animations và AJAX bất đồng bộ trong jQuery.\n- Nguồn: GoalKicker Notes for Professionals."],
];

foreach ($additionalGoalKicker as $gk) {
    $pageUrl = 'https://books.goalkicker.com/'.$gk['folder'].'/';
    if (isset($docsByUrl[$pageUrl])) {
        continue;
    }
    $html = docHttpGet($pageUrl, 20)['body'];
    if ($html === '' || ! preg_match('/href=["\']([^"\']+\.pdf)["\']/i', $html, $pdfM)) {
        echo "  [GoalKicker] SKIP {$gk['folder']} (no pdf link)\n";

        continue;
    }
    $pdfName = basename($pdfM[1]);
    $pdfUrl = $pageUrl.$pdfM[1];
    $pdfBytes = downloadPdfBinary($pdfUrl, $filesDir.'/'.$pdfName, 32 * 1024 * 1024);
    if ($pdfBytes === null) {
        echo "  [GoalKicker] SKIP {$gk['folder']} (pdf failed)\n";

        continue;
    }

    $coverFile = null;
    if (preg_match('/src=["\']([^"\']+\.png)["\']/i', $html, $imgM)) {
        $coverUrl = $pageUrl.$imgM[1];
        $coverFile = saveRasterImage($coverUrl, $coversDir.'/gk-'.strtolower($gk['folder']), 5000);
    }
    if ($coverFile === null || ! isValidRasterDocCover($coversDir.'/'.$coverFile)) {
        echo "  [GoalKicker] SKIP {$gk['folder']} (no valid raster cover)\n";

        continue;
    }

    $docsByUrl[$pageUrl] = [
        'source' => 'GoalKicker',
        'source_url' => $pageUrl,
        'license' => 'Free Programming Books (GoalKicker / Stack Overflow Documentation CC BY-SA)',
        'title' => $gk['title'],
        'category' => $gk['category'],
        'description' => $gk['desc'],
        'author_name' => 'GoalKicker Contributors',
        'author_source_url' => 'https://books.goalkicker.com/',
        'cover_local' => 'covers/'.$coverFile,
        'is_featured' => $gk['featured'],
        'files' => [
            [
                'file_name' => $pdfName,
                'local_path' => 'files/'.$pdfName,
                'file_type' => 'pdf',
                'file_size' => $pdfBytes,
            ],
        ],
    ];
    echo "  [GoalKicker] OK {$gk['folder']} (".round($pdfBytes / 1048576, 2)." MB)\n";
    usleep(120000);
}

echo "\nStep 5: Filtering to valid raster covers, sanitizing text, & building caotailieu/users.json...\n";
$finalDocs = [];
$usersByKey = [];
$usedEmails = [];

foreach ($docsByUrl as $doc) {
    $coverRel = (string) ($doc['cover_local'] ?? '');
    $absCover = $coverRel !== '' ? ($caoDocDir.'/'.$coverRel) : '';
    if ($absCover === '' || ! isValidRasterDocCover($absCover)) {
        echo "  DROP (invalid/missing cover): {$doc['title']} ({$coverRel})\n";
        if ($absCover !== '' && is_file($absCover)) {
            @unlink($absCover);
        }

        continue;
    }

    // Ensure at least one physical document file exists
    $validFiles = [];
    foreach ($doc['files'] ?? [] as $f) {
        $relPath = (string) ($f['local_path'] ?? '');
        if ($relPath !== '' && is_file($caoDocDir.'/'.$relPath) && filesize($caoDocDir.'/'.$relPath) > 500) {
            $f['file_size'] = (int) filesize($caoDocDir.'/'.$relPath);
            $validFiles[] = $f;
        }
    }
    if (empty($validFiles)) {
        echo "  DROP (no physical files): {$doc['title']}\n";

        continue;
    }

    $title = preg_replace('/\s+/u', ' ', CrawledCoursesSeeder::sanitizePlainText((string) ($doc['title'] ?? ''))) ?? '';
    $desc = CrawledCoursesSeeder::sanitizePlainText((string) ($doc['description'] ?? ''));

    // Determine mined author
    $authorName = trim((string) ($doc['author_name'] ?? ''));
    if ($authorName === '') {
        if (($doc['source'] ?? '') === 'GoalKicker') {
            $authorName = 'GoalKicker Contributors';
            $doc['author_source_url'] = 'https://books.goalkicker.com/';
        } else {
            $authorName = (string) ($doc['source'] ?? 'Ban Biên Tập LMS');
        }
    }

    $authorKey = mb_strtolower($authorName);
    if (! isset($usersByKey[$authorKey])) {
        $baseLocal = docAsciiSlug($authorName);
        if ($authorName === 'GoalKicker Contributors') {
            $baseLocal = 'goalkicker';
        } elseif ($authorName === 'Cộng đồng VOER Việt Nam') {
            $baseLocal = 'voer';
        }
        $email = $baseLocal.'@lms.edu.vn';
        $suffix = 2;
        while (isset($usedEmails[$email])) {
            $email = $baseLocal.$suffix.'@lms.edu.vn';
            $suffix++;
        }
        $usedEmails[$email] = true;

        $avatarLocal = $doc['author_avatar_local'] ?? null;
        $avatarRemote = null;
        if (empty($avatarLocal) && ! in_array($authorName, ['GoalKicker Contributors', 'Cộng đồng VOER Việt Nam'], true)) {
            $wikiAvatar = fetchAcademicAvatarUrl($authorName);
            if ($wikiAvatar !== null) {
                $savedAv = saveRasterImage($wikiAvatar, $avatarsDir.'/author-'.$baseLocal, 800);
                if ($savedAv !== null) {
                    $avatarRemote = $wikiAvatar;
                    $avatarLocal = 'avatars/'.$savedAv;
                }
            }
        }

        $usersByKey[$authorKey] = [
            'name' => $authorName,
            'email' => $email,
            'password' => '12345678910tam',
            'role' => 'teacher',
            'source' => (string) ($doc['source'] ?? 'LMS Documents'),
            'source_url' => $doc['author_source_url'] ?? ($doc['source_url'] ?? null),
            'avatar_remote' => $avatarRemote,
            'avatar_local' => $avatarLocal,
        ];
    }

    $authorUser = $usersByKey[$authorKey];
    $doc['title'] = $title;
    $doc['description'] = $desc;
    $doc['author_name'] = $authorUser['name'];
    $doc['author_email'] = $authorUser['email'];
    $doc['author_avatar_local'] = $authorUser['avatar_local'];
    $doc['files'] = $validFiles;
    $finalDocs[] = $doc;
}

$totalFiles = array_sum(array_map(fn (array $d): int => count($d['files'] ?? []), $finalDocs));
$sourcesSummary = [];
foreach ($finalDocs as $d) {
    $src = (string) ($d['source'] ?? 'Other');
    $sourcesSummary[$src] = ($sourcesSummary[$src] ?? 0) + 1;
}

$usersList = array_values($usersByKey);

file_put_contents($docsJsonPath, json_encode([
    'crawled_at' => date('c'),
    'total_documents' => count($finalDocs),
    'total_files' => $totalFiles,
    'source_counts' => $sourcesSummary,
    'documents' => $finalDocs,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

file_put_contents($usersJsonPath, json_encode([
    'mined_at' => date('c'),
    'default_password' => '12345678910tam',
    'total_users' => count($usersList),
    'users' => $usersList,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

echo "\n=== CAOTAILIEU SUMMARY ===\n";
echo 'Total documents kept (all with verified raster covers): '.count($finalDocs)."\n";
echo "Total files: {$totalFiles}\n";
echo 'Source breakdown: '.json_encode($sourcesSummary, JSON_UNESCAPED_UNICODE)."\n";
echo 'Total mined document authors: '.count($usersList)." (default password: 12345678910tam)\n";
