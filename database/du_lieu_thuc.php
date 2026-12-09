<?php
// =====================================================================
//  Dựng cơ sở dữ liệu "chạy thật" cho Song Ka Edu (thay cho seed.sql mô phỏng).
//  Chạy từ dòng lệnh:   C:\xampp\php\php.exe database\du_lieu_thuc.php
//  - Tạo lại CSDL từ schema.sql (XÓA dữ liệu cũ của songka_edu) và xóa tệp bài nộp cũ trong uploads/.
//  - Lịch sử từ 06/2026 tới hôm nay: lớp đã kết thúc, lớp đang học, lớp chờ khai giảng; buổi học theo lịch cố định
//    (bỏ ngày nghỉ lễ), điểm danh đã chốt, bài giảng có tài liệu thật (IELTS Liz, British Council LearnEnglish,
//    takeielts.britishcouncil.org), bài tập + bài nộp (tệp PDF) + điểm, các đợt kiểm tra, đề nghị, nhật ký.
//  - Mốc "hôm nay" là ngày chạy script; buổi đã kết thúc trước lúc chạy được coi là đã học.
//  - Mật khẩu mọi tài khoản: 1234 (danh sách tài khoản ghi trong database/tai_khoan_thu.txt).
// =====================================================================
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit('Chạy bằng dòng lệnh.');
define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/config/config.php';
date_default_timezone_set(APP_TZ);
mt_srand(2026);

$pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
$pdo->exec('USE ' . DB_NAME);
$pdo->exec("SET time_zone = '+07:00'");

