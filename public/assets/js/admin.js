/**
 * Admin Panel Scripts (User Management, System Analytics, Global Categories)
 */
document.addEventListener('DOMContentLoaded', () => {
    initAdminUsers();
    initAdminOverviewChart();
    initAdminSystemCategories();
});

function getAdminCsrf() {
    return document.getElementById('adminCsrfToken')?.value
        || document.getElementById('sysCatCsrf')?.value
        || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || '';
}

async function postAdminApi(page, payload) {
    const csrf = getAdminCsrf();
    const res = await fetch(`index.php?page=${page}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf
        },
        body: JSON.stringify({ ...payload, csrf_token: csrf })
    });
    return res.json();
}

function initAdminUsers() {
    const csrfEl = document.getElementById('adminCsrfToken');
    if (!csrfEl) return;

    const resetModalEl = document.getElementById('adminResetPwdModal');
    const resetModal = resetModalEl && window.bootstrap ? new bootstrap.Modal(resetModalEl) : null;
    const resetForm = document.getElementById('adminResetPwdForm');

    // Tự động submit bộ lọc khi đổi dropdown
    document.getElementById('adminRoleFilter')?.addEventListener('change', () => {
        document.getElementById('adminUserFilterForm')?.submit();
    });
    document.getElementById('adminStatusFilter')?.addEventListener('change', () => {
        document.getElementById('adminUserFilterForm')?.submit();
    });

    // Đổi vai trò Admin <-> User
    document.querySelectorAll('.btn-admin-role').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            const name = btn.dataset.name || 'người dùng này';
            const currentRole = btn.dataset.role;
            const nextLabel = currentRole === 'admin' ? 'User' : 'Admin';

            const run = async () => {
                try {
                    const data = await postAdminApi('api-admin-user-role', { id });
                    if (data.success) {
                        window.Toast?.success(data.message);
                        setTimeout(() => window.location.reload(), 650);
                    } else {
                        window.Toast?.error(data.message || 'Không thể đổi vai trò.');
                    }
                } catch {
                    window.Toast?.error('Lỗi kết nối máy chủ.');
                }
            };

            if (window.Swal) {
                Swal.fire({
                    title: `Đổi vai trò sang ${nextLabel}?`,
                    text: `Tài khoản "${name}" sẽ được chuyển sang quyền ${nextLabel}.`,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#c2410c',
                    cancelButtonColor: '#71717a',
                    confirmButtonText: 'Xác nhận',
                    cancelButtonText: 'Hủy'
                }).then((r) => { if (r.isConfirmed) run(); });
            } else if (confirm(`Đổi vai trò của "${name}" sang ${nextLabel}?`)) {
                run();
            }
        });
    });

    // Khóa / Mở khóa tài khoản
    document.querySelectorAll('.btn-admin-status').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            const name = btn.dataset.name || 'người dùng này';
            const currentStatus = btn.dataset.status;
            const isBanning = currentStatus === 'active';

            const run = async () => {
                try {
                    const data = await postAdminApi('api-admin-user-status', { id });
                    if (data.success) {
                        window.Toast?.success(data.message);
                        setTimeout(() => window.location.reload(), 650);
                    } else {
                        window.Toast?.error(data.message || 'Không thể cập nhật trạng thái.');
                    }
                } catch {
                    window.Toast?.error('Lỗi kết nối máy chủ.');
                }
            };

            if (window.Swal) {
                Swal.fire({
                    title: isBanning ? 'Khóa tài khoản này?' : 'Mở khóa tài khoản?',
                    text: isBanning
                        ? `Tài khoản "${name}" sẽ bị đăng xuất và không thể đăng nhập.`
                        : `Tài khoản "${name}" sẽ có thể đăng nhập lại bình thường.`,
                    icon: isBanning ? 'warning' : 'question',
                    showCancelButton: true,
                    confirmButtonColor: isBanning ? '#dc2626' : '#15803d',
                    cancelButtonColor: '#71717a',
                    confirmButtonText: isBanning ? 'Khóa ngay' : 'Mở khóa',
                    cancelButtonText: 'Hủy'
                }).then((r) => { if (r.isConfirmed) run(); });
            } else if (confirm(isBanning ? `Khóa tài khoản "${name}"?` : `Mở khóa "${name}"?`)) {
                run();
            }
        });
    });

    // Mở modal đặt lại mật khẩu
    document.querySelectorAll('.btn-admin-reset-pwd').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('resetPwdUserId').value = btn.dataset.id || '';
            document.getElementById('resetPwdUserName').textContent = btn.dataset.name || '';
            document.getElementById('resetPwdInput').value = '';
            resetModal?.show();
        });
    });

    resetForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = document.getElementById('resetPwdUserId').value;
        const newPassword = document.getElementById('resetPwdInput').value;
        const submitBtn = document.getElementById('btnAdminSaveResetPwd');

        if (newPassword.length < 6) {
            window.Toast?.warning('Mật khẩu mới phải có tối thiểu 6 ký tự.');
            return;
        }

        if (submitBtn) submitBtn.disabled = true;
        try {
            const data = await postAdminApi('api-admin-user-reset-password', {
                id,
                new_password: newPassword
            });
            if (submitBtn) submitBtn.disabled = false;
            if (data.success) {
                resetModal?.hide();
                window.Toast?.success(data.message);
            } else {
                window.Toast?.error(data.message || 'Không thể đặt lại mật khẩu.');
            }
        } catch {
            if (submitBtn) submitBtn.disabled = false;
            window.Toast?.error('Lỗi kết nối máy chủ.');
        }
    });

    // Xóa tài khoản
    document.querySelectorAll('.btn-admin-delete-user').forEach((btn) => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            const name = btn.dataset.name || 'tài khoản này';

            const run = async () => {
                try {
                    const data = await postAdminApi('api-admin-user-delete', { id });
                    if (data.success) {
                        window.Toast?.success(data.message);
                        setTimeout(() => window.location.reload(), 650);
                    } else {
                        window.Toast?.error(data.message || 'Không thể xóa tài khoản.');
                    }
                } catch {
                    window.Toast?.error('Lỗi kết nối máy chủ.');
                }
            };

            if (window.Swal) {
                Swal.fire({
                    title: 'Xóa vĩnh viễn tài khoản?',
                    text: `Toàn bộ lịch trình và công việc của "${name}" cũng sẽ bị xóa. Không thể hoàn tác!`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#71717a',
                    confirmButtonText: 'Xóa vĩnh viễn',
                    cancelButtonText: 'Hủy'
                }).then((r) => { if (r.isConfirmed) run(); });
            } else if (confirm(`Xóa vĩnh viễn tài khoản "${name}"?`)) {
                run();
            }
        });
    });
}

function initAdminOverviewChart() {
    const canvas = document.getElementById('adminTrendChart');
    if (!canvas || !window.Chart) return;

    let labels = [];
    let events = [];
    let tasks = [];
    try {
        labels = JSON.parse(canvas.dataset.labels || '[]');
        events = JSON.parse(canvas.dataset.events || '[]');
        tasks = JSON.parse(canvas.dataset.tasks || '[]');
    } catch {
        return;
    }

    const maxVal = Math.max(5, ...events, ...tasks) + 2;
    new Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'Lịch trình',
                    data: events,
                    backgroundColor: '#c2410c',
                    borderRadius: 5,
                    barThickness: 14
                },
                {
                    label: 'Công việc',
                    data: tasks,
                    backgroundColor: '#fdba74',
                    borderRadius: 5,
                    barThickness: 14
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { mode: 'index', intersect: false }
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: { color: '#71717a', font: { size: 10 } }
                },
                y: {
                    beginAtZero: true,
                    suggestedMax: maxVal,
                    ticks: { stepSize: 1, precision: 0, color: '#71717a', font: { size: 10 } },
                    grid: { color: 'rgba(113,113,122,0.12)' },
                    border: { display: false }
                }
            }
        }
    });
}

function initAdminSystemCategories() {
    const modalEl = document.getElementById('sysCategoryModal');
    if (!modalEl || !window.bootstrap) return;

    const modal = new bootstrap.Modal(modalEl);
    const form = document.getElementById('sysCategoryForm');
    const colorPicker = document.getElementById('sysCatColor');
    const colorHex = document.getElementById('sysCatColorHex');
    const iconInput = document.getElementById('sysCatIcon');

    const syncColor = (val) => {
        if (colorPicker && /^#[0-9A-Fa-f]{6}$/.test(val)) colorPicker.value = val;
        if (colorHex) colorHex.value = val;
    };

    const selectIcon = (icon) => {
        if (iconInput) iconInput.value = icon;
        document.querySelectorAll('.sys-icon-btn').forEach((b) => {
            b.classList.toggle('active', b.dataset.icon === icon);
        });
    };

    colorPicker?.addEventListener('input', () => syncColor(colorPicker.value));
    colorHex?.addEventListener('input', () => syncColor(colorHex.value.trim()));
    document.querySelectorAll('.sys-preset-color').forEach((btn) => {
        btn.addEventListener('click', () => syncColor(btn.dataset.color || '#c2410c'));
    });
    document.querySelectorAll('.sys-icon-btn').forEach((btn) => {
        btn.addEventListener('click', () => selectIcon(btn.dataset.icon || 'fa-folder'));
    });

    document.getElementById('btnOpenAddSysCat')?.addEventListener('click', () => {
        form?.reset();
        document.getElementById('sysCatId').value = '';
        document.getElementById('sysCategoryModalLabel').innerHTML =
            '<i class="fa-solid fa-layer-group me-2 text-primary"></i>Thêm danh mục hệ thống';
        syncColor('#c2410c');
        selectIcon('fa-folder');
        modal.show();
    });

    document.querySelectorAll('.btn-syscat-edit').forEach((btn) => {
        btn.addEventListener('click', () => {
            const card = btn.closest('.sys-category-card');
            if (!card) return;
            document.getElementById('sysCatId').value = card.dataset.id || '';
            document.getElementById('sysCatName').value = card.dataset.name || '';
            document.getElementById('sysCategoryModalLabel').innerHTML =
                '<i class="fa-solid fa-pen-to-square me-2 text-primary"></i>Sửa danh mục hệ thống';
            syncColor(card.dataset.color || '#c2410c');
            selectIcon(card.dataset.icon || 'fa-folder');
            modal.show();
        });
    });

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = document.getElementById('sysCatId').value;
        const name = document.getElementById('sysCatName').value.trim();
        const color = (colorHex?.value || colorPicker?.value || '#c2410c').trim();
        const icon = iconInput?.value || 'fa-folder';
        const saveBtn = document.getElementById('btnSaveSysCat');

        if (!name) {
            window.Toast?.warning('Vui lòng nhập tên danh mục.');
            return;
        }

        if (saveBtn) saveBtn.disabled = true;
        try {
            const data = await postAdminApi('api-admin-category-save', { id, name, color, icon });
            if (saveBtn) saveBtn.disabled = false;
            if (data.success) {
                modal.hide();
                window.Toast?.success(data.message);
                setTimeout(() => window.location.reload(), 650);
            } else {
                window.Toast?.error(data.message || 'Không thể lưu danh mục.');
            }
        } catch {
            if (saveBtn) saveBtn.disabled = false;
            window.Toast?.error('Lỗi kết nối máy chủ.');
        }
    });

    document.querySelectorAll('.btn-syscat-delete').forEach((btn) => {
        btn.addEventListener('click', () => {
            const card = btn.closest('.sys-category-card');
            const id = card?.dataset.id;
            const name = card?.dataset.name || 'danh mục này';
            if (!id) return;

            const run = async () => {
                try {
                    const data = await postAdminApi('api-admin-category-delete', { id });
                    if (data.success) {
                        window.Toast?.success(data.message);
                        card.remove();
                    } else {
                        window.Toast?.error(data.message || 'Không thể xóa danh mục.');
                    }
                } catch {
                    window.Toast?.error('Lỗi kết nối máy chủ.');
                }
            };

            if (window.Swal) {
                Swal.fire({
                    title: 'Xóa danh mục hệ thống?',
                    text: `Danh mục "${name}" sẽ bị xóa khỏi toàn bộ hệ thống.`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#71717a',
                    confirmButtonText: 'Xóa',
                    cancelButtonText: 'Hủy'
                }).then((r) => { if (r.isConfirmed) run(); });
            } else if (confirm(`Xóa danh mục "${name}"?`)) {
                run();
            }
        });
    });
}
