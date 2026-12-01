<?php

namespace Database\Seeders;

use App\Models\Challenge;
use Illuminate\Database\Seeder;

class ChallengeSeeder extends Seeder
{
    /**
     * Seed 16 bài thử thách thuật toán kinh điển từ HackerRank (Dễ, Trung bình, Khó).
     */
    public function run(): void
    {
        $challenges = [
            // ==========================================
            // DỄ (EASY)
            // ==========================================
            [
                'title' => 'Simple Array Sum',
                'slug' => 'simple-array-sum',
                'difficulty' => 'easy',
                'category' => 'Warmup / Arrays',
                'language' => 'javascript',
                'description' => "Cho một mảng số nguyên gồm n phần tử.\nHãy tính và trả về tổng tất cả các phần tử trong mảng đó.\n\nVí dụ: nếu mảng ar = [1, 2, 3], kết quả là 1 + 2 + 3 = 6.",
                'input_format' => "- Dòng đầu tiên chứa số nguyên dương n là kích thước mảng.\n- Dòng thứ hai chứa n số nguyên cách nhau bởi dấu cách đại diện cho các phần tử của mảng.",
                'output_format' => 'In ra một số nguyên duy nhất là tổng các phần tử trong mảng.',
                'constraints' => '0 < n, ar[i] <= 1000',
                'sample_input' => "6\n1 2 3 4 10 11",
                'sample_output' => '31',
                'starter_code' => <<<'JS'
function solve(input) {
    const lines = input.trim().split('\n');
    const arr = lines[1].trim().split(/\s+/).map(Number);
    // Viết code tính tổng các phần tử trong mảng arr tại đây
    
}
JS,
                'test_cases' => [
                    ['input' => "6\n1 2 3 4 10 11", 'output' => '31', 'is_sample' => true],
                    ['input' => "3\n1 2 3", 'output' => '6', 'is_sample' => false],
                    ['input' => "1\n100", 'output' => '100', 'is_sample' => false],
                    ['input' => "5\n10 20 30 40 50", 'output' => '150', 'is_sample' => false],
                    ['input' => "4\n1000 1000 1000 1000", 'output' => '4000', 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Compare the Triplets',
                'slug' => 'compare-the-triplets',
                'difficulty' => 'easy',
                'category' => 'Warmup / Logic',
                'language' => 'javascript',
                'description' => "Alice và Bob mỗi người tạo ra một đề bài lập trình. Giám khảo đánh giá hai đề bài trên thang điểm từ 1 đến 100 cho ba tiêu chí: độ rõ ràng, tính sáng tạo và độ khó.\n\nĐiểm của Alice là bộ ba a = (a[0], a[1], a[2]) và của Bob là b = (b[0], b[1], b[2]).\nVới mỗi vị trí i (từ 0 đến 2):\n- Nếu a[i] > b[i], Alice được cộng 1 điểm.\n- Nếu a[i] < b[i], Bob được cộng 1 điểm.\n- Nếu a[i] === b[i], không ai nhận được điểm.\n\nHãy trả về điểm của Alice trước, sau đó là điểm của Bob (cách nhau bởi một dấu cách).",
                'input_format' => "- Dòng đầu tiên chứa 3 số nguyên cách nhau bởi dấu cách: a[0] a[1] a[2].\n- Dòng thứ hai chứa 3 số nguyên cách nhau bởi dấu cách: b[0] b[1] b[2].",
                'output_format' => 'In ra hai số nguyên cách nhau bởi dấu cách: điểm của Alice và điểm của Bob.',
                'constraints' => '1 <= a[i] <= 100; 1 <= b[i] <= 100',
                'sample_input' => "5 6 7\n3 6 10",
                'sample_output' => '1 1',
                'starter_code' => <<<'JS'
function solve(input) {
    const lines = input.trim().split('\n');
    const a = lines[0].trim().split(/\s+/).map(Number);
    const b = lines[1].trim().split(/\s+/).map(Number);
    // So sánh từng cặp a[i] và b[i], trả về chuỗi "diemAlice diemBob"
    
}
JS,
                'test_cases' => [
                    ['input' => "5 6 7\n3 6 10", 'output' => '1 1', 'is_sample' => true],
                    ['input' => "17 28 30\n99 16 8", 'output' => '2 1', 'is_sample' => true],
                    ['input' => "10 20 30\n10 20 30", 'output' => '0 0', 'is_sample' => false],
                    ['input' => "100 100 100\n1 2 3", 'output' => '3 0', 'is_sample' => false],
                    ['input' => "1 2 3\n4 5 6", 'output' => '0 3', 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Diagonal Difference',
                'slug' => 'diagonal-difference',
                'difficulty' => 'easy',
                'category' => 'Matrix / Arrays',
                'language' => 'python',
                'description' => "Cho một ma trận vuông kích thước n x n.\nHãy tính giá trị tuyệt đối của hiệu giữa tổng đường chéo chính (từ trên-trái xuống dưới-phải) và tổng đường chéo phụ (từ trên-phải xuống dưới-trái).",
                'input_format' => "- Dòng đầu tiên chứa số nguyên duy nhất n là số hàng và số cột của ma trận vuông.\n- n dòng tiếp theo mỗi dòng chứa n số nguyên cách nhau bởi dấu cách mô tả hàng thứ i của ma trận.",
                'output_format' => 'In ra giá trị tuyệt đối của hiệu tổng hai đường chéo.',
                'constraints' => '-100 <= arr[i][j] <= 100',
                'sample_input' => "3\n11 2 4\n4 5 6\n10 8 -12",
                'sample_output' => '15',
                'starter_code' => <<<'PY'
def solve(raw_input: str):
    lines = raw_input.strip().splitlines()
    n = int(lines[0].strip())
    matrix = [list(map(int, lines[i + 1].split())) for i in range(n)]
    # Tính |tổng đường chéo chính - tổng đường chéo phụ|
    return 0
PY,
                'test_cases' => [
                    ['input' => "3\n11 2 4\n4 5 6\n10 8 -12", 'output' => '15', 'is_sample' => true],
                    ['input' => "2\n1 2\n3 4", 'output' => '0', 'is_sample' => false],
                    ['input' => "3\n1 2 3\n4 5 6\n9 8 9", 'output' => '2', 'is_sample' => false],
                    ['input' => "1\n-7", 'output' => '0', 'is_sample' => false],
                    ['input' => "4\n10 0 0 1\n0 10 2 0\n0 3 10 0\n4 0 0 10", 'output' => '30', 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Plus Minus',
                'slug' => 'plus-minus',
                'difficulty' => 'easy',
                'category' => 'Warmup / Precision',
                'language' => 'php',
                'description' => "Cho một mảng số nguyên, hãy tính tỷ lệ phần tử là số dương, số âm và số 0 trong mảng.\nMỗi tỷ lệ cần được in ra trên một dòng riêng biệt với đúng 6 chữ số thập phân sau dấu chấm.",
                'input_format' => "- Dòng đầu tiên chứa số nguyên n là độ dài mảng.\n- Dòng thứ hai chứa n số nguyên cách nhau bởi dấu cách.",
                'output_format' => "In ra 3 dòng, mỗi dòng định dạng 6 chữ số thập phân:\n1. Tỷ lệ số dương (> 0)\n2. Tỷ lệ số âm (< 0)\n3. Tỷ lệ số không (=== 0)",
                'constraints' => '0 < n <= 100; -100 <= arr[i] <= 100',
                'sample_input' => "6\n-4 3 -9 0 4 1",
                'sample_output' => "0.500000\n0.333333\n0.166667",
                'starter_code' => <<<'PHP'
<?php

function solve(string $input): string
{
    $lines = explode("\n", trim($input));
    $n = (int) trim($lines[0]);
    $arr = array_map('intval', preg_split('/\s+/', trim($lines[1])));
    // Tính 3 tỷ lệ với number_format(..., 6, '.', '') và nối bởi "\n"
    return '';
}
PHP,
                'test_cases' => [
                    ['input' => "6\n-4 3 -9 0 4 1", 'output' => "0.500000\n0.333333\n0.166667", 'is_sample' => true],
                    ['input' => "5\n1 1 0 -1 -1", 'output' => "0.400000\n0.400000\n0.200000", 'is_sample' => false],
                    ['input' => "4\n1 2 3 4", 'output' => "1.000000\n0.000000\n0.000000", 'is_sample' => false],
                    ['input' => "3\n0 0 0", 'output' => "0.000000\n0.000000\n1.000000", 'is_sample' => false],
                    ['input' => "4\n-5 -2 -1 0", 'output' => "0.000000\n0.750000\n0.250000", 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Birthday Cake Candles',
                'slug' => 'birthday-cake-candles',
                'difficulty' => 'easy',
                'category' => 'Warmup / Arrays',
                'language' => 'javascript',
                'description' => "Bạn phụ trách chiếc bánh sinh nhật cho một em nhỏ. Chiếc bánh có đúng 1 cây nến cho mỗi tuổi của em, và em chỉ thổi tắt được những cây nến cao nhất.\n\nCho mảng chiều cao các cây nến, hãy đếm xem có bao nhiêu cây nến đạt chiều cao lớn nhất.",
                'input_format' => "- Dòng đầu tiên chứa số nguyên n là số lượng cây nến.\n- Dòng thứ hai chứa n số nguyên cách nhau bởi dấu cách là chiều cao từng cây nến.",
                'output_format' => 'In ra số lượng cây nến cao nhất.',
                'constraints' => '1 <= n <= 10^5; 1 <= candles[i] <= 10^7',
                'sample_input' => "4\n3 2 1 3",
                'sample_output' => '2',
                'starter_code' => <<<'JS'
function solve(input) {
    const lines = input.trim().split('\n');
    const candles = lines[1].trim().split(/\s+/).map(Number);
    // Đếm số cây nến cao nhất
    
}
JS,
                'test_cases' => [
                    ['input' => "4\n3 2 1 3", 'output' => '2', 'is_sample' => true],
                    ['input' => "5\n4 4 4 1 2", 'output' => '3', 'is_sample' => false],
                    ['input' => "1\n99", 'output' => '1', 'is_sample' => false],
                    ['input' => "6\n5 5 5 5 5 5", 'output' => '6', 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Time Conversion',
                'slug' => 'time-conversion',
                'difficulty' => 'easy',
                'category' => 'Strings / Formatting',
                'language' => 'python',
                'description' => "Cho một chuỗi thời gian theo định dạng 12 giờ AM/PM (hh:mm:ssAM hoặc hh:mm:ssPM).\nHãy chuyển đổi thời gian đó sang định dạng 24 giờ quân đội (HH:MM:SS).\n\nLưu ý:\n- 12:00:00AM trên đồng hồ 12 giờ tương ứng 00:00:00 trên đồng hồ 24 giờ.\n- 12:00:00PM trên đồng hồ 12 giờ tương ứng 12:00:00 trên đồng hồ 24 giờ.",
                'input_format' => 'Một chuỗi duy nhất s biểu diễn giờ theo định dạng 12 tiếng.',
                'output_format' => 'Chuỗi thời gian định dạng 24 giờ (HH:MM:SS).',
                'constraints' => 'Mọi input thời gian đều hợp lệ.',
                'sample_input' => '07:05:45PM',
                'sample_output' => '19:05:45',
                'starter_code' => <<<'PY'
def solve(raw_input: str):
    s = raw_input.strip()
    # Chuyển định dạng 12h AM/PM sang 24h
    return ''
PY,
                'test_cases' => [
                    ['input' => '07:05:45PM', 'output' => '19:05:45', 'is_sample' => true],
                    ['input' => '12:00:00AM', 'output' => '00:00:00', 'is_sample' => false],
                    ['input' => '12:45:54PM', 'output' => '12:45:54', 'is_sample' => false],
                    ['input' => '01:02:03AM', 'output' => '01:02:03', 'is_sample' => false],
                    ['input' => '11:59:59PM', 'output' => '23:59:59', 'is_sample' => false],
                ],
                'is_active' => true,
            ],

            // ==========================================
            // TRUNG BÌNH (MEDIUM)
            // ==========================================
            [
                'title' => 'Mini-Max Sum',
                'slug' => 'mini-max-sum',
                'difficulty' => 'medium',
                'category' => 'Greedy / Sorting',
                'language' => 'typescript',
                'description' => "Cho đúng 5 số nguyên dương.\nHãy tìm giá trị tổng nhỏ nhất và giá trị tổng lớn nhất có thể tạo thành khi cộng đúng 4 trên tổng số 5 số nguyên đó.\nIn hai giá trị này trên cùng một dòng, cách nhau bởi một dấu cách.\n\nLưu ý: Tổng có thể vượt quá phạm vi số nguyên 32-bit thông thường.",
                'input_format' => 'Một dòng duy nhất chứa 5 số nguyên dương cách nhau bởi dấu cách.',
                'output_format' => 'In ra hai số nguyên cách nhau bởi dấu cách: tổng nhỏ nhất trước, tổng lớn nhất sau.',
                'constraints' => '1 <= arr[i] <= 10^9',
                'sample_input' => '1 2 3 4 5',
                'sample_output' => '10 14',
                'starter_code' => <<<'TS'
function solve(input: string): string {
    const arr: number[] = input.trim().split(/\s+/).map(Number);
    // Tìm minSum (tổng 4 số nhỏ nhất) và maxSum (tổng 4 số lớn nhất), trả về `${minSum} ${maxSum}`
    return '';
}
TS,
                'test_cases' => [
                    ['input' => '1 2 3 4 5', 'output' => '10 14', 'is_sample' => true],
                    ['input' => '7 69 2 221 8974', 'output' => '299 9271', 'is_sample' => true],
                    ['input' => '5 5 5 5 5', 'output' => '20 20', 'is_sample' => false],
                    ['input' => '1000000000 1000000000 1000000000 1000000000 1000000000', 'output' => '4000000000 4000000000', 'is_sample' => false],
                    ['input' => '9 1 8 2 7', 'output' => '18 26', 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Balanced Brackets',
                'slug' => 'balanced-brackets',
                'difficulty' => 'medium',
                'category' => 'Data Structures / Stack',
                'language' => 'javascript',
                'description' => "Một dấu ngoặc có thể là `(`, `)`, `{`, `}`, `[`, hoặc `]`.\nMột chuỗi ngoặc được coi là cân bằng nếu:\n- Không có dấu ngoặc nào bị thừa hoặc thiếu cặp đóng/mở.\n- Các cặp ngoặc lồng nhau đúng thứ tự.\n\nCho n chuỗi ngoặc, với mỗi chuỗi hãy kiểm tra và in ra `YES` nếu cân bằng, ngược lại in `NO` trên từng dòng.",
                'input_format' => "- Dòng đầu tiên chứa số nguyên n là số lượng chuỗi cần kiểm tra.\n- n dòng tiếp theo, mỗi dòng là một chuỗi ngoặc.",
                'output_format' => 'In ra n dòng, mỗi dòng là YES hoặc NO.',
                'constraints' => '1 <= n <= 10^3; 1 <= len(s) <= 10^3',
                'sample_input' => "3\n{[()]}\n{[(])}\n{{[[(())]]}}",
                'sample_output' => "YES\nNO\nYES",
                'starter_code' => <<<'JS'
function solve(input) {
    const lines = input.trim().split('\n');
    const n = parseInt(lines[0], 10);
    // Dùng Stack kiểm tra từng dòng lines[1..n]
    
}
JS,
                'test_cases' => [
                    ['input' => "3\n{[()]}\n{[(])}\n{{[[(())]]}}", 'output' => "YES\nNO\nYES", 'is_sample' => true],
                    ['input' => "2\n{{([])}}\n{{)[](}}", 'output' => "YES\nNO", 'is_sample' => false],
                    ['input' => "3\n{(([])[])[]}\n{(([])[])[]]}\n{(([])[])[]}[]", 'output' => "YES\nNO\nYES", 'is_sample' => false],
                    ['input' => "2\n[\n()", 'output' => "NO\nYES", 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Extra Long Factorials',
                'slug' => 'extra-long-factorials',
                'difficulty' => 'medium',
                'category' => 'Implementation / BigInt',
                'language' => 'python',
                'description' => "Giai thừa của một số nguyên dương n (ký hiệu n!) được tính bằng:\nn! = n x (n - 1) x ... x 2 x 1.\n\nHãy tính và in ra giá trị chính xác của n!. Lưu ý với n > 20, kết quả vượt quá giới hạn số nguyên 64-bit thông thường nên cần số nguyên độ chính xác tùy ý (Arbitrary Precision).",
                'input_format' => 'Một số nguyên duy nhất n.',
                'output_format' => 'In ra giá trị chính xác của n!.',
                'constraints' => '1 <= n <= 100',
                'sample_input' => '25',
                'sample_output' => '15511210043330985984000000',
                'starter_code' => <<<'PY'
def solve(raw_input: str):
    n = int(raw_input.strip())
    # Tính chính xác n!
    return 1
PY,
                'test_cases' => [
                    ['input' => '25', 'output' => '15511210043330985984000000', 'is_sample' => true],
                    ['input' => '1', 'output' => '1', 'is_sample' => false],
                    ['input' => '30', 'output' => '265252859812191058636308480000000', 'is_sample' => false],
                    ['input' => '45', 'output' => '119622220865480194561963161495657715064383733760000000000', 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Encryption',
                'slug' => 'encryption',
                'difficulty' => 'medium',
                'category' => 'Strings / Grid Matrix',
                'language' => 'javascript',
                'description' => "Một chuỗi tiếng Anh được mã hóa theo quy tắc sau:\n1. Xóa toàn bộ khoảng trắng khỏi chuỗi, gọi độ dài mới là L.\n2. Đặt các ký tự vào lưới có số hàng R và số cột C sao cho:\n   floor(sqrt(L)) <= R <= C <= ceil(sqrt(L)) và R * C >= L (ưu tiên R * C nhỏ nhất).\n3. Chuỗi mã hóa thu được bằng cách đọc theo từng cột từ trái sang phải, mỗi cột cách nhau bởi đúng 1 khoảng trắng.",
                'input_format' => 'Một dòng duy nhất chứa chuỗi s.',
                'output_format' => 'Chuỗi đã được mã hóa.',
                'constraints' => '1 <= len(s) <= 81; s chỉ gồm ký tự chữ thường ASCII và dấu cách.',
                'sample_input' => 'haveaniceday',
                'sample_output' => 'hae and via ecy',
                'starter_code' => <<<'JS'
function solve(input) {
    const s = input.replace(/\s+/g, '');
    // Tạo lưới rows x cols và đọc từng cột
    
}
JS,
                'test_cases' => [
                    ['input' => 'haveaniceday', 'output' => 'hae and via ecy', 'is_sample' => true],
                    ['input' => 'feedthedog', 'output' => 'fto ehg ee dd', 'is_sample' => true],
                    ['input' => 'chillout', 'output' => 'clu hlt io', 'is_sample' => false],
                    ['input' => 'if man was meant to stay on the ground god would have given us roots', 'output' => 'imtgdvs fearwer mayoogo anouuio ntnnlvt wttddes aohghn sseoau', 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Climbing the Leaderboard',
                'slug' => 'climbing-the-leaderboard',
                'difficulty' => 'medium',
                'category' => 'Binary Search / Dense Ranking',
                'language' => 'typescript',
                'description' => "Một người chơi game arcade muốn theo dõi thứ hạng của mình trên bảng xếp hạng sử dụng Dense Ranking:\n- Người có điểm cao nhất xếp hạng 1.\n- Những người có điểm bằng nhau sẽ cùng thứ hạng, và người có điểm kế tiếp nhận thứ hạng liền kề ngay sau đó.\n\nCho danh sách điểm bảng xếp hạng (giảm dần) và danh sách điểm sau mỗi ván của người chơi (tăng dần), hãy trả về thứ hạng của người chơi sau mỗi ván.",
                'input_format' => "- Dòng 1: n (số người trên bảng xếp hạng).\n- Dòng 2: n số nguyên giảm dần (ranked).\n- Dòng 3: m (số ván đấu của Alice).\n- Dòng 4: m số nguyên không giảm (player).",
                'output_format' => 'In ra m dòng, mỗi dòng là thứ hạng tương ứng.',
                'constraints' => '1 <= n, m <= 2 * 10^5',
                'sample_input' => "7\n100 100 50 40 40 20 10\n4\n5 25 50 120",
                'sample_output' => "6\n4\n2\n1",
                'starter_code' => <<<'TS'
function solve(input: string): string {
    const lines: string[] = input.trim().split('\n');
    const ranked: number[] = lines[1].trim().split(/\s+/).map(Number);
    const player: number[] = lines[3].trim().split(/\s+/).map(Number);
    // Loại bỏ điểm trùng trong ranked và dùng con trỏ / tìm kiếm nhị phân
    return '';
}
TS,
                'test_cases' => [
                    ['input' => "7\n100 100 50 40 40 20 10\n4\n5 25 50 120", 'output' => "6\n4\n2\n1", 'is_sample' => true],
                    ['input' => "6\n100 90 90 80 75 60\n5\n50 65 77 90 102", 'output' => "6\n5\n4\n2\n1", 'is_sample' => false],
                    ['input' => "1\n100\n3\n50 100 150", 'output' => "2\n1\n1", 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Forming a Magic Square',
                'slug' => 'forming-a-magic-square',
                'difficulty' => 'medium',
                'category' => 'Algorithms / Matrix Search',
                'language' => 'php',
                'description' => "Một ma trận vuông 3x3 chứa các số nguyên phân biệt từ 1 đến 9 được gọi là Ma phương (Magic Square) nếu tổng mọi hàng, mọi cột và hai đường chéo chính đều bằng nhau (bằng 15).\n\nBạn có thể biến đổi bất kỳ số a thành số b với chi phí |a - b|.\nCho ma trận 3x3 ban đầu, hãy tìm tổng chi phí nhỏ nhất để biến ma trận đó thành một Ma phương hợp lệ.",
                'input_format' => '3 dòng, mỗi dòng gồm 3 số nguyên cách nhau bởi dấu cách.',
                'output_format' => 'Một số nguyên là tổng chi phí biến đổi tối thiểu.',
                'constraints' => '1 <= s[i][j] <= 9',
                'sample_input' => "4 9 2\n3 5 7\n8 1 5",
                'sample_output' => '1',
                'starter_code' => <<<'PHP'
<?php

function solve(string $input): string
{
    $nums = array_map('intval', preg_split('/\s+/', trim($input)));
    // So sánh với 8 ma phương 3x3 hợp lệ để tìm chi phí nhỏ nhất
    return '0';
}
PHP,
                'test_cases' => [
                    ['input' => "4 9 2\n3 5 7\n8 1 5", 'output' => '1', 'is_sample' => true],
                    ['input' => "4 8 2\n4 5 7\n6 1 6", 'output' => '4', 'is_sample' => true],
                    ['input' => "5 3 4\n1 5 8\n6 4 2", 'output' => '7', 'is_sample' => false],
                    ['input' => "8 1 6\n3 5 7\n4 9 2", 'output' => '0', 'is_sample' => false],
                ],
                'is_active' => true,
            ],

            // ==========================================
            // KHÓ (HARD)
            // ==========================================
            [
                'title' => 'Array Manipulation',
                'slug' => 'array-manipulation',
                'difficulty' => 'hard',
                'category' => 'Difference Array / Prefix Sum',
                'language' => 'python',
                'description' => "Khởi tạo một mảng gồm n phần tử đều bằng 0 (đánh chỉ số từ 1 đến n).\nVới m phép biến đổi dạng `a b k`, cộng thêm giá trị k vào tất cả phần tử trong đoạn [a, b].\n\nSau khi thực hiện toàn bộ m phép biến đổi, hãy tìm giá trị lớn nhất trong mảng.\nLưu ý: Cần dùng kỹ thuật Mảng hiệu (Difference Array + Prefix Sum) để đạt độ phức tạp O(n + m), tránh TLE khi n lớn.",
                'input_format' => "- Dòng đầu tiên: n m (kích thước mảng và số lượng truy vấn).\n- m dòng tiếp theo: mỗi dòng gồm 3 số nguyên a b k.",
                'output_format' => 'Một số nguyên là giá trị lớn nhất trong mảng sau cùng.',
                'constraints' => '3 <= n <= 10^7; 1 <= m <= 2 * 10^5; 1 <= a <= b <= n; 0 <= k <= 10^9',
                'sample_input' => "5 3\n1 2 100\n2 5 100\n3 4 100",
                'sample_output' => '200',
                'starter_code' => <<<'PY'
def solve(raw_input: str):
    lines = raw_input.strip().splitlines()
    n, m = map(int, lines[0].split())
    queries = [tuple(map(int, lines[i + 1].split())) for i in range(m)]
    # Áp dụng Difference Array O(n + m)
    return 0
PY,
                'test_cases' => [
                    ['input' => "5 3\n1 2 100\n2 5 100\n3 4 100", 'output' => '200', 'is_sample' => true],
                    ['input' => "10 3\n1 5 3\n4 8 7\n6 9 1", 'output' => '10', 'is_sample' => false],
                    ['input' => "4 3\n2 3 603\n1 1 286\n4 4 882", 'output' => '882', 'is_sample' => false],
                    ['input' => "10 4\n2 6 8\n3 5 7\n1 8 1\n5 9 15", 'output' => '31', 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Merging Communities',
                'slug' => 'merging-communities',
                'difficulty' => 'hard',
                'category' => 'Disjoint Set Union (DSU)',
                'language' => 'javascript',
                'description' => "Mọi người kết nối với nhau tạo thành các cộng đồng trong một mạng xã hội. Ban đầu có n người đánh số từ 1 đến n, mỗi người là một cộng đồng độc lập có kích thước 1.\n\nBạn phải xử lý q truy vấn thuộc 2 loại:\n- `M i j`: Gộp hai cộng đồng chứa người i và người j lại thành một (nếu chưa cùng cộng đồng).\n- `Q i`: In ra kích thước hiện tại của cộng đồng chứa người i.\n\nYêu cầu dùng cấu trúc Disjoint Set Union (Union-Find kèm Path Compression + Union by Size).",
                'input_format' => "- Dòng đầu tiên chứa 2 số nguyên n q.\n- q dòng tiếp theo là các truy vấn `M i j` hoặc `Q i`.",
                'output_format' => 'Với mỗi truy vấn `Q i`, in ra kích thước cộng đồng trên một dòng.',
                'constraints' => '1 <= n <= 10^5; 1 <= q <= 2 * 10^5',
                'sample_input' => "3 6\nQ 1\nM 1 2\nQ 2\nM 2 3\nQ 3\nQ 2",
                'sample_output' => "1\n2\n3\n3",
                'starter_code' => <<<'JS'
function solve(input) {
    const lines = input.trim().split('\n');
    const [n, q] = lines[0].trim().split(/\s+/).map(Number);
    // Cài đặt DSU (Union-Find với mảng parent & size)
    
}
JS,
                'test_cases' => [
                    ['input' => "3 6\nQ 1\nM 1 2\nQ 2\nM 2 3\nQ 3\nQ 2", 'output' => "1\n2\n3\n3", 'is_sample' => true],
                    ['input' => "5 7\nM 1 2\nM 3 4\nM 1 2\nQ 1\nQ 3\nM 2 4\nQ 4", 'output' => "2\n2\n4", 'is_sample' => false],
                    ['input' => "4 5\nM 1 2\nM 3 4\nQ 2\nM 2 3\nQ 1", 'output' => "2\n4", 'is_sample' => false],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'Matrix Layer Rotation',
                'slug' => 'matrix-layer-rotation',
                'difficulty' => 'hard',
                'category' => 'Matrix / Simulation',
                'language' => 'python',
                'description' => "Cho một ma trận 2 chiều kích thước m x n và số nguyên dương r.\nHãy xoay tất cả các vòng (layer) đồng tâm của ma trận ngược chiều kim đồng hồ đúng r bước, rồi in ra ma trận kết quả.\n\nLưu ý: Với r lên tới 10^9, cần chia lấy dư `r % perimeter` cho từng vòng để tránh lặp thừa.",
                'input_format' => "- Dòng 1: m n r (m và n đảm bảo min(m, n) là số chẵn).\n- m dòng tiếp theo, mỗi dòng gồm n số nguyên của ma trận.",
                'output_format' => 'In ra ma trận kết quả gồm m dòng, mỗi dòng n số nguyên cách nhau bởi dấu cách.',
                'constraints' => '2 <= m, n <= 300; 1 <= r <= 10^9; min(m, n) % 2 == 0',
                'sample_input' => "4 4 2\n1 2 3 4\n5 6 7 8\n9 10 11 12\n13 14 15 16",
                'sample_output' => "3 4 8 12\n2 11 10 16\n1 7 6 15\n5 9 13 14",
                'starter_code' => <<<'PY'
def solve(raw_input: str):
    lines = raw_input.strip().splitlines()
    m, n, r = map(int, lines[0].split())
    matrix = [list(map(int, lines[i + 1].split())) for i in range(m)]
    # Tách từng vòng đồng tâm, xoay r % len(layer) bước rồi ghi lại vào ma trận
    return ''
PY,
                'test_cases' => [
                    [
                        'input' => "4 4 2\n1 2 3 4\n5 6 7 8\n9 10 11 12\n13 14 15 16",
                        'output' => "3 4 8 12\n2 11 10 16\n1 7 6 15\n5 9 13 14",
                        'is_sample' => true,
                    ],
                    [
                        'input' => "2 2 3\n1 1\n1 2",
                        'output' => "1 1\n2 1",
                        'is_sample' => false,
                    ],
                    [
                        'input' => "5 4 7\n1 2 3 4\n7 8 9 10\n13 14 15 16\n19 20 21 22\n25 26 27 28",
                        'output' => "28 27 26 25\n22 9 15 19\n16 8 21 13\n10 14 20 7\n4 3 2 1",
                        'is_sample' => false,
                    ],
                ],
                'is_active' => true,
            ],
            [
                'title' => 'The Coin Change Problem',
                'slug' => 'the-coin-change-problem',
                'difficulty' => 'hard',
                'category' => 'Dynamic Programming',
                'language' => 'php',
                'description' => "Cho tổng tiền n và danh sách m mệnh giá đồng xu khác nhau (nguồn cung mỗi loại đồng xu là vô hạn).\nHãy tính tổng số cách khác nhau để đổi ra đúng tổng tiền n từ các đồng xu đó (thứ tự các đồng xu không quan trọng).\n\nVí dụ với n = 4 và coins = [1, 2, 3], có 4 cách: {1,1,1,1}, {1,1,2}, {2,2}, {1,3}.",
                'input_format' => "- Dòng 1 chứa 2 số nguyên n m.\n- Dòng 2 chứa m số nguyên biểu diễn các mệnh giá đồng xu.",
                'output_format' => 'Một số nguyên duy nhất là số cách đổi tiền.',
                'constraints' => '1 <= c[i] <= 50; 1 <= n <= 250; 1 <= m <= 50',
                'sample_input' => "4 3\n1 2 3",
                'sample_output' => '4',
                'starter_code' => <<<'PHP'
<?php

function solve(string $input): string
{
    $lines = explode("\n", trim($input));
    [$n, $m] = array_map('intval', preg_split('/\s+/', trim($lines[0])));
    $coins = array_map('intval', preg_split('/\s+/', trim($lines[1])));
    // Quy hoạch động dp[0..n]
    return '0';
}
PHP,
                'test_cases' => [
                    ['input' => "4 3\n1 2 3", 'output' => '4', 'is_sample' => true],
                    ['input' => "10 4\n2 5 3 6", 'output' => '5', 'is_sample' => true],
                    ['input' => "0 2\n1 2", 'output' => '1', 'is_sample' => false],
                    ['input' => "7 2\n2 4", 'output' => '0', 'is_sample' => false],
                    ['input' => "166 23\n5 37 8 39 33 17 22 32 13 7 10 35 40 2 43 49 46 19 41 1 12 11 28", 'output' => '96190959', 'is_sample' => false],
                ],
                'is_active' => true,
            ],
        ];

        foreach ($challenges as $data) {
            Challenge::updateOrCreate(
                ['slug' => $data['slug']],
                $data
            );
        }
    }
}