function ins(string $table, array $row): int
{
    global $pdo;
    $cols = array_keys($row);
    $pdo->prepare("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
        ->execute(array_values($row));
    return (int)$pdo->lastInsertId();
}
function pick(array $a) { return $a[mt_rand(0, count($a) - 1)]; }
function chance(float $p): bool { return mt_rand() / mt_getrandmax() < $p; }
function band(float $x): float { return max(1.0, min(9.0, round($x * 2) / 2)); }
function at(string $d, string $t): string { return "$d $t:00"; }
/** Mốc thời gian không được ở tương lai (lớp khai giảng sau hôm nay vẫn phải được tạo / xếp từ trước). */
function not_future(string $dt): string
{
    return strtotime($dt) <= time() ? $dt : date('Y-m-d H:i:s', strtotime(date('Y-m-d') . ' -' . mt_rand(1, 6) . ' days ' . mt_rand(8, 17) . ':' . mt_rand(10, 59)));
}
/** Dời mốc thời gian vào khung 07:00–23:00 cùng ngày (người dùng ít thao tác lúc nửa đêm). */
function daytime(int $ts): int
{
    $h = (int)date('G', $ts);
    return $h >= 7 && $h < 23 ? $ts : strtotime(date('Y-m-d', $ts) . sprintf(' %02d:%02d:%02d', mt_rand(19, 22), mt_rand(0, 59), mt_rand(0, 59)));
}

$NOW = date('Y-m-d H:i:s');
$TODAY = date('Y-m-d');

/* ---------- Ca học, ngày nghỉ ---------- */
const CA = [1 => ['08:00', '09:30'], 2 => ['10:00', '11:30'], 3 => ['14:00', '15:30'], 4 => ['16:00', '17:30'], 5 => ['18:00', '19:30'], 6 => ['20:00', '21:30']];
$HOLIDAYS = [
    '2026-09-01' => 'Nghỉ lễ Quốc khánh', '2026-09-02' => 'Quốc khánh 2/9',
    '2026-12-25' => 'Nghỉ Giáng sinh', '2027-01-01' => 'Tết Dương lịch',
    '2027-02-05' => 'Nghỉ Tết Nguyên đán', '2027-02-06' => 'Nghỉ Tết Nguyên đán', '2027-02-07' => 'Nghỉ Tết Nguyên đán',
    '2027-02-08' => 'Nghỉ Tết Nguyên đán', '2027-02-09' => 'Nghỉ Tết Nguyên đán', '2027-02-10' => 'Nghỉ Tết Nguyên đán',
    '2027-04-16' => 'Giỗ Tổ Hùng Vương', '2027-04-30' => 'Ngày Giải phóng miền Nam', '2027-05-01' => 'Quốc tế Lao động',
];
foreach ($HOLIDAYS as $d => $t) ins('ngay_nghi', ['ngay' => $d, 'ten' => $t]);

/** n ngày học từ $start theo các thứ $thu (1 = T2 … 7 = CN), bỏ ngày nghỉ. */
function plan(string $start, array $thu, int $n): array
{
    global $HOLIDAYS;
    $out = [];
    for ($d = new DateTime($start); count($out) < $n; $d->modify('+1 day')) {
        $s = $d->format('Y-m-d');
        if (in_array((int)$d->format('N'), $thu, true) && !isset($HOLIDAYS[$s])) $out[] = $s;
    }
    return $out;
}

/* ---------- Tài liệu thật cho bài giảng ---------- */
$LIZ = 'https://ieltsliz.com/';
$BC = 'https://learnenglish.britishcouncil.org/free-resources/';
$MOCK = ['Luyện đề: IELTS Academic practice test (British Council)', 'https://takeielts.britishcouncil.org/prepare/ielts-free-practice-mock-tests/academic',
         'Làm đề luyện tập chính thức của British Council (Listening, Reading có đáp án; Writing, Speaking có bài mẫu).'];
// [nội dung buổi, tiêu đề tài liệu, đường dẫn, mô tả]
$IELTS = [
    'L' => [
        ['Listening: cấu trúc 4 phần thi', 'IELTS Listening test sections', $LIZ . 'ielts-listening-test-sections/', 'Tổng quan 4 section, loại câu hỏi và cách phân bổ thời gian.'],
        ['Listening: dự đoán đáp án', 'Predicting answers', $LIZ . 'ielts-listening-predicting-answers/', 'Đọc trước câu hỏi, đoán loại từ cần điền.'],
        ['Listening: số và chính tả tên riêng', 'Listening practice for numbers', $LIZ . 'listening-practice-for-numbers/', 'Luyện nghe số, ngày tháng, chính tả.'],
        ['Listening: Form completion', 'Summer Course: Form Completion', $LIZ . 'form-completion-ielts-listening-practice/', 'Bài nghe điền form, có đáp án.'],
        ['Listening: Map labelling', 'Map questions practice with tips', $LIZ . 'ielts-map-listening-practice/', 'Từ vựng chỉ đường, vị trí; bài luyện bản đồ.'],
        ['Listening: Multiple choice', 'Multiple choice practice with tips', $LIZ . 'ielts-listening-multiple-choice-essential-tips/', 'Bẫy đáp án và cách loại trừ.'],
        ['Listening: Table completion', 'Table completion practice with tips', $LIZ . 'ielts-listening-practice-tables/', 'Điền bảng, giới hạn số từ.'],
        ['Listening: Sentence completion', 'Sentence completion practice with tips', $LIZ . 'ielts-listening-practice-gap-fill-question/', 'Nghe điền câu, lưu ý ngữ pháp câu.'],
        ['Listening: Diagram labelling', 'Eiffel Tower: Diagram Labelling', $LIZ . 'ielts-listening-practice-the-eiffel-tower/', 'Bài luyện gắn nhãn sơ đồ.'],
        ['Listening: Summary completion', 'Summary completion practice with tips', $LIZ . 'listening-practice-summary-completion-questions/', 'Nghe điền tóm tắt.'],
        ['Listening: Section 4 (bài giảng học thuật)', 'Section 4 practice with tips', $LIZ . 'ielts-listening-section-4-practice/', 'Độc thoại học thuật, ghi chú nhanh.'],
        ['Listening: Short answer questions', 'Short answer questions practice', $LIZ . 'ielts-listening-practice-lesson/', 'Trả lời ngắn, không quá số từ cho phép.'],
    ],
    'R' => [
        ['Reading: các dạng câu hỏi', 'IELTS Reading question types', $LIZ . 'ielts-reading-question-types/', 'Danh sách 11 dạng câu hỏi Reading.'],
        ['Reading: True / False / Not Given', 'True False Not Given tips', $LIZ . 'ielts-true-false-not-given-essential-tips/', 'Phân biệt False và Not Given.'],
        ['Reading: TFNG luyện tập', 'True False Not Given practice', $LIZ . 'true-false-not-given-ielts-reading-practice/', 'Bài luyện có đáp án.'],
        ['Reading: Matching headings', 'Matching headings practice & tips', $LIZ . 'ielts-reading-matching-headings/', 'Tìm ý chính đoạn văn.'],
        ['Reading: Multiple choice', 'Multiple choice questions practice & tips', $LIZ . 'ielts-reading-multiple-choice/', 'Chiến lược chọn đáp án.'],
        ['Reading: Sentence completion', 'Sentence completion practice & tips', $LIZ . 'sentence-completion-questions-in-ielts-reading/', 'Điền câu theo bài đọc.'],
        ['Reading: Matching paragraph information', 'Matching paragraph information', $LIZ . 'matching-paragraph-information-ielts-reading/', 'Tìm đoạn chứa thông tin.'],
        ['Reading: Summary completion', 'Importance of Sleep: Summary Completion', $LIZ . 'ielts-reading-summary/', 'Bài đọc về giấc ngủ, điền tóm tắt.'],
        ['Reading: Yes / No / Not Given', 'Yes, No, Not Given practice & tips', $LIZ . 'ielts-yes-no-not-given-practice/', 'Câu hỏi quan điểm tác giả.'],
        ['Reading: Matching sentence endings', 'Matching sentence endings practice', $LIZ . 'matching-sentence-endings-ielts-reading-practice/', 'Nối nửa câu.'],
        ['Reading: paraphrase trong bài đọc', 'Reading skills: paraphrasing', $LIZ . 'reading-skills-for-ielts-paraphrasing/', 'Nhận diện từ đồng nghĩa giữa câu hỏi và bài.'],
        ['Reading: Short answer questions', 'Short answer questions reading', $LIZ . 'ielts-short-answer-questions-reading-practice/', 'Trả lời ngắn theo bài đọc.'],
    ],
    'W1' => [
        ['Writing Task 1: tiêu chí chấm', 'Writing Task 1 band scores explained', $LIZ . 'ielts-writing-task-1-band-scores/', '4 tiêu chí chấm và cách đạt band 6–7.'],
        ['Writing Task 1: bố cục đoạn văn', 'Writing Task 1 structure & paragraphs', $LIZ . 'writing-task-1-paragraphs/', 'Mở bài, overview, thân bài.'],
        ['Writing Task 1: Bar chart', 'How to describe a bar chart', $LIZ . 'ielts-bar-chart-tips-and-techniques-for-a-high-score/', 'Cách nhóm số liệu và bài mẫu.'],
        ['Writing Task 1: Line graph', 'Vocabulary for line graphs', $LIZ . 'ielts-line-graph-vocabulary/', 'Từ vựng xu hướng tăng giảm.'],
        ['Writing Task 1: Pie chart', 'Pie chart model answer', $LIZ . 'ielts-pie-chart-task-1-model-score-9/', 'Bài mẫu band 9 và phân tích.'],
        ['Writing Task 1: Table', 'Tables – two model answers', $LIZ . 'ielts-table-band-9-model-answer/', 'Chọn số liệu nổi bật trong bảng.'],
        ['Writing Task 1: Process diagram', 'Diagram model answer', $LIZ . 'ielts-diagram-model-answer-score-9/', 'Mô tả quy trình, câu bị động.'],
        ['Writing Task 1: Map', 'Map model answer with tips & vocabulary', $LIZ . 'ielts-map-model-answer/', 'So sánh bản đồ hai thời điểm.'],
        ['Writing Task 1: thì động từ', 'Grammar & tenses for Task 1', $LIZ . 'what-tense-to-use-in-ielts-writing-task-1/', 'Chọn thì theo mốc thời gian của biểu đồ.'],
        ['Writing Task 1: biểu đồ kết hợp', 'Line graph & bar chart model answer', $LIZ . 'ielts-line-graph-and-bar-chart-model-answer-band-9/', 'Hai biểu đồ trong một đề.'],
    ],
    'W2' => [
        ['Writing Task 2: 5 dạng bài luận', 'Five essay types', $LIZ . 'types-of-ielts-essays/', 'Opinion, discussion, adv/disadv, problem/solution, direct questions.'],
        ['Writing Task 2: bố cục bài luận', 'Essay structure & paragraphing', $LIZ . 'how-many-paragraphs-for-an-ielts-essay/', 'Số đoạn và vai trò từng đoạn.'],
        ['Writing Task 2: lập dàn ý', 'Essay planning tips', $LIZ . 'ielts-writing-task-2-essay-planning-tips/', 'Lập dàn ý trong 5 phút.'],
        ['Writing Task 2: paraphrase đề bài', 'Paraphrasing tips & examples', $LIZ . 'how-to-paraphrase-in-ielts/', 'Viết lại đề cho mở bài.'],
        ['Writing Task 2: từ nối', 'Key linking words list', $LIZ . 'linking-words-for-writing/', 'Từ nối theo chức năng.'],
        ['Writing Task 2: Agree / Disagree', 'Agree disagree opinion essay: Health', $LIZ . 'ielts-agree-disagree-essay-sample-answer/', 'Bài mẫu dạng đồng ý / không đồng ý.'],
        ['Writing Task 2: Advantages / Disadvantages', 'Advantages & disadvantages essay', $LIZ . 'ielts-advantage-disadvantage-model-essay/', 'Bài mẫu chủ đề ngôn ngữ.'],
        ['Writing Task 2: Problem / Solution', 'Cause solution essay: Crime & Punishment', $LIZ . 'ielts-solution-essay-band-9-model-answer/', 'Bài mẫu band 9.'],
        ['Writing Task 2: Discussion', 'Discussion essay: Work', $LIZ . 'ielts-discussion-essay-model-answer/', 'Thảo luận hai quan điểm.'],
        ['Writing Task 2: Direct questions', 'Direct questions essay: Happiness', $LIZ . 'ielts-model-essay-score-9/', 'Trả lời hai câu hỏi trực tiếp.'],
    ],
    'S' => [
        ['Speaking Part 1: chủ đề thường gặp', 'Speaking Part 1: common questions (video)', $LIZ . 'questions-ielts-speaking-part-1/', 'Câu hỏi quen thuộc và cách mở rộng câu trả lời.'],
        ['Speaking: độ dài câu trả lời', 'How long should my answer be?', $LIZ . 'ielts-speaking-tips-length-of-answer/', 'Trả lời đủ ý, không lan man.'],
        ['Speaking Part 2: cue card', 'Speaking Part 2 topics', $LIZ . 'ielts-speaking-part-2-topics/', 'Danh sách cue card để luyện.'],
        ['Speaking Part 2: chủ đề khó', 'Tackling difficult Part 2 topics', $LIZ . 'ielts-speaking-part-2-difficult-topics/', 'Xử lý khi không có ý.'],
        ['Speaking Part 3: thảo luận', 'Speaking Part 3 topics', $LIZ . 'ielts-speaking-part-3-topics-2/', 'Câu hỏi trừu tượng, đưa ví dụ.'],
        ['Speaking: từ nối khi nói', 'Linking words for IELTS speaking', $LIZ . 'linking-words-for-ielts-speaking/', 'Nối ý tự nhiên.'],
        ['Speaking: thi thử có đáp án', 'Practice speaking test with answers (video)', $LIZ . 'ielts-speaking-practice-test-video/', 'Một bài thi Speaking đầy đủ có nhận xét.'],
        ['Speaking: tự sửa lỗi khi nói', 'Should I correct myself or keep talking?', $LIZ . 'ielts-speaking-self-correction/', 'Ảnh hưởng tới điểm Fluency.'],
    ],
    'V' => [
        ['Từ vựng: giáo dục', 'Education vocabulary', $LIZ . 'education-vocabulary-school-and-university/', 'Từ vựng trường học, đại học.'],
        ['Từ vựng: môi trường', 'Environmental problems vocabulary', $LIZ . 'world-environmental-problems-vocabulary/', 'Ô nhiễm, biến đổi khí hậu.'],
        ['Từ vựng: công nghệ', 'Technology vocabulary', $LIZ . 'technology-vocabulary-for-speaking/', 'Dùng cho Speaking và Writing.'],
        ['Từ vựng: tội phạm và pháp luật', 'Crime & punishment vocabulary', $LIZ . 'crime-and-punishment-vocabulary/', 'Từ vựng chủ đề luật pháp.'],
        ['Từ vựng học thuật', 'Academic reading vocabulary list 1', $LIZ . 'academic-vocabulary/', 'Danh sách từ học thuật hay gặp.'],
        ['Từ vựng: chính phủ', 'Government vocabulary', $LIZ . 'government-vocabulary-word-lists/', 'Chính sách, ngân sách, dịch vụ công.'],
    ],
];
$GT = [   // Giao tiếp A2 – B1: British Council LearnEnglish
    'L' => [
        ['Nghe: lời mời dự tiệc', 'An invitation to a party', $BC . 'listening/a2/invitation-party'],
        ['Nghe: đổi kế hoạch', 'Changing plans', $BC . 'listening/a2/changing-plans'],
        ['Nghe: để lại lời nhắn', 'Leaving a message', $BC . 'listening/a2/leaving-message'],
        ['Nghe: thông báo giao thông', 'Transport announcements', $BC . 'listening/a2/transport-announcements'],
        ['Nghe: cuộc gọi của khách hàng', 'A phone call from a customer', $BC . 'listening/b1/phone-call-customer'],
        ['Nghe: dự báo thời tiết', 'A weather forecast', $BC . 'listening/b1/weather-forecast'],
        ['Nghe: tại hiệu thuốc', 'At the chemist', $BC . 'listening/b1/chemist'],
        ['Nghe: gặp lại bạn cũ', 'Meeting an old friend', $BC . 'listening/b1/meeting-old-friend'],
        ['Nghe: cân bằng công việc – cuộc sống', 'Work–life balance', $BC . 'listening/b1/work-life-balance'],
        ['Nghe: ra quyết định', 'Making a decision', $BC . 'listening/b1/making-decision'],
    ],
    'S' => [
        ['Nói: xin lỗi', 'Apologising', $BC . 'speaking/a2/apologising'],
        ['Nói: nói về sở thích', 'Talking about personal interests', $BC . 'speaking/a2/talking-about-personal-interests'],
        ['Nói: nói về công việc', 'Talking about your job', $BC . 'speaking/a2/talking-about-your-job'],
        ['Nói: thể hiện sự quan tâm', 'Showing interest', $BC . 'speaking/a2/showing-interest'],
        ['Nói: hướng dẫn, chỉ dẫn', 'Giving instructions', $BC . 'speaking/a2/giving-instructions'],
        ['Nói: đồng ý và phản đối', 'Agreeing and disagreeing', $BC . 'speaking/b1/agreeing-disagreeing'],
        ['Nói: nhờ giúp đỡ', 'Asking a favour', $BC . 'speaking/b1/asking-favour'],
        ['Nói: duy trì cuộc trò chuyện', 'Keeping a conversation going', $BC . 'speaking/b1/keeping-conversation-going'],
        ['Nói: phản hồi tin tức', 'Responding to news', $BC . 'speaking/b1/responding-news'],
        ['Nói: gặp mặt trực tiếp', 'Meeting face-to-face', $BC . 'speaking/b1/meeting-face-face'],
    ],
    'R' => [
        ['Đọc: email từ bạn bè', 'An email from a friend', $BC . 'reading/a2/email-friend'],
        ['Đọc: thông báo ở sân bay', 'An airport notice', $BC . 'reading/a2/airport-notice'],
        ['Đọc: mẹo học tập', 'Study skills tips', $BC . 'reading/a2/study-skills-tips'],
        ['Đọc: cẩm nang du lịch', 'A travel guide', $BC . 'reading/b1/travel-guide'],
        ['Đọc: nhận biết tin giả', 'How to spot fake news', $BC . 'reading/b1/how-spot-fake-news'],
        ['Đọc: thói quen số qua các thế hệ', 'Digital habits across generations', $BC . 'reading/b1/digital-habits-across-generations'],
        ['Đọc: người có ảnh hưởng trên mạng', 'Social media influencers', $BC . 'reading/b1/social-media-influencers'],
    ],
    'W' => [
        ['Viết: giới thiệu bản thân', 'A personal profile', $BC . 'writing/a2/personal-profile'],
        ['Viết: tin nhắn hẹn lịch', 'Messaging to make plans', $BC . 'writing/a2/messaging-make-plans'],
        ['Viết: kỳ nghỉ vừa qua', 'My last holiday', $BC . 'writing/a2/my-last-holiday'],
        ['Viết: email nêu vấn đề', 'An email explaining a problem', $BC . 'writing/a2/email-explaining-problem'],
        ['Viết: email khuyên về kỳ nghỉ', 'An email giving holiday advice', $BC . 'writing/b1/email-giving-holiday-advice'],
        ['Viết: đánh giá nhà hàng', 'A restaurant review', $BC . 'writing/b1/restaurant-review'],
        ['Viết: tin nhắn cảm ơn', 'A thank-you message', $BC . 'writing/b1/thank-you-message'],
    ],
];
// Đề bài tập viết (tự soạn), [tiêu đề, mô tả]
$HW_IELTS = [
    'W1' => [
        ['Writing Task 1 – Bar chart: phương tiện đi làm', "The bar chart compares the percentage of commuters who travelled to work by car, bus, bicycle and on foot in three cities in 2025.\nSummarise the information by selecting and reporting the main features, and make comparisons where relevant.\n\nYêu cầu: tối thiểu 150 từ, có overview. Nộp tệp DOCX hoặc PDF."],
        ['Writing Task 1 – Line graph: tiêu thụ điện', "The graph shows average daily electricity consumption per household in a city from 2000 to 2025.\nSummarise the information by selecting and reporting the main features.\n\nYêu cầu: tối thiểu 150 từ, dùng từ vựng xu hướng đã học."],
        ['Writing Task 1 – Table: chi tiêu sinh viên', "The table shows how students in four countries spent their monthly budget on rent, food, transport and entertainment.\nSummarise the information and make comparisons where relevant.\n\nYêu cầu: tối thiểu 150 từ."],
        ['Writing Task 1 – Process: tái chế chai nhựa', "The diagram shows how plastic bottles are recycled.\nSummarise the information by selecting and reporting the main features.\n\nYêu cầu: dùng câu bị động, tối thiểu 150 từ."],
        ['Writing Task 1 – Map: thay đổi khu trung tâm', "The maps show a town centre in 2005 and today.\nSummarise the information by selecting and reporting the main features.\n\nYêu cầu: tối thiểu 150 từ, có overview về thay đổi lớn nhất."],
    ],
    'W2' => [
        ['Writing Task 2 – Opinion: học trực tuyến', "Some people believe that online learning will replace classroom teaching in the future. To what extent do you agree or disagree?\n\nYêu cầu: tối thiểu 250 từ, 4 đoạn, nêu rõ quan điểm ở mở bài."],
        ['Writing Task 2 – Discussion: làm việc tại nhà', "Some people think working from home benefits both employees and employers, while others believe it causes more problems. Discuss both views and give your opinion.\n\nYêu cầu: tối thiểu 250 từ."],
        ['Writing Task 2 – Problem/Solution: ùn tắc giao thông', "Traffic congestion is a growing problem in many large cities. What are the causes, and what solutions can you suggest?\n\nYêu cầu: tối thiểu 250 từ."],
        ['Writing Task 2 – Advantages/Disadvantages: du học', "More and more students choose to study abroad. Do the advantages of this outweigh the disadvantages?\n\nYêu cầu: tối thiểu 250 từ."],
        ['Writing Task 2 – Direct questions: mạng xã hội', "Many young people spend several hours a day on social media. Why is this? Is it a positive or negative development?\n\nYêu cầu: tối thiểu 250 từ, trả lời cả hai câu hỏi."],
    ],
];
$HW_GT = [
    ['Viết đoạn giới thiệu bản thân', "Viết 80–100 từ giới thiệu bản thân: tên, công việc / việc học, sở thích, lý do học tiếng Anh.\nTham khảo bài \"A personal profile\" trên LearnEnglish."],
    ['Email hẹn gặp bạn cuối tuần', "Viết email 100–120 từ rủ một người bạn đi chơi cuối tuần: đề xuất thời gian, địa điểm, hoạt động; hỏi ý kiến bạn."],
    ['Kể về kỳ nghỉ gần nhất', "Viết 120 từ kể về kỳ nghỉ gần nhất của bạn, dùng thì quá khứ đơn và ít nhất 5 từ nối (first, then, after that…)."],
    ['Email báo sự cố đơn hàng', "Bạn đặt mua một món hàng online nhưng nhận được hàng lỗi. Viết email 120–150 từ cho cửa hàng: mô tả vấn đề, yêu cầu đổi / hoàn tiền."],
    ['Đánh giá một quán ăn', "Viết 150 từ đánh giá một quán ăn bạn từng đến: món ăn, phục vụ, giá cả, có giới thiệu cho người khác không."],
    ['Tin nhắn cảm ơn đồng nghiệp', "Viết tin nhắn 80–100 từ cảm ơn một đồng nghiệp / bạn học đã giúp bạn, nêu cụ thể việc họ đã làm."],
];

/* ---------- Người dùng ---------- */
$HO = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng', 'Bùi', 'Đỗ', 'Hồ', 'Ngô', 'Dương', 'Lý', 'Đinh', 'Trịnh', 'Mai', 'Tạ'];
$DEM_NAM = ['Văn', 'Minh', 'Đức', 'Quốc', 'Gia', 'Hoàng', 'Thanh', 'Tuấn', 'Hữu', 'Nhật'];
$DEM_NU = ['Thị', 'Ngọc', 'Thu', 'Phương', 'Thanh', 'Minh', 'Khánh', 'Bảo', 'Hà', 'Diệu'];
$TEN_NAM = ['An', 'Bình', 'Cường', 'Dũng', 'Huy', 'Khang', 'Khoa', 'Long', 'Nam', 'Phúc', 'Quân', 'Sơn', 'Thắng', 'Trung', 'Vinh', 'Hiếu', 'Đạt', 'Kiên', 'Tùng', 'Lâm'];
$TEN_NU = ['Anh', 'Chi', 'Giang', 'Hà', 'Hân', 'Hương', 'Lan', 'Linh', 'Mai', 'My', 'Ngân', 'Nhi', 'Oanh', 'Quỳnh', 'Thảo', 'Trang', 'Uyên', 'Vy', 'Yến', 'Hạnh'];
$usedNames = [];
function person(): array
{
    global $HO, $DEM_NAM, $DEM_NU, $TEN_NAM, $TEN_NU, $usedNames;
    do {
        $male = chance(0.5);
        $name = pick($HO) . ' ' . ($male ? pick($DEM_NAM) : pick($DEM_NU)) . ' ' . ($male ? pick($TEN_NAM) : pick($TEN_NU));
    } while (isset($usedNames[$name]));
    $usedNames[$name] = true;
    return [$name, $male];
}
$usedPhones = [];
function phone(): string
{
    global $usedPhones;
    do $p = pick(['090', '091', '093', '094', '096', '097', '098', '086', '088', '070', '077', '079', '083', '085']) . str_pad((string)mt_rand(0, 9999999), 7, '0', STR_PAD_LEFT);
    while (isset($usedPhones[$p]));
    return $usedPhones[$p] = $p;
}
/** Bỏ dấu tiếng Việt, giữ khoảng trắng và chữ hoa. */
function viet_ascii(string $s): string
{
    static $map = null;
    if ($map === null) {
        $groups = ['a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ', 'o' => 'òóọỏõôồốộổỗơờớợởỡ',
                   'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ', 'd' => 'đ'];
        $map = [];
        foreach ($groups as $base => $chars) foreach (mb_str_split($chars) as $ch) {
            $map[$ch] = $base;
            $map[mb_strtoupper($ch)] = strtoupper($base);
        }
    }
    return strtr($s, $map);
}
function ascii_slug(string $s): string
{
    return strtolower(preg_replace('/[^a-z0-9]/i', '', viet_ascii($s)));
}

$PW = '1234';   // mật khẩu thử trên máy phát triển, dễ nhớ; KHÔNG dùng cho máy chủ thật
$HASH = password_hash($PW, PASSWORD_DEFAULT);

$adminId = ins('tai_khoan', ['ten_dang_nhap' => 'admin', 'mat_khau' => $HASH, 'ho_ten' => 'Nguyễn Thị Kim Oanh', 'vai_tro' => 'admin',
    'created_at' => '2026-05-20 09:00:00', 'dang_nhap_cuoi' => date('Y-m-d H:i:s', strtotime('-2 hours'))]);
$logs = [];
function log_at(string $t, ?array $acc, string $act, ?string $obj = null, ?string $detail = null): void
{
    global $logs;
    $logs[] = [$t, $acc['id'] ?? null, $acc['ten_dang_nhap'] ?? null, $act, $obj, $detail];
}
$ADMIN = ['id' => $adminId, 'ten_dang_nhap' => 'admin'];
log_at('2026-05-20 09:00:00', $ADMIN, 'Khởi tạo hệ thống');

// Giáo viên: 8 người, 1 người chưa phân lớp (có thời gian trống)
$TEACHERS = [
    ['Trần Minh Châu', 'IELTS Writing, Reading', '2026-05-22'],
    ['Lê Hoàng Nam', 'IELTS Listening, Speaking', '2026-05-22'],
    ['Phạm Thu Trang', 'IELTS Academic 6.5+', '2026-05-22'],
    ['Đỗ Quốc Huy', 'IELTS Advanced, Writing Task 2', '2026-09-01'],
    ['Nguyễn Diệu Linh', 'Tiếng Anh giao tiếp', '2026-05-22'],
    ['Võ Thanh Tùng', 'Tiếng Anh giao tiếp, phát âm', '2026-10-20'],
    ['Bùi Ngọc Hân', 'IELTS Foundation', '2026-11-25'],
    ['Hồ Gia Bảo', 'IELTS Speaking, phát âm', '2026-11-25'],
];
$GV = [];   // index (1..) => [id, acc]
foreach ($TEACHERS as $i => [$name, $cm, $from]) {
    $n = $i + 1;
    $usedNames[$name] = true;
    $gid = ins('giao_vien', ['ma' => sprintf('GV-%03d', $n), 'ho_ten' => $name, 'dien_thoai' => phone(),
        'email' => ascii_slug(explode(' ', $name)[2]) . '.' . ascii_slug(explode(' ', $name)[0]) . '@songka.edu.vn',
        'chuyen_mon' => $cm, 'trang_thai' => 'dang_day', 'created_at' => "$from 10:00:00"]);
    $user = 'gv_' . ascii_slug(explode(' ', $name)[2]);
    $aid = ins('tai_khoan', ['ten_dang_nhap' => $user, 'mat_khau' => $HASH, 'ho_ten' => $name, 'vai_tro' => 'giaovien', 'giao_vien_id' => $gid,
        'created_at' => "$from 10:05:00", 'dang_nhap_cuoi' => date('Y-m-d H:i:s', strtotime('-' . mt_rand(3, 60) . ' hours'))]);
    $GV[$n] = ['id' => $gid, 'acc' => ['id' => $aid, 'ten_dang_nhap' => $user], 'name' => $name];
    log_at("$from 10:05:00", $ADMIN, 'Tạo tài khoản', $user, "Giáo viên $name");
}

/* ---------- Khóa học, phòng ---------- */
$K = [];
foreach ([
    ['KH-01', 'IELTS Foundation', '4.0 – 5.5', 36, 5400000, 'Nền tảng 4 kỹ năng IELTS cho người mới, mục tiêu 5.0–5.5. 3 buổi/tuần × 90 phút.'],
    ['KH-02', 'IELTS Intermediate', '5.5 – 6.5', 40, 6900000, 'Nâng band 5.5 lên 6.5, tập trung Writing và Speaking.'],
    ['KH-03', 'IELTS Advanced', '6.5 – 7.5+', 32, 7800000, 'Luyện đề chuyên sâu cho mục tiêu 7.0+.'],
    ['KH-04', 'Tiếng Anh giao tiếp', 'A2 – B1', 30, 3900000, 'Giao tiếp công việc và đời sống, học cuối tuần.'],
] as [$ma, $ten, $td, $sb, $hp, $mt]) {
    $K[$ma] = ['id' => ins('khoa_hoc', ['ma' => $ma, 'ten' => $ten, 'trinh_do' => $td, 'so_buoi' => $sb, 'hoc_phi' => $hp, 'mo_ta' => $mt, 'created_at' => '2026-05-21 08:30:00']), 'so_buoi' => $sb];
}
$P = [];
foreach ([['P.201', 20], ['P.305', 15], ['P.102', 25], ['P.103', 18]] as [$ten, $sc]) $P[$ten] = ['id' => ins('phong_hoc', ['ten' => $ten, 'suc_chua' => $sc]), 'sc' => $sc];

/* ---------- Học sinh ---------- */
$HS = [];   // key => [id, acc, name, base]
$nextHs = 301;
function student(string $created, string $kind, float $base): string
{
    global $HS, $nextHs, $HASH, $ADMIN;
    [$name, $male] = person();
    $created = substr(not_future("$created 09:30:00"), 0, 10);
    $ma = sprintf('HS-%04d', $nextHs);
    $user = 'hs' . sprintf('%04d', $nextHs);
    $nextHs++;
    $teen = $kind === 'teen';
    $birth = $teen ? sprintf('%d-%02d-%02d', mt_rand(2007, 2011), mt_rand(1, 12), mt_rand(1, 28))
                   : sprintf('%d-%02d-%02d', $kind === 'sv' ? mt_rand(2002, 2006) : mt_rand(1988, 2001), mt_rand(1, 12), mt_rand(1, 28));
    $hid = ins('hoc_sinh', ['ma' => $ma, 'ho_ten' => $name, 'ngay_sinh' => $birth, 'dien_thoai' => phone(),
        'email' => $teen ? null : ascii_slug(explode(' ', $name)[2]) . '.' . ascii_slug(explode(' ', $name)[0]) . mt_rand(10, 99) . '@example.com',
        'nguoi_lien_he' => $teen ? pick(['Mẹ', 'Bố']) . ' – ' . pick(['Nguyễn', 'Trần', 'Lê', 'Phạm']) . ' ' . pick(['Thị Hoa', 'Văn Hùng', 'Thị Lan', 'Minh Tuấn', 'Thu Hằng']) : null,
        'sdt_lien_he' => $teen ? phone() : null, 'created_at' => "$created 09:30:00"]);
    $aid = ins('tai_khoan', ['ten_dang_nhap' => $user, 'mat_khau' => $HASH, 'ho_ten' => $name, 'vai_tro' => 'hocsinh', 'hoc_sinh_id' => $hid,
        'created_at' => "$created 09:35:00", 'dang_nhap_cuoi' => date('Y-m-d H:i:s', strtotime('-' . mt_rand(5, 200) . ' hours'))]);
    log_at("$created 09:35:00", $ADMIN, 'Tạo tài khoản', $user, "Học sinh $name ($ma)");
    $HS[$user] = ['id' => $hid, 'acc' => ['id' => $aid, 'ten_dang_nhap' => $user], 'name' => $name, 'base' => $base,
                  'rel' => 0.78 + mt_rand(0, 20) / 100, 'diligent' => 0.6 + mt_rand(0, 38) / 100];
    return $user;
}

/* ---------- Lớp học ---------- */
// [mã, tên, khóa, GV, phòng, ca, thứ, khai giảng, sĩ số tối thiểu, nhóm tài liệu]
$CLASSES = [
    'L-090' => ['Giao tiếp A2 – K06', 'KH-04', 5, 'P.102', 2, [6, 7], '2026-06-06', 5, 'GT'],
    'L-101' => ['IELTS Foundation – K10', 'KH-01', 1, 'P.201', 5, [1, 3, 5], '2026-10-05', 6, 'IELTS'],
    'L-102' => ['IELTS Foundation – K11', 'KH-01', 2, 'P.305', 5, [2, 4], '2026-11-03', 5, 'IELTS'],
    'L-201' => ['IELTS Intermediate – K10', 'KH-02', 3, 'P.102', 6, [2, 4, 6], '2026-10-13', 5, 'IELTS'],
    'L-301' => ['IELTS Advanced – K11', 'KH-03', 4, 'P.103', 1, [1, 3], '2026-11-09', 4, 'IELTS'],
    'L-401' => ['Giao tiếp B1 – K10', 'KH-04', 5, 'P.201', 2, [6, 7], '2026-10-03', 5, 'GT'],
    'L-402' => ['Giao tiếp A2 – K11', 'KH-04', 6, 'P.305', 3, [6, 7], '2026-11-14', 5, 'GT'],
    'L-103' => ['IELTS Foundation – K12', 'KH-01', 7, 'P.103', 4, [1, 3, 5], '2026-12-21', 6, 'IELTS'],
];
$L = [];
foreach ($CLASSES as $ma => [$ten, $kh, $gv, $ph, $ca, $thu, $start, $min, $grp]) {
    $dates = plan($start, $thu, $K[$kh]['so_buoi']);
    $created = date('Y-m-d', strtotime("$start -20 days"));
    $id = ins('lop_hoc', ['ma' => $ma, 'ten' => $ten, 'khoa_hoc_id' => $K[$kh]['id'], 'giao_vien_id' => $GV[$gv]['id'],
        'si_so_toi_thieu' => $min, 'si_so_toi_da' => $P[$ph]['sc'], 'phong_hoc_id' => $P[$ph]['id'], 'ca_hoc' => $ca,
        'thu_hoc' => implode(',', $thu), 'ngay_bat_dau' => $start, 'ngay_ket_thuc' => end($dates),
        'trang_thai' => 'cho_lich', 'created_by' => $adminId, 'created_at' => "$created 14:00:00"]);
    log_at("$created 14:00:00", $ADMIN, 'Tạo lớp', $ma, "$ten · " . count($dates) . ' buổi từ ' . date('d/m/Y', strtotime($start)));
    $L[$ma] = ['id' => $id, 'gv' => $gv, 'ph' => $ph, 'ca' => $ca, 'thu' => $thu, 'dates' => $dates, 'grp' => $grp, 'start' => $start, 'kh' => $kh];
}

// Danh sách học viên theo lớp: [user, ngày vào lớp]
$roster = [];
function add_students(string $lop, int $n, string $kind, float $base, ?string $join = null): array
{
    global $L, $roster;
    $join ??= $L[$lop]['start'];
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $u = student(date('Y-m-d', strtotime("$join -" . mt_rand(5, 18) . ' days')), $kind, band($base + mt_rand(-5, 5) / 10));
        $roster[$lop][] = [$u, $join];
        $out[] = $u;
    }
    return $out;
}
$g090 = add_students('L-090', 6, 'adult', 3.5);
add_students('L-101', 6, 'teen', 4.5);
add_students('L-102', 4, 'teen', 4.5);
add_students('L-201', 6, 'sv', 5.5);
add_students('L-301', 4, 'sv', 6.5);
add_students('L-401', 6, 'adult', 4.5);
add_students('L-402', 5, 'adult', 3.5);
add_students('L-103', 4, 'teen', 4.0);
// 3 học viên L-090 học tiếp IELTS Foundation L-101; 1 học viên vào L-101 muộn (đợt bù sĩ số)
foreach (array_slice($g090, 0, 3) as $u) $roster['L-101'][] = [$u, '2026-10-05'];
add_students('L-101', 1, 'teen', 4.5, '2026-10-19');

