<?php

declare(strict_types=1);

/**
 * Open Documents & Textbooks Scraper -> caotailieu/documents.json + caotailieu/files/ + caotailieu/covers/
 * Sources:
 *  1. GoalKicker Free Programming Books (https://books.goalkicker.com/) - Direct PDF programming books
 *  2. OpenStax Rice University (https://openstax.org/) - Open CC-BY college PDF textbooks (< 22 MB)
 *  3. VOER Vietnam Open Educational Resources (https://voer.edu.vn/) - Vietnamese CC-BY collections
 */
set_time_limit(0);
ini_set('memory_limit', '512M');
if (function_exists('ob_implicit_flush')) {
    ob_implicit_flush(true);
}

$baseDir = __DIR__;
$filesDir = $baseDir.DIRECTORY_SEPARATOR.'files';
$coversDir = $baseDir.DIRECTORY_SEPARATOR.'covers';

foreach ([$filesDir, $coversDir] as $dir) {
    if (! is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

function httpGetDoc(string $url, int $timeout = 45): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_LOW_SPEED_LIMIT => 200,
        CURLOPT_LOW_SPEED_TIME => 10,
        CURLOPT_USERAGENT => 'LMS-Mini-EducationalCrawler/1.0 (+https://lms-mini.local)',
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ($code >= 200 && $code < 300 && is_string($res) && $res !== '') ? $res : null;
}

function httpHeadSize(string $url): int
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_USERAGENT => 'LMS-Mini-EducationalCrawler/1.0 (+https://lms-mini.local)',
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $size = (int) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
    curl_close($ch);

    return ($code >= 200 && $code < 300 && $size > 0) ? $size : -1;
}

function cleanDocText(?string $raw): string
{
    if ($raw === null) {
        return '';
    }
    $decoded = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return trim(str_replace(["\u{00A0}", "\r\n", "\r"], [' ', "\n", "\n"], $decoded));
}

$documents = [];

