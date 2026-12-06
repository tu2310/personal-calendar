<?php
$users = $data['users'] ?? [];
$stats = $data['stats'] ?? [];
$filters = $data['filters'] ?? ['q' => '', 'role' => 'all', 'status' => 'all'];
$currentAdminId = (int)($data['current_admin_id'] ?? Auth::id());
$csrfToken = $data['csrf_token'] ?? Auth::csrfToken();
?>
<section class="welcome-row">
    <div>
        <div class="eyebrow"><span class="eyebrow-dot"></span> Quản trị viên</div>
        <h1>Quản lý người dùng</h1>
        <p class="page-subtitle">Theo dõi tài khoản thành viên, phân quyền Admin/User và kiểm soát trạng thái truy cập</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?page=admin-overview" class="btn btn-light">
            <i class="fa-solid fa-chart-column me-1"></i>Thống kê hệ thống
        </a>
    </div>
</section>

<input type="hidden" id="adminCsrfToken" value="<?= htmlspecialchars($csrfToken) ?>">

<!-- Thanh tóm tắt số liệu -->
<div class="panel admin-summary-bar mb-3">
    <div class="admin-summary-metrics">
        <span>Tổng tài khoản: <strong id="adminStatTotal"><?= (int)($stats['total_users'] ?? 0) ?></strong></span>
        <span>Đang hoạt động: <strong class="text-success" id="adminStatActive"><?= (int)($stats['active_users'] ?? 0) ?></strong></span>
        <span>Quản trị viên: <strong style="color: var(--primary);" id="adminStatAdmins"><?= (int)($stats['admin_users'] ?? 0) ?></strong></span>
        <span>Mới (7 ngày): <strong><?= (int)($stats['new_users_7d'] ?? 0) ?></strong></span>
    </div>
    <span class="admin-pill-badge <?= ((int)($stats['banned_users'] ?? 0) > 0) ? 'is-danger' : 'is-neutral' ?>">
        <span class="admin-pill-dot"></span>
        <span id="adminStatBanned"><?= (int)($stats['banned_users'] ?? 0) ?></span> tài khoản bị khóa
    </span>
</div>

<!-- Bộ lọc tìm kiếm -->
<form method="GET" action="index.php" class="panel p-3 mb-3 admin-filter-bar" id="adminUserFilterForm">
    <input type="hidden" name="page" value="admin-users">
    <div class="row g-2 align-items-center">
        <div class="col-12 col-md-5">
            <div class="input-group input-group-sm">
                <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                <input type="text" class="form-control" name="q" id="adminSearchInput"
                       value="<?= htmlspecialchars($filters['q'] ?? '') ?>"
                       placeholder="Tìm theo tên hoặc email...">
            </div>
        </div>
        <div class="col-6 col-md-3">
            <select class="form-select form-select-sm" name="role" id="adminRoleFilter">
                <option value="all" <?= ($filters['role'] ?? 'all') === 'all' ? 'selected' : '' ?>>Tất cả vai trò</option>
                <option value="admin" <?= ($filters['role'] ?? '') === 'admin' ? 'selected' : '' ?>>Admin</option>
                <option value="user" <?= ($filters['role'] ?? '') === 'user' ? 'selected' : '' ?>>User</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <select class="form-select form-select-sm" name="status" id="adminStatusFilter">
                <option value="all" <?= ($filters['status'] ?? 'all') === 'all' ? 'selected' : '' ?>>Tất cả trạng thái</option>
                <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Hoạt động</option>
                <option value="banned" <?= ($filters['status'] ?? '') === 'banned' ? 'selected' : '' ?>>Đã khóa</option>
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-primary-soft flex-grow-1">Lọc</button>
            <?php if (($filters['q'] ?? '') !== '' || ($filters['role'] ?? 'all') !== 'all' || ($filters['status'] ?? 'all') !== 'all'): ?>
                <a href="index.php?page=admin-users" class="btn btn-sm btn-light" title="Xóa bộ lọc"><i class="fa-solid fa-rotate-left"></i></a>
            <?php endif; ?>
        </div>
    </div>
</form>