/* ---------- Buổi học ---------- */
$S = [];   // lớp => list buổi [id, ngay, held, ...]
$nowTs = time();
$idx = [];
foreach ($L as $ma => &$c) {
    [$s0, $e0] = CA[$c['ca']];
    $pool = $c['grp'] === 'IELTS'
        ? ($c['kh'] === 'KH-03' ? ['W2', 'R', 'S', 'W1', 'L', 'V'] : ['L', 'R', 'W1', 'S', 'L', 'R', 'W2', 'V'])
        : ['S', 'L', 'R', 'S', 'W'];
    $src = $c['grp'] === 'IELTS' ? $IELTS : $GT;
    $ptr = array_fill_keys(array_keys($src), $ma === 'L-102' || $ma === 'L-301' ? 2 : 0);
    foreach ($c['dates'] as $k => $d) {
        $n = $k + 1;
        if ($n === 1) { $topic = [$c['grp'] === 'IELTS' ? 'Kiểm tra đầu vào & giới thiệu khóa học' : 'Làm quen, kiểm tra đầu vào', null, null, null]; $skill = '-'; }
        elseif ($c['grp'] === 'IELTS' && $n % 9 === 0) { $topic = [$MOCK[0], $MOCK[0], $MOCK[1], $MOCK[2]]; $skill = 'MOCK'; }
        elseif ($n === count($c['dates'])) { $topic = ['Kiểm tra cuối khóa', null, null, null]; $skill = '-'; }
        else {
            $skill = $pool[($n - 2) % count($pool)];
            $list = $src[$skill];
            $topic = $list[$ptr[$skill] % count($list)];
            $ptr[$skill]++;
        }
        $held = strtotime(at($d, $e0)) < $nowTs;
        $started = strtotime(at($d, $s0)) <= $nowTs;
        $sid = ins('buoi_hoc', ['lop_hoc_id' => $c['id'], 'giao_vien_id' => $GV[$c['gv']]['id'], 'phong_hoc_id' => $P[$c['ph']]['id'],
            'ngay' => $d, 'gio_bat_dau' => $s0, 'gio_ket_thuc' => $e0, 'noi_dung' => mb_substr($topic[0], 0, 255),
            'trang_thai' => $held ? 'hoan_tat' : 'da_len_lich', 'diem_danh_chot' => $held ? 1 : 0,
            'chot_luc' => $held ? date('Y-m-d H:i:s', strtotime(at($d, $e0)) + mt_rand(300, 3600)) : null,
            'created_by' => $adminId, 'created_at' => date('Y-m-d H:i:s', strtotime($c['start'] . ' -19 days 14:05'))]);
        $S[$ma][] = ['id' => $sid, 'ngay' => $d, 'n' => $n, 'held' => $held, 'started' => $started, 'skill' => $skill, 'topic' => $topic, 'end' => $e0];
    }
    // Trạng thái lớp
    $first = $S[$ma][0]; $last = end($S[$ma]);
    $status = $last['held'] ? 'ket_thuc' : ($first['started'] ? 'dang_hoc' : 'cho_lich');
    $pdo->prepare('UPDATE lop_hoc SET trang_thai = ? WHERE id = ?')->execute([$status, $c['id']]);
    $c['status'] = $status;
    if ($status !== 'cho_lich') log_at(date('Y-m-d H:i:s', strtotime($c['start'] . ' -3 days 10:00')), $ADMIN, 'Mở lớp', $ma, 'Đủ sĩ số, khai giảng ' . date('d/m/Y', strtotime($c['start'])));
}
unset($c);

