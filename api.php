<?php
/**
 * blog-counter / api.php
 * ------------------------------------------------------------------
 * بک‌اند تک‌فایلی کنتور وبلاگ.
 * endpoints:
 *   GET  ?action=ping&url=<page-url>            -> ثبت بازدید + برگرداندن آمار ابزارک
 *   POST ?action=login   (password=<pwd>)       -> دریافت توکن نشست
 *   GET  ?action=stats&token=<token>            -> لیست کامل بازدیدکنندگان
 *   POST ?action=upload&token=<token>  (multipart file) -> بارگذاری فایل
 *   GET  ?action=files&token=<token>            -> لیست فایل‌های بارگذاری‌شده
 *   GET  ?action=download&token=<token>&f=<name> -> دانلود یک فایل
 * ------------------------------------------------------------------
 */

// ============================ پیکربندی ============================
// رمز عبور مدیر را اینجا تنظیم کنید. در اولین اجرا به‌صورت هش ذخیره می‌شود.
$ADMIN_PASSWORD = 'change-me-to-a-strong-password';

$DATA_DIR        = __DIR__ . '/data';
$VISITS_FILE     = $DATA_DIR . '/visits.json';
$PASSWD_FILE     = $DATA_DIR . '/.passwd';
$GEO_CACHE_FILE  = $DATA_DIR . '/geo_cache.json';
$UPLOADS_DIR     = $DATA_DIR . '/uploads';
$TOKENS_FILE     = $DATA_DIR . '/tokens.json';

// حداکثر اندازه فایل بارگذاری‌شده (به بایت) — ۱۰ مگابایت
$MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

// پسوندهای مجاز برای بارگذاری
$ALLOWED_EXTENSIONS = ['csv', 'json', 'txt', 'log', 'xlsx', 'xls', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf'];

// مدت زمان اعتبار توکن (ثانیه) — ۲۴ ساعت
$TOKEN_TTL = 86400;
// ==================================================================


// ---- CORS: اجازه فراخوانی ابزارک از هر دامنه‌ای ----
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

// اطمینان از وجود پوشه‌ها و فایل‌ها
@mkdir($DATA_DIR, 0755, true);
@mkdir($UPLOADS_DIR, 0755, true);
foreach ([$VISITS_FILE, $GEO_CACHE_FILE, $TOKENS_FILE] as $f) {
    if (!file_exists($f)) file_put_contents($f, '[]');
}

// هش کردن رمز عبور در اولین اجرا
if (!file_exists($PASSWD_FILE)) {
    file_put_contents($PASSWD_FILE, password_hash($ADMIN_PASSWORD, PASSWORD_DEFAULT));
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

// ============================================================
//  ACTION: ping  (ثبت بازدید + آمار ابزارک)
// ============================================================
if ($action === 'ping') {
    $ip        = client_ip();
    $ua        = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
    $referer   = isset($_SERVER['HTTP_REFERER'])    ? $_SERVER['HTTP_REFERER']    : '';
    $page_url  = isset($_GET['url'])                 ? $_GET['url']                 : $referer;
    $now       = time();

    // تشخیص کشور از IP (با کش)
    $country = geo_country($ip);

    $visit = [
        'ip'        => $ip,
        'ua'        => $ua,
        'browser'   => parse_browser($ua),
        'os'        => parse_os($ua),
        'device'    => parse_device($ua),
        'country'   => $country,
        'referer'   => $referer,
        'page'      => $page_url,
        'ts'        => $now,                       // timestamp یونیکس
        'date_jal'  => jalali_str($now),           // تاریخ شمسی کامل
        'time_jal'  => jalali_time($now),          // ساعت شمسی
    ];

    append_visit($visit);

    // محاسبه آمار ابزارک
    $stats = compute_widget_stats($now);
    echo json_encode([
        'ok'    => true,
        'stats' => $stats,
    ]);
    exit;
}

// ============================================================
//  ACTION: login  (دریافت توکن)
// ============================================================
if ($action === 'login') {
    $password = isset($_POST['password']) ? $_POST['password'] : (isset($_GET['password']) ? $_GET['password'] : '');
    $stored_hash = file_get_contents($PASSWD_FILE);
    if (password_verify($password, $stored_hash)) {
        $token = bin2hex(random_bytes(24));
        save_token($token);
        echo json_encode(['ok' => true, 'token' => $token]);
    } else {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'رمز عبور نادرست است.']);
    }
    exit;
}

