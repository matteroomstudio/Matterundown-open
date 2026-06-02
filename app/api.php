<?php
/**
 * Matterundown API - 多人協作後端
 * 
 * 功能：
 * - 讀取/儲存專案資料
 * - 版本控制避免覆蓋衝突
 * - 自動備份機制
 * - 支援多人輪詢同步
 */

// 設定 CORS 和回應類型
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// 處理 OPTIONS 預檢請求
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// 資料目錄設定
define('DATA_DIR', __DIR__ . '/data');
define('PROJECTS_FILE', DATA_DIR . '/projects.json');
define('TAGS_FILE', DATA_DIR . '/tags.json');
define('BACKUP_DIR', DATA_DIR . '/backups');
define('MAX_BACKUPS', 10);

// 密碼設定（從 config.php 讀取，請參考 config.example.php）
if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
} else {
    define('APP_PASSWORD', 'changeme');
}
define('SESSION_KEY', 'matterundown_auth');

// 啟動 session
session_start();

/**
 * 檢查是否為內網 IP
 */
function isInternalIP()
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    // 處理 X-Forwarded-For（如果經過反向代理）
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
        $ip = trim($ip);
    }

    // 內網 IP 範圍
    // 192.168.x.x
    if (strpos($ip, '192.168.') === 0)
        return true;
    // 10.x.x.x
    if (strpos($ip, '10.') === 0)
        return true;
    // 172.16.x.x - 172.31.x.x
    if (preg_match('/^172\.(1[6-9]|2[0-9]|3[01])\./', $ip))
        return true;
    // localhost
    if ($ip === '127.0.0.1' || $ip === '::1')
        return true;

    return false;
}

/**
 * 檢查是否需要密碼（外網需要，內網不需要）
 */
function requiresPassword()
{
    return !isInternalIP();
}

/**
 * 檢查是否已通過驗證
 */
function isAuthenticated()
{
    // 內網直接通過
    if (!requiresPassword()) {
        return true;
    }
    // 檢查 session
    return isset($_SESSION[SESSION_KEY]) && $_SESSION[SESSION_KEY] === true;
}

// 確保資料目錄存在
if (!file_exists(DATA_DIR)) {
    mkdir(DATA_DIR, 0755, true);
}
if (!file_exists(BACKUP_DIR)) {
    mkdir(BACKUP_DIR, 0755, true);
}

/**
 * 讀取 JSON 檔案
 */
function readJsonFile($filepath, $default = [])
{
    if (!file_exists($filepath)) {
        return $default;
    }
    $content = file_get_contents($filepath);
    $data = json_decode($content, true);
    return $data !== null ? $data : $default;
}

/**
 * 寫入 JSON 檔案（帶備份）
 */
function writeJsonFile($filepath, $data, $createBackup = true)
{
    // 建立備份
    if ($createBackup && file_exists($filepath)) {
        $backupName = basename($filepath, '.json') . '_' . date('Ymd_His') . '.json';
        $backupPath = BACKUP_DIR . '/' . $backupName;
        copy($filepath, $backupPath);

        // 清理過舊的備份
        cleanOldBackups(basename($filepath, '.json'));
    }

    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    return file_put_contents($filepath, $json, LOCK_EX) !== false;
}

/**
 * 清理過舊的備份檔案
 */
function cleanOldBackups($prefix)
{
    $pattern = BACKUP_DIR . '/' . $prefix . '_*.json';
    $files = glob($pattern);

    if (count($files) > MAX_BACKUPS) {
        // 按時間排序，刪除最舊的
        usort($files, function ($a, $b) {
            return filemtime($a) - filemtime($b);
        });

        $toDelete = array_slice($files, 0, count($files) - MAX_BACKUPS);
        foreach ($toDelete as $file) {
            unlink($file);
        }
    }
}

/**
 * 取得資料版本（使用檔案修改時間）
 */
function getDataVersion()
{
    $version = 0;
    if (file_exists(PROJECTS_FILE)) {
        $version = max($version, filemtime(PROJECTS_FILE));
    }
    if (file_exists(TAGS_FILE)) {
        $version = max($version, filemtime(TAGS_FILE));
    }
    return $version;
}

/**
 * 回應 JSON
 */
function respond($data, $statusCode = 200)
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * 錯誤回應
 */