/* ---------- Biến cố lịch sử ---------- */
// L-201: giáo viên báo nghỉ ốm 1 buổi (đã duyệt) -> hủy buổi, thêm buổi bù cuối khóa
$cancel = null;
foreach ($S['L-201'] as $i => $b) if ($b['ngay'] >= '2026-11-19' && $b['held']) { $cancel = $i; break; }
if ($cancel !== null) {
    $b = $S['L-201'][$cancel];
    $pdo->prepare("UPDATE buoi_hoc SET trang_thai = 'da_huy', diem_danh_chot = 0, chot_luc = NULL, ly_do_doi = 'Giáo viên nghỉ ốm (đề nghị đã duyệt)' WHERE id = ?")->execute([$b['id']]);
    $S['L-201'][$cancel]['held'] = false; $S['L-201'][$cancel]['cancelled'] = true;
    $last = end($S['L-201']);
    $c = $L['L-201'];
    $md = plan(date('Y-m-d', strtotime($last['ngay'] . ' +1 day')), $c['thu'], 1)[0];
    $sid = ins('buoi_hoc', ['lop_hoc_id' => $c['id'], 'giao_vien_id' => $GV[$c['gv']]['id'], 'phong_hoc_id' => $P[$c['ph']]['id'], 'ngay' => $md,
        'gio_bat_dau' => CA[$c['ca']][0], 'gio_ket_thuc' => CA[$c['ca']][1], 'noi_dung' => 'Học bù: ' . $b['topic'][0], 'created_by' => $adminId,
        'ly_do_doi' => 'Bù buổi ' . date('d/m', strtotime($b['ngay'])), 'created_at' => date('Y-m-d H:i:s', strtotime($b['ngay'] . ' -1 day 16:20'))]);
    $pdo->prepare('UPDATE lop_hoc SET ngay_ket_thuc = ? WHERE id = ?')->execute([$md, $c['id']]);
    $t = date('Y-m-d H:i:s', strtotime($b['ngay'] . ' -1 day 15:10'));
    ins('de_nghi', ['tai_khoan_id' => $GV[3]['acc']['id'], 'loai' => 'bao_nghi', 'buoi_hoc_id' => $b['id'], 'noi_dung' => 'Em bị sốt, xin nghỉ buổi tối nay.',
        'trang_thai' => 'da_duyet', 'nguoi_xu_ly_id' => $adminId, 'xu_ly_luc' => date('Y-m-d H:i:s', strtotime($t) + 3000), 'phan_hoi' => 'Đã hủy buổi và xếp buổi bù cuối khóa.', 'created_at' => $t]);
    log_at(date('Y-m-d H:i:s', strtotime($t) + 3000), $ADMIN, 'Duyệt báo nghỉ', 'L-201', 'Hủy buổi ' . date('d/m', strtotime($b['ngay'])) . ', bù ngày ' . date('d/m/Y', strtotime($md)));
}

