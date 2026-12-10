<?php
$isAvailable = !empty($isAvailable);
$scopeType = ($scopeType ?? 'event') === 'day' ? 'day' : 'event';
$ownerName = (string)($ownerName ?? 'Personal Calendar');
$ownerInitial = mb_strtoupper(mb_substr($ownerName, 0, 1, 'UTF-8'));
$shareDate = (string)($shareDate ?? '');
$events = $events ?? [];

$weekdayVi = [
    'Mon' => 'Thứ Hai',
    'Tue' => 'Thứ Ba',
    'Wed' => 'Thứ Tư',
    'Thu' => 'Thứ Năm',
    'Fri' => 'Thứ Sáu',
    'Sat' => 'Thứ Bảy',
    'Sun' => 'Chủ Nhật',
];

$formatDateVi = function (string $dateYmd) use ($weekdayVi): string {
    $ts = strtotime($dateYmd);
    if (!$ts) {
        return $dateYmd;
    }
    $wd = $weekdayVi[date('D', $ts)] ?? '';
    return ($wd !== '' ? $wd . ', ' : '') . date('d/m/Y', $ts);
};

$repeatLabels = [
    'daily'   => 'Lặp lại hằng ngày',
    'weekly'  => 'Lặp lại hằng tuần',
    'monthly' => 'Lặp lại hằng tháng',
];

