<?php
/**
 * Matterundown - 專案分享頁面（只讀模式）
 * 
 * 使用方式：view.php?id=專案ID
 */

// 設定
define('DATA_DIR', __DIR__ . '/data');
define('PROJECTS_FILE', DATA_DIR . '/projects.json');

// 讀取專案資料
function getProject($projectId)
{
    if (!file_exists(PROJECTS_FILE)) {
        return null;
    }
    $content = file_get_contents(PROJECTS_FILE);
    $projects = json_decode($content, true);

    if (!$projects)
        return null;

    foreach ($projects as $project) {
        if ($project['id'] === $projectId) {
            return $project;
        }
    }
    return null;
}

// 時間計算函數
function timeToMinutes($time)
{
    if (!$time)
        return 0;
    $parts = explode(':', $time);
    return intval($parts[0]) * 60 + intval($parts[1]);
}

function minutesToTime($minutes)
{
    $h = floor($minutes / 60) % 24;
    $m = $minutes % 60;
    return sprintf('%02d:%02d', $h, $m);
}

function getItemStartTime($project, $index)
{
    if ($index === 0) {
        return $project['globalStartTime'] ?? '00:00';
    }

    $time = timeToMinutes($project['globalStartTime'] ?? '00:00');

    for ($i = 0; $i < $index; $i++) {
        $item = $project['items'][$i];
        if ($item['type'] === 'anchor') {
            $time = timeToMinutes($item['fixedTime']);
        } else {
            $time += ($item['duration'] ?? 0);
        }
    }

    return minutesToTime($time);
}

function getItemEndTime($project, $index)
{
    $item = $project['items'][$index];
    if ($item['type'] === 'anchor') {
        return $item['fixedTime'];
    }
    return minutesToTime(timeToMinutes(getItemStartTime($project, $index)) + ($item['duration'] ?? 0));
}

// 取得專案 ID
$projectId = $_GET['id'] ?? '';

if (!$projectId) {
    http_response_code(400);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>錯誤</title></head><body style="background:#121212;color:#fff;display:flex;justify-content:center;align-items:center;height:100vh;font-family:sans-serif;"><div style="text-align:center;"><h1>❌ 缺少專案 ID</h1><p>請提供有效的分享連結</p></div></body></html>';
    exit;
}

$project = getProject($projectId);

if (!$project) {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>找不到專案</title></head><body style="background:#121212;color:#fff;display:flex;justify-content:center;align-items:center;height:100vh;font-family:sans-serif;"><div style="text-align:center;"><h1>🔍 找不到專案</h1><p>此專案可能已被刪除或連結無效</p></div></body></html>';
    exit;
}

// 計算所有項目的時間
$items = [];
foreach ($project['items'] as $index => $item) {
    $items[] = array_merge($item, [
        'startTime' => getItemStartTime($project, $index),
        'endTime' => getItemEndTime($project, $index)
    ]);
}

// 計算 timeline 資料
$timelineItems = [];
$currentTime = timeToMinutes($project['globalStartTime'] ?? '09:00');
foreach ($items as $item) {
    $startMin = ($item['type'] === 'anchor') ? timeToMinutes($item['fixedTime'] ?? '00:00') : $currentTime;
    $endMin = $startMin + ($item['duration'] ?? 0);
    $color = !empty($item['tags']) ? $item['tags'][0]['color'] : '#6B9DC9';
    $timelineItems[] = [
        'name' => $item['name'],
        'startMin' => $startMin,
        'endMin' => $endMin,
        'startTime' => minutesToTime($startMin),
        'endTime' => minutesToTime($endMin),
        'duration' => $item['duration'] ?? 0,
        'color' => $color,
        'type' => $item['type'],
    ];
    $currentTime = $endMin;
}