/* ---------- Đăng ký lớp ---------- */
$DK = [];   // [lop][user] => [id, from, to]
$endOf = fn(string $lop) => date('Y-m-d', strtotime(end($S[$lop])['ngay'] . ' +1 day'));
foreach ($roster as $lop => $list) {
    foreach ($list as [$u, $join]) {
        $done = $L[$lop]['status'] === 'ket_thuc';
        $at = not_future(date('Y-m-d H:i:s', strtotime("$join -4 days 10:15")));
        $id = ins('dang_ky', ['hoc_sinh_id' => $HS[$u]['id'], 'lop_hoc_id' => $L[$lop]['id'], 'ngay_hieu_luc' => $join,
            'ngay_ket_thuc' => $done ? $endOf($lop) : null, 'trang_thai' => $done ? 'ket_thuc' : 'hieu_luc', 'created_by' => $adminId,
            'created_at' => $at]);
        $DK[$lop][$u] = ['id' => $id, 'from' => $join, 'to' => $done ? $endOf($lop) : null];
        log_at($at, $ADMIN, 'Xếp lớp', $lop, $u);
    }
}
$setDk = function (string $lop, string $u, string $status, string $to, ?string $note = null) use (&$DK, $pdo) {
    $pdo->prepare('UPDATE dang_ky SET trang_thai = ?, ngay_ket_thuc = ?, ghi_chu = ? WHERE id = ?')->execute([$status, $to, $note, $DK[$lop][$u]['id']]);
    $DK[$lop][$u]['to'] = $to;
};
$u101 = array_column($roster['L-101'], 0);
// Chuyển lớp L-101 -> L-102 (đổi sang lịch T3/T5), đã duyệt
$mv = $u101[1]; $mvDate = '2026-11-10';
$req = '2026-11-06 20:12:00';
ins('de_nghi', ['tai_khoan_id' => $HS[$mv]['acc']['id'], 'loai' => 'chuyen_lop', 'dang_ky_id' => $DK['L-101'][$mv]['id'], 'lop_dich_id' => $L['L-102']['id'],
    'noi_dung' => 'Em có lịch học thêm ở trường vào T2/T4/T6, xin chuyển sang lớp học T3/T5.', 'trang_thai' => 'da_duyet', 'nguoi_xu_ly_id' => $adminId,
    'xu_ly_luc' => '2026-11-07 09:20:00', 'phan_hoi' => 'Đã chuyển sang L-102 từ 10/11.', 'created_at' => $req]);
