<?php
$summary = $data['summary'] ?? [
    'cycles'        => (int)($data['pomoCycles'] ?? 0),
    'total_minutes' => 0,
    'all_sessions'  => 0,
    'goal'          => 4,
    'percent'       => 0,
];
$allTime = $data['allTime'] ?? ['cycles' => 0, 'total_minutes' => 0];
$sessions = $data['sessions'] ?? [];
$cycles = (int)($summary['cycles'] ?? 0);
$todayMinutes = (int)($summary['total_minutes'] ?? 0);
$goal = max(1, (int)($summary['goal'] ?? 4));
$percent = min(100, (int)($summary['percent'] ?? round(($cycles / $goal) * 100)));
$csrfToken = $data['csrf_token'] ?? Auth::csrfToken();

$modeLabels = [
    'focus'       => 'Tập trung',
    'work'        => 'Tập trung',
    'short_break' => 'Nghỉ ngắn',
    'long_break'  => 'Nghỉ dài',
];
?>
<section class="welcome-row">
    <div>
        <div class="eyebrow"><span class="eyebrow-dot"></span>Tập trung</div>
        <h1>Đồng hồ Pomodoro</h1>
        <p class="page-subtitle">Chu kỳ 25 phút tập trung và 5 phút nghỉ ngắn, tự động lưu lịch sử vào MySQL</p>
    </div>
</section>

<input type="hidden" id="pomodoroCsrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

<div class="pomodoro-layout">
    <div class="panel pomodoro-panel">
        <div class="pomodoro-mode">
            <button type="button" class="mode-btn active" data-minutes="25" data-mode="focus">Tập trung (25p)</button>
            <button type="button" class="mode-btn" data-minutes="5" data-mode="short_break">Nghỉ ngắn (5p)</button>
            <button type="button" class="mode-btn" data-minutes="15" data-mode="long_break">Nghỉ dài (15p)</button>
        </div>

        <div class="timer-ring">
            <div>
                <strong id="timerDisplay">25:00</strong>
                <span id="timerCaption">Sẵn sàng bắt đầu</span>
            </div>
        </div>

        <div class="timer-actions">
            <button type="button" class="btn btn-primary-soft" id="timerStart">
                <i class="fa-solid fa-play me-2"></i>Bắt đầu
            </button>
            <button type="button" class="btn btn-light" id="timerReset">
                <i class="fa-solid fa-rotate-left me-2"></i>Đặt lại
            </button>
        </div>
        <p class="timer-hint">Khi đồng hồ chạy hết giờ, phiên làm việc hoặc nghỉ ngơi sẽ tự động lưu vào cơ sở dữ liệu.</p>
    </div>

    <div class="panel pomodoro-side">
        <div class="pomo-side-top">
            <span class="stat-icon"><i class="fa-solid fa-trophy"></i></span>
            <span class="pomo-sync-badge"><i class="fa-solid fa-database"></i> Đồng bộ MySQL</span>
        </div>
        <h2 class="mt-3">Tiến độ hôm nay</h2>
        <div class="focus-number"><span id="pomoCycles"><?= $cycles ?></span> <small>/ <?= $goal ?> vòng</small></div>
        <div class="pomo-minutes-meta">
            <span><strong id="pomoTodayMinutes"><?= $todayMinutes ?></strong> phút tập trung hôm nay</span>
            <span id="pomoAllTimeText">Tổng tích lũy: <?= (int)($allTime['cycles'] ?? 0) ?> phiên (<?= (int)($allTime['total_minutes'] ?? 0) ?> phút)</span>
        </div>
        <p id="pomoSideText"><?= $cycles > 0 ? "Bạn đã hoàn thành {$cycles} phiên tập trung ({$todayMinutes} phút) hôm nay! Hãy tiếp tục duy trì nhịp độ hiệu quả." : "Hoàn thành phiên đầu tiên để bắt đầu chuỗi tập trung hiệu quả của bạn hôm nay." ?></p>
        <div class="progress">
            <div class="progress-bar" id="pomoProgressBar" style="width: <?= $percent ?>%"></div>
        </div>
    </div>
</div>

<section class="panel pomo-history-panel mt-4">
    <div class="panel-heading">
        <div>
            <h2>Lịch sử phiên Pomodoro</h2>
            <p>Dữ liệu đọc trực tiếp từ bảng <code>pomodoro_sessions</code> của tài khoản bạn</p>
        </div>
        <span class="select-chip">15 phiên gần nhất</span>
    </div>

    <div class="pomo-history-empty <?= empty($sessions) ? '' : 'd-none' ?>" id="pomoHistoryEmpty">
        <i class="fa-regular fa-clock"></i>
        <span>Chưa có phiên Pomodoro nào được ghi nhận. Hãy hoàn thành một phiên để bắt đầu lưu lịch sử!</span>
    </div>

    <div class="table-responsive <?= empty($sessions) ? 'd-none' : '' ?>" id="pomoHistoryTableWrap">
        <table class="table pomo-history-table align-middle mb-0">
            <thead>
                <tr>
                    <th>Phiên</th>
                    <th>Chế độ</th>
                    <th>Thời lượng</th>
                    <th>Hoàn thành lúc</th>
                    <th class="text-end">Thao tác</th>
                </tr>
            </thead>
            <tbody id="pomoHistoryTbody">
                <?php foreach ($sessions as $session):
                    $sid = (int)$session['id'];
                    $sMode = strtolower((string)($session['mode'] ?? 'focus'));
                    $isFocus = in_array($sMode, ['focus', 'work'], true);
                    $sLabel = $modeLabels[$sMode] ?? 'Tập trung';
                    $sTs = strtotime((string)$session['completed_at']);
                    $sFormatted = $sTs
                        ? (date('H:i', $sTs) . (date('Y-m-d', $sTs) === date('Y-m-d') ? ' · Hôm nay' : ' · ' . date('d/m/Y', $sTs)))
                        : (string)$session['completed_at'];
                ?>
                <tr data-id="<?= $sid ?>">
                    <td class="pomo-id-cell">#<?= $sid ?></td>
                    <td><span class="pomo-mode-pill <?= $isFocus ? 'is-focus' : 'is-break' ?>"><?= htmlspecialchars($sLabel) ?></span></td>
                    <td><strong><?= (int)$session['duration_minutes'] ?> phút</strong></td>
                    <td class="text-muted"><?= htmlspecialchars($sFormatted) ?></td>
                    <td class="text-end">
                        <button type="button" class="btn-pomo-del" data-id="<?= $sid ?>" title="Xóa bản ghi">
                            <i class="fa-regular fa-trash-can"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