$cssStyleVer = @file_exists('public/assets/css/style.css') ? filemtime('public/assets/css/style.css') : time();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $isAvailable ? ($scopeType === 'day' ? 'Lịch ngày ' . htmlspecialchars(date('d/m/Y', strtotime($shareDate))) : htmlspecialchars((string)($events[0]['title'] ?? 'Sự kiện được chia sẻ'))) : 'Đường dẫn chia sẻ không còn khả dụng' ?> | Personal Calendar</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="public/assets/css/style.css?v=<?= $cssStyleVer ?>" rel="stylesheet">
    <script>
        if (localStorage.getItem('personalCalendarTheme') === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>
</head>
<body class="public-body">
<script>
    if (document.documentElement.classList.contains('dark')) {
        document.body.classList.add('dark');
    }
</script>

<div class="public-shell">
    <header class="public-topbar">
        <a class="brand mb-0" href="index.php?page=login">
            <span class="brand-icon"><i class="fa-solid fa-calendar-check"></i></span>
            <span>Personal <b>Calendar</b></span>
        </a>
        <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
            <span class="public-readonly-badge">
                <i class="fa-solid fa-eye"></i><span>Chỉ xem (Read-only)</span>
            </span>
            <button type="button" class="icon-btn theme-toggle" id="publicScopeThemeToggle" title="Đổi giao diện Sáng / Tối">
                <i class="fa-regular fa-moon"></i>
            </button>
            <a href="index.php?page=login" class="btn btn-sm btn-light">
                <i class="fa-solid fa-right-to-bracket me-1"></i>Đăng nhập
            </a>
        </div>
    </header>

    <main class="public-main">
        <?php if (!$isAvailable): ?>
            <div class="panel public-error-card">
                <div class="empty-icon"><i class="fa-solid fa-link-slash"></i></div>
                <h1>Đường dẫn chia sẻ không còn khả dụng</h1>
                <p>Liên kết này không hợp lệ, đã bị chủ sở hữu thu hồi hoặc sự kiện được chia sẻ đã bị xóa.</p>
                <a href="index.php?page=login" class="btn btn-primary-soft mt-2">
                    <i class="fa-solid fa-arrow-left me-2"></i>Quay về trang đăng nhập
                </a>
            </div>
        <?php elseif ($scopeType === 'event'):
            $ev = $events[0];
            $catColor = !empty($ev['category_color']) ? (string)$ev['category_color'] : '#c2410c';
            $catName = !empty($ev['category_name']) ? (string)$ev['category_name'] : 'Lịch trình';
            $catIcon = !empty($ev['category_icon']) ? (string)$ev['category_icon'] : 'fa-calendar-day';
            $startTs = strtotime((string)$ev['start_time']);
            $endTs = strtotime((string)$ev['end_time']);
            $sameDay = date('Y-m-d', $startTs) === date('Y-m-d', $endTs);
            $isFullDay = date('H:i', $startTs) === '00:00' && date('H:i', $endTs) === '23:59';
            $dateText = $sameDay
                ? $formatDateVi(date('Y-m-d', $startTs))
                : ($formatDateVi(date('Y-m-d', $startTs)) . ' – ' . $formatDateVi(date('Y-m-d', $endTs)));
            $timeText = $isFullDay
                ? 'Cả ngày'
                : (date('H:i', $startTs) . ' – ' . date('H:i', $endTs));
            $repType = (string)($ev['repeat_type'] ?? 'none');
        ?>
            <div class="scope-share-container">
                <section class="panel public-owner-bar mb-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="avatar public-owner-avatar"><?= htmlspecialchars($ownerInitial) ?></div>
                        <div>
                            <div class="eyebrow"><span class="eyebrow-dot"></span>Sự kiện được chia sẻ</div>
                            <div class="text-muted" style="font-size: 13px;">Chia sẻ bởi <strong><?= htmlspecialchars($ownerName) ?></strong></div>
                        </div>
                    </div>
                    <span class="select-chip">
                        <i class="fa-solid fa-lock me-1"></i>Chỉ hiển thị sự kiện này
                    </span>
                </section>

                <article class="panel scope-event-card">
                    <div class="scope-event-accent" style="background: <?= htmlspecialchars($catColor) ?>;"></div>
                    <div class="scope-event-body">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <span class="badge rounded-pill px-3 py-2 fw-semibold"
                                  style="background: <?= htmlspecialchars($catColor) ?>20; color: <?= htmlspecialchars($catColor) ?>; border: 1px solid <?= htmlspecialchars($catColor) ?>40; font-size: 12px;">
                                <i class="fa-solid <?= htmlspecialchars($catIcon) ?> me-1"></i><?= htmlspecialchars($catName) ?>
                            </span>
                            <span class="select-chip"><i class="fa-solid fa-globe me-1"></i>Asia/Ho_Chi_Minh</span>
                        </div>

                        <h1 class="scope-event-title"><?= htmlspecialchars((string)$ev['title']) ?></h1>

                        <div class="scope-meta-grid mt-3">
                            <div class="scope-meta-item">
                                <span class="scope-meta-icon"><i class="fa-regular fa-calendar"></i></span>
                                <div>
                                    <small>Ngày diễn ra</small>
                                    <strong><?= htmlspecialchars($dateText) ?></strong>
                                </div>
                            </div>
                            <div class="scope-meta-item">
                                <span class="scope-meta-icon"><i class="fa-regular fa-clock"></i></span>
                                <div>
                                    <small>Thời gian</small>
                                    <strong style="font-family: var(--font-mono);"><?= htmlspecialchars($timeText) ?></strong>
                                </div>
                            </div>
                            <?php if (!empty($ev['location'])): ?>
                            <div class="scope-meta-item">
                                <span class="scope-meta-icon text-danger"><i class="fa-solid fa-location-dot"></i></span>
                                <div>
                                    <small>Địa điểm</small>
                                    <strong><?= htmlspecialchars((string)$ev['location']) ?></strong>
                                </div>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($repeatLabels[$repType])): ?>
                            <div class="scope-meta-item">
                                <span class="scope-meta-icon"><i class="fa-solid fa-repeat"></i></span>
                                <div>
                                    <small>Chu kỳ</small>
                                    <strong><?= htmlspecialchars($repeatLabels[$repType]) ?></strong>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($ev['description'])): ?>
                        <div class="scope-desc-box mt-4">
                            <div class="scope-desc-label">Ghi chú chi tiết</div>
                            <div class="scope-desc-content"><?= htmlspecialchars((string)$ev['description']) ?></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </article>
            </div>
        <?php else: ?>
            <div class="scope-share-container">
                <section class="panel public-owner-bar mb-3">
                    <div class="d-flex align-items-center gap-3">
                        <div class="avatar public-owner-avatar"><?= htmlspecialchars($ownerInitial) ?></div>
                        <div>
                            <div class="eyebrow"><span class="eyebrow-dot"></span>Lịch trình trong ngày</div>
                            <h1 class="public-owner-title"><?= htmlspecialchars($formatDateVi($shareDate)) ?></h1>
                            <div class="text-muted mt-1" style="font-size: 12px;">
                                Chia sẻ bởi <strong><?= htmlspecialchars($ownerName) ?></strong>
                            </div>
                        </div>
                    </div>
                    <div class="public-owner-meta">
                        <span class="select-chip">
                            <i class="fa-solid fa-calendar-day me-1"></i><?= count($events) ?> sự kiện
                        </span>
                        <span class="select-chip">
                            <i class="fa-solid fa-lock me-1"></i>Chỉ xem ngày này
                        </span>
                    </div>
                </section>

                <?php if (empty($events)): ?>
                    <div class="panel empty-calendar" style="min-height: 15rem;">
                        <div class="empty-icon"><i class="fa-regular fa-calendar-check"></i></div>
                        <h2>Không có sự kiện nào trong ngày này</h2>
                        <p>Chủ sở hữu hiện chưa có lịch trình nào được lên kế hoạch vào ngày <?= htmlspecialchars(date('d/m/Y', strtotime($shareDate))) ?>.</p>
                    </div>
                <?php else: ?>
                    <div class="scope-day-list">
                        <?php foreach ($events as $ev):
                            $catColor = !empty($ev['category_color']) ? (string)$ev['category_color'] : '#c2410c';
                            $catName = !empty($ev['category_name']) ? (string)$ev['category_name'] : 'Lịch trình';
                            $catIcon = !empty($ev['category_icon']) ? (string)$ev['category_icon'] : 'fa-calendar-day';
                            $startTs = strtotime((string)$ev['start_time']);
                            $endTs = strtotime((string)$ev['end_time']);
                            $isFullDay = date('H:i', $startTs) === '00:00' && date('H:i', $endTs) === '23:59';
                            $isMultiday = date('Y-m-d', $startTs) !== date('Y-m-d', $endTs);
                            $timeLabel = ($isFullDay || $isMultiday)
                                ? ($isMultiday ? (date('d/m', $startTs) . ' – ' . date('d/m', $endTs)) : 'Cả ngày')
                                : (date('H:i', $startTs) . ' – ' . date('H:i', $endTs));
                        ?>
                        <article class="panel scope-day-item">
                            <div class="scope-day-bar" style="background: <?= htmlspecialchars($catColor) ?>;"></div>
                            <div class="scope-day-time">
                                <span style="font-family: var(--font-mono);"><?= htmlspecialchars($timeLabel) ?></span>
                            </div>
                            <div class="scope-day-content">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                    <h2 class="scope-day-item-title"><?= htmlspecialchars((string)$ev['title']) ?></h2>
                                    <span class="badge rounded-pill px-2 py-1"
                                          style="background: <?= htmlspecialchars($catColor) ?>18; color: <?= htmlspecialchars($catColor) ?>; border: 1px solid <?= htmlspecialchars($catColor) ?>35; font-size: 11px;">
                                        <i class="fa-solid <?= htmlspecialchars($catIcon) ?> me-1"></i><?= htmlspecialchars($catName) ?>
                                    </span>
                                </div>
                                <?php if (!empty($ev['location'])): ?>
                                    <div class="text-muted mb-1" style="font-size: 12px;">
                                        <i class="fa-solid fa-location-dot text-danger me-1"></i><?= htmlspecialchars((string)$ev['location']) ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($ev['description'])): ?>
                                    <p class="text-muted mb-0" style="font-size: 12px; white-space: pre-wrap;"><?= htmlspecialchars((string)$ev['description']) ?></p>
                                <?php endif; ?>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const themeBtn = document.getElementById('publicScopeThemeToggle');
    const syncIcon = () => {
        if (!themeBtn) return;
        themeBtn.innerHTML = document.body.classList.contains('dark')
            ? '<i class="fa-regular fa-sun"></i>'
            : '<i class="fa-regular fa-moon"></i>';
    };
    syncIcon();
    themeBtn?.addEventListener('click', () => {
        document.body.classList.toggle('dark');
        document.documentElement.classList.toggle('dark', document.body.classList.contains('dark'));
        localStorage.setItem('personalCalendarTheme', document.body.classList.contains('dark') ? 'dark' : 'light');
        syncIcon();
    });
});
</script>
</body>
</html>