$setDk('L-101', $mv, 'da_chuyen', $mvDate, 'Chuyển sang L-102');
$nid = ins('dang_ky', ['hoc_sinh_id' => $HS[$mv]['id'], 'lop_hoc_id' => $L['L-102']['id'], 'ngay_hieu_luc' => $mvDate, 'trang_thai' => 'hieu_luc',
    'chuyen_tu_id' => $DK['L-101'][$mv]['id'], 'ghi_chu' => 'Chuyển từ L-101', 'created_by' => $adminId, 'created_at' => '2026-11-07 09:20:00']);
$DK['L-102'][$mv] = ['id' => $nid, 'from' => $mvDate, 'to' => null];
log_at('2026-11-07 09:20:00', $ADMIN, 'Chuyển lớp', $mv, 'L-101 → L-102 từ 10/11/2026');
// Bảo lưu ở L-101 từ 23/11
$bl = $u101[4];
$left = count(array_filter($S['L-101'], fn($b) => $b['ngay'] >= '2026-11-23'));
$setDk('L-101', $bl, 'bao_luu', '2026-11-23', "Bảo lưu từ 23/11/2026, còn $left buổi: đi du học hè ngắn hạn");
$pdo->prepare("UPDATE hoc_sinh SET trang_thai = 'bao_luu' WHERE id = ?")->execute([$HS[$bl]['id']]);
log_at('2026-11-20 16:40:00', $ADMIN, 'Bảo lưu', $bl, "L-101 từ 23/11/2026, còn $left buổi");
// Ngừng học ở L-201 (đề nghị đã duyệt)
$u201 = array_column($roster['L-201'], 0);
$ng = $u201[5];
ins('de_nghi', ['tai_khoan_id' => $HS[$ng]['acc']['id'], 'loai' => 'ngung_hoc', 'dang_ky_id' => $DK['L-201'][$ng]['id'],
    'noi_dung' => 'Em chuyển công tác vào TP.HCM nên không tiếp tục học được.', 'trang_thai' => 'da_duyet', 'nguoi_xu_ly_id' => $adminId,
    'xu_ly_luc' => '2026-11-26 10:05:00', 'phan_hoi' => 'Đã cho ngừng học từ 28/11.', 'created_at' => '2026-11-25 21:30:00']);
