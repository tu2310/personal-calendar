<?php
$categories = $data['categories'] ?? [];
$csrfToken = $data['csrf_token'] ?? Auth::csrfToken();

$presetIcons = [
    'fa-folder'         => 'Thư mục',
    'fa-briefcase'      => 'Công việc',
    'fa-graduation-cap' => 'Học tập',
    'fa-user'           => 'Cá nhân',
    'fa-house-user'     => 'Gia đình',
    'fa-handshake'      => 'Họp & Khách',
    'fa-heart-pulse'    => 'Sức khỏe',
    'fa-dumbbell'       => 'Thể thao',
    'fa-wallet'         => 'Tài chính',
    'fa-palette'        => 'Thiết kế',
    'fa-code'           => 'Lập trình',
    'fa-star'           => 'Quan trọng',
    'fa-bookmark'       => 'Đánh dấu'
];
?>
<section class="welcome-row">
    <div>
        <div class="eyebrow"><span class="eyebrow-dot"></span> Cấu hình dùng chung</div>
        <h1>Danh mục hệ thống</h1>
        <p class="page-subtitle">Quản lý các danh mục mặc định dùng chung cho toàn bộ tài khoản người dùng</p>
    </div>
    <button type="button" class="btn btn-primary-soft" id="btnOpenAddSysCat">
        <i class="fa-solid fa-plus me-1"></i>Thêm danh mục hệ thống
    </button>
</section>

<input type="hidden" id="sysCatCsrf" value="<?= htmlspecialchars($csrfToken) ?>">

<?php if (empty($categories)): ?>
    <div class="panel empty-calendar" style="min-height: 16rem;">
        <div class="empty-icon"><i class="fa-solid fa-layer-group"></i></div>
        <h2>Chưa có danh mục dùng chung nào</h2>
        <p>Tạo danh mục hệ thống để mọi người dùng mới đều có sẵn bộ phân loại chuẩn khi lên lịch.</p>
        <button type="button" class="btn btn-primary-soft" onclick="document.getElementById('btnOpenAddSysCat')?.click()">
            <i class="fa-solid fa-plus me-1"></i>Tạo danh mục đầu tiên
        </button>
    </div>
<?php else: ?>
    <div class="category-grid" id="sysCategoryGrid">
        <?php foreach ($categories as $cat):
            $color = $cat['color'] ?: '#c2410c';
            $icon = !empty($cat['icon']) ? $cat['icon'] : 'fa-folder';
            $usage = (int)($cat['events_count'] ?? 0) + (int)($cat['tasks_count'] ?? 0);
        ?>
        <div class="panel category-card sys-category-card"
             data-id="<?= (int)$cat['id'] ?>"
             data-name="<?= htmlspecialchars($cat['name']) ?>"
             data-color="<?= htmlspecialchars($color) ?>"
             data-icon="<?= htmlspecialchars($icon) ?>">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <span class="stat-icon" style="background-color: <?= htmlspecialchars($color) ?>20; color: <?= htmlspecialchars($color) ?>; width: 44px; height: 44px; font-size: 18px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center;">
                    <i class="fa-solid <?= htmlspecialchars($icon) ?>"></i>
                </span>
                <div class="d-flex gap-1">
                    <button type="button" class="btn btn-sm btn-light btn-syscat-edit" title="Sửa danh mục">
                        <i class="fa-solid fa-pen-to-square text-primary" style="font-size: 11px;"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-light btn-syscat-delete text-danger" title="Xóa danh mục">
                        <i class="fa-solid fa-trash-can" style="font-size: 11px;"></i>
                    </button>
                </div>
            </div>
            <div>
                <h3 class="mb-1 fs-5 fw-bold"><?= htmlspecialchars($cat['name']) ?></h3>
                <div class="d-flex align-items-center justify-content-between mt-3 pt-2 border-top">
                    <small class="text-muted" style="font-size: 11px;">Đang dùng: <strong><?= $usage ?></strong> mục</small>
                    <small class="text-muted font-monospace" style="font-size: 10px;"><?= strtoupper(htmlspecialchars($color)) ?></small>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Modal Thêm / Sửa Danh mục hệ thống -->
<div class="modal fade" id="sysCategoryModal" tabindex="-1" aria-labelledby="sysCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="sysCategoryModalLabel">
                    <i class="fa-solid fa-layer-group me-2 text-primary"></i>Thêm danh mục hệ thống
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <form id="sysCategoryForm">
                <div class="modal-body p-4">
                    <input type="hidden" id="sysCatId" value="">
                    <input type="hidden" id="sysCatIcon" value="fa-folder">

                    <div class="mb-3">
                        <label for="sysCatName" class="form-label fw-bold">Tên danh mục <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="sysCatName" required maxlength="80" placeholder="VD: Công việc, Học tập, Sức khỏe...">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Màu sắc đại diện</label>
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <input type="color" class="form-control form-control-color p-1" id="sysCatColor" value="#c2410c" style="width: 48px; height: 38px;">
                            <input type="text" class="form-control" id="sysCatColorHex" value="#c2410c" maxlength="7" style="max-width: 110px;">
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach (['#c2410c', '#38bdf8', '#10b981', '#f59e0b', '#f43f5e', '#8b5cf6', '#06b6d4', '#64748b'] as $c): ?>
                                <button type="button" class="btn p-0 rounded-circle border sys-preset-color" data-color="<?= $c ?>" style="width: 26px; height: 26px; background-color: <?= $c ?>;"></button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-bold">Biểu tượng đại diện</label>
                        <div class="d-flex flex-wrap gap-2 p-2 rounded border" style="background: var(--surface-2);">
                            <?php foreach ($presetIcons as $ic => $lbl): ?>
                                <button type="button" class="btn btn-sm btn-light sys-icon-btn d-flex align-items-center gap-2 px-2 py-1 <?= $ic === 'fa-folder' ? 'active' : '' ?>" data-icon="<?= $ic ?>">
                                    <i class="fa-solid <?= $ic ?>"></i>
                                    <span><?= $lbl ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer p-3 gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-primary-soft btn-sm" id="btnSaveSysCat">
                        <i class="fa-solid fa-check me-1"></i>Lưu danh mục
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
