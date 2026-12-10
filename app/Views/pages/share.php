<?php
$publicShare = $data['publicShare'] ?? [
    'token'        => '',
    'is_enabled'   => true,
    'show_details' => true,
];
$shareUrl = (string)($data['shareUrl'] ?? '');
$csrfToken = (string)($data['csrf_token'] ?? Auth::csrfToken());
$isEnabled = !empty($publicShare['is_enabled']);
$showDetails = !empty($publicShare['show_details']);
$shares = $data['shares'] ?? [];
$smtpConfigured = !empty($data['smtpConfigured']);
$smtpHost = (string)($data['smtpHost'] ?? '');
?>
<section class="welcome-row">
    <div>
        <div class="eyebrow"><span class="eyebrow-dot"></span>Cộng tác</div>
        <h1>Chia sẻ lịch trình</h1>
        <p class="page-subtitle">Tạo liên kết xem lịch công khai không cần đăng nhập hoặc mời cộng tác viên qua email</p>
    </div>
    <button type="button" class="btn btn-primary-soft" id="btnOpenInviteModal">
        <i class="fa-solid fa-user-plus"></i><span>Mời cộng tác</span>
    </button>
</section>

<input type="hidden" id="shareCsrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

<div class="row g-4">
    <div class="col-lg-6">
        <!-- Chia sẻ bằng liên kết công khai -->
        <div class="panel mb-4">
            <div class="panel-heading">
                <div>
                    <h2>Liên kết chia sẻ công khai</h2>
                    <p>Bất kỳ ai có liên kết đều có thể xem lịch trình của bạn ở chế độ Chỉ xem</p>
                </div>
                <span class="share-status-pill <?= $isEnabled ? 'is-on' : 'is-off' ?>" id="publicShareStatusPill">
                    <?= $isEnabled ? 'Đang bật' : 'Đang tắt' ?>
                </span>
            </div>

            <div class="share-switch-list mb-3">
                <label class="share-switch-row" for="togglePublicShare">
                    <div>
                        <strong>Cho phép truy cập liên kết công khai</strong>
                        <small>Tắt tùy chọn này nếu bạn muốn tạm khóa mọi quyền xem từ liên kết bên ngoài</small>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="togglePublicShare" <?= $isEnabled ? 'checked' : '' ?>>
                    </div>
                </label>

                <label class="share-switch-row" for="togglePublicDetails">
                    <div>
                        <strong>Hiển thị tiêu đề &amp; chi tiết sự kiện</strong>
                        <small>Khi tắt, người xem chỉ thấy khung giờ <em>"Đã có lịch bận"</em> để bảo mật nội dung riêng tư</small>
                    </div>
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="togglePublicDetails" <?= $showDetails ? 'checked' : '' ?>>
                    </div>
                </label>
            </div>

            <div class="mb-3">
                <label class="form-label fw-bold" for="shareLinkInput">Đường dẫn chia sẻ (Không cần đăng nhập)</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-link"></i></span>
                    <input type="text" class="form-control font-monospace" id="shareLinkInput" value="<?= htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8') ?>" readonly style="font-size: 12px;">
                    <button class="btn btn-primary-soft" id="btnCopyShareLink" type="button">
                        <i class="fa-regular fa-copy me-1"></i>Sao chép
                    </button>
                </div>
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                    <small class="text-muted" style="font-size: 11px;">
                        <i class="fa-solid fa-shield-halved me-1 text-success"></i> Khách truy cập không thể chỉnh sửa hoặc xóa lịch trình.
                    </small>
                    <div class="d-flex gap-2">
                        <a href="<?= htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-sm btn-light <?= $isEnabled ? '' : 'disabled' ?>" id="btnPreviewPublicShare">
                            <i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Mở thử
                        </a>
                        <button type="button" class="btn btn-sm btn-light text-danger" id="btnRegenerateShareLink">
                            <i class="fa-solid fa-rotate me-1"></i>Đổi link mới
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mời người dùng qua email -->
        <div class="panel">
            <div class="panel-heading">
                <div>
                    <h2>Mời cộng tác viên</h2>
                    <p>Thêm địa chỉ email được cấp quyền truy cập và gửi thông báo qua SMTP</p>
                </div>
                <span class="share-status-pill <?= $smtpConfigured ? 'is-on' : 'is-off' ?>" title="<?= $smtpConfigured ? ('SMTP: ' . htmlspecialchars($smtpHost, ENT_QUOTES, 'UTF-8')) : 'Chưa cấu hình MAIL_HOST / MAIL_USERNAME / MAIL_PASSWORD trong .env' ?>">
                    <?= $smtpConfigured ? 'SMTP sẵn sàng' : 'Chưa bật SMTP' ?>
                </span>
            </div>
            <form id="inviteUserForm">
                <div class="mb-3">
                    <label for="inviteEmail" class="form-label fw-bold">Địa chỉ Email người nhận <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fa-regular fa-envelope"></i></span>
                        <input type="email" class="form-control" id="inviteEmail" placeholder="colleague@example.com" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="inviteRole" class="form-label fw-bold">Quyền hạn truy cập</label>
                    <select class="form-select" id="inviteRole">
                        <option value="view" selected>Chỉ xem (View only)</option>
                        <option value="edit">Được chỉnh sửa lịch trình (Can edit)</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary-soft" id="btnSendInvite">
                    <i class="fa-solid fa-paper-plane me-2"></i><?= $smtpConfigured ? 'Lưu & gửi email mời' : 'Lưu lời mời chia sẻ' ?>
                </button>
                <?php if (!$smtpConfigured): ?>
                    <small class="d-block text-muted mt-2" style="font-size: 11px;">
                        <i class="fa-regular fa-circle-question me-1"></i>Hiện chỉ lưu vào danh sách. Để gửi mail thật (Zoho Mail / Gmail), cần cấu hình <code>MAIL_HOST</code>, <code>MAIL_USERNAME</code>, <code>MAIL_PASSWORD</code> trong tệp <code>.env</code>.
                    </small>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <div class="col-lg-6">
        <!-- Danh sách cộng tác viên đã chia sẻ -->
        <div class="panel">
            <div class="panel-heading">
                <div>
                    <h2>Người đang được chia sẻ</h2>
                    <p>Quản lý quyền truy cập lịch trình cá nhân (đọc từ MySQL)</p>
                </div>
            </div>
            <div class="d-flex flex-column gap-3" id="sharedUsersList">
                <div class="text-muted text-center py-4 <?= empty($shares) ? '' : 'd-none' ?>" id="sharedUsersEmpty">
                    Chưa có người dùng nào trong danh sách chia sẻ.
                </div>
                <?php if (!empty($shares)): ?>
                    <?php
                    $avatarColors = [
                        ['#e0e7ff', '#4338ca'],
                        ['#dbeafe', '#1d4ed8'],
                        ['#fce7f3', '#be185d'],
                        ['#d1fae5', '#047857'],
                        ['#fef3c7', '#b45309']
                    ];
                    foreach ($shares as $idx => $share):
                        $firstLetter = strtoupper(substr((string)$share['shared_email'], 0, 1));
                        $isEdit = ($share['role'] === 'edit');
                        $colorPair = $avatarColors[$idx % count($avatarColors)];
                    ?>
                    <div class="d-flex align-items-center justify-content-between p-3 rounded border share-user-row" style="background: var(--surface-2);" data-share-id="<?= (int)$share['id'] ?>">
                        <div class="d-flex align-items-center gap-3">
                            <div class="avatar" style="width: 34px; height: 34px; font-size: 11px; background: <?= $colorPair[0] ?>; color: <?= $colorPair[1] ?>; font-weight: 700;"><?= htmlspecialchars($firstLetter) ?></div>
                            <div>
                                <strong class="d-block" style="font-size: 12px;"><?= htmlspecialchars((string)$share['shared_email']) ?></strong>
                                <small class="text-muted share-role-wrap">
                                    <?php if ($isEdit): ?>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Quyền chỉnh sửa</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-dark border">Chỉ xem</span>
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-light btn-copy-collab-link" data-url="<?= htmlspecialchars((string)($share['share_url'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" title="Sao chép liên kết riêng của cộng tác viên">
                                <i class="fa-regular fa-copy"></i> Link
                            </button>
                            <button type="button" class="btn btn-sm btn-light text-danger btn-revoke-share" data-id="<?= (int)$share['id'] ?>" title="Hủy quyền chia sẻ">
                                <i class="fa-solid fa-user-xmark"></i> Hủy
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Quản lý đường dẫn chia sẻ từng sự kiện & theo ngày -->
    <div class="col-12">
        <div class="panel">
            <?php $scopedLinks = $data['scopedLinks'] ?? []; ?>
            <div class="panel-heading flex-wrap">
                <div>
                    <h2>Đường dẫn chia sẻ sự kiện &amp; theo ngày</h2>
                    <p>Quản lý các liên kết chỉ xem cho từng sự kiện riêng lẻ hoặc lịch trọn một ngày</p>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <button type="button" class="btn btn-outline-danger btn-sm" id="btnDeleteAllScopedLinks" <?= empty($scopedLinks) ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-trash-can me-1"></i>Xóa tất cả
                    </button>
                </div>
            </div>

            <div class="d-flex flex-column gap-2" id="scopedShareLinksList">
                <div class="text-muted text-center py-4 <?= empty($scopedLinks) ? '' : 'd-none' ?>" id="scopedShareLinksEmpty">
                    Chưa có đường dẫn chia sẻ sự kiện hoặc theo ngày nào. Bạn có thể bấm <strong>Chia sẻ lịch này</strong> khi xem chi tiết sự kiện hoặc <strong>Chia sẻ ngày này</strong> trên Lịch.
                </div>
                <?php foreach ($scopedLinks as $slink):
                    $isActive = !empty($slink['is_active']);
                    $isEvent = ($slink['share_type'] ?? 'event') === 'event';
                    $isMissing = !empty($slink['event_missing']);
                    $scopeTitle = $isEvent
                        ? ($isMissing ? 'Sự kiện đã bị xóa' : (string)($slink['event_title'] ?? 'Sự kiện'))
                        : ('Lịch ngày ' . date('d/m/Y', strtotime((string)$slink['share_date'])));
                    $scopeMeta = $isEvent
                        ? (!$isMissing && !empty($slink['event_start_time'])
                            ? date('d/m/Y H:i', strtotime((string)$slink['event_start_time'])) . ' – ' . date('H:i', strtotime((string)$slink['event_end_time']))
                            : 'Sự kiện không còn tồn tại')
                        : 'Toàn bộ sự kiện trong ngày';
                ?>
                <div class="scoped-share-row" data-link-id="<?= (int)$slink['id'] ?>">
                    <div class="scoped-share-info">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="scoped-type-badge <?= $isEvent ? 'is-event' : 'is-day' ?>">
                                <i class="fa-solid <?= $isEvent ? 'fa-calendar-check' : 'fa-calendar-day' ?> me-1"></i>
                                <?= $isEvent ? '1 sự kiện' : 'Theo ngày' ?>
                            </span>
                            <strong class="scoped-share-title"><?= htmlspecialchars($scopeTitle) ?></strong>
                            <span class="share-status-pill <?= ($isActive && !$isMissing) ? 'is-on' : 'is-off' ?> js-scoped-status-pill">
                                <?= $isMissing ? 'Sự kiện đã xóa' : ($isActive ? 'Đang hoạt động' : 'Đã thu hồi') ?>
                            </span>
                        </div>
                        <small class="text-muted d-block mb-2"><?= htmlspecialchars($scopeMeta) ?></small>
                        <div class="input-group input-group-sm" style="max-width: 560px;">
                            <input type="text" class="form-control font-monospace js-scoped-url-input" value="<?= htmlspecialchars((string)$slink['share_url'], ENT_QUOTES, 'UTF-8') ?>" readonly style="font-size: 11px;">
                            <button type="button" class="btn btn-light btn-copy-scoped-link" data-url="<?= htmlspecialchars((string)$slink['share_url'], ENT_QUOTES, 'UTF-8') ?>" <?= ($isActive && !$isMissing) ? '' : 'disabled' ?>>
                                <i class="fa-regular fa-copy me-1"></i>Sao chép
                            </button>
                        </div>
                    </div>
                    <div class="scoped-share-actions">
                        <a href="<?= htmlspecialchars((string)$slink['share_url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-sm btn-light js-scoped-preview-btn <?= ($isActive && !$isMissing) ? '' : 'disabled' ?>">
                            <i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Mở
                        </a>
                        <?php if (!$isMissing): ?>
                        <button type="button" class="btn btn-sm btn-light btn-regen-scoped-link" data-id="<?= (int)$slink['id'] ?>" title="Tạo đường dẫn mới và kích hoạt lại">
                            <i class="fa-solid fa-rotate me-1"></i>Tạo lại link
                        </button>
                        <?php endif; ?>
                        <?php if ($isActive && !$isMissing): ?>
                        <button type="button" class="btn btn-sm btn-light text-danger btn-revoke-scoped-link" data-id="<?= (int)$slink['id'] ?>">
                            <i class="fa-solid fa-ban me-1"></i>Thu hồi
                        </button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-sm btn-light text-danger btn-delete-scoped-link" data-id="<?= (int)$slink['id'] ?>" title="Xóa khỏi danh sách">
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