$setDk('L-201', $ng, 'ngung_hoc', '2026-11-28', 'Chuyển công tác');
$pdo->prepare("UPDATE hoc_sinh SET trang_thai = 'ngung_hoc' WHERE id = ?")->execute([$HS[$ng]['id']]);
log_at('2026-11-26 10:05:00', $ADMIN, 'Ngừng học', $ng, 'L-201 từ 28/11/2026');
// Học viên L-090 không học tiếp: hồ sơ vẫn "đang học" nhưng không có lớp – để trạng thái ngừng học cho đúng thực tế
foreach (array_slice($g090, 3) as $u) $pdo->prepare("UPDATE hoc_sinh SET trang_thai = 'ngung_hoc', ghi_chu = 'Hoàn thành L-090, chưa đăng ký khóa mới' WHERE id = ?")->execute([$HS[$u]['id']]);
// Một tài khoản học sinh bị khóa tạm vì nhập sai mật khẩu
$pdo->prepare("UPDATE tai_khoan SET trang_thai = 'bi_khoa' WHERE id = ?")->execute([$HS[array_column($roster['L-402'], 0)[4]]['acc']['id']]);
log_at('2026-12-02 08:15:00', $ADMIN, 'Khóa tài khoản', array_column($roster['L-402'], 0)[4], 'Phụ huynh báo lộ mật khẩu, chờ cấp lại');

$activeOn = fn(string $lop, string $u, string $d) => $DK[$lop][$u]['from'] <= $d && ($DK[$lop][$u]['to'] === null || $DK[$lop][$u]['to'] > $d);

/* ---------- Điểm danh, bài giảng ---------- */
$ddStmt = $pdo->prepare('INSERT INTO diem_danh (buoi_hoc_id, dang_ky_id, trang_thai, ghi_chu, nguoi_ghi_id, updated_at) VALUES (?,?,?,?,?,?)');
foreach ($S as $lop => $list) {
    $gv = $GV[$L[$lop]['gv']];
    foreach ($list as $b) {
        if (!$b['held']) continue;
        $t = date('Y-m-d H:i:s', strtotime(at($b['ngay'], $b['end'])) + mt_rand(120, 1800));
        foreach ($DK[$lop] as $u => $dk) {
            if (!$activeOn($lop, $u, $b['ngay'])) continue;
            $r = mt_rand() / mt_getrandmax(); $rel = $HS[$u]['rel'];
            [$st, $note] = $r < $rel ? ['co_mat', null] : ($r < $rel + 0.05 ? ['di_muon', pick(['Muộn 10 phút', 'Kẹt xe', null])]
                : ($r < $rel + 0.12 ? ['vang_co_phep', pick(['Ốm, phụ huynh báo trước', 'Thi ở trường', 'Có việc gia đình'])] : ['vang_khong_phep', null]));
            $ddStmt->execute([$b['id'], $dk['id'], $st, $note, $gv['acc']['id'], $t]);
        }
        log_at($t, $gv['acc'], 'Chốt điểm danh', $lop, 'Buổi ' . date('d/m/Y', strtotime($b['ngay'])));
        if ($b['topic'][2]) {
            $gt = date('Y-m-d H:i:s', strtotime(at($b['ngay'], $b['end'])) + mt_rand(1800, 7200));
            ins('bai_giang', ['buoi_hoc_id' => $b['id'], 'tieu_de' => $b['topic'][1], 'duong_dan' => $b['topic'][2],
                'mo_ta' => $b['topic'][3] ?? ('Bài học LearnEnglish (British Council): xem video / nghe audio, làm bài tập và đọc transcript.'),
                'giao_vien_id' => $gv['id'], 'created_at' => $gt]);
            log_at($gt, $gv['acc'], 'Thêm bài giảng', $lop, $b['topic'][1]);
        }
    }
}