// timeline 範圍
$allMins = array_merge(array_column($timelineItems, 'startMin'), array_column($timelineItems, 'endMin'));
$minStart = !empty($allMins) ? (floor(min($allMins) / 60) * 60) : 0;
$maxEnd = !empty($allMins) ? (ceil(max($allMins) / 60) * 60 + 30) : 1440;
$totalSpan = $maxEnd - $minStart;
?>
<!DOCTYPE html>
<html lang="zh-TW">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        <?php echo htmlspecialchars($project['name']); ?> - Rundown
    </title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');

        :root {
            --bg: #121212;
            --card: #1e1e1e;
            --border: #2d2d2d;
            --text: #f3f4f6;
            --text-secondary: #9ca3af;
            --blue: #3b82f6;
            --cyan: #06b6d4;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            line-height: 1.5;
        }

        .container {
            max-width: 800px;
            margin: 0 auto;
            padding: 16px;
        }

        /* ===== Action Bar ===== */
        .action-bar {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
        }

        .view-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            background: rgba(255, 255, 255, 0.06);
            color: #a3a3a3;
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
        }

        .glow-btn {
            cursor: pointer;
            padding: 6px 14px;
            background: rgba(255, 255, 255, 0.06);
            color: #a3a3a3;
            border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 8px;
            font-size: 12px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
        }

        .glow-btn:hover {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.22);
            color: #e5e5e5;
        }

        .glow-btn:active {
            transform: scale(0.99);
        }

        .glow-btn.copied {
            background: rgba(5, 150, 105, 0.15);
            border-color: rgba(5, 150, 105, 0.4);
            color: #34d399;
        }

        /* ===== 標題（入口頁黑白線條框風格）===== */
        .glow-header {
            background: #161616;
            border: 1px solid #2a2a2a;
            padding: 24px;
            border-radius: 16px;
            margin-bottom: 20px;
        }

        .glow-header h1 {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 12px;
            color: #e5e5e5;
        }

        .meta {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            font-size: 14px;
            opacity: 0.85;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .tags {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
        }

        .tag {
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 500;
        }

        /* ===== 快速瀏覽表格 ===== */
        .section-title {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 500;
            color: var(--text-secondary);
            margin-bottom: 10px;
        }

        .quick-table-wrap {
            overflow-x: auto;
            border-radius: 12px;
            border: 1px solid var(--border);
            margin-bottom: 20px;
        }

        .quick-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }

        .quick-table th {
            background: #242424;
            color: var(--text-secondary);
            font-weight: 500;
            padding: 8px 12px;
            text-align: left;
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }

        .quick-table td {
            padding: 8px 12px;
            border-bottom: 1px solid #252525;
            color: var(--text);
            vertical-align: middle;
        }

        .quick-table tr:last-child td {
            border-bottom: none;
        }

        .quick-table tr:hover td {
            background: #222;
        }

        .anchor-icon {
            color: #f59e0b;
            font-size: 11px;
        }

        /* ===== Timeline Infographic ===== */
        .timeline-section {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 20px;
            overflow-x: auto;
        }

        .timeline-summary {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 12px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border);
            font-size: 13px;
        }

        .timeline-infographic {
            position: relative;
            height: 300px;
        }

        .tl-axis {
            position: absolute;
            left: 0;
            right: 0;
            height: 2px;
            background: #374151;
            top: 50%;
        }

        /* ===== Items ===== */
        .item {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 12px;
        }

        .item-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 8px;
        }

        .item-name {
            font-weight: 600;
            font-size: 16px;
        }

        .item-time {
            font-size: 14px;
            color: var(--cyan);
            font-weight: 500;
        }

        .item-duration {
            font-size: 12px;
            color: var(--text-secondary);
        }

        .item-note {
            font-size: 13px;
            color: var(--text-secondary);
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px solid var(--border);
        }

        .item-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }

        .item-tag {
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
        }

        .anchor-badge {
            background: rgba(245, 158, 11, 0.2);
            color: #f59e0b;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11px;
            margin-left: 8px;
        }

        .item-image {
            max-height: 80px;
            border-radius: 6px;
            margin-top: 8px;
            cursor: pointer;
            object-fit: contain;
            display: block;
            transition: opacity 0.15s;
        }

        .item-image:hover {
            opacity: 0.8;
        }

        /* lightbox */
        #lightbox {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.9);
            z-index: 999;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }

        #lightbox.active {
            display: flex;
        }

        #lightbox img {
            max-width: 95vw;
            max-height: 95vh;
            object-fit: contain;
            border-radius: 8px;
        }

        #lightbox-close {
            position: fixed;
            top: 16px;
            right: 20px;
            font-size: 32px;
            color: rgba(255, 255, 255, 0.7);
            cursor: pointer;
        }

        .footer {
            text-align: center;
            padding: 24px;
            color: var(--text-secondary);
            font-size: 12px;
        }

        @media (max-width: 640px) {
            .container {
                padding: 12px;
            }

            .glow-header {
                padding: 16px;
            }

            .glow-header h1 {
                font-size: 20px;
            }

            .meta {
                gap: 12px;
                font-size: 13px;
            }
        }
    </style>
</head>