echo "[1/3] Scraping GoalKicker Free Programming Books (PDF)...\n";
$gkSelections = [
    ['folder' => 'PythonBook', 'title' => 'Giáo trình Lập trình Python Toàn tập (GoalKicker PDF)', 'category' => 'Trí tuệ nhân tạo (AI)', 'featured' => true, 'desc' => "Tài liệu tổng hợp kiến thức lập trình Python chuyên sâu dành cho sinh viên và kỹ sư phần mềm.\n- Cấu trúc dữ liệu, OOP, Decorators, Generators\n- Xử lý file, Web scraping, Data analysis\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'AlgorithmsBook', 'title' => 'Giáo trình Thuật toán & Cấu trúc dữ liệu (Algorithms PDF)', 'category' => 'Khoa học máy tính', 'featured' => true, 'desc' => "Sách chuyên khảo về các thuật toán kinh điển và cấu trúc dữ liệu trong khoa học máy tính.\n- Độ phức tạp Big-O, Sắp xếp & Tìm kiếm\n- Quy hoạch động, Đồ thị (BFS/DFS/Dijkstra), Cây tìm kiếm\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'JavaScriptBook', 'title' => 'Cẩm nang Lập trình JavaScript Hiện đại (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => true, 'desc' => "Tài liệu tham khảo toàn diện về JavaScript từ cơ bản đến ES6+ bất đồng bộ.\n- Scope, Closures, Promises, Async/Await\n- Thao tác DOM, Event Loop và Fetch API\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'PHPBook', 'title' => 'Giáo trình Lập trình PHP Chuyên sâu (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => false, 'desc' => "Hướng dẫn xây dựng ứng dụng web phía server với ngôn ngữ PHP.\n- OOP trong PHP, PDO kết nối CSDL an toàn\n- Xử lý Session, Cookie, Bảo mật đầu vào và Composer\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'ReactJSBook', 'title' => 'Giáo trình ReactJS Thực chiến (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => false, 'desc' => "Tài liệu học xây dựng giao diện Single Page Application với thư viện ReactJS.\n- Component, JSX, Props & State Lifecycle\n- Xử lý sự kiện, Form và kết nối API RESTful\n- Nguồn: GoalKicker Notes for Professionals."],
    ['folder' => 'TypeScriptBook', 'title' => 'Tài liệu TypeScript Nâng cao (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => false, 'desc' => "Hệ thống kiểu tĩnh (Static Typing) cho JavaScript quy mô lớn với TypeScript.\n- Interfaces, Generics, Decorators, Utility Types\n- Cấu hình tsconfig.json chuẩn dự án doanh nghiệp."],
    ['folder' => 'CSSBook', 'title' => 'Cẩm nang CSS3 & Bố cục Web Responsive (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => false, 'desc' => "Tổng hợp kỹ thuật tạo kiểu giao diện web hiện đại với CSS3.\n- Flexbox, CSS Grid, Animations & Transitions\n- Media Queries và tối ưu hiển thị đa thiết bị."],
    ['folder' => 'HTML5Book', 'title' => 'Giáo trình HTML5 & Web APIs (GoalKicker PDF)', 'category' => 'Lập trình Web', 'featured' => false, 'desc' => "Chuẩn HTML5 ngữ nghĩa, Canvas, SVG và các trình lưu trữ Web Storage.\n- Semantic HTML, Form Validation, Audio/Video\n- Web Workers và LocalStorage."],
    ['folder' => 'SQLBook', 'title' => 'Giáo trình Cơ sở dữ liệu & Ngôn ngữ SQL (GoalKicker PDF)', 'category' => 'Cơ sở dữ liệu', 'featured' => true, 'desc' => "Tài liệu chuẩn hóa truy vấn và thiết kế cơ sở dữ liệu quan hệ với SQL.\n- SELECT, JOIN đa bảng, GROUP BY, Subqueries\n- Window Functions, Stored Procedures và Triggers."],
    ['folder' => 'MySQLBook', 'title' => 'Quản trị & Tối ưu Hóa MySQL (GoalKicker PDF)', 'category' => 'Cơ sở dữ liệu', 'featured' => false, 'desc' => "Hướng dẫn cài đặt, truy vấn và tối ưu hiệu năng hệ quản trị MySQL.\n- Kiểu dữ liệu, Indexing, Backup & Restore\n- Kết nối MySQL với PHP/Laravel/NodeJS."],
    ['folder' => 'CPlusPlusBook', 'title' => 'Giáo trình Lập trình C++ Chuẩn hiện đại (GoalKicker PDF)', 'category' => 'Khoa học máy tính', 'featured' => false, 'desc' => "Tài liệu ngôn ngữ C++ từ con trỏ, quản lý bộ nhớ tới thư viện chuẩn STL.\n- OOP, Templates, Vectors/Maps/Sets trong STL\n- Con trỏ thông minh và tối ưu hiệu suất."],
    ['folder' => 'JavaBook', 'title' => 'Giáo trình Lập trình Java Toàn tập (GoalKicker PDF)', 'category' => 'Khoa học máy tính', 'featured' => false, 'desc' => "Nền tảng phát triển phần mềm hướng đối tượng với ngôn ngữ Java.\n- Collections Framework, Streams API, Multithreading\n- Xử lý ngoại lệ và kết nối JDBC."],
    ['folder' => 'CSharpBook', 'title' => 'Tài liệu Lập trình C# & .NET (GoalKicker PDF)', 'category' => 'Khoa học máy tính', 'featured' => false, 'desc' => "Cẩm nang phát triển ứng dụng Desktop, Game và Web API trên nền tảng C#.\n- LINQ, Async/Await, Delegates & Events\n- Nguyên lý SOLID và OOP nâng cao."],
    ['folder' => 'LinuxBook', 'title' => 'Cẩm nang Quản trị Hệ thống Linux (GoalKicker PDF)', 'category' => 'DevOps & Điện toán đám mây', 'featured' => false, 'desc' => "Tài liệu dòng lệnh Linux, phân quyền hệ thống và vận hành máy chủ.\n- Quản lý tiến trình, SSH, Cronjob, Firewall\n- Phân quyền tệp tin và giám sát tài nguyên."],
    ['folder' => 'GitBook', 'title' => 'Quy trình Quản lý Mã nguồn với Git (GoalKicker PDF)', 'category' => 'DevOps & Điện toán đám mây', 'featured' => false, 'desc' => "Làm chủ Git từ các lệnh cơ bản đến xử lý xung đột khi làm việc nhóm.\n- Branching, Merging, Rebasing, Cherry-pick\n- Git Hooks và quy chuẩn Git Flow."],
    ['folder' => 'AndroidBook', 'title' => 'Giáo trình Lập trình Di động Android (GoalKicker PDF)', 'category' => 'Lập trình di động', 'featured' => false, 'desc' => "Hướng dẫn xây dựng ứng dụng Android với Activity, Fragment và Material UI.\n- RecyclerView, SQLite, Retrofit REST API\n- Vòng đời ứng dụng và tối ưu giao diện mobile."],
];

foreach ($gkSelections as $idx => $item) {
    $pageUrl = 'https://books.goalkicker.com/'.$item['folder'].'/';
    echo "  Fetching GoalKicker {$item['folder']}... ";
    $html = httpGetDoc($pageUrl, 15);
    if (! $html) {
        echo "SKIP (page failed)\n";

        continue;
    }

    if (! preg_match('/href=["\']([^"\']+\.pdf)["\']/i', $html, $pdfM)) {
        echo "SKIP (no PDF link)\n";

        continue;
    }

    $pdfName = basename($pdfM[1]);
    $pdfUrl = $pageUrl.$pdfM[1];
    $pdfBin = httpGetDoc($pdfUrl, 60);
    if (! $pdfBin || ! str_starts_with($pdfBin, '%PDF')) {
        echo "SKIP (invalid PDF)\n";

        continue;
    }

    $savedPdfRel = 'files/'.$pdfName;
    file_put_contents($baseDir.DIRECTORY_SEPARATOR.$savedPdfRel, $pdfBin);

    // Download cover PNG if available
    $savedCoverRel = null;
    if (preg_match('/src=["\']([^"\']+\.png)["\']/i', $html, $imgM)) {
        $coverUrl = $pageUrl.$imgM[1];
        $imgBin = httpGetDoc($coverUrl, 15);
        if ($imgBin && str_starts_with($imgBin, "\x89PNG")) {
            $coverFile = 'covers/gk-'.strtolower($item['folder']).'.png';
            file_put_contents($baseDir.DIRECTORY_SEPARATOR.$coverFile, $imgBin);
            $savedCoverRel = $coverFile;
        }
    }

    $documents[] = [
        'source' => 'GoalKicker',
        'source_url' => $pageUrl,
        'license' => 'Free Programming Books (GoalKicker / Stack Overflow Documentation CC BY-SA)',
        'title' => $item['title'],
        'category' => $item['category'],
        'description' => $item['desc'],
        'cover_local' => $savedCoverRel,
        'is_featured' => $item['featured'],
        'files' => [
            [
                'file_name' => $pdfName,
                'local_path' => $savedPdfRel,
                'file_type' => 'pdf',
                'file_size' => strlen($pdfBin),
            ],
        ],
    ];
    echo 'OK ('.round(strlen($pdfBin) / 1048576, 2)." MB)\n";
    usleep(120000);
}

echo "\n[2/3] Scraping OpenStax CC-BY Academic Textbooks (PDF <= 20 MB)...\n";
$openStaxJson = httpGetDoc('https://openstax.org/apps/cms/api/v2/pages/?type=books.Book&fields=title,book_subjects,high_resolution_pdf_url&limit=130', 20);
$openStaxItems = json_decode($openStaxJson ?? '', true)['items'] ?? [];
$preferredPatterns = '/python|algebra|statistics|calculus|management|economics|accounting|finance/i';

$osCount = 0;
foreach ($openStaxItems as $book) {
    if ($osCount >= 5) {
        break;
    }
    $title = trim((string) ($book['title'] ?? ''));
    $pdfUrl = trim((string) ($book['high_resolution_pdf_url'] ?? ''));
    if ($title === '' || $pdfUrl === '' || ! preg_match($preferredPatterns, $title)) {
        continue;
    }

    $size = httpHeadSize($pdfUrl);
    if ($size <= 0 || $size > 20 * 1024 * 1024) {
        echo "  Skip OpenStax '{$title}' (size: ".round($size / 1048576, 2)." MB)\n";

        continue;
    }

    echo "  Downloading OpenStax '{$title}' (".round($size / 1048576, 2).' MB)... ';
    $pdfBin = httpGetDoc($pdfUrl, 90);
    if (! $pdfBin || ! str_starts_with($pdfBin, '%PDF')) {
        echo "FAILED\n";

        continue;
    }

    $pdfName = 'OpenStax-'.preg_replace('/[^A-Za-z0-9\-_.]/', '-', basename(parse_url($pdfUrl, PHP_URL_PATH) ?: 'book.pdf'));
    $savedPdfRel = 'files/'.$pdfName;
    file_put_contents($baseDir.DIRECTORY_SEPARATOR.$savedPdfRel, $pdfBin);

    $subjects = array_column($book['book_subjects'] ?? [], 'subject_name');
    $category = 'Giáo trình & Sách Ebook';
    if (stripos($title, 'Python') !== false || in_array('Computer Science', $subjects, true)) {
        $category = 'Khoa học máy tính';
    }

    $documents[] = [
        'source' => 'OpenStax (Rice University)',
        'source_url' => $book['meta']['html_url'] ?? 'https://openstax.org',
        'license' => 'CC BY 4.0',
        'title' => '[OpenStax] '.$title,
        'category' => $category,
        'description' => "Giáo trình đại học chính quy mã nguồn mở từ dự án OpenStax (Đại học Rice, Hoa Kỳ) phát hành theo giấy phép Creative Commons CC BY 4.0.\n- Lĩnh vực: ".($subjects ? implode(', ', $subjects) : 'Giáo dục Đại học')."\n- Định dạng: Sách PDF đầy đủ chương, ví dụ minh họa và bài tập.",
        'cover_local' => null,
        'is_featured' => stripos($title, 'Python') !== false,
        'files' => [
            [
                'file_name' => $pdfName,
                'local_path' => $savedPdfRel,
                'file_type' => 'pdf',
                'file_size' => strlen($pdfBin),
            ],
        ],
    ];
    $osCount++;
    echo "OK\n";
}

echo "\n[3/3] Scraping VOER Vietnamese OER Collections (https://voer.edu.vn)...\n";
$voerTargetUrls = [
    ['url' => 'https://voer.edu.vn/c/he-quan-tri-co-so-du-lieu/fd2f579c', 'category' => 'Cơ sở dữ liệu', 'featured' => true],
    ['url' => 'https://voer.edu.vn/c/phan-tich-va-thiet-ke-he-thong-thong-tin-voi-uml/01f46fc2', 'category' => 'Khoa học máy tính', 'featured' => true],
    ['url' => 'https://voer.edu.vn/c/fundamentals-of-signal-processing/f2feed3c', 'category' => 'Khoa học máy tính', 'featured' => false],
    ['url' => 'https://voer.edu.vn/c/cac-ung-dung-co-ban-cua-may-vi-tinh-trong-day-hoc-vat-ly/ecacee10', 'category' => 'Slide & Bài giảng tóm tắt', 'featured' => false],
    ['url' => 'https://voer.edu.vn/c/kinh-te-luong/2d2e6a46', 'category' => 'Giáo trình & Sách Ebook', 'featured' => false],
    ['url' => 'https://voer.edu.vn/c/giao-trinh-tieng-viet-kinh-te/3ec080b8', 'category' => 'Giáo trình & Sách Ebook', 'featured' => false],
];

// Discover more from browse if needed
$voerBrowse = httpGetDoc('https://voer.edu.vn/browse?type=collection', 15);
if ($voerBrowse && preg_match_all('/href=["\'](https:\/\/voer\.edu\.vn\/c\/[^"\']+)["\']/i', $voerBrowse, $vbM)) {
    foreach (array_unique($vbM[1]) as $extraUrl) {
        if (count($voerTargetUrls) >= 8) {
            break;
        }
        $exists = false;
        foreach ($voerTargetUrls as $t) {
            if ($t['url'] === $extraUrl) {
                $exists = true;
                break;
            }
        }
        if (! $exists) {
            $voerTargetUrls[] = ['url' => $extraUrl, 'category' => 'Tài liệu khác', 'featured' => false];
        }
    }
}

foreach ($voerTargetUrls as $idx => $vMeta) {
    $cUrl = $vMeta['url'];
    echo "  Fetching VOER collection {$cUrl}... ";
    $cHtml = httpGetDoc($cUrl, 15);
    if (! $cHtml) {
        echo "SKIP\n";

        continue;
    }

    $title = '';
    if (preg_match('/<title>(.*?)<\/title>/is', $cHtml, $tm)) {
        $title = cleanDocText(strip_tags($tm[1]));
    }
    if ($title === '') {
        continue;
    }

    preg_match_all('/<a[^>]+href=["\'](https:\/\/voer\.edu\.vn\/m\/[^"\']+)["\'][^>]*>(.*?)<\/a>/is', $cHtml, $modMatches, PREG_SET_ORDER);
    $uniqueMods = [];
    foreach ($modMatches as $mm) {
        $mUrl = $mm[1];
        $mTitle = cleanDocText(strip_tags($mm[2]));
        if (! isset($uniqueMods[$mUrl]) && $mTitle !== '') {
            $uniqueMods[$mUrl] = $mTitle;
        }
        if (count($uniqueMods) >= 8) {
            break;
        }
    }

    if (empty($uniqueMods)) {
        echo "SKIP (no modules)\n";

        continue;
    }

    $chaptersHtml = '';
    $chapterTitles = [];
    foreach ($uniqueMods as $mUrl => $mTitle) {
        $mHtml = httpGetDoc($mUrl, 15);
        if (! $mHtml) {
            continue;
        }
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$mHtml, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query('//*[contains(@class, "ck-content") or contains(@class, "forum-post-content")]');
        $sectionHtml = '';
        if ($nodes->length > 0) {
            foreach ($xpath->query('.//script|.//style', $nodes->item(0)) as $rem) {
                $rem->parentNode?->removeChild($rem);
            }
            $sectionHtml = $dom->saveHTML($nodes->item(0)) ?: '';
        }
        if (strlen($sectionHtml) < 100) {
            continue;
        }
        $chapterTitles[] = $mTitle;
        $chaptersHtml .= "<section style=\"margin-bottom:2rem;padding-bottom:1.5rem;border-bottom:1px solid #e2e8f0;\">\n"
            .'<h2 style="color:#be185d;">'.htmlspecialchars($mTitle, ENT_QUOTES, 'UTF-8')."</h2>\n"
            .$sectionHtml."\n</section>\n";
    }

    if (empty($chapterTitles)) {
        echo "SKIP (empty chapters)\n";

        continue;
    }

    $slug = basename(dirname($cUrl));
    $htmlFileName = 'VOER-'.preg_replace('/[^a-z0-9\-]/', '-', strtolower($slug)).'.html';
    $docHtml = "<!DOCTYPE html>\n<html lang=\"vi\">\n<head>\n<meta charset=\"UTF-8\">\n<title>".htmlspecialchars($title, ENT_QUOTES, 'UTF-8')."</title>\n"
        ."<style>body{font-family:system-ui,-apple-system,sans-serif;max-width:900px;margin:2rem auto;padding:0 1.25rem;line-height:1.7;color:#1e293b;}h1{color:#0f172a;border-bottom:3px solid #ec4899;padding-bottom:.5rem;}img{max-width:100%;height:auto;}pre,code{background:#f1f5f9;padding:.2rem .4rem;border-radius:4px;}</style>\n"
        ."</head>\n<body>\n<h1>".htmlspecialchars($title, ENT_QUOTES, 'UTF-8')."</h1>\n"
        .'<p><strong>Nguồn:</strong> Tài nguyên Giáo dục Mở Việt Nam (VOER - CC BY) — <a href="'.htmlspecialchars($cUrl, ENT_QUOTES, 'UTF-8')."\">{$cUrl}</a></p>\n"
        .$chaptersHtml."\n</body>\n</html>";

    $savedRel = 'files/'.$htmlFileName;
    file_put_contents($baseDir.DIRECTORY_SEPARATOR.$savedRel, $docHtml);

    $documents[] = [
        'source' => 'VOER Việt Nam',
        'source_url' => $cUrl,
        'license' => 'CC BY 3.0 (Vietnam Open Educational Resources)',
        'title' => '[VOER] '.$title,
        'category' => $vMeta['category'],
        'description' => "Giáo trình học liệu mở tiếng Việt từ dự án Tài nguyên Giáo dục Mở Việt Nam (VOER).\nBao gồm ".count($chapterTitles)." bài/chương biên soạn đầy đủ:\n- ".implode("\n- ", array_slice($chapterTitles, 0, 5)),
        'cover_local' => null,
        'is_featured' => $vMeta['featured'],
        'files' => [
            [
                'file_name' => $htmlFileName,
                'local_path' => $savedRel,
                'file_type' => 'html',
                'file_size' => strlen($docHtml),
            ],
        ],
    ];
    echo 'OK ('.count($chapterTitles).' chapters, '.round(strlen($docHtml) / 1024, 1)." KB)\n";
}

$outputPayload = [
    'crawled_at' => date('c'),
    'total_documents' => count($documents),
    'total_files' => array_sum(array_map(fn ($d) => count($d['files']), $documents)),
    'sources' => [
        ['name' => 'GoalKicker', 'url' => 'https://books.goalkicker.com/'],
        ['name' => 'OpenStax', 'url' => 'https://openstax.org/'],
        ['name' => 'VOER Việt Nam', 'url' => 'https://voer.edu.vn/'],
    ],
    'documents' => $documents,
];

file_put_contents(
    $baseDir.DIRECTORY_SEPARATOR.'documents.json',
    json_encode($outputPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
);

echo "\nDONE! Saved {$outputPayload['total_documents']} documents and {$outputPayload['total_files']} files into caotailieu/documents.json\n";
