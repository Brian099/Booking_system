<?php

function app_config(string $key = null)
{
    static $config;

    if ($config === null) {
        $config = require dirname(__DIR__) . '/config.php';
    }

    if ($key === null) {
        return $config;
    }

    return $config[$key] ?? null;
}

function db(): PDO
{
    static $pdo;

    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . app_config('db_path'));
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');

        // 幂等迁移：确保 manufacturers 表与 post_comments.manufacturer_id 列存在（兼容旧库）
        // 注意：全新库（尚未建表）时跳过，交给 scripts/init_db.php 按 schema.sql 建表
        $pdo->exec('CREATE TABLE IF NOT EXISTS manufacturers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            sort_order INTEGER NOT NULL DEFAULT 0,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )');

        $hasCommentsTable = (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'post_comments'")->fetchColumn();
        if ($hasCommentsTable) {
            $commentColumns = $pdo->query('PRAGMA table_info(post_comments)')->fetchAll(PDO::FETCH_COLUMN, 1);

            if (!in_array('manufacturer_id', $commentColumns, true)) {
                $pdo->exec('ALTER TABLE post_comments ADD COLUMN manufacturer_id INTEGER NULL');
            }

            // 「订 / 取」两个勾选状态；老数据里已完成的视为「已订 + 已取」
            if (!in_array('is_ordered', $commentColumns, true)) {
                $pdo->exec('ALTER TABLE post_comments ADD COLUMN is_ordered INTEGER NOT NULL DEFAULT 0');
                $pdo->exec('UPDATE post_comments SET is_ordered = 1 WHERE is_done = 1');
            }
            if (!in_array('is_picked', $commentColumns, true)) {
                $pdo->exec('ALTER TABLE post_comments ADD COLUMN is_picked INTEGER NOT NULL DEFAULT 0');
                $pdo->exec('UPDATE post_comments SET is_picked = is_done');
            }
        }

        // 产品明细表
        $pdo->exec('CREATE TABLE IF NOT EXISTS post_products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            post_id INTEGER NOT NULL,
            name TEXT NOT NULL,
            unit_price REAL NOT NULL DEFAULT 0,
            quantity REAL NOT NULL DEFAULT 0,
            sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_post_products_post_id ON post_products(post_id)');

        // 运费统计表（从原「运费统计系统」融合进来）
        $pdo->exec('CREATE TABLE IF NOT EXISTS freight_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            track_no TEXT NOT NULL,
            carrier TEXT NULL,
            fee REAL NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_freight_logs_track_no ON freight_logs(track_no)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_freight_logs_created_at ON freight_logs(created_at)');

        // posts：新增订单号 / 运单号 / 实收金额 / 备注，并删除「期望发货期」
        $hasPostsTable = (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'posts'")->fetchColumn();
        if ($hasPostsTable) {
            $postColumns = $pdo->query('PRAGMA table_info(posts)')->fetchAll(PDO::FETCH_COLUMN, 1);

            if (in_array('expected_ship_date', $postColumns, true)) {
                // 该列是 NOT NULL 且无默认值，必须移除，否则新插入会失败；
                // 当前 PHP 自带的 SQLite(3.31) 不支持 DROP COLUMN，只能重建表。
                migrate_posts_drop_ship_date($pdo);
            } else {
                if (!in_array('order_no', $postColumns, true)) {
                    $pdo->exec('ALTER TABLE posts ADD COLUMN order_no TEXT NULL');
                }
                if (!in_array('waybill_no', $postColumns, true)) {
                    $pdo->exec('ALTER TABLE posts ADD COLUMN waybill_no TEXT NULL');
                }
                if (!in_array('received_amount', $postColumns, true)) {
                    $pdo->exec('ALTER TABLE posts ADD COLUMN received_amount REAL NOT NULL DEFAULT 0');
                }
                if (!in_array('notes', $postColumns, true)) {
                    $pdo->exec('ALTER TABLE posts ADD COLUMN notes TEXT NULL');
                }
            }
        }
    }

    return $pdo;
}

/**
 * 重建 posts 表以删除 expected_ship_date 列（SQLite 3.31 无 DROP COLUMN）。
 * 保留原有数据与自增序列，并重建索引。
 */
function migrate_posts_drop_ship_date(PDO $pdo): void
{
    $pdo->exec('PRAGMA foreign_keys = OFF');
    $pdo->beginTransaction();

    try {
        $pdo->exec('CREATE TABLE posts_migrated (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            author_id INTEGER NOT NULL,
            content TEXT NOT NULL,
            order_no TEXT NULL,
            waybill_no TEXT NULL,
            received_amount REAL NOT NULL DEFAULT 0,
            notes TEXT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            deleted_at TEXT NULL,
            deleted_by_user_id INTEGER NULL,
            FOREIGN KEY (author_id) REFERENCES users(id),
            FOREIGN KEY (deleted_by_user_id) REFERENCES users(id)
        )');

        $pdo->exec('INSERT INTO posts_migrated (id, author_id, content, created_at, updated_at, deleted_at, deleted_by_user_id)
                    SELECT id, author_id, content, created_at, updated_at, deleted_at, deleted_by_user_id FROM posts');

        $pdo->exec('DROP TABLE posts');
        $pdo->exec('ALTER TABLE posts_migrated RENAME TO posts');

        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_posts_author_id ON posts(author_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_posts_updated_at ON posts(updated_at)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_posts_deleted_at ON posts(deleted_at)');

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        $pdo->exec('PRAGMA foreign_keys = ON');
        throw $e;
    }

    $pdo->exec('PRAGMA foreign_keys = ON');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * 解析「产品 / 备注」单输入框：第一段每行一款产品，空行之后的文字算备注。
 *
 * @return array{products: array<int, array{name: string, unit_price: int, quantity: int}>, notes: string}
 */
function parse_product_lines(string $text): array
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    if (trim($text) === '') {
        return ['products' => [], 'notes' => ''];
    }

    $lines = explode("\n", $text);

    $blankIndex = null;
    foreach ($lines as $index => $line) {
        if (trim($line) === '') {
            $blankIndex = $index;
            break;
        }
    }

    $productLines = $blankIndex === null ? $lines : array_slice($lines, 0, $blankIndex);
    $noteLines = $blankIndex === null ? [] : array_slice($lines, $blankIndex + 1);

    $products = [];
    foreach ($productLines as $line) {
        $name = trim($line);
        if ($name !== '') {
            $products[] = ['name' => $name, 'unit_price' => 0, 'quantity' => 0];
        }
    }

    return ['products' => $products, 'notes' => trim(implode("\n", $noteLines))];
}

function today(): string
{
    return date('Y-m-d');
}

/**
 * 根据运单号自动识别物流商（沿用原运费统计系统的规则）。
 */
function detect_freight_carrier(string $trackNo): string
{
    $trackNo = trim($trackNo);
    if ($trackNo === '') {
        return '未知';
    }

    $upper = strtoupper($trackNo);
    $len = strlen($trackNo);

    // 韵达常见写法：YD.434176491587502 / YD434176491587502
    if (strpos($upper, 'YD') === 0) {
        return '韵达';
    }

    if (ctype_digit($trackNo)) {
        if ($len === 12 || $len === 15) {
            return '韵达';
        }
        return '未知';
    }

    if ($len === 12 && strpos($upper, 'XF') === 0) {
        return '信丰';
    }

    if ($len === 15 && strpos($upper, 'SF') === 0) {
        return '顺丰';
    }

    return '未知';
}

/**
 * 把时间转换成按自然日计算的相对标记：今天 / 昨天 / 前天 / N天前。
 */
function relative_day_label(string $dateTime): string
{
    $timestamp = strtotime($dateTime);
    if ($timestamp === false) {
        return '';
    }

    $targetDay = new DateTimeImmutable(date('Y-m-d', $timestamp));
    $todayDay = new DateTimeImmutable(today());
    $diffDays = (int) $targetDay->diff($todayDay)->format('%r%a');

    if ($diffDays <= 0) {
        return '今天';
    }
    if ($diffDays === 1) {
        return '昨天';
    }
    if ($diffDays === 2) {
        return '前天';
    }

    return $diffDays . '天前';
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/**
 * 先返回重定向响应（释放会话锁），再执行耗时任务（如 Webhook 请求），避免用户等待。
 */
function redirect_then(string $path, callable $after): void
{
    ignore_user_abort(true);
    session_write_close();

    header('Location: ' . $path, true, 302);
    header('Content-Length: 0');
    header('Connection: close');

    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    try {
        $after();
    } catch (Throwable $e) {
        error_log('后台任务失败: ' . $e->getMessage());
    }

    exit;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    static $user;
    if ($user === null || (int) $user['id'] !== (int) $_SESSION['user_id']) {
        $user = find_user_by_id((int) $_SESSION['user_id']);
    }

    return $user;
}

function login_user(array $user): void
{
    $_SESSION['user_id'] = (int) $user['id'];
}

function logout_user(): void
{
    unset($_SESSION['user_id']);
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('error', '请先登录');
        redirect('/?route=login');
    }

    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if (($user['role'] ?? 'user') !== 'admin') {
        flash('error', '此页面仅管理员可访问');
        redirect('/?route=posts');
    }

    return $user;
}

function is_admin(): bool
{
    $user = current_user();
    return $user && ($user['role'] ?? 'user') === 'admin';
}

function flash(string $type, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$type] = $message;
        return null;
    }

    if (!isset($_SESSION['flash'][$type])) {
        return null;
    }

    $value = $_SESSION['flash'][$type];
    unset($_SESSION['flash'][$type]);

    return $value;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['_token'] ?? '';
    if (!hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('CSRF token 无效');
    }
}

function is_post_request(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function route_name(): string
{
    return $_GET['route'] ?? 'posts';
}

function old_input(string $key, $default = '')
{
    return $_POST[$key] ?? $default;
}

function ensure_upload_directory(): void
{
    $directory = app_config('upload_dir');
    if (!is_dir($directory)) {
        mkdir($directory, 0775, true);
    }
}

function detect_image_mime_type(string $filePath): string
{
    if (function_exists('mime_content_type')) {
        $mime = mime_content_type($filePath);
        if (is_string($mime) && $mime !== '') {
            return $mime;
        }
    }

    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $mime = finfo_file($finfo, $filePath);
            finfo_close($finfo);
            if (is_string($mime) && $mime !== '') {
                return $mime;
            }
        }
    }

    $imageInfo = @getimagesize($filePath);
    if (is_array($imageInfo) && !empty($imageInfo['mime'])) {
        return (string) $imageInfo['mime'];
    }

    return '';
}

function store_uploaded_images(array $fileInput): array
{
    ensure_upload_directory();

    if (empty($fileInput['name']) || !is_array($fileInput['name'])) {
        return [];
    }

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    $saved = [];
    $targetFolder = app_config('upload_dir') . '/' . date('Y/m');
    if (!is_dir($targetFolder)) {
        mkdir($targetFolder, 0775, true);
    }

    foreach ($fileInput['name'] as $index => $originalName) {
        if (($fileInput['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if (($fileInput['error'][$index] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('图片上传失败，请重试');
        }

        $tmpName = $fileInput['tmp_name'][$index] ?? '';
        $size = (int) ($fileInput['size'][$index] ?? 0);
        $mime = detect_image_mime_type($tmpName);

        if (!isset($allowed[$mime])) {
            throw new RuntimeException('仅支持 JPG、PNG、WEBP、GIF 图片');
        }

        if ($size > 10 * 1024 * 1024) {
            throw new RuntimeException('单张图片大小不能超过 10MB');
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        $destination = $targetFolder . '/' . $filename;

        if (!move_uploaded_file($tmpName, $destination)) {
            throw new RuntimeException('保存图片失败');
        }

        $relativePath = date('Y/m') . '/' . $filename;
        $thumbFolder = $targetFolder . '/thumbs';
        if (!is_dir($thumbFolder)) {
            mkdir($thumbFolder, 0775, true);
        }
        create_image_thumbnail($destination, $thumbFolder . '/' . pathinfo($filename, PATHINFO_FILENAME) . '.jpg');

        $saved[] = [
            'file_path' => $relativePath,
            'original_name' => (string) $originalName,
        ];
    }

    return $saved;
}

/**
 * 生成列表用的缩略图；原图小于目标宽度或环境不支持 GD 时跳过。
 */
function create_image_thumbnail(string $sourcePath, string $targetPath, int $maxWidth = 640): bool
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagecopyresampled')) {
        return false;
    }

    $data = @file_get_contents($sourcePath);
    if ($data === false) {
        return false;
    }

    $image = @imagecreatefromstring($data);
    if (!$image) {
        return false;
    }

    $width = imagesx($image);
    $height = imagesy($image);
    if ($width <= $maxWidth) {
        imagedestroy($image);
        return false;
    }

    $newWidth = $maxWidth;
    $newHeight = max(1, (int) round($height * $maxWidth / $width));

    $canvas = imagecreatetruecolor($newWidth, $newHeight);
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefill($canvas, 0, 0, $white);
    imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

    $created = @imagejpeg($canvas, $targetPath, 82);

    imagedestroy($canvas);
    imagedestroy($image);

    return $created !== false;
}

function thumb_relative_path(string $relativePath): string
{
    $dir = dirname($relativePath);
    $name = pathinfo($relativePath, PATHINFO_FILENAME);
    $thumbName = 'thumbs/' . $name . '.jpg';

    return $dir === '.' ? $thumbName : $dir . '/' . $thumbName;
}

function thumb_url(string $relativePath): string
{
    $thumbPath = thumb_relative_path($relativePath);
    $absolutePath = app_config('upload_dir') . '/' . ltrim($thumbPath, '/');

    return is_file($absolutePath) ? image_url($thumbPath) : image_url($relativePath);
}

function image_url(string $relativePath): string
{
    return rtrim(app_config('upload_url'), '/') . '/' . ltrim(str_replace('\\', '/', $relativePath), '/');
}

function can_edit_post(array $post, array $user): bool
{
    return (int) $post['author_id'] === (int) $user['id'] || ($user['role'] ?? 'user') === 'admin';
}

function page_title(string $title): string
{
    return $title . ' - ' . app_config('app_name');
}