<body>
    <div class="container">
        <!-- Action Bar -->
        <div class="action-bar">
            <div class="glow-btn" style="cursor:default;">
                <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="opacity:0.6">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                </svg>
                僅供檢視
            </div>
            <button class="glow-btn" onclick="copyLink()" id="copyBtn">複製連結</button>
        </div>

        <!-- Glow Header -->
        <div class="glow-header" id="glowHeader">
            <h1><?php echo htmlspecialchars($project['name']); ?></h1>
            <div class="meta">
                <?php if (!empty($project['date'])): ?>
                    <div class="meta-item">📅 <?php echo htmlspecialchars($project['date']); ?></div>
                <?php endif; ?>
                <?php if (!empty($project['location'])): ?>
                    <div class="meta-item">📍 <?php echo htmlspecialchars($project['location']); ?></div>
                <?php endif; ?>
                <div class="meta-item">🕐 <?php echo htmlspecialchars($project['globalStartTime'] ?? '09:00'); ?> 開始
                </div>
                <?php if (!empty($project['link'])): ?>
                    <div class="meta-item"><a href="<?php echo htmlspecialchars($project['link']); ?>" target="_blank"
                            style="color:#93c5fd;">🔗 連結</a></div>
                <?php endif; ?>
            </div>
            <?php if (!empty($project['tags'])): ?>
                <div class="tags">
                    <?php foreach ($project['tags'] as $tag): ?>
                        <span class="tag"
                            style="background: <?php echo htmlspecialchars($tag['color']); ?>20; color: <?php echo htmlspecialchars($tag['color']); ?>;">
                            <?php echo htmlspecialchars($tag['name']); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($items)): ?>

            <!-- 快速瀏覽表格 -->
            <div style="margin-bottom:20px;">
                <button onclick="toggleQuickBrowse()" id="quickBrowseToggle"
                    style="display:flex;align-items:center;gap:8px;width:100%;background:none;border:none;cursor:pointer;color:#9ca3af;font-size:13px;font-weight:500;padding:0 0 8px 0;">
                    <svg width="14" height="14" fill="none" stroke="#06b6d4" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 10h18M3 6h18M3 14h18M3 18h18" />
                    </svg>
                    快速瀏覽
                    <svg id="quickBrowseArrow" width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                        style="margin-left:auto;transition:transform 0.2s;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <div id="quickBrowseTable" class="quick-table-wrap">
                    <table class="quick-table">
                        <thead>
                            <tr>
                                <th style="width:32px;"></th>
                                <th>#</th>
                                <th>項目</th>
                                <th>開始</th>
                                <th>結束</th>
                                <th>時長</th>
                                <th>標簺</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $idx => $item): ?>
                                <tr id="qt-row-<?php echo $idx; ?>">
                                    <td style="padding:6px 8px;">
                                        <input type="checkbox" id="cb-<?php echo $idx; ?>"
                                            onchange="toggleDone(<?php echo $idx; ?>)"
                                            <?php if (!empty($item['done'])): ?>checked<?php endif; ?>
                                            style="width:13px;height:13px;cursor:pointer;accent-color:#06b6d4;">
                                    </td>
                                    <td style="color:#6b7280;font-size:11px;"><?php echo $idx + 1; ?></td>
                                    <td>
                                        <span id="qt-name-<?php echo $idx; ?>"
                                            style="font-weight:500;"><?php echo htmlspecialchars($item['name']); ?></span>
                                        <?php if ($item['type'] === 'anchor'): ?><span class="anchor-icon">
                                                ⚓</span><?php endif; ?>
                                    </td>
                                    <td style="font-family:monospace;color:#06b6d4;"><?php echo $item['startTime']; ?></td>
                                    <td style="font-family:monospace;color:#9ca3af;"><?php echo $item['endTime']; ?></td>
                                    <td style="color:#9ca3af;"><?php echo ($item['duration'] ?? 0); ?>分</td>
                                    <td>
                                        <?php if (!empty($item['tags'])): ?>
                                            <div style="display:flex;flex-wrap:wrap;gap:4px;">
                                                <?php foreach ($item['tags'] as $tag): ?>
                                                    <span
                                                        style="padding:2px 8px;border-radius:4px;font-size:11px;background:<?php echo htmlspecialchars($tag['color']); ?>25;color:<?php echo htmlspecialchars($tag['color']); ?>;">
                                                        <?php echo htmlspecialchars($tag['name']); ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 項目列表 -->
            <?php foreach ($items as $item): ?>
                <div class="item">
                    <div class="item-header">
                        <div>
                            <span class="item-name">
                                <?php echo htmlspecialchars($item['name']); ?>
                            </span>
                            <?php if ($item['type'] === 'anchor'): ?>
                                <span class="anchor-badge">⚓ 錨點</span>
                            <?php endif; ?>
                        </div>
                        <div style="text-align: right;">
                            <div class="item-time">
                                <?php echo $item['startTime']; ?> -
                                <?php echo $item['endTime']; ?>
                            </div>
                            <div class="item-duration">
                                <?php echo $item['duration'] ?? 0; ?> 分鐘
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($item['tags'])): ?>
                        <div class="item-tags">
                            <?php foreach ($item['tags'] as $tag): ?>
                                <span class="item-tag"
                                    style="background: <?php echo htmlspecialchars($tag['color']); ?>30; color: <?php echo htmlspecialchars($tag['color']); ?>;">
                                    <?php echo htmlspecialchars($tag['name']); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($item['note'])): ?>
                        <div class="item-note">📝
                            <?php echo nl2br(htmlspecialchars($item['note'])); ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($item['link'])): ?>
                        <div style="margin-top:8px;"><a href="<?php echo htmlspecialchars($item['link']); ?>" target="_blank"
                                style="color:#93c5fd;font-size:13px;">🔗 連結</a></div>
                    <?php endif; ?>

                    <?php if (!empty($item['image'])): ?>
                        <img class="item-image" src="<?php echo htmlspecialchars($item['image']); ?>" alt="項目圖片"
                            onclick="openLightbox(this.src)">
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if (!empty($timelineItems)): ?>
            <!-- 時間圖表（項目列表後方，可收摺）-->
            <div style="margin-top:8px;">
                <button onclick="toggleTimeline()" id="timelineToggle"
                    style="display:flex;align-items:center;gap:8px;width:100%;background:none;border:none;cursor:pointer;color:#9ca3af;font-size:13px;font-weight:500;padding:0 0 10px 0;">
                    <svg width="14" height="14" fill="none" stroke="#06b6d4" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                    </svg>
                    時間圖表
                    <svg id="timelineArrow" width="12" height="12" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="margin-left:auto;transition:transform 0.2s;">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
                <div id="timelineBody" class="timeline-section">
                    <div class="timeline-summary">
                        <span style="color:#9ca3af;">開始 <strong style="color:#fff;"><?php echo $timelineItems[0]['startTime']; ?></strong></span>
                        <span style="color:#9ca3af;">結束 <strong style="color:#fff;"><?php echo end($timelineItems)['endTime']; ?></strong></span>
                        <?php foreach ($timelineItems as $ti): if ($ti['type'] === 'anchor'): ?>
                            <span style="color:#f59e0b;">⚓ <?php echo htmlspecialchars($ti['name']); ?> <strong><?php echo $ti['startTime']; ?>-<?php echo $ti['endTime']; ?></strong></span>
                        <?php endif; endforeach; ?>
                    </div>
                    <div style="overflow-x:auto;">
                        <div style="position:relative;min-width:<?php echo max(count($timelineItems) * 140, 700); ?>px;height:300px;">
                            <div style="position:absolute;left:0;right:0;height:2px;background:#374151;top:50%;z-index:0;"></div>
                            <?php foreach ($timelineItems as $idx => $ti):
                                $left = ($totalSpan > 0) ? (($ti['startMin'] - $minStart) / $totalSpan * 100) : 0;
                                $width = ($totalSpan > 0) ? max(($ti['endMin'] - $ti['startMin']) / $totalSpan * 100, 1.5) : 1.5;
                                $topBar = ($idx % 2 === 0) ? 'calc(50% - 18px)' : 'calc(50% + 12px)'; ?>
                                <div style="position:absolute;height:7px;left:<?php echo $left; ?>%;width:<?php echo $width; ?>%;background:<?php echo $ti['color']; ?>bb;top:<?php echo $topBar; ?>;border-radius:4px;z-index:1;"></div>
                            <?php endforeach; ?>
                            <?php $total2 = count($timelineItems);
                            foreach ($timelineItems as $idx => $ti):
                                $posLeft = ($total2 > 0) ? (($idx + 0.5) / $total2 * 100) : 50;
                                $isEven = ($idx % 2 === 0); ?>
                                <div style="position:absolute;left:<?php echo $posLeft; ?>%;top:50%;transform:translateX(-50%);z-index:3;">
                                    <div style="position:absolute;width:10px;height:10px;left:-5px;top:-5px;border-radius:3px;background:<?php echo $ti['color']; ?>;box-shadow:0 0 0 3px <?php echo $ti['color']; ?>35;"></div>
                                    <div style="position:absolute;left:-26px;width:52px;text-align:center;font-family:monospace;font-size:9px;color:#6b7280;white-space:nowrap;top:<?php echo $isEven ? '30px' : '-38px'; ?>;z-index:4;"><?php echo $ti['startTime']; ?></div>
                                    <?php if ($isEven): ?>
                                        <div style="position:absolute;bottom:26px;left:-4px;display:flex;flex-direction:column-reverse;align-items:flex-start;">
                                            <div style="width:2px;height:60px;background:<?php echo $ti['color']; ?>55;"></div>
                                            <div style="border-left:3px solid <?php echo $ti['color']; ?>;padding-left:8px;padding-bottom:8px;max-width:110px;">
                                                <div style="font-size:11px;font-weight:600;color:#f3f4f6;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:104px;margin-bottom:3px;"><?php echo htmlspecialchars($ti['name']); ?></div>
                                                <div style="font-size:10px;white-space:nowrap;color:<?php echo $ti['color']; ?>;"><?php echo $ti['startTime']; ?>-<?php echo $ti['endTime']; ?></div>
                                                <div style="font-size:10px;color:#6b7280;margin-top:2px;"><?php echo $ti['duration']; ?>分</div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div style="position:absolute;top:26px;left:-4px;display:flex;flex-direction:column;align-items:flex-start;">
                                            <div style="width:2px;height:60px;background:<?php echo $ti['color']; ?>55;"></div>
                                            <div style="border-left:3px solid <?php echo $ti['color']; ?>;padding-left:8px;padding-top:8px;max-width:110px;">
                                                <div style="font-size:11px;font-weight:600;color:#f3f4f6;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:104px;margin-bottom:3px;"><?php echo htmlspecialchars($ti['name']); ?></div>
                                                <div style="font-size:10px;white-space:nowrap;color:<?php echo $ti['color']; ?>;"><?php echo $ti['startTime']; ?>-<?php echo $ti['endTime']; ?></div>
                                                <div style="font-size:10px;color:#6b7280;margin-top:2px;"><?php echo $ti['duration']; ?>分</div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="footer">
            <p>由 Matterundown 建立</p>
        </div>
    </div>

    <!-- lightbox DOM -->
    <div id="lightbox" onclick="closeLightbox()">
        <span id="lightbox-close" onclick="closeLightbox()">✕</span>
        <img id="lightbox-img" src="" alt="">
    </div>

    <script>
        // 複製連結
        function copyLink() {
            const url = window.location.href;
            navigator.clipboard.writeText(url).then(() => {
                const btn = document.getElementById('copyBtn');
                btn.textContent = '✓ 已複製';
                btn.classList.add('copied');
                setTimeout(() => {
                    btn.textContent = '複製連結';
                    btn.classList.remove('copied');
                }, 2000);
            }).catch(() => {
                prompt('請複製以下連結：', url);
            });
        }

        // Lightbox
        function openLightbox(src) {
            document.getElementById('lightbox-img').src = src;
            document.getElementById('lightbox').classList.add('active');
        }
        function closeLightbox() {
            document.getElementById('lightbox').classList.remove('active');
            document.getElementById('lightbox-img').src = '';
        }
        document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLightbox(); });

        // 快速瀏覽收摺
        function toggleQuickBrowse() {
            const table = document.getElementById('quickBrowseTable');
            const arrow = document.getElementById('quickBrowseArrow');
            const isHidden = table.style.display === 'none';
            table.style.display = isHidden ? '' : 'none';
            arrow.style.transform = isHidden ? '' : 'rotate(-90deg)';
        }

        // Checkbox 完成狀態
        function toggleDone(idx) {
            const row = document.getElementById('qt-row-' + idx);
            const name = document.getElementById('qt-name-' + idx);
            const cb = document.getElementById('cb-' + idx);
            if (cb.checked) {
                row.style.opacity = '0.35';
                name.style.textDecoration = 'line-through';
                name.style.color = '#6b7280';
            } else {
                row.style.opacity = '';
                name.style.textDecoration = '';
                name.style.color = '';
            }
        }

        // 時間圖表收摺
        function toggleTimeline() {
            const body = document.getElementById('timelineBody');
            const arrow = document.getElementById('timelineArrow');
            const isHidden = body.style.display === 'none';
            body.style.display = isHidden ? '' : 'none';
            arrow.style.transform = isHidden ? '' : 'rotate(-90deg)';
        }

        // 頁面載入：初始化已勾選的 checkbox 對應 UI
        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('input[type="checkbox"][id^="cb-"]').forEach(cb => {
                if (cb.checked) {
                    const idx = cb.id.replace('cb-', '');
                    toggleDone(parseInt(idx));
                }
            });
        });

    </script>
</body>

</html>