<!-- Bảng danh sách người dùng -->
<div class="panel p-0 overflow-hidden">
    <?php if (empty($users)): ?>
        <div class="empty-calendar" style="min-height: 15rem;">
            <div class="empty-icon"><i class="fa-solid fa-users-slash"></i></div>
            <h2>Không tìm thấy người dùng</h2>
            <p>Không có tài khoản nào khớp với điều kiện tìm kiếm hoặc bộ lọc hiện tại.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0 admin-table">
                <thead>
                    <tr>
                        <th>Thành viên</th>
                        <th>Vai trò</th>
                        <th>Dữ liệu</th>
                        <th>Trạng thái</th>
                        <th>Ngày tham gia</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u):
                        $uid = (int)$u['id'];
                        $isSelf = $uid === $currentAdminId;
                        $uRole = ($u['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
                        $uStatus = ($u['status'] ?? 'active') === 'banned' ? 'banned' : 'active';
                        $uInitial = mb_strtoupper(mb_substr($u['name'] ?? 'U', 0, 1, 'UTF-8'));
                    ?>
                    <tr data-user-id="<?= $uid ?>">
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="admin-user-avatar"><?= htmlspecialchars($uInitial) ?></div>
                                <div style="min-width: 0;">
                                    <div class="fw-semibold text-truncate"><?= htmlspecialchars($u['name']) ?></div>
                                    <small class="text-muted text-truncate d-block"><?= htmlspecialchars($u['email']) ?></small>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="admin-role-badge <?= $uRole === 'admin' ? 'is-admin' : 'is-user' ?>" id="roleBadge-<?= $uid ?>">
                                <?= $uRole === 'admin' ? 'Admin' : 'User' ?>
                            </span>
                        </td>
                        <td>
                            <small class="text-muted">
                                <strong><?= (int)$u['events_count'] ?></strong> lịch · <strong><?= (int)$u['tasks_count'] ?></strong> việc
                            </small>
                        </td>
                        <td>
                            <span class="admin-status-badge <?= $uStatus === 'active' ? 'is-active' : 'is-banned' ?>" id="statusBadge-<?= $uid ?>">
                                <?= $uStatus === 'active' ? 'Hoạt động' : 'Đã khóa' ?>
                            </span>
                        </td>
                        <td>
                            <small class="text-muted"><?= !empty($u['created_at']) ? date('d/m/Y', strtotime($u['created_at'])) : '—' ?></small>
                        </td>
                        <td class="text-end">
                            <?php if ($isSelf): ?>
                                <span class="badge bg-secondary-subtle text-secondary">Tài khoản hiện tại</span>
                            <?php else: ?>
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <button type="button" class="btn btn-sm btn-light btn-admin-role"
                                            data-id="<?= $uid ?>"
                                            data-name="<?= htmlspecialchars($u['name']) ?>"
                                            data-role="<?= $uRole ?>"
                                            title="Đổi vai trò">
                                        <i class="fa-solid fa-user-shield me-1"></i><?= $uRole === 'admin' ? 'Hạ User' : 'Lên Admin' ?>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light btn-admin-status <?= $uStatus === 'active' ? 'text-danger' : 'text-success' ?>"
                                            data-id="<?= $uid ?>"
                                            data-name="<?= htmlspecialchars($u['name']) ?>"
                                            data-status="<?= $uStatus ?>"
                                            title="<?= $uStatus === 'active' ? 'Khóa tài khoản' : 'Mở khóa tài khoản' ?>">
                                        <i class="fa-solid <?= $uStatus === 'active' ? 'fa-lock' : 'fa-lock-open' ?> me-1"></i><?= $uStatus === 'active' ? 'Khóa' : 'Mở khóa' ?>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light btn-admin-reset-pwd"
                                            data-id="<?= $uid ?>"
                                            data-name="<?= htmlspecialchars($u['name']) ?>"
                                            title="Đặt lại mật khẩu">
                                        <i class="fa-solid fa-key"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light text-danger btn-admin-delete-user"
                                            data-id="<?= $uid ?>"
                                            data-name="<?= htmlspecialchars($u['name']) ?>"
                                            title="Xóa tài khoản">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Modal Đặt lại mật khẩu cho người dùng -->
<div class="modal fade" id="adminResetPwdModal" tabindex="-1" aria-labelledby="adminResetPwdLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="adminResetPwdLabel">
                    <i class="fa-solid fa-key me-2 text-primary"></i>Đặt lại mật khẩu
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <form id="adminResetPwdForm">
                <div class="modal-body p-4">
                    <input type="hidden" id="resetPwdUserId" value="">
                    <p class="text-muted mb-3" style="font-size: 12px;">
                        Đặt mật khẩu mới cho tài khoản <strong id="resetPwdUserName"></strong>:
                    </p>
                    <div class="mb-2">
                        <label for="resetPwdInput" class="form-label fw-bold">Mật khẩu mới <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="resetPwdInput" minlength="6" maxlength="128" required placeholder="Tối thiểu 6 ký tự">
                    </div>
                </div>
                <div class="modal-footer p-3">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-primary-soft btn-sm" id="btnAdminSaveResetPwd">
                        <i class="fa-solid fa-check me-1"></i>Xác nhận đổi mật khẩu
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