// ============================================================
//  ACTION: stats  (لیست کامل بازدیدکنندگان) — نیاز به توکن
// ============================================================
if ($action === 'stats') {
    require_token();
    $visits = read_visits();
    // جدیدترین‌ها اول
    usort($visits, function($a, $b) { return $b['ts'] <=> $a['ts']; });
    echo json_encode([
        'ok'     => true,
        'count'  => count($visits),
        'visits' => $visits,
    ]);
    exit;
}

// ============================================================
//  ACTION: upload  (بارگذاری فایل) — نیاز به توکن
// ============================================================
if ($action === 'upload') {
    require_token();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'متد مجاز نیست.']);
        exit;
    }
    if (empty($_FILES['file'])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'فایلی ارسال نشده است.']);
        exit;
    }
    $f = $_FILES['file'];
    if ($f['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'خطا در بارگذاری: ' . upload_err_text($f['error'])]);
        exit;
    }
    if ($f['size'] > $MAX_UPLOAD_BYTES) {
        http_response_code(413);
        echo json_encode(['ok' => false, 'error' => 'حجم فایل بیشتر از حد مجاز (' . ($MAX_UPLOAD_BYTES/1024/1024) . 'MB) است.']);
        exit;
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $ALLOWED_EXTENSIONS)) {
        http_response_code(415);
        echo json_encode(['ok' => false, 'error' => 'پسوند مجاز نیست. مجاز: ' . implode(', ', $ALLOWED_EXTENSIONS)]);
        exit;
    }
    // نام امن: timestamp + نام اصلی پاک‌سازی‌شده
    $safe_name = preg_replace('/[^A-Za-z0-9._-]/', '_', $f['name']);
    $dest_name = time() . '_' . $safe_name;
    $dest_path = $UPLOADS_DIR . '/' . $dest_name;
    if (!move_uploaded_file($f['tmp_name'], $dest_path)) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'ذخیره فایل ناموفق بود.']);
        exit;
    }
    echo json_encode([
        'ok'   => true,
        'name' => $dest_name,
        'size' => filesize($dest_path),
        'ts'   => time(),
        'date_jal' => jalali_str(time()),
    ]);
    exit;
}

// ============================================================
//  ACTION: files  (لیست فایل‌های بارگذاری‌شده) — نیاز به توکن
// ============================================================
if ($action === 'files') {
    require_token();
    $files = [];
    foreach (glob($UPLOADS_DIR . '/*') as $path) {
        if (is_file($path)) {
            $files[] = [
                'name'      => basename($path),
                'size'      => filesize($path),
                'modified'  => filemtime($path),
                'date_jal'  => jalali_str(filemtime($path)),
            ];
        }
    }
    // جدیدترین اول
    usort($files, function($a, $b) { return $b['modified'] <=> $a['modified']; });
    echo json_encode(['ok' => true, 'files' => $files]);
    exit;
}

// ============================================================
//  ACTION: download  (دانلود یک فایل) — نیاز به توکن
// ============================================================
if ($action === 'download') {
    require_token();
    $name = isset($_GET['f']) ? basename($_GET['f']) : '';
    $path = $UPLOADS_DIR . '/' . $name;
    if ($name === '' || !file_exists($path) || !is_file($path)) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'فایل یافت نشد.']);
        exit;
    }
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

// ============================================================
//  اکشن نامشخص
// ============================================================
http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'action نامشخص. ping | login | stats | upload | files | download']);
exit;


// ==================================================================
//  توابع کمکی
// ==================================================================