/* ---------- Bài tập, bài nộp ---------- */
/** Tệp PDF tối giản (văn bản ASCII) làm bài nộp mẫu. */
function make_pdf(array $lines): string
{
    $y = 780; $txt = "BT /F1 11 Tf 14 TL 56 $y Td\n";
    foreach ($lines as $l) $txt .= '(' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $l) . ") Tj T*\n";
    $txt .= 'ET';
    $objs = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>', '<< /Length ' . strlen($txt) . " >>\nstream\n$txt\nendstream"];
    $pdf = "%PDF-1.4\n"; $off = [];
    foreach ($objs as $i => $o) { $off[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n$o\nendobj\n"; }
    $x = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($off as $o) $pdf .= sprintf("%010d 00000 n \n", $o);
    return $pdf . "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
}
foreach (glob(APP_ROOT . '/uploads/*') as $f) if (preg_match('/^[0-9a-f]{32}\.(pdf|docx?|pptx?|zip)$/', basename($f))) unlink($f);
$SENT = ['In my opinion, this issue has both benefits and drawbacks.', 'Firstly, it is clear that the figures changed significantly over the period.',
    'Secondly, many people argue that the government should take action.', 'For example, in my country, more young people now use public transport.',
    'However, there are also some disadvantages that should be considered.', 'Overall, the most noticeable trend is the steady increase in the first category.',
    'In conclusion, I believe that the advantages outweigh the disadvantages.', 'This is because it saves time and money for most families.'];
$FEED_GOOD = ['Bố cục rõ ràng, overview tốt. Chú ý dùng đa dạng cấu trúc so sánh hơn.', 'Ý tưởng mạch lạc, từ nối dùng tốt. Cần thêm ví dụ cụ thể ở thân bài 2.',
    'Bài tốt, ít lỗi ngữ pháp. Có thể nâng điểm bằng từ vựng học thuật hơn.', 'Đáp ứng đủ yêu cầu đề, câu phức dùng chính xác.'];
$FEED_MID = ['Thiếu overview, cần nêu xu hướng chính ngay sau mở bài.', 'Còn lỗi chia động từ và mạo từ; đọc lại trước khi nộp.',
    'Bài dưới số từ tối thiểu, cần phát triển ý dài hơn.', 'Quan điểm chưa rõ ở mở bài; mỗi đoạn thân bài chỉ nên có 1 ý chính.'];
$hwNo = 0;
foreach ($S as $lop => $list) {
    $c = $L[$lop]; $gv = $GV[$c['gv']];
    $gi = ['W1' => $lop === 'L-102' ? 2 : 0, 'W2' => $lop === 'L-301' ? 2 : 0]; $gti = 0;
    foreach ($list as $b) {
        if (!$b['started'] || !empty($b['cancelled'])) continue;
        $isW = in_array($b['skill'], ['W1', 'W2', 'W'], true);
        if (!$isW) continue;
        if ($c['grp'] === 'IELTS') { $hw = $HW_IELTS[$b['skill']][$gi[$b['skill']]++ % count($HW_IELTS[$b['skill']])]; }
        else { $hw = $HW_GT[$gti++ % count($HW_GT)]; }
        $created = date('Y-m-d H:i:s', strtotime(at($b['ngay'], $b['end'])) + mt_rand(600, 5400));
        $due = date('Y-m-d', strtotime($b['ngay'] . ' +' . ($c['grp'] === 'IELTS' ? 4 : 6) . ' days')) . ' 23:59:00';
        if ($due > end($c['dates']) . ' 23:59:00') continue;
        $bt = ins('bai_tap', ['lop_hoc_id' => $c['id'], 'buoi_hoc_id' => $b['id'], 'tieu_de' => $hw[0], 'mo_ta' => $hw[1],
            'han_nop' => $due, 'giao_vien_id' => $gv['id'], 'created_at' => $created]);
        log_at($created, $gv['acc'], 'Giao bài tập', $lop, $hw[0]);
        $hwNo++;
        foreach ($DK[$lop] as $u => $dk) {
            if (!$activeOn($lop, $u, $b['ngay'])) continue;
            $dueTs = strtotime($due);
            $p = $HS[$u]['diligent'];
            if (!chance($p)) continue;
            $late = chance(0.1);
            $sub = $late ? daytime($dueTs + mt_rand(3600, 86400)) : min($dueTs - 60, daytime(strtotime($created) + mt_rand(20000, max(20001, $dueTs - strtotime($created) - 600))));
            if ($sub > $nowTs) continue;
            $file = bin2hex(random_bytes(16)) . '.pdf';
            shuffle($SENT);
            $content = make_pdf(array_merge([viet_ascii($HS[$u]['name']) . ' - ' . $lop, viet_ascii(str_replace('–', '-', $hw[0])), ''], array_slice($SENT, 0, 6)));
            file_put_contents(APP_ROOT . '/uploads/' . $file, $content);
            $gradeAt = daytime($dueTs + mt_rand(86400, 3 * 86400));
            $graded = $gradeAt < $nowTs;
            $score = $graded ? max(3.0, min(10.0, round(($HS[$u]['base'] + 1.5 + mt_rand(-10, 10) / 10 - ($late ? 1 : 0)) * 2) / 2)) : null;
            $slug = trim(preg_replace('/[^A-Za-z0-9]+/', '_', viet_ascii(explode(' ', $HS[$u]['name'])[2] . ' ' . explode(' – ', $hw[0])[0])), '_');
            ins('bai_nop', ['bai_tap_id' => $bt, 'hoc_sinh_id' => $HS[$u]['id'], 'tep_luu' => $file,
                'ten_tep_goc' => $slug . '.pdf', 'kich_thuoc' => strlen($content), 'nop_luc' => date('Y-m-d H:i:s', $sub),
                'diem' => $score, 'nhan_xet' => $graded ? ($score >= 7 ? pick($FEED_GOOD) : pick($FEED_MID)) : null,
                'cham_luc' => $graded ? date('Y-m-d H:i:s', $gradeAt) : null]);
            log_at(date('Y-m-d H:i:s', $sub), $HS[$u]['acc'], 'Nộp bài tập', $lop, $hw[0]);
            if ($graded) log_at(date('Y-m-d H:i:s', $gradeAt), $gv['acc'], 'Chấm bài tập', $lop, "$u: $score");
        }
    }
}

/* ---------- Kiểm tra định kỳ ---------- */
$kqStmt = $pdo->prepare('INSERT INTO ket_qua (dot_kiem_tra_id, dang_ky_id, nghe, noi, doc, viet, nhan_xet, nguoi_nhap_id, updated_at) VALUES (?,?,?,?,?,?,?,?,?)');
$CMT = ['Cần luyện thêm Writing Task 2', 'Phát âm tốt, cần mở rộng ý khi nói', 'Đọc hiểu tốt, lưu ý quản lý thời gian', 'Nghe còn yếu dạng Map',
    'Tiến bộ rõ so với đầu khóa', 'Từ vựng còn hạn chế, nên học theo chủ đề', null, null];
foreach ($S as $lop => $list) {
    $c = $L[$lop]; $gv = $GV[$c['gv']];
    $valid = array_values(array_filter($list, fn($b) => empty($b['cancelled'])));
    $tests = [['Kiểm tra đầu vào', $valid[0], 0.0]];
    $mid = $valid[intdiv(count($valid), 2)];
    $tests[] = ['Kiểm tra giữa kỳ', $mid, 0.5];
    $tests[] = ['Kiểm tra cuối khóa', end($valid), 1.0];
    foreach ($tests as [$ten, $b, $gain]) {
        if (!$b['held']) continue;
        $pub = date('Y-m-d H:i:s', strtotime($b['ngay'] . ' +2 days 21:00'));
        $published = strtotime($pub) < $nowTs;
        $id = ins('dot_kiem_tra', ['lop_hoc_id' => $c['id'], 'ten' => $ten, 'ngay' => $b['ngay'], 'trang_thai' => $published ? 'cong_bo' : 'nhap',
            'cong_bo_luc' => $published ? $pub : null, 'created_by' => $gv['acc']['id'], 'created_at' => at($b['ngay'], '08:00')]);
        foreach ($DK[$lop] as $u => $dk) {
            if (!$activeOn($lop, $u, $b['ngay'])) continue;
            $base = $HS[$u]['base'] + $gain;
            $sk = fn() => band($base + mt_rand(-6, 6) / 10);
            $kqStmt->execute([$id, $dk['id'], $sk(), $sk(), $sk(), $published || chance(0.5) ? $sk() : null, pick($CMT), $gv['acc']['id'], $published ? $pub : $NOW]);
        }
        log_at(at($b['ngay'], '21:40'), $gv['acc'], 'Nhập điểm', $lop, $ten);
        if ($published) log_at($pub, $gv['acc'], 'Công bố điểm', $lop, $ten);
    }
}

/* ---------- Đề nghị đang chờ xử lý ---------- */
$u102 = array_keys($DK['L-102']);
ins('de_nghi', ['tai_khoan_id' => $HS[$u102[0]]['acc']['id'], 'loai' => 'chuyen_lop', 'dang_ky_id' => $DK['L-102'][$u102[0]]['id'], 'lop_dich_id' => $L['L-103']['id'],
    'noi_dung' => 'Em muốn học lớp buổi chiều T2/T4/T6 vì từ tháng 1 có lịch học thêm buổi tối.', 'created_at' => date('Y-m-d H:i:s', strtotime('-1 day 20:45'))]);
$u401 = array_keys($DK['L-401']);
ins('de_nghi', ['tai_khoan_id' => $HS[$u401[2]]['acc']['id'], 'loai' => 'ngung_hoc', 'dang_ky_id' => $DK['L-401'][$u401[2]]['id'],
    'noi_dung' => 'Công ty cử đi công tác dài hạn từ 15/12, em xin ngừng học.', 'created_at' => date('Y-m-d H:i:s', strtotime('-2 days 12:10'))]);
$nextL101 = current(array_filter($S['L-101'], fn($b) => $b['ngay'] > date('Y-m-d', strtotime('+3 days'))));
if ($nextL101) {
    ins('de_nghi', ['tai_khoan_id' => $GV[1]['acc']['id'], 'loai' => 'bao_nghi', 'buoi_hoc_id' => $nextL101['id'],
        'noi_dung' => 'Em đi coi thi IELTS ở Hội đồng thi, xin nghỉ buổi này.', 'created_at' => date('Y-m-d H:i:s', strtotime('-5 hours'))]);
}
// Đề nghị bị từ chối trước đây
ins('de_nghi', ['tai_khoan_id' => $HS[$u401[0]]['acc']['id'], 'loai' => 'chuyen_lop', 'dang_ky_id' => $DK['L-401'][$u401[0]]['id'], 'lop_dich_id' => $L['L-402']['id'],
    'noi_dung' => 'Em muốn học buổi chiều cuối tuần.', 'trang_thai' => 'tu_choi', 'nguoi_xu_ly_id' => $adminId, 'xu_ly_luc' => '2026-11-21 09:00:00',
    'phan_hoi' => 'L-402 là trình độ A2, thấp hơn lớp hiện tại. Trung tâm sẽ báo khi mở lớp B1 buổi chiều.', 'created_at' => '2026-11-19 22:10:00']);

/* ---------- Nhật ký đăng nhập gần đây ---------- */
$accs = array_merge([$ADMIN], array_column($GV, 'acc'), array_column($HS, 'acc'));
for ($d = 6; $d >= 0; $d--) {
    foreach ($accs as $a) if (chance($a === $ADMIN ? 1 : 0.35)) {
        $t = date('Y-m-d', strtotime("-$d days")) . sprintf(' %02d:%02d:00', mt_rand(7, 21), mt_rand(0, 59));
        if (strtotime($t) < $nowTs) log_at($t, $a, 'Đăng nhập');
    }
}
$logs = array_filter($logs, fn($r) => strtotime($r[0]) <= $nowTs);
usort($logs, fn($a, $b) => strcmp($a[0], $b[0]));
$lg = $pdo->prepare('INSERT INTO nhat_ky (thoi_gian, tai_khoan_id, ten_dang_nhap, hanh_dong, doi_tuong, chi_tiet, ip) VALUES (?,?,?,?,?,?,?)');
foreach ($logs as $r) $lg->execute([...$r, '127.0.0.1']);

/* ---------- Mật khẩu ---------- */
$txt = "Tài khoản dữ liệu chạy thật (tạo bởi database/du_lieu_thuc.php lúc $NOW)\n"
    . "Mật khẩu chung cho mọi tài khoản dưới đây: $PW\n(Tệp chỉ dùng trên máy phát triển; KHÔNG đưa lên git / máy chủ.)\n\n"
    . "Quản trị viên: admin\n\nGiáo viên:\n";
foreach ($GV as $g) $txt .= "  {$g['acc']['ten_dang_nhap']}  –  {$g['name']}\n";
$txt .= "\nHọc sinh:\n";
foreach ($roster as $lop => $list) foreach ($list as [$u]) $txt .= "  $u  –  {$HS[$u]['name']}  ($lop)\n";
file_put_contents(__DIR__ . '/tai_khoan_thu.txt', $txt);

$cnt = fn($t) => $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn();
echo "Xong. Giáo viên {$cnt('giao_vien')}, học sinh {$cnt('hoc_sinh')}, lớp {$cnt('lop_hoc')}, buổi {$cnt('buoi_hoc')}, điểm danh {$cnt('diem_danh')}, "
   . "bài giảng {$cnt('bai_giang')}, bài tập {$cnt('bai_tap')}, bài nộp {$cnt('bai_nop')}, kết quả {$cnt('ket_qua')}, đề nghị {$cnt('de_nghi')}, nhật ký {$cnt('nhat_ky')}.\n"
   . "Danh sách tài khoản và mật khẩu: database/tai_khoan_thu.txt\n";