function respondError($message, $statusCode = 400)
{
    respond(['success' => false, 'error' => $message], $statusCode);
}

// 取得請求的動作
$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 路由處理
switch ($action) {

    // 檢查存取權限（不需要驗證的 API）
    case 'checkAccess':
        $needsPassword = requiresPassword();
        $isAuth = isAuthenticated();
        respond([
            'success' => true,
            'needsPassword' => $needsPassword,
            'isAuthenticated' => $isAuth,
            'clientIP' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
        break;

    // 登入驗證
    case 'login':
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        $password = $data['password'] ?? '';

        if ($password === APP_PASSWORD) {
            $_SESSION[SESSION_KEY] = true;
            respond([
                'success' => true,
                'message' => '登入成功'
            ]);
        } else {
            respond([
                'success' => false,
                'message' => '密碼錯誤'
            ], 401);
        }
        break;

    // 登出
    case 'logout':
        unset($_SESSION[SESSION_KEY]);
        session_destroy();
        respond([
            'success' => true,
            'message' => '已登出'
        ]);
        break;

    // 取得所有資料
    case 'getData':
        $clientVersion = isset($_GET['version']) ? intval($_GET['version']) : 0;
        $serverVersion = getDataVersion();

        // 如果客戶端版本與伺服器相同，表示沒有更新
        if ($clientVersion > 0 && $clientVersion >= $serverVersion) {
            respond([
                'success' => true,
                'hasUpdate' => false,
                'version' => $serverVersion
            ]);
        }

        // 有更新，回傳完整資料
        $projects = readJsonFile(PROJECTS_FILE, []);
        $projectTagPool = readJsonFile(TAGS_FILE, []);

        respond([
            'success' => true,
            'hasUpdate' => true,
            'version' => $serverVersion,
            'data' => [
                'projects' => $projects,
                'projectTagPool' => $projectTagPool
            ]
        ]);
        break;

    // 儲存所有資料
    case 'saveData':
        // 取得 POST 資料
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);

        if (!$data) {
            respondError('無效的資料格式');
        }

        // 檢查版本衝突
        $clientVersion = isset($data['version']) ? intval($data['version']) : 0;
        $serverVersion = getDataVersion();

        // 如果伺服器有更新的資料，提醒客戶端
        if ($clientVersion > 0 && $clientVersion < $serverVersion) {
            respond([
                'success' => false,
                'conflict' => true,
                'serverVersion' => $serverVersion,
                'message' => '資料已被其他人更新，請重新載入'
            ]);
        }

        // 儲存資料
        $projects = $data['projects'] ?? [];
        $projectTagPool = $data['projectTagPool'] ?? [];

        $success1 = writeJsonFile(PROJECTS_FILE, $projects);
        $success2 = writeJsonFile(TAGS_FILE, $projectTagPool);

        if ($success1 && $success2) {
            $newVersion = getDataVersion();
            respond([
                'success' => true,
                'version' => $newVersion,
                'message' => '儲存成功'
            ]);
        } else {
            respondError('儲存失敗，請檢查權限', 500);
        }
        break;

    // 取得單一專案
    case 'getProject':
        $projectId = $_GET['id'] ?? '';
        if (!$projectId) {
            respondError('缺少專案 ID');
        }

        $projects = readJsonFile(PROJECTS_FILE, []);
        $project = null;
        foreach ($projects as $p) {
            if ($p['id'] === $projectId) {
                $project = $p;
                break;
            }
        }

        if ($project) {
            respond(['success' => true, 'project' => $project]);
        } else {
            respondError('找不到專案', 404);
        }
        break;

    // 儲存單一專案
    case 'saveProject':
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);

        if (!$data || !isset($data['project'])) {
            respondError('無效的資料格式');
        }

        $project = $data['project'];
        $projects = readJsonFile(PROJECTS_FILE, []);

        // 尋找並更新或新增
        $found = false;
        foreach ($projects as &$p) {
            if ($p['id'] === $project['id']) {
                $p = $project;
                $found = true;
                break;
            }
        }
        unset($p);

        if (!$found) {
            $projects[] = $project;
        }

        if (writeJsonFile(PROJECTS_FILE, $projects)) {
            respond([
                'success' => true,
                'version' => getDataVersion(),
                'message' => '專案已儲存'
            ]);
        } else {
            respondError('儲存失敗', 500);
        }
        break;

    // 刪除專案
    case 'deleteProject':
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        $projectId = $data['id'] ?? $_GET['id'] ?? '';

        if (!$projectId) {
            respondError('缺少專案 ID');
        }

        $projects = readJsonFile(PROJECTS_FILE, []);
        $projects = array_filter($projects, function ($p) use ($projectId) {
            return $p['id'] !== $projectId;
        });
        $projects = array_values($projects);

        if (writeJsonFile(PROJECTS_FILE, $projects)) {
            respond([
                'success' => true,
                'version' => getDataVersion(),
                'message' => '專案已刪除'
            ]);
        } else {
            respondError('刪除失敗', 500);
        }
        break;

    // 儲存標籤池
    case 'saveTags':
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);

        if (!$data || !isset($data['tags'])) {
            respondError('無效的資料格式');
        }

        if (writeJsonFile(TAGS_FILE, $data['tags'])) {
            respond([
                'success' => true,
                'version' => getDataVersion(),
                'message' => '標籤已儲存'
            ]);
        } else {
            respondError('儲存失敗', 500);
        }
        break;

    // 健康檢查
    case 'health':
        respond([
            'success' => true,
            'status' => 'healthy',
            'version' => getDataVersion(),
            'php_version' => PHP_VERSION,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        break;

    // 初始化示範資料
    case 'initDemo':
        if (file_exists(PROJECTS_FILE) && filesize(PROJECTS_FILE) > 10) {
            respond(['success' => true, 'message' => '資料已存在，跳過初始化']);
        }

        $demoProjects = [
            [
                'id' => 'demo-1',
                'name' => '產品攝影 - 春季系列',
                'date' => '2026-01-10',
                'location' => '攝影棚 A',
                'link' => '',
                'tags' => [
                    ['id' => 'pt1', 'name' => '商業攝影', 'color' => '#6B9DC9'],
                    ['id' => 'pt2', 'name' => '產品', 'color' => '#7BBF7B']
                ],
                'globalStartTime' => '09:00',
                'isLocked' => false,
                'itemTagPool' => [
                    ['id' => 'it1', 'name' => '準備', 'color' => '#D4A574'],
                    ['id' => 'it2', 'name' => '拍攝', 'color' => '#6B9DC9'],
                    ['id' => 'it3', 'name' => '休息', 'color' => '#C9B86B']
                ],
                'items' => [
                    ['id' => 'i1', 'name' => '場地佈置', 'duration' => 30, 'type' => 'flow', 'fixedTime' => null, 'tags' => [['id' => 'it1', 'name' => '準備', 'color' => '#D4A574']], 'note' => '設置燈光和背景', 'image' => null, 'link' => ''],
                    ['id' => 'i2', 'name' => '產品拍攝 A', 'duration' => 60, 'type' => 'flow', 'fixedTime' => null, 'tags' => [['id' => 'it2', 'name' => '拍攝', 'color' => '#6B9DC9']], 'note' => '主要產品拍攝', 'image' => null, 'link' => ''],
                    ['id' => 'i3', 'name' => '午餐休息', 'duration' => 60, 'type' => 'anchor', 'fixedTime' => '12:00', 'tags' => [['id' => 'it3', 'name' => '休息', 'color' => '#C9B86B']], 'note' => '固定午餐時間', 'image' => null, 'link' => ''],
                    ['id' => 'i4', 'name' => '產品拍攝 B', 'duration' => 90, 'type' => 'flow', 'fixedTime' => null, 'tags' => [['id' => 'it2', 'name' => '拍攝', 'color' => '#6B9DC9']], 'note' => '次要產品拍攝', 'image' => null, 'link' => '']
                ]
            ]
        ];

        $demoTags = [
            ['id' => 'pt1', 'name' => '商業攝影', 'color' => '#6B9DC9'],
            ['id' => 'pt2', 'name' => '產品', 'color' => '#7BBF7B'],
            ['id' => 'pt3', 'name' => '人像', 'color' => '#C97B7B']
        ];

        writeJsonFile(PROJECTS_FILE, $demoProjects, false);
        writeJsonFile(TAGS_FILE, $demoTags, false);

        respond([
            'success' => true,
            'message' => '示範資料已初始化',
            'version' => getDataVersion()
        ]);
        break;

    default:
        respondError('未知的操作: ' . $action, 400);
}