function client_ip() {
    // در پشت پروکسی/CDN، X-Forwarded-For در نظر گرفته می‌شود (اولین IP واقعی)
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) {
            $ip = trim(explode(',', $_SERVER[$k])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}

function read_visits() {
    global $VISITS_FILE;
    $raw = file_get_contents($VISITS_FILE);
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function append_visit($visit) {
    global $VISITS_FILE;
    // قفل‌گذاری برای جلوگیری از تداخل نوشتن همزمان
    $fp = fopen($VISITS_FILE, 'c+');
    if (!$fp) return;
    flock($fp, LOCK_EX);
    $raw = stream_get_contents($fp);
    $data = json_decode($raw, true);
    if (!is_array($data)) $data = [];
    $data[] = $visit;
    // محدودیت: حداکثر ۵۰۰۰ بازدید ذخیره می‌شود (قدیمی‌ها حذف)
    if (count($data) > 5000) {
        $data = array_slice($data, -5000);
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

function compute_widget_stats($now) {
    $visits = read_visits();
    $total_views = count($visits);

    // بازدیدکننده = IP یکتا در بازه
    $today_ips = [];
    $yesterday_ips = [];
    $week_ips = [];

    $today_start = strtotime('today', $now);
    $yesterday_start = strtotime('yesterday', $now);
    $week_start = jalali_week_start($now); // شنبه هفته جاری شمسی

    foreach ($visits as $v) {
        $ts = $v['ts'];
        $ip = $v['ip'];
        if ($ts >= $today_start && $ts < $today_start + 86400) {
            $today_ips[$ip] = true;
        }
        if ($ts >= $yesterday_start && $ts < $today_start) {
            $yesterday_ips[$ip] = true;
        }
        if ($ts >= $week_start && $ts <= $now) {
            $week_ips[$ip] = true;
        }
    }

    return [
        'page_views'         => $total_views,
        'today_visitors'     => count($today_ips),
        'yesterday_visitors' => count($yesterday_ips),
        'week_visitors'      => count($week_ips),
    ];
}

// شروع هفته شمسی (شنبه) برای یک timestamp
function jalali_week_start($ts) {
    // روز هفته میلادی: 0=یکشنبه ... 6=شنبه
    $dow = (int)date('w', $ts);
    // شنبه = 6. فاصله تا شنبه فعلی (یا گذشته)
    $diff = ($dow === 6) ? 0 : ($dow + 1);
    $start = strtotime('today', $ts) - $diff * 86400;
    return $start;
}

function save_token($token) {
    global $TOKENS_FILE, $TOKEN_TTL;
    $tokens = json_decode(file_get_contents($TOKENS_FILE), true);
    if (!is_array($tokens)) $tokens = [];
    // پاک کردن توکن‌های منقضی
    foreach ($tokens as $t => $exp) {
        if ($exp < time()) unset($tokens[$t]);
    }
    $tokens[$token] = time() + $TOKEN_TTL;
    file_put_contents($TOKENS_FILE, json_encode($tokens));
}

function require_token() {
    global $TOKENS_FILE, $TOKEN_TTL;
    $token = isset($_GET['token']) ? $_GET['token'] : (isset($_SERVER['HTTP_X_TOKEN']) ? $_SERVER['HTTP_X_TOKEN'] : '');
    if ($token === '') {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'توکن ارسال نشده است.']);
        exit;
    }
    $tokens = json_decode(file_get_contents($TOKENS_FILE), true);
    if (!is_array($tokens) || !isset($tokens[$token])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'توکن نامعتبر یا منقضی است.']);
        exit;
    }
    if ($tokens[$token] < time()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'توکن منقضی است. دوباره وارد شوید.']);
        exit;
    }
}

// --- تشخیص کشور از IP (با کش، سرویس رایگان ip-api.com) ---
function geo_country($ip) {
    global $GEO_CACHE_FILE;
    if ($ip === '0.0.0.0' || strpos($ip, '127.') === 0 || strpos($ip, '192.168.') === 0
        || strpos($ip, '10.') === 0 || strpos($ip, '172.16.') === 0) {
        return 'محلی';
    }
    $cache = json_decode(@file_get_contents($GEO_CACHE_FILE), true);
    if (!is_array($cache)) $cache = [];
    if (isset($cache[$ip])) return $cache[$ip];

    $country = 'نامشخص';
    $url = "http://ip-api.com/json/" . rawurlencode($ip) . "?fields=status,country,countryCode&lang=en";
    // timeout کوتاه تا صفحه منتظر نماند
    $ctx = stream_context_create(['http' => ['timeout' => 3]]);
    $resp = @file_get_contents($url, false, $ctx);
    if ($resp) {
        $j = json_decode($resp, true);
        if (is_array($j) && isset($j['status']) && $j['status'] === 'success') {
            $country = $j['country'] . ' (' . $j['countryCode'] . ')';
        }
    }
    $cache[$ip] = $country;
    // محدودیت کش: ۱۰۰۰ ورودی
    if (count($cache) > 1000) {
        $cache = array_slice($cache, -1000, null, true);
    }
    file_put_contents($GEO_CACHE_FILE, json_encode($cache, JSON_UNESCAPED_UNICODE));
    return $country;
}

