<?php
$userStats = $data['user_stats'] ?? [];
$trend = $data['trend'] ?? [];
$topUsers = $data['top_users'] ?? [];

$trendLabels = array_map(fn($t) => $t['label'] . ' (' . $t['date'] . ')', $trend);
$trendEvents = array_map(fn($t) => (int)$t['events'], $trend);
$trendTasks = array_map(fn($t) => (int)$t['tasks'], $trend);
?>
<section class="welcome-row">
    <div>
        <div class="eyebrow"><span class="eyebrow-dot"></span> Báo cáo toàn hệ thống</div>
        <h1>Thống kê hệ thống</h1>
        <p class="page-subtitle">Tổng quan thành viên, khối lượng lịch trình và mức độ hoàn thành trên toàn nền tảng</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?page=admin-users" class="btn btn-primary-soft">
            <i class="fa-solid fa-users me-1"></i>Quản lý người dùng
        </a>
    </div>
</section>

<section class="stats-grid">
    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-icon blue"><i class="fa-solid fa-users"></i></span>
        </div>
        <div class="stat-value"><?= str_pad((string)($userStats['total_users'] ?? 0), 2, '0', STR_PAD_LEFT) ?></div>
        <div class="stat-label">Tổng tài khoản</div>
        <div class="stat-change blue">
            <i class="fa-solid fa-user-plus"></i> +<?= (int)($userStats['new_users_7d'] ?? 0) ?> mới trong 7 ngày
        </div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-icon purple"><i class="fa-solid fa-calendar-days"></i></span>
        </div>
        <div class="stat-value"><?= str_pad((string)($data['total_items'] ?? 0), 2, '0', STR_PAD_LEFT) ?></div>
        <div class="stat-label">Tổng lịch &amp; công việc</div>
        <div class="stat-change purple">
            <i class="fa-solid fa-layer-group"></i> <?= (int)($data['total_events'] ?? 0) ?> lịch · <?= (int)($data['total_tasks'] ?? 0) ?> việc
        </div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-icon green"><i class="fa-solid fa-circle-check"></i></span>
        </div>
        <div class="stat-value"><?= (float)($data['completion_rate'] ?? 0) ?>%</div>
        <div class="stat-label">Tỷ lệ hoàn thành</div>
        <div class="stat-change green">
            <i class="fa-solid fa-check"></i> <?= (int)($data['completed_items'] ?? 0) ?> mục đã hoàn tất
        </div>
    </article>

    <article class="stat-card">
        <div class="stat-top">
            <span class="stat-icon orange"><i class="fa-solid fa-triangle-exclamation"></i></span>
        </div>
        <div class="stat-value"><?= str_pad((string)($data['overdue_items'] ?? 0), 2, '0', STR_PAD_LEFT) ?></div>
        <div class="stat-label">Mục quá hạn</div>
        <div class="stat-change orange">
            <i class="fa-solid fa-lock"></i> <?= (int)($userStats['banned_users'] ?? 0) ?> tài khoản đang khóa
        </div>
    </article>
</section>

<section class="dashboard-grid">
    <article class="panel chart-panel">
        <div class="panel-heading">
            <div>
                <h2>Hoạt động tạo mới 7 ngày gần nhất</h2>
                <p>Số lượng lịch trình và công việc được tạo trên toàn hệ thống</p>
            </div>
            <span class="select-chip">7 ngày qua</span>
        </div>
        <div class="chart-wrap" style="height: 220px;">
            <canvas id="adminTrendChart"
                    data-labels='<?= htmlspecialchars(json_encode($trendLabels, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
                    data-events='<?= htmlspecialchars(json_encode($trendEvents), ENT_QUOTES, 'UTF-8') ?>'
                    data-tasks='<?= htmlspecialchars(json_encode($trendTasks), ENT_QUOTES, 'UTF-8') ?>'></canvas>
        </div>
        <div class="chart-legend">
            <span><i class="legend-dot completed"></i> Lịch trình</span>
            <span><i class="legend-dot pending"></i> Công việc</span>
        </div>
    </article>

    <article class="panel">
        <div class="panel-heading">
            <div>
                <h2>Thành viên tích cực nhất</h2>
                <p>Xếp hạng theo tổng số lịch trình và công việc đang quản lý</p>
            </div>
            <a href="index.php?page=admin-users" class="text-link">Xem tất cả <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="d-flex flex-column gap-2">
            <?php if (empty($topUsers)): ?>
                <div class="text-center py-4 text-muted">Chưa có dữ liệu thành viên.</div>
            <?php else: ?>
                <?php foreach ($topUsers as $idx => $tu):
                    $totalUserItems = (int)$tu['events_count'] + (int)$tu['tasks_count'];
                ?>
                <div class="admin-top-user-row">
                    <div class="d-flex align-items-center gap-2" style="min-width: 0;">
                        <span class="admin-rank-badge"><?= $idx + 1 ?></span>
                        <div style="min-width: 0;">
                            <div class="fw-semibold text-truncate" style="font-size: 13px;">
                                <?= htmlspecialchars($tu['name']) ?>
                                <?php if (($tu['role'] ?? 'user') === 'admin'): ?>
                                    <span class="admin-role-badge is-admin ms-1">Admin</span>
                                <?php endif; ?>
                            </div>
                            <small class="text-muted text-truncate d-block"><?= htmlspecialchars($tu['email']) ?></small>
                        </div>
                    </div>
                    <div class="text-end shrink-0">
                        <strong style="color: var(--primary); font-size: 13px;"><?= $totalUserItems ?> mục</strong>
                        <small class="d-block text-muted" style="font-size: 11px;">
                            <?= (int)$tu['events_count'] ?> lịch · <?= (int)$tu['tasks_count'] ?> việc
                        </small>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </article>
</section>