// --- پردازش User-Agent ---
function parse_browser($ua) {
    if (preg_match('/edg\//i', $ua)) return 'Microsoft Edge';
    if (preg_match('/chrome\//i', $ua) && !preg_match('/chromium/i', $ua)) return 'Chrome';
    if (preg_match('/firefox\//i', $ua)) return 'Firefox';
    if (preg_match('/safari\//i', $ua) && !preg_match('/chrome/i', $ua)) return 'Safari';
    if (preg_match('/opera|opr\//i', $ua)) return 'Opera';
    return 'سایر';
}
function parse_os($ua) {
    if (preg_match('/windows nt 10/i', $ua)) return 'Windows 10/11';
    if (preg_match('/windows/i', $ua)) return 'Windows';
    if (preg_match('/android/i', $ua)) return 'Android';
    if (preg_match('/iphone|ipad|ipod/i', $ua)) return 'iOS';
    if (preg_match('/mac os x/i', $ua)) return 'macOS';
    if (preg_match('/linux/i', $ua)) return 'Linux';
    return 'سایر';
}
function parse_device($ua) {
    if (preg_match('/mobile|android.*mobile|iphone/i', $ua)) return 'موبایل';
    if (preg_match('/ipad|tablet/i', $ua)) return 'تبلت';
    return 'دسکتاپ';
}

// --- تبدیل تاریخ میلادی به شمسی ---
function gregorian_to_jalali($gy, $gm, $gd) {
    $g_d_m = [0,31,59,90,120,151,181,212,243,273,304,334];
    $jy = ($gy <= 1600) ? 0 : 979;
    $gy -= ($gy <= 1600) ? 621 : 1600;
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = (365*$gy) + (int)(($gy2+3)/4) - (int)(($gy2+99)/100) + (int)(($gy2+399)/400) - 80 + $gd + $g_d_m[$gm-1];
    $jy += 33 * (int)($days/12053);
    $days %= 12053;
    $jy += 4 * (int)($days/1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += (int)(($days-1)/365);
        $days = ($days-1) % 365;
    }
    $jm = ($days < 186) ? 1 + (int)($days/31) : 7 + (int)(($days-186)/30);
    $jd = 1 + (($days < 186) ? ($days % 31) : (($days-186) % 30));
    return [$jy, $jm, $jd];
}

function jalali_str($ts) {
    $gy = (int)date('Y', $ts);
    $gm = (int)date('n', $ts);
    $gd = (int)date('j', $ts);
    list($jy, $jm, $jd) = gregorian_to_jalali($gy, $gm, $gd);
    $months = ['','فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور',
               'مهر','آبان','آذر','دی','بهمن','اسفند'];
    // تبدیل ارقام به فارسی
    $jy_fa = to_fa_digits($jy);
    $jd_fa = to_fa_digits($jd);
    return $jd_fa . ' ' . $months[$jm] . ' ' . $jy_fa;
}

function jalali_time($ts) {
    $h = to_fa_digits(date('H', $ts));
    $m = to_fa_digits(date('i', $ts));
    return $h . ':' . $m;
}

function to_fa_digits($s) {
    $en = ['0','1','2','3','4','5','6','7','8','9'];
    $fa = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    return str_replace($en, $fa, (string)$s);
}

function upload_err_text($code) {
    $map = [
        UPLOAD_ERR_INI_SIZE   => 'حجم بیش از حد مجاز سرور',
        UPLOAD_ERR_FORM_SIZE  => 'حجم بیش از حد مجاز فرم',
        UPLOAD_ERR_PARTIAL    => 'فایل ناقص بارگذاری شد',
        UPLOAD_ERR_NO_FILE    => 'فایلی ارسال نشد',
        UPLOAD_ERR_NO_TMP_DIR => 'پوشه موقت وجود ندارد',
        UPLOAD_ERR_CANT_WRITE => 'خطا در نوشتن روی دیسک',
    ];
    return isset($map[$code]) ? $map[$code] : 'خطای ناشناخته';
}
