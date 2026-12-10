/**
 * Personal Calendar SaaS - Main Application JavaScript
 * Đầy đủ chức năng tương tác, giao diện SaaS, tích hợp hệ thống Toast toàn diện
 */

function escapeHtml(str) {
    if (!str && str !== 0) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.getElementById('csrfToken')?.value 
        || document.getElementById('taskModalCsrf')?.value 
        || document.getElementById('categoryCsrf')?.value 
        || document.getElementById('dashboardCsrf')?.value 
        || document.getElementById('pomodoroCsrf')?.value 
        || document.getElementById('shareCsrf')?.value 
        || '';
}

document.addEventListener('DOMContentLoaded', () => {
    const body = document.body;

    // 1. Quản lý Dark / Light Theme
    const themeToggle = document.getElementById('themeToggle');
    const savedTheme = localStorage.getItem('personalCalendarTheme');
    if (savedTheme === 'dark') body.classList.add('dark');
    updateThemeIcon();

    themeToggle?.addEventListener('click', () => {
        body.classList.toggle('dark');
        const isDark = body.classList.contains('dark');
        document.documentElement.classList.toggle('dark', isDark);
        localStorage.setItem('personalCalendarTheme', isDark ? 'dark' : 'light');
        updateThemeIcon();
    });

    function updateThemeIcon() {
        if (!themeToggle) return;
        themeToggle.innerHTML = body.classList.contains('dark')
            ? '<i class="fa-regular fa-sun"></i>'
            : '<i class="fa-regular fa-moon"></i>';
    }

    // 2. Responsive Mobile Sidebar & Backdrop
    const menuButton = document.getElementById('mobileMenu');
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    const toggleSidebar = (open) => {
        if (!sidebar) return;
        const isOpen = open !== undefined ? open : !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', isOpen);
        backdrop?.classList.toggle('show', isOpen);
    };

    menuButton?.addEventListener('click', (e) => {
        e.stopPropagation();
        toggleSidebar();
    });

    backdrop?.addEventListener('click', () => toggleSidebar(false));

    document.addEventListener('click', (e) => {
        if (window.innerWidth <= 768 && sidebar && sidebar.classList.contains('open')) {
            if (!sidebar.contains(e.target) && !menuButton?.contains(e.target)) {
                toggleSidebar(false);
            }
        }
    });

    // 3. Hiển thị ngày tháng trên Topbar
    const todayLabel = document.getElementById('todayLabel');
    if (todayLabel) {
        try {
            todayLabel.textContent = new Intl.DateTimeFormat('vi-VN', {
                weekday: 'short',
                day: '2-digit',
                month: '2-digit',
                year: 'numeric'
            }).format(new Date());
        } catch (e) {
            todayLabel.textContent = 'Hôm nay';
        }
    }

    // 4. Khởi tạo Live Search trực tiếp trên Topbar & Phím tắt ⌘ K / Ctrl + K
    initLiveSearch();
    const notifBtn = document.getElementById('topbarNotifBtn');

    // 4.1. Khởi tạo Trung tâm thông báo và Hệ thống nhắc nhở thông minh
    initNotificationCenter();
    initSmartReminders();

    // 5. Toggle trạng thái công việc (Đánh dấu hoàn thành / Khôi phục)
    initTaskCheckboxes();
    initCompletedTodayModal();

    // 6. Biểu đồ hàng tuần trên Dashboard / Thống kê
    initWeeklyChart();

    // 7. Xử lý xác nhận đăng xuất
    const logoutBtn = document.getElementById('sidebarLogout');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', (e) => {
            e.preventDefault();
            const targetUrl = logoutBtn.getAttribute('href');
            if (window.Swal) {
                Swal.fire({
                    title: 'Đăng xuất tài khoản?',
                    text: 'Bạn có chắc chắn muốn kết thúc phiên làm việc hiện tại không?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#c2410c',
                    cancelButtonColor: '#71717a',
                    confirmButtonText: '<i class="fa-solid fa-right-from-bracket me-1"></i> Đăng xuất',
                    cancelButtonText: 'Ở lại'
                }).then((res) => {
                    if (res.isConfirmed) {
                        window.location.href = targetUrl;
                    }
                });
            } else {
                window.location.href = targetUrl;
            }
        });
    }

    // 8. Khởi tạo các module trang chuyên biệt
    initTasksPage();
    initCategoriesPage();
    initSettingsPage();
    initScopedShareManager();
    initSharePage();
    initPomodoro();
    initEventModalController();
    initFullCalendar();
});

/**
 * ===== ÂM THANH CHUÔNG THÔNG BÁO (SYNTHESIZED CHIME) =====
 */
function playNotificationChime() {
    const isSoundEnabled = localStorage.getItem('personalCalendarSound') !== 'false';
    if (!isSoundEnabled) return;
    try {
        const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = audioCtx.createOscillator();
        const gain = audioCtx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(587.33, audioCtx.currentTime); // D5
        osc.frequency.exponentialRampToValueAtTime(880, audioCtx.currentTime + 0.15); // A5
        gain.gain.setValueAtTime(0.15, audioCtx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, audioCtx.currentTime + 0.5);
        osc.connect(gain);
        gain.connect(audioCtx.destination);
        osc.start();
        osc.stop(audioCtx.currentTime + 0.5);
    } catch (e) {}
}

/**
 * ===== TRUNG TÂM THÔNG BÁO (NOTIFICATION CENTER) =====
 */
let currentNotifFilter = 'all';

function initNotificationCenter() {
    const notifBtn = document.getElementById('topbarNotifBtn');
    const dropdown = document.getElementById('notificationDropdown');
    const badge = document.getElementById('notifBadge');
    const headerCount = document.getElementById('notifHeaderCount');
    const listContainer = document.getElementById('notificationListContainer');
    const btnMarkAll = document.getElementById('btnMarkAllRead');
    const btnClearAll = document.getElementById('btnClearAllNotifs');
    const tabs = document.querySelectorAll('.notif-tab');

    if (!notifBtn || !dropdown) return;

    // 1. Toggle mở / đóng dropdown khi click chuông
    notifBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const isVisible = dropdown.style.display === 'block';
        if (isVisible) {
            dropdown.style.display = 'none';
            notifBtn.setAttribute('aria-expanded', 'false');
        } else {
            dropdown.style.display = 'block';
            notifBtn.setAttribute('aria-expanded', 'true');
            loadNotifications(currentNotifFilter);
        }
    });

    // Đóng dropdown khi click ra ngoài
    document.addEventListener('click', (e) => {
        if (!dropdown.contains(e.target) && !notifBtn.contains(e.target)) {
            dropdown.style.display = 'none';
            notifBtn.setAttribute('aria-expanded', 'false');
        }
    });

    // 2. Chuyển tab lọc thông báo
    tabs.forEach(tab => {
        tab.addEventListener('click', (e) => {
            e.stopPropagation();
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            currentNotifFilter = tab.dataset.type || 'all';
            loadNotifications(currentNotifFilter);
        });
    });

    // 3. Đánh dấu tất cả đã đọc
    btnMarkAll?.addEventListener('click', (e) => {
        e.stopPropagation();
        const csrf = getCsrfToken();

        fetch('index.php?page=api-notifications-read-all', {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({ csrf_token: csrf })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                window.Toast?.success('Đã đánh dấu tất cả thông báo là đã đọc!');
                updateNotifBadges(0);
                loadNotifications(currentNotifFilter);
            } else {
                window.Toast?.error(data.message || 'Không thể cập nhật thông báo.');
            }
        })
        .catch(() => window.Toast?.error('Lỗi kết nối máy chủ.'));
    });

    // 4. Xóa tất cả thông báo
    btnClearAll?.addEventListener('click', (e) => {
        e.stopPropagation();
        const csrf = getCsrfToken();

        if (window.Swal) {
            Swal.fire({
                title: 'Xóa toàn bộ thông báo?',
                text: 'Tất cả thông báo trong hộp thư sẽ bị xóa vĩnh viễn.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e46e6e',
                cancelButtonColor: '#8589a5',
                confirmButtonText: 'Xóa tất cả',
                cancelButtonText: 'Hủy bỏ'
            }).then(result => {
                if (result.isConfirmed) {
                    fetch('index.php?page=api-notifications-delete-all', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf
                        },
                        body: JSON.stringify({ csrf_token: csrf })
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            window.Toast?.success('Đã xóa toàn bộ thông báo!');
                            updateNotifBadges(0);
                            loadNotifications(currentNotifFilter);
                        } else {
                            window.Toast?.error(data.message || 'Không thể xóa thông báo.');
                        }
                    })
                    .catch(() => window.Toast?.error('Lỗi kết nối khi xóa thông báo.'));
                }
            });
        }
    });

    // Hàm tải danh sách thông báo qua API
    window.loadNotifications = function(type = 'all') {
        if (!listContainer) return;
        listContainer.innerHTML = `
            <div class="p-4 text-center text-muted" id="notifLoading">
                <div class="spinner-border spinner-border-sm text-primary mb-2"></div>
                <div style="font-size: 12px;">Đang tải thông báo...</div>
            </div>
        `;

        const query = (type && type !== 'all') ? `&type=${encodeURIComponent(type)}` : '';
        fetch(`index.php?page=api-notifications${query}`)
            .then(res => res.json())
            .then(data => {
                if (!data.success) {
                    listContainer.innerHTML = '<div class="p-3 text-center text-danger" style="font-size: 12px;">Không thể tải thông báo.</div>';
                    return;
                }

                updateNotifBadges(data.unread_count);

                const items = data.data || [];
                if (items.length === 0) {
                    listContainer.innerHTML = `
                        <div class="p-4 text-center text-muted">
                            <i class="fa-regular fa-bell-slash fs-3 mb-2 d-block text-secondary opacity-50"></i>
                            <div class="fw-semibold" style="font-size: 12.5px;">Không có thông báo nào</div>
                            <small class="text-muted" style="font-size: 11px;">Mọi lịch trình và nhiệm vụ đều đang yên ổn.</small>
                        </div>
                    `;
                    return;
                }

                let html = '';
                items.forEach(item => {
                    const isUnread = item.is_read == 0;
                    const refType = item.reference_type || '';

                    let typeClass = item.type === 'event' ? 'event' : (item.type === 'task' ? 'task' : 'system');
                    let iconClass = item.type === 'event' ? 'fa-calendar-day' : (item.type === 'task' ? 'fa-list-check' : 'fa-bell');

                    html += `
                        <div class="notif-item ${isUnread ? 'is-unread' : ''}" 
                             data-id="${item.id}" 
                             data-url="${item.action_url || ''}">
                            <div class="notif-item-icon ${typeClass}">
                                <i class="fa-solid ${iconClass}"></i>
                            </div>
                            <div class="notif-item-content">
                                <div class="notif-item-title">${escapeHtml(item.title)}</div>
                                ${item.message ? `<div class="notif-item-desc">${escapeHtml(item.message)}</div>` : ''}
                                <div class="notif-item-time"><i class="fa-regular fa-clock me-1"></i>${escapeHtml(item.time_ago || 'Vừa xong')}</div>
                            </div>
                            <div class="notif-item-actions">
                                ${isUnread ? `
                                    <button type="button" class="btn btn-sm btn-light btn-mark-read text-primary rounded-circle" data-id="${item.id}" title="Đánh dấu đã đọc">
                                        <i class="fa-solid fa-check"></i>
                                    </button>
                                ` : ''}
                                <button type="button" class="btn btn-sm btn-light btn-delete-notif text-danger rounded-circle" data-id="${item.id}" title="Xóa thông báo">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                        </div>
                    `;
                });

                listContainer.innerHTML = html;

                // Gắn sự kiện click item để điều hướng
                listContainer.querySelectorAll('.notif-item').forEach(el => {
                    el.addEventListener('click', (e) => {
                        // Nếu bấm nút con thì không điều hướng
                        if (e.target.closest('.notif-item-actions')) return;
                        const notifId = el.dataset.id;
                        const targetUrl = (el.dataset.url || '').trim();

                        if (targetUrl) {
                            if (el.classList.contains('is-unread')) {
                                el.classList.remove('is-unread');
                                el.querySelector('.btn-mark-read')?.remove();
                                const cur = parseInt(headerCount?.textContent || '0', 10) || 0;
                                updateNotifBadges(Math.max(0, cur - 1));
                            }
                            markSingleNotifRead(notifId, false);
                            window.location.href = targetUrl;
                        } else {
                            markSingleNotifRead(notifId, true);
                        }
                    });
                });

                // Nút đánh dấu đã đọc từng cái
                listContainer.querySelectorAll('.btn-mark-read').forEach(b => {
                    b.addEventListener('click', (e) => {
                        e.stopPropagation();
                        const id = b.dataset.id;
                        markSingleNotifRead(id, true);
                    });
                });

                // Nút xóa từng thông báo
                listContainer.querySelectorAll('.btn-delete-notif').forEach(b => {
                    b.addEventListener('click', (e) => {
                        e.stopPropagation();
                        const id = b.dataset.id;
                        deleteSingleNotif(id);
                    });
                });
            })
            .catch(() => {
                listContainer.innerHTML = '<div class="p-3 text-center text-danger" style="font-size: 12px;">Lỗi kết nối khi tải thông báo.</div>';
            });
    };

    function markSingleNotifRead(id, updateDom = true) {
        const csrf = getCsrfToken();

        if (updateDom && listContainer) {
            const safeId = window.CSS && typeof window.CSS.escape === 'function'
                ? window.CSS.escape(String(id))
                : String(id).replace(/["\\]/g, '');
            const itemEl = listContainer.querySelector(`.notif-item[data-id="${safeId}"]`);
            if (itemEl && itemEl.classList.contains('is-unread')) {
                itemEl.classList.remove('is-unread');
                itemEl.querySelector('.btn-mark-read')?.remove();
                const cur = parseInt(headerCount?.textContent || '0', 10) || 0;
                updateNotifBadges(Math.max(0, cur - 1));
            }
        }

        fetch('index.php?page=api-notification-read', {
            method: 'POST',
            keepalive: true,
            headers: { 
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({ id: id, csrf_token: csrf })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                updateNotifBadges(data.unread_count);
            }
        })
        .catch(() => {});
    }

    function deleteSingleNotif(id) {
        const csrf = getCsrfToken();

        fetch('index.php?page=api-notification-delete', {
            method: 'POST',
            headers: { 
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({ id: id, csrf_token: csrf })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                updateNotifBadges(data.unread_count);
                loadNotifications(currentNotifFilter);
            } else {
                window.Toast?.error(data.message || 'Không thể xóa thông báo.');
            }
        })
        .catch(() => window.Toast?.error('Lỗi kết nối khi xóa.'));
    }

    function updateNotifBadges(unreadCount) {
        const count = Math.max(0, Number(unreadCount) || 0);
        if (headerCount) headerCount.textContent = count;
        if (!badge) return;
        if (count > 0) {
            badge.textContent = count > 99 ? '99+' : count;
            badge.style.display = 'inline-flex';
        } else {
            badge.textContent = '0';
            badge.style.display = 'none';
        }
    }

    // Đưa hàm ra phạm vi toàn cục để poller gọi
    window.updateNotifBadges = updateNotifBadges;

    // Tải thông báo lần đầu để hiển thị badge số lượng
    fetch('index.php?page=api-notifications')
        .then(res => res.json())
        .then(data => {
            if (data.success) updateNotifBadges(data.unread_count);
        })
        .catch(() => {});
}

window.refreshNotifications = function(unreadCount) {
    if (typeof unreadCount === 'number' && !Number.isNaN(unreadCount)) {
        window.updateNotifBadges?.(unreadCount);
    } else {
        window.checkReminders?.();
    }

    const dropdown = document.getElementById('notificationDropdown');
    const isOpen = dropdown && (
        dropdown.style.display === 'block' ||
        window.getComputedStyle(dropdown).display !== 'none'
    );
    if (isOpen && typeof window.loadNotifications === 'function') {
        window.loadNotifications(currentNotifFilter);
    }
};

/**
 * ===== HỆ THỐNG NHẮC NHỞ THÔNG MINH (SMART REMINDERS POLLER) =====
 */
function initSmartReminders() {
    if (!document.getElementById('topbarNotifBtn')) return;
    function checkReminders() {
        fetch('index.php?page=api-reminders-check')
            .then(res => res.json())
            .then(data => {
                if (!data.success) return;

                if (typeof window.updateNotifBadges === 'function') {
                    window.updateNotifBadges(data.unread_count);
                }

                // Cập nhật banner cảnh báo deadline nếu đang ở trang Tasks
                const taskBanner = document.getElementById('taskOverdueBanner');
                const taskBannerNum = document.getElementById('taskOverdueBannerNum');
                if (taskBanner && data.deadline_summary) {
                    if (data.deadline_summary.overdue_count > 0) {
                        taskBanner.style.setProperty('display', 'flex', 'important');
                        if (taskBannerNum) taskBannerNum.textContent = data.deadline_summary.overdue_count;
                    } else {
                        taskBanner.style.setProperty('display', 'none', 'important');
                    }
                }

                const newNotifs = Array.isArray(data.new_notifications) ? data.new_notifications : [];
                if (newNotifs.length > 0) {
                    if (localStorage.getItem('personalCalendarSound') !== 'false') {
                        playNotificationChime();
                    }

                    // 1. Toast in-app (tối đa 3 Toast + 1 Toast gộp nếu > 3)
                    if (localStorage.getItem('personalCalendarToastReminder') !== 'false') {
                        const visibleNotifs = newNotifs.slice(0, 3);
                        visibleNotifs.forEach(n => {
                            if (n.severity === 'warning') {
                                window.Toast?.warning(n.message, n.title, 7500);
                            } else {
                                window.Toast?.info(n.message, n.title, 6500);
                            }
                        });

                        if (newNotifs.length > 3) {
                            const extraCount = newNotifs.length - 3;
                            window.Toast?.info(
                                `Bạn còn ${extraCount} thông báo mới khác trong Trung tâm thông báo.`,
                                'Thông báo mới',
                                6500
                            );
                        }
                    }

                    // 2. Browser Notification API (nếu được bật và đã cấp quyền)
                    const isBrowserNotifEnabled = localStorage.getItem('personalCalendarBrowserNotif') === 'true';
                    if (isBrowserNotifEnabled && 'Notification' in window && Notification.permission === 'granted') {
                        newNotifs.slice(0, 3).forEach(n => {
                            try {
                                const bNotif = new Notification(n.title, {
                                    body: n.message,
                                    icon: 'https://cdn-icons-png.flaticon.com/512/3652/3652191.png'
                                });
                                bNotif.onclick = function() {
                                    window.focus();
                                    if (n.action_url) window.location.href = n.action_url;
                                };
                            } catch (e) {}
                        });
                    }

                    // Nếu dropdown đang mở, tải lại danh sách
                    const dropdown = document.getElementById('notificationDropdown');
                    const isOpen = dropdown && (
                        dropdown.style.display === 'block' ||
                        window.getComputedStyle(dropdown).display !== 'none'
                    );
                    if (isOpen && typeof window.loadNotifications === 'function') {
                        window.loadNotifications(currentNotifFilter);
                    }
                }
            })
            .catch(() => {});
    }

    window.checkReminders = checkReminders;

    // Chạy kiểm tra sau 1.5 giây khi load trang
    setTimeout(checkReminders, 1500);
    // Polling định kỳ mỗi 30 giây
    setInterval(checkReminders, 30000);
}

function getTodayYmd() {
    const now = new Date();
    const pad = (n) => String(n).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

/**
 * ===== CẬP NHẬT THANH TIẾN ĐỘ & HIỆU ỨNG GỠ RƠI MÀN HÔM NAY =====
 */
function updateTodayProgressUI() {
    const wrap = document.getElementById('todayProgressBarWrap');
    const timeline = document.getElementById('todayTimelineList');
    const doneEl = document.getElementById('todayDoneCount');
    const totalEl = document.getElementById('todayTotalCount');
    const fillEl = document.getElementById('todayProgressFill');
    if (!wrap || !doneEl || !totalEl) return;

    const initialDone = parseInt(wrap.dataset.initialDone || '0', 10) || 0;
    const baseTotal = parseInt(wrap.dataset.total || '0', 10) || 0;

    const allChecks = timeline ? timeline.querySelectorAll('.task-check') : [];
    const checkedChecks = timeline ? timeline.querySelectorAll('.task-check:checked') : [];

    const total = Math.max(baseTotal, initialDone + allChecks.length);
    const done = Math.min(total, initialDone + checkedChecks.length);
    const pct = total > 0 ? Math.round((done / total) * 100) : 0;

    doneEl.textContent = String(done);
    totalEl.textContent = String(total);
    if (fillEl) {
        fillEl.style.width = `${pct}%`;
        fillEl.setAttribute('aria-valuenow', String(pct));
    }

    const overdueChip = document.getElementById('todayOverdueChip');
    if (overdueChip && timeline) {
        const totalOverdueRows = timeline.querySelectorAll('.today-row[data-is-overdue="1"]').length;
        if (totalOverdueRows > 0) {
            const remainingOverdue = timeline.querySelectorAll('.today-row[data-is-overdue="1"]:not(.is-done):not(.is-peel-removed)').length;
            if (remainingOverdue > 0) {
                overdueChip.style.display = 'inline-flex';
                overdueChip.innerHTML = `<span class="today-overdue-dot"></span>${remainingOverdue} quá hạn`;
            } else {
                overdueChip.style.display = 'none';
            }
        }
    }
}

function syncTodayFirstVisibleRow() {
    const timeline = document.getElementById('todayTimelineList');
    if (!timeline) return;
    const allRows = Array.from(timeline.querySelectorAll('.today-row'));
    const visibleRows = allRows.filter(r => !r.classList.contains('is-peel-removed') && !r.classList.contains('is-peel-collapsing'));
    allRows.forEach(r => {
        r.classList.toggle('is-first-visible', visibleRows.length > 0 && r === visibleRows[0]);
        r.classList.toggle('is-last-visible', visibleRows.length > 0 && r === visibleRows[visibleRows.length - 1]);
    });
}

function clearTodayRowPeelTimers(row) {
    if (!row) return;
    if (row._peelCollapseTimer) {
        clearTimeout(row._peelCollapseTimer);
        row._peelCollapseTimer = null;
    }
    if (row._peelRemoveTimer) {
        clearTimeout(row._peelRemoveTimer);
        row._peelRemoveTimer = null;
    }
}

function startTodayRowPeelAndDrop(row) {
    if (!row) return;
    const timeline = row.closest('#todayTimelineList');
    if (!timeline) return;

    clearTodayRowPeelTimers(row);
    row.classList.remove('is-peel-collapsing', 'is-peel-removed');

    const prefersReduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    const peelDuration = prefersReduced ? 160 : 860;
    const collapseDuration = prefersReduced ? 120 : 200;

    row.style.maxHeight = `${row.offsetHeight}px`;
    row.classList.add('is-peeling-drop');

    row._peelCollapseTimer = setTimeout(() => {
        row._peelCollapseTimer = null;
        void row.offsetHeight;
        row.classList.add('is-peel-collapsing');
        syncTodayFirstVisibleRow();

        row._peelRemoveTimer = setTimeout(() => {
            row._peelRemoveTimer = null;
            row.classList.remove('is-peeling-drop', 'is-peel-collapsing');
            row.classList.add('is-peel-removed');
            row.style.removeProperty('max-height');
            syncTodayFirstVisibleRow();

            const remaining = timeline.querySelectorAll('.today-row:not(.is-peel-removed)');
            if (remaining.length === 0) {
                timeline.classList.add('d-none');
                document.getElementById('todayEmptyState')?.classList.add('d-none');
                document.getElementById('todayAllDoneState')?.classList.remove('d-none');
            }
        }, collapseDuration);
    }, peelDuration);
}

/**
 * ===== CẬP NHẬT NHÃN VÀ TRẠNG THÁI QUÁ HẠN CÔNG VIỆC TRÊN UI =====
 */
function updateTaskOverdueUI(row, isChecked) {
    if (!row) return;

    const rawOverdue = row.dataset.isOverdue === '1';
    const overduePills = row.querySelectorAll('.today-pill.is-overdue, .task-overdue-badge');
    overduePills.forEach(p => {
        p.style.display = isChecked ? 'none' : '';
    });

    if (row.classList.contains('today-row') && !row.dataset.dueDate) {
        row.classList.toggle('is-overdue', !isChecked && rawOverdue);
        return;
    }

    const dueDateStr = (row.dataset.dueDate || '').trim();
    const endDateStr = (row.dataset.endDate || '').trim();
    const effectiveDueStr = (row.dataset.endDate || row.dataset.dueDate || '').trim();
    const badge = row.querySelector('.task-due-badge');
    if (!effectiveDueStr || !badge) {
        row.classList.toggle('is-overdue', !isChecked && rawOverdue);
        return;
    }

    const today = new Date();
    today.setHours(0, 0, 0, 0);

    const effectiveParts = effectiveDueStr.split('-');
    if (effectiveParts.length < 3) return;
    const [effYear, effMonth, effDay] = effectiveParts.map(Number);
    const effectiveDueDate = new Date(effYear, effMonth - 1, effDay);
    effectiveDueDate.setHours(0, 0, 0, 0);

    const diffDays = Math.round((effectiveDueDate - today) / (1000 * 60 * 60 * 24));
    let formattedDate = `${String(effDay).padStart(2, '0')}/${String(effMonth).padStart(2, '0')}/${effYear}`;
    if (dueDateStr) {
        const dParts = dueDateStr.split('-');
        if (dParts.length >= 3) {
            const [dYear, dMonth, dDay] = dParts.map(Number);
            formattedDate = `${String(dDay).padStart(2, '0')}/${String(dMonth).padStart(2, '0')}/${dYear}`;
            if (endDateStr && endDateStr > dueDateStr) {
                const eParts = endDateStr.split('-');
                if (eParts.length >= 3) {
                    formattedDate = `${String(dDay).padStart(2, '0')}/${String(dMonth).padStart(2, '0')} → ${eParts[2]}/${eParts[1]}/${eParts[0]}`;
                }
            }
        }
    }

    if (isChecked) {
        row.classList.remove('is-overdue');
        badge.className = 'badge bg-light text-muted border task-due-badge';
        badge.style.fontSize = '11px';
        badge.innerHTML = `<i class="fa-regular fa-calendar me-1"></i>${formattedDate}`;
    } else {
        if (diffDays < 0) {
            row.classList.add('is-overdue');
            badge.className = 'badge bg-danger text-white task-due-badge';
            badge.style.fontSize = '11px';
            badge.innerHTML = `<i class="fa-regular fa-calendar me-1"></i>${formattedDate} (Quá hạn ${Math.abs(diffDays)} ngày)`;
        } else if (diffDays === 0) {
            row.classList.remove('is-overdue');
            overduePills.forEach(p => { p.style.display = 'none'; });
            badge.className = 'badge bg-warning-subtle text-warning border border-warning-subtle task-due-badge';
            badge.style.fontSize = '11px';
            badge.innerHTML = `<i class="fa-regular fa-calendar me-1"></i>${formattedDate} (Hôm nay)`;
        } else {
            row.classList.remove('is-overdue');
            overduePills.forEach(p => { p.style.display = 'none'; });
            badge.className = 'badge bg-light text-muted border task-due-badge';
            badge.style.fontSize = '11px';
            badge.innerHTML = `<i class="fa-regular fa-calendar me-1"></i>${formattedDate}`;
        }
    }
}

/**
 * ===== TOGGLE CHECKBOX CÔNG VIỆC TRÊN HÔM NAY / TASKS / SẮP TỚI =====
 */
const activeTaskUpdates = new Set();

function initTaskCheckboxes() {
    document.querySelectorAll('.task-check').forEach(check => {
        if (check.dataset.checkboxBound) return;
        check.dataset.checkboxBound = '1';

        check.closest('.task-check-wrap')?.addEventListener('click', (e) => {
            e.stopPropagation();
        });

        check.addEventListener('change', () => {
            const isChecked = check.checked;
            const row = check.closest('.task-row');
            const taskId = check.dataset.id;
            if (!taskId) return;

            const isTask = check.dataset.isTask !== '0';
            const occDate = (check.dataset.occurrenceDate || '').trim();
            const lockKey = `${isTask ? 't' : 'e'}_${taskId}_${occDate}`;

            // Chống spam / đụng ID giữa task và event
            if (activeTaskUpdates.has(lockKey)) {
                check.checked = !isChecked;
                return;
            }
            activeTaskUpdates.add(lockKey);
            check.disabled = true;

            const csrf = getCsrfToken();

            // Helper chỉ cập nhật giao diện sau khi server xác nhận ghi DB thành công
            const applyConfirmedStatusUI = (data) => {
                if (row) {
                    row.classList.toggle('is-done', isChecked);
                    row.dataset.status = isChecked ? 'completed' : 'pending';
                    updateTaskOverdueUI(row, isChecked);

                    if (row.closest('#todayTimelineList') && isChecked) {
                        startTodayRowPeelAndDrop(row);
                    }

                    if (typeof window.checkAndFilterTaskRow === 'function') {
                        window.checkAndFilterTaskRow(row);
                    }
                }
                updateTodayProgressUI();
                window.refreshNotifications?.(data.unread_count);
                window.refreshCompletedTodayProgress?.();
                if (!isTask && window.appCalendar) {
                    window.appCalendar.refetchEvents();
                }
            };

            const rollbackUnconfirmed = (msg) => {
                check.checked = !isChecked;
                window.Toast?.error(msg);
            };

            // Gửi request cập nhật Database qua AJAX và chờ xác nhận từ server
            if (isTask) {
                fetch('index.php?page=api-task-status', {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: JSON.stringify({
                        id: taskId,
                        status: isChecked ? 'completed' : 'pending',
                        csrf_token: csrf
                    })
                })
                .then(res => {
                    if (!res.ok) throw new Error('HTTP_' + res.status);
                    return res.json();
                })
                .then(data => {
                    if (data.success) {
                        applyConfirmedStatusUI(data);
                        if (data.stats) updateTaskStatsUI(data.stats);
                        if (typeof window.triggerTasksFilter === 'function') {
                            window.triggerTasksFilter();
                        }
                    } else {
                        rollbackUnconfirmed(data.message || 'Không thể cập nhật đầu việc.');
                    }
                })
                .catch(() => {
                    rollbackUnconfirmed('Lỗi kết nối khi cập nhật đầu việc.');
                })
                .finally(() => {
                    check.disabled = false;
                    activeTaskUpdates.delete(lockKey);
                });
            } else {
                fetch('index.php?page=api-event-save', {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-TOKEN': csrf
                    },
                    body: new URLSearchParams({
                        id: taskId,
                        status: isChecked ? 'completed' : 'pending',
                        occurrence_date: occDate || getTodayYmd(),
                        csrf_token: csrf,
                        _partial: 'status'
                    })
                })
                .then(res => {
                    if (!res.ok) throw new Error('HTTP_' + res.status);
                    return res.json();
                })
                .then(data => {
                    if (data.success) {
                        applyConfirmedStatusUI(data);
                    } else {
                        rollbackUnconfirmed(data.message || 'Không thể cập nhật trạng thái.');
                    }
                })
                .catch(() => {
                    rollbackUnconfirmed('Lỗi kết nối khi cập nhật lịch trình.');
                })
                .finally(() => {
                    check.disabled = false;
                    activeTaskUpdates.delete(lockKey);
                });
            }
        });
    });
}

function revertTaskCheckboxState(row, check, isChecked) {
    if (check) check.checked = !isChecked;
    if (row) {
        clearTodayRowPeelTimers(row);
        row.classList.remove('is-peeling-drop', 'is-peel-collapsing', 'is-peel-removed');
        row.style.removeProperty('max-height');

        const timeline = row.closest('#todayTimelineList');
        if (timeline) {
            timeline.classList.remove('d-none');
            document.getElementById('todayAllDoneState')?.classList.add('d-none');
            syncTodayFirstVisibleRow();
        }

        row.classList.toggle('is-done', !isChecked);
        row.dataset.status = !isChecked ? 'completed' : 'pending';
        updateTaskOverdueUI(row, !isChecked);
        if (typeof window.triggerTasksFilter === 'function') {
            window.triggerTasksFilter();
        }
    }
    updateTodayProgressUI();
}

/**
 * ===== MODAL DANH SÁCH CÔNG VIỆC ĐÃ HOÀN THÀNH HÔM NAY (DASHBOARD) =====
 */
function initCompletedTodayModal() {
    const strip = document.getElementById('todayProgressBarWrap');
    const modalEl = document.getElementById('completedTodayModal');
    if (!strip || !modalEl || !window.bootstrap) return;

    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    const listEl = document.getElementById('completedTodayList');
    const emptyEl = document.getElementById('completedTodayEmpty');
    const modalDoneEl = document.getElementById('completedModalDone');
    const modalTotalEl = document.getElementById('completedModalTotal');
    let needsDashboardReload = false;

    const renderCompletedItems = (progress = {}, items = []) => {
        const done = Number(progress.done ?? items.length) || 0;
        const total = Number(progress.total ?? done) || 0;
        const pct = total > 0 ? Math.round((done / total) * 100) : 0;

        if (modalDoneEl) modalDoneEl.textContent = String(done);
        if (modalTotalEl) modalTotalEl.textContent = String(total);

        // Đồng bộ thanh thống kê trên Dashboard
        const timeline = document.getElementById('todayTimelineList');
        const checkedInDom = timeline ? timeline.querySelectorAll('.task-check:checked').length : 0;
        strip.dataset.initialDone = String(Math.max(0, done - checkedInDom));
        strip.dataset.total = String(total);

        const doneEl = document.getElementById('todayDoneCount');
        const totalEl = document.getElementById('todayTotalCount');
        const fillEl = document.getElementById('todayProgressFill');
        if (doneEl) doneEl.textContent = String(done);
        if (totalEl) totalEl.textContent = String(total);
        if (fillEl) {
            fillEl.style.width = `${pct}%`;
            fillEl.setAttribute('aria-valuenow', String(pct));
        }

        if (!listEl || !emptyEl) return;
        if (!Array.isArray(items) || items.length === 0) {
            listEl.innerHTML = '';
            listEl.classList.add('d-none');
            emptyEl.classList.remove('d-none');
            return;
        }

        emptyEl.classList.add('d-none');
        listEl.classList.remove('d-none');
        listEl.innerHTML = items.map((item, idx) => {
            const id = Number(item.id || 0);
            const isTask = item.is_task ? '1' : '0';
            const occDateAttr = escapeHtml(item.occurrence_date || '');
            const title = escapeHtml(item.title || '');
            const execDate = escapeHtml(item.execution_date || '');
            const compTime = item.completed_time
                ? `<span><i class="fa-regular fa-clock me-1"></i>Hoàn thành lúc ${escapeHtml(item.completed_time)}</span>`
                : '';

            return `
                <li class="completed-today-item" data-id="${id}" data-is-task="${isTask}" data-occurrence-date="${occDateAttr}">
                    <button type="button"
                            class="completed-toggle-btn js-uncomplete-today-item"
                            data-id="${id}"
                            data-is-task="${isTask}"
                            data-occurrence-date="${occDateAttr}"
                            title="Bỏ đánh dấu hoàn thành"
                            aria-label="Bỏ hoàn thành ${title}">
                        <i class="fa-solid fa-circle-check"></i>
                    </button>
                    <div class="completed-today-copy">
                        <div class="completed-today-title">
                            <span class="completed-index">${idx + 1}.</span>
                            <span>${title}</span>
                        </div>
                        <div class="completed-today-meta">
                            <span><i class="fa-regular fa-calendar me-1"></i>Ngày thực hiện: ${execDate}</span>
                            ${compTime}
                        </div>
                    </div>
                </li>
            `;
        }).join('');
    };

    const fetchCompletedToday = async () => {
        try {
            const res = await fetch('index.php?page=api-dashboard-completed-today');
            if (!res.ok) return;
            const data = await res.json();
            if (data.success) {
                renderCompletedItems(data.progress || {}, data.items || []);
            }
        } catch {
            // Giữ nguyên dữ liệu SSR hiện có nếu mạng tạm gián đoạn
        }
    };

    window.refreshCompletedTodayProgress = fetchCompletedToday;

    const openModal = () => {
        const doneEl = document.getElementById('todayDoneCount');
        const totalEl = document.getElementById('todayTotalCount');
        if (modalDoneEl && doneEl) modalDoneEl.textContent = doneEl.textContent;
        if (modalTotalEl && totalEl) modalTotalEl.textContent = totalEl.textContent;
        modal.show();
        fetchCompletedToday();
    };

    strip.addEventListener('click', (e) => {
        if (e.target.closest('#todayOverdueChip')) return;
        openModal();
    });

    strip.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            if (e.target.closest('#todayOverdueChip')) return;
            e.preventDefault();
            openModal();
        }
    });

    // Cho phép bỏ hoàn thành trực tiếp bên trong Modal và đồng bộ ngay Dashboard + DB
    listEl?.addEventListener('click', async (e) => {
        const btn = e.target.closest('.js-uncomplete-today-item');
        if (!btn || btn.disabled) return;

        const id = Number(btn.dataset.id || 0);
        const isTask = btn.dataset.isTask === '1';
        if (!id) return;

        btn.disabled = true;
        const csrf = getCsrfToken();

        try {
            let res;
            if (isTask) {
                res = await fetch('index.php?page=api-task-status', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ id, status: 'pending', csrf_token: csrf })
                });
            } else {
                res = await fetch('index.php?page=api-event-save', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': csrf },
                    body: new URLSearchParams({
                        id: String(id),
                        status: 'pending',
                        occurrence_date: btn.dataset.occurrenceDate || getTodayYmd(),
                        csrf_token: csrf,
                        _partial: 'status'
                    })
                });
            }

            const data = await res.json();
            if (!data.success) {
                btn.disabled = false;
                window.Toast?.error(data.message || 'Không thể cập nhật trạng thái.');
                return;
            }

            // Nếu mục này đang nằm sẵn trong DOM #todayTimelineList (vừa tick xong), khôi phục luôn trên DOM
            const timeline = document.getElementById('todayTimelineList');
            const existingRow = timeline?.querySelector(`.today-row[data-id="${id}"][data-is-task="${isTask ? '1' : '0'}"]`);
            if (existingRow) {
                clearTodayRowPeelTimers(existingRow);
                existingRow.classList.remove('is-peeling-drop', 'is-peel-collapsing', 'is-peel-removed', 'is-done');
                existingRow.dataset.status = 'pending';
                existingRow.style.removeProperty('max-height');
                const cb = existingRow.querySelector('.task-check');
                if (cb) cb.checked = false;
                updateTaskOverdueUI(existingRow, false);
                timeline.classList.remove('d-none');
                document.getElementById('todayAllDoneState')?.classList.add('d-none');
                syncTodayFirstVisibleRow();
            } else {
                needsDashboardReload = true;
            }

            await fetchCompletedToday();
            window.Toast?.info('Đã chuyển công việc về trạng thái chưa hoàn thành.');
        } catch {
            btn.disabled = false;
            window.Toast?.error('Lỗi kết nối khi cập nhật trạng thái.');
        }
    });

    modalEl.addEventListener('hidden.bs.modal', () => {
        if (needsDashboardReload) {
            needsDashboardReload = false;
            window.location.reload();
        }
    });
}

/**
 * ===== BIỂU ĐỒ HÀNG TUẦN (CHART.JS) =====
 */
function initWeeklyChart() {
    const chart = document.getElementById('weeklyChart');
    if (chart && window.Chart) {
        let labels = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
        let completedData = [0, 0, 0, 0, 0, 0, 0];
        let pendingData = [0, 0, 0, 0, 0, 0, 0];

        if (chart.dataset.labels) {
            try { labels = JSON.parse(chart.dataset.labels); } catch (e) {}
        }
        if (chart.dataset.completed) {
            try { completedData = JSON.parse(chart.dataset.completed); } catch (e) {}
        }
        if (chart.dataset.pending) {
            try { pendingData = JSON.parse(chart.dataset.pending); } catch (e) {}
        }

        const maxVal = Math.max(10, ...completedData, ...pendingData) + 2;

        const isDarkTheme = document.body.classList.contains('dark');
        new Chart(chart, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [
                    { label: 'Hoàn thành', data: completedData, backgroundColor: isDarkTheme ? '#ea580c' : '#c2410c', borderRadius: 4, barThickness: 12 },
                    { label: 'Chưa hoàn thành', data: pendingData, backgroundColor: isDarkTheme ? '#3f3f46' : '#d4d4d8', borderRadius: 4, barThickness: 12 }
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
                    x: { grid: { display: false }, border: { display: false }, ticks: { color: isDarkTheme ? '#85858b' : '#71717a', font: { family: "'JetBrains Mono', monospace", size: 11 } } },
                    y: { beginAtZero: true, max: maxVal, ticks: { stepSize: 2, color: isDarkTheme ? '#85858b' : '#71717a', font: { family: "'JetBrains Mono', monospace", size: 11 } }, grid: { color: isDarkTheme ? 'rgba(237,237,237,0.07)' : 'rgba(24,24,27,0.07)' }, border: { display: false } }
                }
            }
        });
    }
}

/**
 * ===== TRANG QUẢN LÝ CÔNG VIỆC NÂNG CAO (TASKS) =====
 */
function initTasksPage() {
    const listContainer = document.getElementById('taskListContainer');
    if (!listContainer) return;

    const searchInput = document.getElementById('taskSearchInput');
    const priorityFilter = document.getElementById('taskPriorityFilter');
    const categoryFilter = document.getElementById('taskCategoryFilter');
    const sortSelect = document.getElementById('taskSortSelect');
    const statusTabs = document.querySelectorAll('.task-status-tab');
    const btnOpenAdd = document.getElementById('btnOpenAddTaskModal');
    const taskModalEl = document.getElementById('taskModal');
    const taskForm = document.getElementById('taskForm');
    const btnDeleteTask = document.getElementById('btnDeleteTaskModal');
    const loadingOverlay = document.getElementById('taskLoadingOverlay');

    let currentStatus = listContainer.dataset.initialStatus || 'all';
    let taskModal = null;
    if (taskModalEl && window.bootstrap) {
        taskModal = new bootstrap.Modal(taskModalEl);
    }

    const dueDateInput = document.getElementById('taskModalDueDate');
    const endDateInput = document.getElementById('taskModalEndDate');
    const endDateCollapse = document.getElementById('taskEndDateCollapse');
    const btnToggleTaskEndDate = document.getElementById('btnToggleTaskEndDate');
    const btnClearTaskTime = document.getElementById('btnClearTaskTime');
    const startTimeInput = document.getElementById('taskModalStartTime');
    const endTimeInput = document.getElementById('taskModalEndTime');
    const repeatSelect = document.getElementById('taskModalRepeat');

    function setTaskEndDateExpanded(expanded, endDateVal = '') {
        if (!endDateCollapse || !btnToggleTaskEndDate) return;
        const baseDue = dueDateInput?.value || getTodayYmd();
        if (expanded) {
            endDateCollapse.classList.remove('d-none');
            btnToggleTaskEndDate.innerHTML = '<i class="fa-solid fa-minus me-1"></i>Thu gọn ngày kết thúc';
            if (endDateInput) {
                endDateInput.min = baseDue;
                endDateInput.value = endDateVal || baseDue;
            }
        } else {
            endDateCollapse.classList.add('d-none');
            btnToggleTaskEndDate.innerHTML = '<i class="fa-solid fa-plus me-1"></i>Thêm ngày kết thúc (việc nhiều ngày)';
            if (endDateInput) {
                endDateInput.value = '';
                endDateInput.removeAttribute('min');
            }
        }
    }

    btnToggleTaskEndDate?.addEventListener('click', () => {
        const isHidden = endDateCollapse?.classList.contains('d-none');
        setTaskEndDateExpanded(!!isHidden, endDateInput?.value || dueDateInput?.value || getTodayYmd());
    });

    dueDateInput?.addEventListener('change', () => {
        if (endDateInput && !endDateCollapse?.classList.contains('d-none')) {
            endDateInput.min = dueDateInput.value || '';
            if (endDateInput.value && dueDateInput.value && endDateInput.value < dueDateInput.value) {
                endDateInput.value = dueDateInput.value;
            }
        }
    });

    btnClearTaskTime?.addEventListener('click', () => {
        if (startTimeInput) startTimeInput.value = '';
        if (endTimeInput) endTimeInput.value = '';
    });

    // Deep-link cuộn tới & highlight công việc từ thông báo (?task_id=Y)
    const taskUrlParams = new URLSearchParams(window.location.search);
    const deepLinkTaskId = taskUrlParams.get('task_id');
    if (deepLinkTaskId) {
        const safeTaskId = window.CSS && typeof window.CSS.escape === 'function'
            ? window.CSS.escape(deepLinkTaskId)
            : deepLinkTaskId.replace(/["\\]/g, '');
        const targetRow = listContainer.querySelector(`.task-row[data-id="${safeTaskId}"]`)
            || document.querySelector(`[data-id="${safeTaskId}"]`);
        if (targetRow) {
            setTimeout(() => {
                const prefersReduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
                targetRow.scrollIntoView({ behavior: prefersReduced ? 'auto' : 'smooth', block: 'center' });
                const prevTransition = targetRow.style.transition;
                const prevBoxShadow = targetRow.style.boxShadow;
                const prevBg = targetRow.style.backgroundColor;
                targetRow.style.transition = 'box-shadow 0.3s ease, background-color 0.3s ease';
                targetRow.style.boxShadow = '0 0 0 2px var(--primary, #6366f1)';
                targetRow.style.backgroundColor = 'rgba(99, 102, 241, 0.08)';
                setTimeout(() => {
                    targetRow.style.boxShadow = prevBoxShadow;
                    targetRow.style.backgroundColor = prevBg;
                    setTimeout(() => {
                        targetRow.style.transition = prevTransition;
                    }, 350);
                }, 2600);
            }, 150);
        }
        taskUrlParams.delete('task_id');
        const cleanQuery = taskUrlParams.toString();
        const cleanUrl = window.location.pathname + (cleanQuery ? `?${cleanQuery}` : '') + window.location.hash;
        window.history.replaceState({}, document.title, cleanUrl);
    }

    // Helper so sánh theo sortVal
    function compareTasksBySort(a, b, sortVal) {
        const priorityWeights = { urgent: 4, high: 3, medium: 2, low: 1 };
        const overA = (a.classList.contains('is-overdue') && a.dataset.status !== 'completed') ? 1 : 0;
        const overB = (b.classList.contains('is-overdue') && b.dataset.status !== 'completed') ? 1 : 0;

        if (sortVal === 'due_asc') {
            if (overA !== overB) return overB - overA;
            const dateA = a.dataset.dueDate || '9999-12-31';
            const dateB = b.dataset.dueDate || '9999-12-31';
            if (dateA !== dateB) return dateA.localeCompare(dateB);
            return Number(b.dataset.id) - Number(a.dataset.id);
        } else if (sortVal === 'due_desc') {
            const dateA = a.dataset.dueDate || '0000-00-00';
            const dateB = b.dataset.dueDate || '0000-00-00';
            if (dateA !== dateB) return dateB.localeCompare(dateA);
            return Number(b.dataset.id) - Number(a.dataset.id);
        } else if (sortVal === 'priority_desc') {
            const pA = priorityWeights[a.dataset.priority] || 0;
            const pB = priorityWeights[b.dataset.priority] || 0;
            if (pA !== pB) return pB - pA;
            return Number(b.dataset.id) - Number(a.dataset.id);
        } else if (sortVal === 'created_asc') {
            const cA = a.dataset.createdAt || '';
            const cB = b.dataset.createdAt || '';
            if (cA && cB && cA !== cB) return cA.localeCompare(cB);
            return Number(a.dataset.id) - Number(b.dataset.id);
        } else {
            // created_desc
            const cA = a.dataset.createdAt || '';
            const cB = b.dataset.createdAt || '';
            if (cA && cB && cA !== cB) return cB.localeCompare(cA);
            return Number(b.dataset.id) - Number(a.dataset.id);
        }
    }

    // 1. Lọc và Tìm kiếm trực tiếp trên UI (Live Search + Multi-filter)
    function filterAndSortTasks() {
        const rawQuery = (searchInput?.value || '').trim();
        const query = rawQuery.toLowerCase();
        const normQuery = typeof removeVietnameseTones === 'function' ? removeVietnameseTones(query) : query;

        const pVal = priorityFilter?.value || 'all';
        const cVal = categoryFilter?.value || '';
        const sortVal = sortSelect?.value || 'created_desc';

        const rows = Array.from(listContainer.querySelectorAll('.task-row'));
        if (rows.length === 0) return;

        // 1.1 Sắp xếp:
        // Nếu có từ khóa tìm kiếm: ĐƯA CÁC CÔNG VIỆC KHỚP LÊN ĐẦU TIÊN
        if (rawQuery) {
            rows.sort((a, b) => {
                const titleA = (a.querySelector('.task-copy strong')?.textContent || '').toLowerCase();
                const descA = (a.querySelector('.task-desc-text')?.textContent || '').toLowerCase();
                const normA = typeof removeVietnameseTones === 'function' ? removeVietnameseTones(titleA + ' ' + descA) : (titleA + ' ' + descA);

                const titleB = (b.querySelector('.task-copy strong')?.textContent || '').toLowerCase();
                const descB = (b.querySelector('.task-desc-text')?.textContent || '').toLowerCase();
                const normB = typeof removeVietnameseTones === 'function' ? removeVietnameseTones(titleB + ' ' + descB) : (titleB + ' ' + descB);

                const normTitleA = typeof removeVietnameseTones === 'function' ? removeVietnameseTones(titleA) : titleA;
                const normTitleB = typeof removeVietnameseTones === 'function' ? removeVietnameseTones(titleB) : titleB;

                let scoreA = 0;
                if (titleA.startsWith(query) || normTitleA.startsWith(normQuery)) scoreA = 3;
                else if (titleA.includes(query) || normTitleA.includes(normQuery)) scoreA = 2;
                else if (descA.includes(query) || normA.includes(normQuery)) scoreA = 1;

                let scoreB = 0;
                if (titleB.startsWith(query) || normTitleB.startsWith(normQuery)) scoreB = 3;
                else if (titleB.includes(query) || normTitleB.includes(normQuery)) scoreB = 2;
                else if (descB.includes(query) || normB.includes(normQuery)) scoreB = 1;

                if (scoreA !== scoreB) {
                    return scoreB - scoreA; // Điểm khớp cao nhất lên đầu tiên
                }
                return compareTasksBySort(a, b, sortVal);
            });
        } else {
            // Không tìm kiếm: Sắp xếp theo lựa chọn sortVal
            rows.sort((a, b) => compareTasksBySort(a, b, sortVal));
        }

        // Đưa các dòng đã sắp xếp lại vào DOM ngay lập tức
        rows.forEach(r => listContainer.appendChild(r));

        let visibleCount = 0;

        // 1.2 Lọc theo đa điều kiện kết hợp
        rows.forEach(row => {
            const title = (row.querySelector('.task-copy strong')?.textContent || '').toLowerCase();
            const desc = (row.querySelector('.task-desc-text')?.textContent || '').toLowerCase();
            const status = row.dataset.status || 'pending';
            const priority = row.dataset.priority || 'medium';
            const categoryId = row.dataset.categoryId || '';
            const isOverdue = row.classList.contains('is-overdue');

            // Hỗ trợ tìm kiếm tiếng Việt có dấu và không dấu
            const rawText = title + ' ' + desc;
            const normText = typeof removeVietnameseTones === 'function' ? removeVietnameseTones(rawText) : rawText;

            const matchSearch = !rawQuery || rawText.includes(query) || normText.includes(normQuery);
            const matchPriority = (pVal === 'all') || (priority === pVal);
            const matchCategory = !cVal || (categoryId === cVal);

            let matchStatus = true;
            if (currentStatus === 'pending') {
                matchStatus = (status === 'pending');
            } else if (currentStatus === 'completed') {
                matchStatus = (status === 'completed');
            } else if (currentStatus === 'overdue') {
                matchStatus = (status === 'pending') && isOverdue;
            }

            const isShow = matchSearch && matchPriority && matchCategory && matchStatus;
            if (isShow) {
                row.classList.remove('d-none', 'is-hidden');
                row.style.setProperty('display', 'flex', 'important');
                visibleCount++;
            } else {
                row.classList.add('d-none', 'is-hidden');
                row.style.setProperty('display', 'none', 'important');
            }
        });

        // 1.3 Xử lý empty state khi không tìm thấy kết quả
        let noResultMsg = document.getElementById('taskNoResultMsg');
        if (visibleCount === 0) {
            if (!noResultMsg) {
                noResultMsg = document.createElement('div');
                noResultMsg.id = 'taskNoResultMsg';
                noResultMsg.className = 'py-5 text-center text-muted';
                noResultMsg.innerHTML = `
                    <i class="fa-solid fa-filter-circle-xmark fs-2 mb-2 d-block opacity-50"></i>
                    <div class="fw-bold fs-6">Không tìm thấy công việc phù hợp</div>
                    <small>Hãy thử đổi từ khóa tìm kiếm hoặc điều chỉnh lại các bộ lọc.</small>
                `;
                listContainer.appendChild(noResultMsg);
            }
            noResultMsg.classList.remove('d-none');
            noResultMsg.style.setProperty('display', 'block', 'important');
        } else if (noResultMsg) {
            noResultMsg.classList.add('d-none');
            noResultMsg.style.setProperty('display', 'none', 'important');
        }
    }

    // Helper kiểm tra một dòng có còn thỏa mãn tab/bộ lọc hiện tại không (dùng khi tick checkbox)
    window.checkAndFilterTaskRow = function(row) {
        if (!row) return;
        const status = row.dataset.status || 'pending';
        const isOverdue = row.classList.contains('is-overdue');

        let matchStatus = true;
        if (currentStatus === 'pending') {
            matchStatus = (status === 'pending');
        } else if (currentStatus === 'completed') {
            matchStatus = (status === 'completed');
        } else if (currentStatus === 'overdue') {
            matchStatus = (status === 'pending') && isOverdue;
        }

        if (!matchStatus) {
            row.classList.add('d-none', 'is-hidden');
            row.style.setProperty('display', 'none', 'important');
        } else {
            row.classList.remove('d-none', 'is-hidden');
            row.style.setProperty('display', 'flex', 'important');
        }
    };
    window.triggerTasksFilter = filterAndSortTasks;

    // Lắng nghe sự kiện tìm kiếm theo từng ký tự kèm Debounce 300ms
    let searchDebounceTimer = null;
    searchInput?.addEventListener('input', () => {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(() => {
            filterAndSortTasks();
        }, 300);
    });

    searchInput?.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            searchInput.value = '';
            filterAndSortTasks();
            searchInput.blur();
        } else if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(searchDebounceTimer);
            filterAndSortTasks();
        }
    });

    // Lọc theo mức độ ưu tiên: Cập nhật ngay lập tức
    priorityFilter?.addEventListener('change', () => {
        filterAndSortTasks();
    });

    // Lọc theo danh mục: Cập nhật ngay lập tức
    categoryFilter?.addEventListener('change', () => {
        filterAndSortTasks();
    });

    // Sắp xếp: Cập nhật ngay lập tức mà KHÔNG tải lại trang
    sortSelect?.addEventListener('change', () => {
        filterAndSortTasks();
    });

    // Chuyển đổi tab trạng thái: Cập nhật ngay lập tức
    statusTabs.forEach(tab => {
        tab.addEventListener('click', () => {
            statusTabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            currentStatus = tab.dataset.status || 'all';
            filterAndSortTasks();
        });
    });

    // 2. Mở Modal Thêm mới đầu việc
    btnOpenAdd?.addEventListener('click', () => {
        if (!taskForm) return;
        taskForm.reset();
        document.getElementById('taskModalId').value = '';
        if (dueDateInput) dueDateInput.value = getTodayYmd();
        if (startTimeInput) startTimeInput.value = '';
        if (endTimeInput) endTimeInput.value = '';
        if (repeatSelect) repeatSelect.value = 'none';
        setTaskEndDateExpanded(false);
        document.getElementById('taskModalLabel').innerHTML = '<i class="fa-regular fa-circle-check me-2 text-primary-accent"></i><span>Thêm đầu việc</span>';
        if (btnDeleteTask) btnDeleteTask.style.display = 'none';
        taskModal?.show();
    });

    // 3. Nút Sửa đầu việc từ danh sách
    document.querySelectorAll('.btn-task-edit-v2').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const id = btn.dataset.id;
            if (!id) return;

            fetch(`index.php?page=api-task-detail&id=${id}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success && data.data) {
                        const t = data.data;
                        document.getElementById('taskModalId').value = t.id;
                        document.getElementById('taskModalTitle').value = t.title || '';
                        document.getElementById('taskModalCategory').value = t.category_id || '';
                        if (dueDateInput) dueDateInput.value = t.due_date || getTodayYmd();
                        if (startTimeInput) startTimeInput.value = t.start_time ? String(t.start_time).substring(0, 5) : '';
                        if (endTimeInput) endTimeInput.value = t.end_time ? String(t.end_time).substring(0, 5) : '';
                        if (repeatSelect) repeatSelect.value = t.repeat_type || 'none';

                        const hasMulti = !!(t.end_date && t.end_date !== (t.due_date || ''));
                        setTaskEndDateExpanded(hasMulti, t.end_date || '');

                        document.getElementById('taskModalPriority').value = t.priority || 'medium';
                        document.getElementById('taskModalStatus').value = t.status || 'pending';
                        document.getElementById('taskModalDescription').value = t.description || '';

                        document.getElementById('taskModalLabel').innerHTML = '<i class="fa-solid fa-pen-to-square me-2 text-primary-accent"></i><span>Chỉnh sửa đầu việc</span>';
                        if (btnDeleteTask) btnDeleteTask.style.display = 'inline-block';
                        taskModal?.show();
                    } else {
                        window.Toast?.error(data.message || 'Không thể tải chi tiết đầu việc.');
                    }
                })
                .catch(() => window.Toast?.error('Lỗi kết nối khi tải chi tiết đầu việc.'));
        });
    });

    // 4. Submit form Thêm / Sửa đầu việc
    taskForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        const titleVal = document.getElementById('taskModalTitle')?.value.trim();
        if (!titleVal) {
            window.Toast?.warning('Vui lòng nhập tên đầu việc.', 'Thiếu thông tin');
            document.getElementById('taskModalTitle')?.focus();
            return;
        }

        const dueVal = dueDateInput?.value || '';
        const isMultiOpen = endDateCollapse && !endDateCollapse.classList.contains('d-none');
        const endVal = isMultiOpen ? (endDateInput?.value || '') : '';
        const sTime = startTimeInput?.value || '';
        const eTime = endTimeInput?.value || '';

        if (endVal && dueVal && endVal < dueVal) {
            window.Toast?.warning('Ngày kết thúc phải bằng hoặc sau ngày thực hiện.', 'Thời gian chưa hợp lệ');
            endDateInput?.focus();
            return;
        }

        if (sTime && eTime && (!endVal || endVal === dueVal) && eTime <= sTime) {
            window.Toast?.warning('Giờ kết thúc phải sau giờ bắt đầu.', 'Thời gian chưa hợp lệ');
            endTimeInput?.focus();
            return;
        }

        const idVal = document.getElementById('taskModalId')?.value;
        const payload = {
            id: idVal,
            csrf_token: document.getElementById('taskModalCsrf')?.value || getCsrfToken(),
            title: titleVal,
            category_id: document.getElementById('taskModalCategory')?.value || null,
            due_date: dueVal || null,
            end_date: endVal,
            start_time: sTime,
            end_time: eTime,
            repeat_type: repeatSelect?.value || 'none',
            priority: document.getElementById('taskModalPriority')?.value || 'medium',
            status: document.getElementById('taskModalStatus')?.value || 'pending',
            description: document.getElementById('taskModalDescription')?.value.trim() || ''
        };

        const submitBtn = document.getElementById('btnSaveTaskModal');
        const origText = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Đang lưu...';

        fetch('index.php?page=api-task-save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origText;

            if (data.success) {
                taskModal?.hide();
                window.refreshNotifications?.(data.unread_count);
                window.Toast?.success(data.message || 'Đã lưu đầu việc.');
                setTimeout(() => window.location.reload(), 600);
            } else {
                window.Toast?.error(data.message || 'Không thể lưu đầu việc.');
            }
        })
        .catch(() => {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origText;
            window.Toast?.error('Lỗi kết nối khi lưu đầu việc.');
        });
    });

    // 5. Nút Xóa công việc từ modal và từ danh sách
    function deleteTaskItem(id, cardElement = null) {
        const csrf = getCsrfToken();

        if (!id || !window.Swal) return;

        Swal.fire({
            title: 'Xóa công việc này?',
            text: 'Nhiệm vụ sẽ bị xóa vĩnh viễn khỏi danh sách của bạn.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#e46e6e',
            cancelButtonColor: '#8589a5',
            confirmButtonText: '<i class="fa-solid fa-trash-can me-1"></i> Xóa ngay',
            cancelButtonText: 'Hủy bỏ'
        }).then(result => {
            if (result.isConfirmed) {
                fetch('index.php?page=api-task-delete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: id, csrf_token: csrf })
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        taskModal?.hide();
                        window.Toast?.success('Đã xóa công việc thành công!');
                        if (cardElement) {
                            cardElement.remove();
                        } else {
                            document.querySelector(`.task-row[data-id="${id}"]`)?.remove();
                        }
                        if (data.stats) updateTaskStatsUI(data.stats);
                        window.refreshNotifications?.(data.unread_count);
                    } else {
                        window.Toast?.error(data.message || 'Không thể xóa công việc.');
                    }
                })
                .catch(() => window.Toast?.error('Lỗi kết nối khi xóa công việc.'));
            }
        });
    }

    btnDeleteTask?.addEventListener('click', () => {
        const id = document.getElementById('taskModalId')?.value;
        if (id) deleteTaskItem(id);
    });

    document.querySelectorAll('.btn-task-delete-v2').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const id = btn.dataset.id;
            const row = btn.closest('.task-row');
            if (id) deleteTaskItem(id, row);
        });
    });

    if (currentStatus !== 'all' || (searchInput && searchInput.value.trim() !== '') || (priorityFilter && priorityFilter.value !== 'all') || (categoryFilter && categoryFilter.value !== '')) {
        filterAndSortTasks();
    }
}

function updateTaskStatsUI(stats) {
    if (!stats) return;
    const pBadge = document.getElementById('taskStatPercentBadge');
    const pBar = document.getElementById('taskStatProgressBar');
    const compCount = document.getElementById('taskStatCompletedCount');
    const pendCount = document.getElementById('taskStatPendingCount');
    const totalCount = document.getElementById('taskStatTotalCount');

    const sComp = document.getElementById('statCompletedNum');
    const sPend = document.getElementById('statPendingNum');
    const sOver = document.getElementById('statOverdueNum');
    const sUrg = document.getElementById('statUrgentNum');

    const tabAll = document.getElementById('tabCountAll');
    const tabPend = document.getElementById('tabCountPending');
    const tabComp = document.getElementById('tabCountCompleted');
    const tabOver = document.getElementById('tabCountOverdue');

    const pct = stats.progress_percent ?? 0;
    if (pBadge) pBadge.textContent = `${pct}%`;
    if (pBar) {
        pBar.style.width = `${pct}%`;
        pBar.setAttribute('aria-valuenow', pct);
    }
    if (compCount) compCount.textContent = stats.completed ?? 0;
    if (pendCount) pendCount.textContent = stats.pending ?? 0;
    if (totalCount) totalCount.textContent = stats.total ?? 0;

    if (sComp) sComp.textContent = stats.completed ?? 0;
    if (sPend) sPend.textContent = stats.pending ?? 0;
    if (sOver) sOver.textContent = stats.overdue ?? 0;
    if (sUrg) sUrg.textContent = stats.urgent ?? 0;

    if (tabAll) tabAll.textContent = stats.total ?? 0;
    if (tabPend) tabPend.textContent = stats.pending ?? 0;
    if (tabComp) tabComp.textContent = stats.completed ?? 0;
    if (tabOver) tabOver.textContent = stats.overdue ?? 0;

    // Cập nhật banner cảnh báo deadline trên trang Tasks
    const taskBanner = document.getElementById('taskOverdueBanner');
    const taskBannerNum = document.getElementById('taskOverdueBannerNum');
    if (taskBanner) {
        if ((stats.overdue ?? 0) > 0) {
            taskBanner.style.setProperty('display', 'flex', 'important');
            if (taskBannerNum) taskBannerNum.textContent = stats.overdue;
        } else {
            taskBanner.style.setProperty('display', 'none', 'important');
        }
    }

    // Cập nhật thẻ thống kê trên Dashboard nếu đang ở trang Dashboard
    const dashPending = document.getElementById('dashCard_pending_val');
    const dashCompleted = document.getElementById('dashCard_completed_val');
    const dashCompletedChange = document.getElementById('dashCard_completed_change');
    const dashPendingChange = document.getElementById('dashCard_pending_change');

    if (dashPending) {
        dashPending.textContent = String(stats.pending ?? 0).padStart(2, '0');
        if (dashPendingChange) {
            dashPendingChange.innerHTML = `<i class="fa-solid fa-arrow-trend-up"></i> ${stats.overdue > 0 ? `Quá hạn: ${stats.overdue} việc` : 'Cần xử lý'}`;
        }
    }
    if (dashCompleted) {
        dashCompleted.textContent = String(stats.completed ?? 0).padStart(2, '0');
        if (dashCompletedChange) {
            dashCompletedChange.innerHTML = `<i class="fa-solid fa-arrow-trend-up"></i> ${stats.total > 0 ? `Tiến độ: ${pct}%` : 'Đã hoàn tất'}`;
        }
    }
}

function fillAndOpenEventModal(event) {
    if (typeof window.openEditEventModal === 'function') {
        window.openEditEventModal({
            id: event.id,
            title: event.title,
            extendedProps: {
                category_id: event.category_id,
                location: event.location,
                priority: event.priority,
                status: event.status,
                description: event.description,
                reminder_at: event.reminder_at,
                reminder_minutes: event.reminder_minutes,
                repeat_type: event.repeat_type || 'none',
                raw_start: event.start_time ? String(event.start_time).replace(' ', 'T') : '',
                raw_end: event.end_time ? String(event.end_time).replace(' ', 'T') : ''
            }
        });
    }
}

/**
 * ===== TRANG DANH MỤC (CATEGORIES) NÂNG CAO CÓ BIỂU TƯỢNG =====
 */
function initCategoriesPage() {
    const btnAdd = document.getElementById('btnOpenAddCategoryModal');
    const modalEl = document.getElementById('categoryModal');
    if (!btnAdd || !modalEl) return;

    const modal = new bootstrap.Modal(modalEl);
    const form = document.getElementById('categoryForm');
    const nameInput = document.getElementById('categoryName');
    const colorPicker = document.getElementById('categoryColor');
    const colorHex = document.getElementById('categoryColorHex');
    const iconInput = document.getElementById('categoryIcon');
    const idInput = document.getElementById('categoryId');
    const modalTitle = document.getElementById('categoryModalLabel');
    const iconButtons = document.querySelectorAll('.icon-select-btn');

    // Live preview elements
    const previewName = document.getElementById('catPreviewName');
    const previewIconBox = document.getElementById('catPreviewIcon');

    function updatePreview() {
        const nameVal = nameInput.value.trim() || 'Tên danh mục';
        const colorVal = colorPicker.value || '#6658e8';
        const iconVal = iconInput.value || 'fa-folder';

        if (previewName) previewName.textContent = nameVal;
        if (previewIconBox) {
            previewIconBox.style.backgroundColor = `${colorVal}20`;
            previewIconBox.style.color = colorVal;
            previewIconBox.innerHTML = `<i class="fa-solid ${iconVal}"></i>`;
        }
    }

    // Lắng nghe thay đổi tên & màu để live preview
    nameInput?.addEventListener('input', updatePreview);
    colorPicker?.addEventListener('input', () => {
        colorHex.value = colorPicker.value;
        updatePreview();
    });
    colorHex?.addEventListener('input', () => {
        if (/^#[0-9A-Fa-f]{6}$/.test(colorHex.value)) {
            colorPicker.value = colorHex.value;
            updatePreview();
        }
    });

    // Preset color buttons
    document.querySelectorAll('.preset-color-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const c = btn.dataset.color;
            if (c) {
                colorPicker.value = c;
                colorHex.value = c;
                updatePreview();
            }
        });
    });

    // Icon Picker buttons
    iconButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            iconButtons.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            const chosenIcon = btn.dataset.icon || 'fa-folder';
            if (iconInput) iconInput.value = chosenIcon;
            updatePreview();
        });
    });

    // Mở modal thêm mới
    btnAdd.addEventListener('click', () => {
        form.reset();
        idInput.value = '';
        colorPicker.value = '#6658e8';
        colorHex.value = '#6658e8';
        iconInput.value = 'fa-folder';
        iconButtons.forEach(b => b.classList.toggle('active', b.dataset.icon === 'fa-folder'));
        modalTitle.innerHTML = '<i class="fa-solid fa-layer-group me-2 text-primary"></i>Thêm danh mục mới';
        updatePreview();
        modal.show();
    });

    // Nút Sửa danh mục
    document.querySelectorAll('.btn-cat-edit').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const card = btn.closest('.category-card');
            const isSystem = card.dataset.system === '1';

            if (isSystem) {
                window.Toast?.warning('Danh mục mặc định của hệ thống không thể chỉnh sửa.');
                return;
            }

            idInput.value = card.dataset.id;
            nameInput.value = card.dataset.name;
            const c = card.dataset.color || '#6658e8';
            colorPicker.value = c;
            colorHex.value = c;
            const ic = card.dataset.icon || 'fa-folder';
            iconInput.value = ic;

            iconButtons.forEach(b => b.classList.toggle('active', b.dataset.icon === ic));
            modalTitle.innerHTML = '<i class="fa-solid fa-pen-to-square me-2 text-primary"></i>Chỉnh sửa danh mục';
            updatePreview();
            modal.show();
        });
    });

    // Submit form Thêm / Sửa
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        const nameVal = nameInput.value.trim();
        if (!nameVal) {
            window.Toast?.warning('Vui lòng nhập tên danh mục!', 'Thiếu thông tin');
            return;
        }

        const payload = {
            id: idInput.value,
            name: nameVal,
            color: colorPicker.value,
            icon: iconInput.value || 'fa-folder',
            csrf_token: document.getElementById('categoryCsrf')?.value || ''
        };

        const submitBtn = document.getElementById('btnSaveCategory');
        submitBtn.disabled = true;

        fetch('index.php?page=api-category-save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            submitBtn.disabled = false;
            if (data.success) {
                modal.hide();
                window.Toast?.success(data.message || (payload.id ? 'Sửa danh mục thành công!' : 'Thêm danh mục thành công!'));
                setTimeout(() => window.location.reload(), 800);
            } else {
                window.Toast?.error(data.message || 'Không thể lưu danh mục.');
            }
        })
        .catch(() => {
            submitBtn.disabled = false;
            window.Toast?.error('Lỗi kết nối khi lưu danh mục.');
        });
    });

    // Nút Xóa danh mục
    document.querySelectorAll('.btn-cat-delete').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const card = btn.closest('.category-card');
            const id = card.dataset.id;
            const csrf = document.getElementById('categoryCsrf')?.value || '';

            if (id && window.Swal) {
                Swal.fire({
                    title: 'Xóa danh mục này?',
                    text: 'Các lịch trình và công việc thuộc danh mục này sẽ tự động chuyển về "Chưa phân loại".',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#e46e6e',
                    cancelButtonColor: '#8589a5',
                    confirmButtonText: '<i class="fa-solid fa-trash-can me-1"></i> Xóa ngay',
                    cancelButtonText: 'Hủy bỏ'
                }).then(result => {
                    if (result.isConfirmed) {
                        fetch('index.php?page=api-category-delete', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ id: id, csrf_token: csrf })
                        })
                        .then(res => res.json())
                        .then(data => {
                            if (data.success) {
                                window.Toast?.success('Xóa danh mục thành công!');
                                card.remove();
                            } else {
                                window.Toast?.error(data.message || 'Không thể xóa danh mục.');
                            }
                        })
                        .catch(() => window.Toast?.error('Lỗi kết nối khi xóa danh mục.'));
                    }
                });
            }
        });
    });
}

/**
 * ===== TRANG CÀI ĐẶT (SETTINGS) & BROWSER NOTIFICATION API =====
 */
function initSettingsPage() {
    const profileForm = document.getElementById('profileForm');
    profileForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        const name = document.getElementById('profileName')?.value.trim();
        const csrf = profileForm.querySelector('input[name="csrf_token"]')?.value || '';

        if (!name) {
            window.Toast?.warning('Vui lòng nhập họ và tên của bạn!', 'Lưu ý!');
            return;
        }

        const btn = document.getElementById('btnSaveProfile');
        btn.disabled = true;

        fetch('index.php?page=api-settings-save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ name: name, csrf_token: csrf })
        })
        .then(res => res.json())
        .then(data => {
            btn.disabled = false;
            if (data.success) {
                window.Toast?.success(data.message || 'Cập nhật thông tin cá nhân thành công!');
                window.refreshNotifications?.(data.unread_count);
            } else {
                window.Toast?.error(data.message || 'Không thể cập nhật thông tin.');
            }
        })
        .catch(() => {
            btn.disabled = false;
            window.Toast?.error('Lỗi kết nối khi cập nhật thông tin.');
        });
    });

    // Quản lý Browser Notification API
    const permBadge = document.getElementById('browserNotifPermissionBadge');
    const prefSwitch = document.getElementById('prefBrowserNotif');
    const btnEnable = document.getElementById('btnEnableBrowserNotif');
    const btnTest = document.getElementById('btnTestBrowserNotif');
    const unblockGuide = document.getElementById('browserNotifUnblockGuide');

    function updatePermissionBadge() {
        if (!permBadge) return;
        if (!('Notification' in window)) {
            permBadge.textContent = 'Trình duyệt không hỗ trợ';
            permBadge.className = 'badge bg-secondary-subtle text-secondary';
            if (prefSwitch) prefSwitch.disabled = true;
            if (btnEnable) btnEnable.disabled = true;
            if (unblockGuide) unblockGuide.style.display = 'none';
            return;
        }

        const perm = Notification.permission;
        const isStoredOn = localStorage.getItem('personalCalendarBrowserNotif') !== 'false';

        if (perm === 'granted') {
            if (localStorage.getItem('personalCalendarBrowserNotif') === null) {
                localStorage.setItem('personalCalendarBrowserNotif', 'true');
            }
            permBadge.innerHTML = '<i class="fa-solid fa-check me-1"></i> Đã cấp quyền (Sẵn sàng)';
            permBadge.className = 'badge bg-success-subtle text-success';
            if (prefSwitch) prefSwitch.checked = isStoredOn;
            if (btnEnable) {
                btnEnable.innerHTML = '<i class="fa-solid fa-check me-1"></i> Quyền thông báo đã sẵn sàng';
                btnEnable.classList.remove('btn-primary-soft', 'btn-warning-subtle', 'text-warning');
                btnEnable.classList.add('btn-light', 'text-success');
            }
            if (unblockGuide) unblockGuide.style.display = 'none';
        } else if (perm === 'denied') {
            permBadge.innerHTML = '<i class="fa-solid fa-ban me-1"></i> Bị từ chối trong Cài đặt trình duyệt';
            permBadge.className = 'badge bg-danger-subtle text-danger';
            if (prefSwitch) prefSwitch.checked = false;
            if (btnEnable) {
                btnEnable.innerHTML = '<i class="fa-solid fa-triangle-exclamation me-1"></i> Đã bị chặn - Xem cách mở lại';
                btnEnable.classList.remove('btn-primary-soft', 'btn-light', 'text-success');
                btnEnable.classList.add('btn-warning-subtle', 'text-warning');
            }
            if (unblockGuide) unblockGuide.style.display = 'block';
        } else {
            permBadge.innerHTML = '<i class="fa-regular fa-clock me-1"></i> Chưa cấp quyền';
            permBadge.className = 'badge bg-warning-subtle text-warning';
            if (prefSwitch) prefSwitch.checked = false;
            if (btnEnable) {
                btnEnable.innerHTML = '<i class="fa-solid fa-bell me-1"></i> Bật & Cấp quyền thông báo';
                btnEnable.classList.remove('btn-light', 'btn-warning-subtle', 'text-success', 'text-warning');
                btnEnable.classList.add('btn-primary-soft');
            }
            if (unblockGuide) unblockGuide.style.display = 'none';
        }
    }

    updatePermissionBadge();

    // Xin quyền khi người dùng chủ động bấm
    btnEnable?.addEventListener('click', () => {
        if (!('Notification' in window)) {
            window.Toast?.warning('Trình duyệt hiện tại không hỗ trợ Notification API.');
            return;
        }

        if (Notification.permission === 'denied') {
            if (unblockGuide) {
                unblockGuide.style.display = 'block';
                unblockGuide.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            window.Toast?.warning(
                'Trình duyệt đang chặn quyền thông báo. Hãy xem khung hướng dẫn màu vàng bên dưới để mở lại.',
                'Cần mở khóa trình duyệt'
            );
            return;
        }

        Notification.requestPermission().then(permission => {
            updatePermissionBadge();
            if (permission === 'granted') {
                localStorage.setItem('personalCalendarBrowserNotif', 'true');
                if (prefSwitch) prefSwitch.checked = true;
                window.Toast?.success('Đã cấp quyền thông báo trình duyệt thành công!');
                try {
                    new Notification('Personal Calendar', {
                        body: 'Bạn đã kích hoạt thành công tính năng thông báo trình duyệt!',
                        icon: 'https://cdn-icons-png.flaticon.com/512/3652/3652191.png'
                    });
                } catch (e) {}
            } else if (permission === 'denied') {
                localStorage.setItem('personalCalendarBrowserNotif', 'false');
                window.Toast?.warning('Bạn đã từ chối quyền. Ứng dụng vẫn gửi thông báo qua chuông và Toast bên trong website.', 'Đã từ chối quyền');
            }
        });
    });

    // Nút thử nghiệm thông báo (hoạt động 100% kể cả khi bị chặn trình duyệt)
    btnTest?.addEventListener('click', () => {
        const csrf = getCsrfToken();
        btnTest.disabled = true;

        // 1. Phát chuông thông báo âm thanh nếu đang bật
        if (localStorage.getItem('personalCalendarSound') !== 'false') {
            playNotificationChime();
        }

        // 2. Gửi request POST kèm CSRF tạo thông báo in-app trong database & cập nhật chuông
        fetch('index.php?page=api-notifications-test', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({ csrf_token: csrf })
        })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    window.refreshNotifications?.(data.unread_count);
                    window.Toast?.success(
                        data.message || 'Thông báo thử nghiệm in-app thành công! Hãy kiểm tra biểu tượng quả chuông trên thanh điều hướng.',
                        data.title || 'Thử nghiệm hệ thống'
                    );

                    // 3. Nếu trình duyệt đã cấp quyền Notification, phát thêm thông báo native
                    if ('Notification' in window && Notification.permission === 'granted' && localStorage.getItem('personalCalendarBrowserNotif') !== 'false') {
                        try {
                            const bNotif = new Notification(data.title || 'Lịch trình sắp bắt đầu: Họp rà soát tiến độ', {
                                body: data.message || 'Sự kiện sẽ bắt đầu sau 15 phút tại Phòng họp A. Vui lòng chuẩn bị tài liệu!',
                                icon: 'https://cdn-icons-png.flaticon.com/512/3652/3652191.png'
                            });
                            bNotif.onclick = function() {
                                window.focus();
                            };
                        } catch (e) {}
                    } else if ('Notification' in window && Notification.permission === 'denied') {
                        setTimeout(() => {
                            window.Toast?.info(
                                'Gợi ý: Thông báo in-app (chuông & toast) hoạt động 100%! Để hiện thêm pop-up Windows, hãy mở lại quyền ở icon ổ khóa trên thanh địa chỉ.',
                                'Quyền trình duyệt',
                                7000
                            );
                        }, 1200);
                    }
                } else {
                    window.Toast?.error(data.message || 'Không thể gửi thông báo thử nghiệm.');
                }
            })
            .catch(() => {
                window.Toast?.error('Lỗi kết nối máy chủ khi gửi thông báo thử nghiệm.');
            })
            .finally(() => {
                btnTest.disabled = false;
            });
    });

    // Switch bật tắt
    prefSwitch?.addEventListener('change', () => {
        if (prefSwitch.checked) {
            if (Notification.permission === 'granted') {
                localStorage.setItem('personalCalendarBrowserNotif', 'true');
                window.Toast?.success('Đã bật nhận thông báo trình duyệt.');
            } else {
                btnEnable?.click();
            }
        } else {
            localStorage.setItem('personalCalendarBrowserNotif', 'false');
            window.Toast?.info('Đã tắt nhận thông báo qua trình duyệt.');
        }
    });

    // Form tùy chọn in-app
    const prefForm = document.getElementById('preferencesForm');
    const soundSwitch = document.getElementById('prefSound');
    const reminderSwitch = document.getElementById('prefReminder');
    const autoRestSwitch = document.getElementById('prefAutoRest');

    // Khởi tạo giá trị đã lưu
    if (soundSwitch) soundSwitch.checked = localStorage.getItem('personalCalendarSound') !== 'false';
    if (reminderSwitch) reminderSwitch.checked = localStorage.getItem('personalCalendarToastReminder') !== 'false';
    if (autoRestSwitch) autoRestSwitch.checked = localStorage.getItem('personalCalendarAutoRest') === 'true';

    prefForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        localStorage.setItem('personalCalendarSound', soundSwitch?.checked ? 'true' : 'false');
        localStorage.setItem('personalCalendarToastReminder', reminderSwitch?.checked ? 'true' : 'false');
        localStorage.setItem('personalCalendarAutoRest', autoRestSwitch?.checked ? 'true' : 'false');
        window.Toast?.success('Lưu các tùy chọn nhắc nhở thành công!');
    });

    // Ẩn / hiện mật khẩu
    document.querySelectorAll('.btn-toggle-pwd').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const targetId = btn.dataset.target;
            const input = document.getElementById(targetId);
            if (!input) return;
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            const icon = btn.querySelector('i');
            if (icon) {
                icon.className = isPassword ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
            }
        });
    });

    // Form Đổi mật khẩu & Bảo mật
    const pwdForm = document.getElementById('changePasswordForm');
    pwdForm?.addEventListener('submit', (e) => {
        e.preventDefault();
        const currentPassword = document.getElementById('currentPassword')?.value || '';
        const newPassword = document.getElementById('newPassword')?.value || '';
        const confirmPassword = document.getElementById('confirmPassword')?.value || '';
        const csrf = getCsrfToken();

        if (!currentPassword || !newPassword || !confirmPassword) {
            window.Toast?.warning('Vui lòng điền đầy đủ các thông tin mật khẩu!', 'Lưu ý!');
            return;
        }

        if (newPassword.length < 6) {
            window.Toast?.warning('Mật khẩu mới phải có tối thiểu 6 ký tự!', 'Mật khẩu quá ngắn');
            return;
        }

        if (newPassword !== confirmPassword) {
            window.Toast?.error('Mật khẩu xác nhận không khớp với mật khẩu mới!', 'Không khớp');
            return;
        }

        if (currentPassword === newPassword) {
            window.Toast?.warning('Mật khẩu mới không được trùng với mật khẩu hiện tại!', 'Lưu ý');
            return;
        }

        const btn = document.getElementById('btnChangePassword');
        const originalText = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>Đang xử lý...';
        }

        fetch('index.php?page=api-change-password', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify({
                current_password: currentPassword,
                new_password: newPassword,
                confirm_password: confirmPassword,
                csrf_token: csrf
            })
        })
        .then(res => res.json())
        .then(data => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
            if (data.success) {
                window.Toast?.success(data.message || 'Đổi mật khẩu thành công!');
                pwdForm.reset();
                document.querySelectorAll('.btn-toggle-pwd').forEach(b => {
                    const inp = document.getElementById(b.dataset.target);
                    if (inp) inp.type = 'password';
                    const ic = b.querySelector('i');
                    if (ic) ic.className = 'fa-regular fa-eye';
                });
                window.refreshNotifications?.(data.unread_count);
            } else {
                window.Toast?.error(data.message || 'Không thể đổi mật khẩu.');
            }
        })
        .catch(() => {
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
            window.Toast?.error('Lỗi kết nối khi cập nhật mật khẩu.');
        });
    });
}

/**
 * ===== TRANG CHIA SẺ LỊCH (SHARE) =====
 */
function initSharePage() {
    const shareInput = document.getElementById('shareLinkInput');
    const btnCopy = document.getElementById('btnCopyShareLink');
    const togglePublic = document.getElementById('togglePublicShare');
    const toggleDetails = document.getElementById('togglePublicDetails');
    const statusPill = document.getElementById('publicShareStatusPill');
    const previewBtn = document.getElementById('btnPreviewPublicShare');
    const regenBtn = document.getElementById('btnRegenerateShareLink');
    const sharedUsersList = document.getElementById('sharedUsersList');
    const sharedUsersEmpty = document.getElementById('sharedUsersEmpty');

    const syncPublicShareUI = (publicShare, shareUrl) => {
        if (shareUrl && shareInput) {
            shareInput.value = shareUrl;
        }
        if (shareUrl && previewBtn) {
            previewBtn.setAttribute('href', shareUrl);
        }
        if (publicShare && statusPill) {
            const enabled = !!publicShare.is_enabled;
            statusPill.textContent = enabled ? 'Đang bật' : 'Đang tắt';
            statusPill.classList.toggle('is-on', enabled);
            statusPill.classList.toggle('is-off', !enabled);
            previewBtn?.classList.toggle('disabled', !enabled);
        }
    };

    const savePublicSettings = async () => {
        if (!togglePublic || !toggleDetails) return;
        const csrf = getCsrfToken();
        try {
            const res = await fetch('index.php?page=api-share-public-toggle', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({
                    is_enabled: togglePublic.checked ? 1 : 0,
                    show_details: toggleDetails.checked ? 1 : 0,
                    csrf_token: csrf
                })
            });
            const data = await res.json();
            if (data.success) {
                syncPublicShareUI(data.public_share, data.share_url);
                window.Toast?.success(data.message || 'Đã cập nhật cài đặt chia sẻ.');
            } else {
                window.Toast?.error(data.message || 'Không thể lưu cài đặt chia sẻ.');
            }
        } catch (err) {
            window.Toast?.error('Lỗi kết nối khi cập nhật cài đặt chia sẻ.');
        }
    };

    togglePublic?.addEventListener('change', savePublicSettings);
    toggleDetails?.addEventListener('change', savePublicSettings);

    btnCopy?.addEventListener('click', () => {
        const link = shareInput?.value;
        if (link && navigator.clipboard) {
            navigator.clipboard.writeText(link).then(() => {
                window.Toast?.success('Đã sao chép liên kết chia sẻ lịch vào bộ nhớ tạm!');
            }).catch(() => {
                shareInput?.select();
                window.Toast?.info('Liên kết: ' + link);
            });
        } else if (link) {
            shareInput?.select();
            document.execCommand?.('copy');
            window.Toast?.success('Đã sao chép liên kết chia sẻ lịch vào bộ nhớ tạm!');
        }
    });

    regenBtn?.addEventListener('click', () => {
        const doRegen = async () => {
            const csrf = getCsrfToken();
            try {
                const res = await fetch('index.php?page=api-share-regenerate', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrf
                    },
                    body: JSON.stringify({ csrf_token: csrf })
                });
                const data = await res.json();
                if (data.success) {
                    syncPublicShareUI(data.public_share, data.share_url);
                    window.Toast?.success(data.message || 'Đã tạo liên kết công khai mới!');
                } else {
                    window.Toast?.error(data.message || 'Không thể tạo liên kết mới.');
                }
            } catch (err) {
                window.Toast?.error('Lỗi kết nối khi đổi mã liên kết.');
            }
        };

        if (window.Swal) {
            Swal.fire({
                title: 'Tạo liên kết công khai mới?',
                text: 'Liên kết cũ sẽ ngừng hoạt động ngay lập tức và những người đang giữ link cũ sẽ không xem được nữa.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#c2410c',
                cancelButtonColor: '#71717a',
                confirmButtonText: 'Đổi link mới',
                cancelButtonText: 'Hủy'
            }).then(result => {
                if (result.isConfirmed) doRegen();
            });
        } else {
            doRegen();
        }
    });

    const renderCollaboratorRow = (record) => {
        if (!record || !sharedUsersList) return;
        sharedUsersEmpty?.classList.add('d-none');

        const existing = sharedUsersList.querySelector(`.share-user-row[data-share-id="${record.id}"]`);
        const isEdit = record.role === 'edit';
        const roleHtml = isEdit
            ? '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">Quyền chỉnh sửa</span>'
            : '<span class="badge bg-secondary-subtle text-dark border">Chỉ xem</span>';

        if (existing) {
            const roleWrap = existing.querySelector('.share-role-wrap');
            if (roleWrap) roleWrap.innerHTML = roleHtml;
            const copyBtn = existing.querySelector('.btn-copy-collab-link');
            if (copyBtn && record.share_url) copyBtn.dataset.url = record.share_url;
            return;
        }

        const firstLetter = escapeHtml((record.shared_email || '?').charAt(0).toUpperCase());
        const row = document.createElement('div');
        row.className = 'd-flex align-items-center justify-content-between p-3 rounded border share-user-row';
        row.style.background = 'var(--surface-2)';
        row.dataset.shareId = String(record.id);
        row.innerHTML = `
            <div class="d-flex align-items-center gap-3">
                <div class="avatar" style="width: 34px; height: 34px; font-size: 11px; background: #e0e7ff; color: #4338ca; font-weight: 700;">${firstLetter}</div>
                <div>
                    <strong class="d-block" style="font-size: 12px;">${escapeHtml(record.shared_email)}</strong>
                    <small class="text-muted share-role-wrap">${roleHtml}</small>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-light btn-copy-collab-link" data-url="${escapeHtml(record.share_url || '')}" title="Sao chép liên kết riêng của cộng tác viên">
                    <i class="fa-regular fa-copy"></i> Link
                </button>
                <button type="button" class="btn btn-sm btn-light text-danger btn-revoke-share" data-id="${Number(record.id)}" title="Hủy quyền chia sẻ">
                    <i class="fa-solid fa-user-xmark"></i> Hủy
                </button>
            </div>
        `;
        sharedUsersEmpty?.insertAdjacentElement('afterend', row);
    };

    const inviteForm = document.getElementById('inviteUserForm');
    inviteForm?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const email = document.getElementById('inviteEmail')?.value.trim() || '';
        const role = document.getElementById('inviteRole')?.value || 'view';
        if (!email) {
            window.Toast?.warning('Vui lòng nhập địa chỉ email người nhận!', 'Thiếu thông tin');
            return;
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            window.Toast?.warning('Địa chỉ email không đúng định dạng!', 'Email không hợp lệ');
            return;
        }

        const submitBtn = document.getElementById('btnSendInvite');
        const origHtml = submitBtn?.innerHTML || '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>Đang xử lý...';
        }

        const csrf = getCsrfToken();
        try {
            const res = await fetch('index.php?page=api-share-invite', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({ email, role, csrf_token: csrf })
            });
            const data = await res.json();
            if (data.success) {
                if (data.share) renderCollaboratorRow(data.share);
                if (data.email_sent) {
                    window.Toast?.success(data.message || `Đã gửi email mời tới ${email}!`, 'Đã gửi email');
                } else if (data.smtp_configured) {
                    window.Toast?.warning(data.message || 'Đã lưu danh sách nhưng gửi email thất bại.', 'Cảnh báo SMTP');
                } else {
                    window.Toast?.info(data.message || `Đã lưu ${email} vào danh sách chia sẻ.`, 'Đã lưu danh sách');
                }
                inviteForm.reset();
            } else {
                window.Toast?.error(data.message || 'Không thể chia sẻ lịch.');
            }
        } catch (err) {
            window.Toast?.error('Lỗi kết nối khi lưu lời mời chia sẻ.');
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origHtml;
            }
        }
    });

    sharedUsersList?.addEventListener('click', (e) => {
        const copyBtn = e.target.closest('.btn-copy-collab-link');
        if (copyBtn) {
            e.stopPropagation();
            const link = copyBtn.dataset.url || '';
            if (!link) {
                window.Toast?.warning('Chưa có liên kết riêng cho cộng tác viên này.');
                return;
            }
            if (navigator.clipboard?.writeText) {
                navigator.clipboard.writeText(link).then(() => {
                    window.Toast?.success('Đã sao chép liên kết truy cập riêng!');
                }).catch(() => {
                    window.prompt('Sao chép liên kết bên dưới:', link);
                });
            } else {
                window.prompt('Sao chép liên kết bên dưới:', link);
            }
            return;
        }

        const btn = e.target.closest('.btn-revoke-share');
        if (!btn) return;
        e.stopPropagation();

        const row = btn.closest('.share-user-row');
        const shareId = Number(btn.dataset.id || row?.dataset.shareId || 0);
        if (!shareId) return;

        const doRevoke = async () => {
            const csrf = getCsrfToken();
            try {
                const res = await fetch('index.php?page=api-share-revoke', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrf
                    },
                    body: JSON.stringify({ id: shareId, csrf_token: csrf })
                });
                const data = await res.json();
                if (data.success) {
                    row?.remove();
                    if (!sharedUsersList.querySelector('.share-user-row')) {
                        sharedUsersEmpty?.classList.remove('d-none');
                    }
                    window.Toast?.success(data.message || 'Đã hủy quyền chia sẻ lịch thành công!');
                } else {
                    window.Toast?.error(data.message || 'Không thể hủy quyền chia sẻ.');
                }
            } catch (err) {
                window.Toast?.error('Lỗi kết nối khi hủy quyền chia sẻ.');
            }
        };

        if (window.Swal) {
            Swal.fire({
                title: 'Hủy quyền chia sẻ?',
                text: 'Người dùng này sẽ không thể xem hoặc chỉnh sửa lịch trình của bạn nữa.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#71717a',
                confirmButtonText: 'Hủy chia sẻ',
                cancelButtonText: 'Đóng'
            }).then(result => {
                if (result.isConfirmed) doRevoke();
            });
        } else {
            doRevoke();
        }
    });

    document.getElementById('btnOpenInviteModal')?.addEventListener('click', () => {
        document.getElementById('inviteEmail')?.focus();
        window.Toast?.info('Vui lòng điền email và quyền hạn ở khung bên dưới để gửi lời mời.');
    });

    // Quản lý đường dẫn chia sẻ từng sự kiện & theo ngày trên trang Chia sẻ lịch
    const scopedList = document.getElementById('scopedShareLinksList');
    const scopedEmpty = document.getElementById('scopedShareLinksEmpty');
    const btnDeleteAllScoped = document.getElementById('btnDeleteAllScopedLinks');

    btnDeleteAllScoped?.addEventListener('click', () => {
        if (!scopedList?.querySelector('.scoped-share-row')) return;

        const runDeleteAll = async () => {
            const csrf = getCsrfToken();
            btnDeleteAllScoped.disabled = true;
            try {
                const res = await fetch('index.php?page=api-share-link-delete-all', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({ csrf_token: csrf })
                });
                const data = await res.json();
                if (data.success) {
                    scopedList.querySelectorAll('.scoped-share-row').forEach(r => r.remove());
                    scopedEmpty?.classList.remove('d-none');
                    window.Toast?.success(data.message || 'Đã xóa toàn bộ đường dẫn chia sẻ.');
                } else {
                    btnDeleteAllScoped.disabled = false;
                    window.Toast?.error(data.message || 'Không thể xóa đường dẫn chia sẻ.');
                }
            } catch {
                btnDeleteAllScoped.disabled = false;
                window.Toast?.error('Lỗi kết nối khi xóa toàn bộ đường dẫn chia sẻ.');
            }
        };

        if (window.Swal) {
            Swal.fire({
                title: 'Xóa tất cả đường dẫn chia sẻ?',
                text: 'Toàn bộ đường dẫn chia sẻ sự kiện và theo ngày sẽ bị xóa vĩnh viễn và ngừng hoạt động ngay.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#71717a',
                confirmButtonText: 'Xóa tất cả',
                cancelButtonText: 'Hủy'
            }).then((r) => { if (r.isConfirmed) runDeleteAll(); });
        } else {
            runDeleteAll();
        }
    });

    const copyTextWithFeedback = (text) => {
        if (!text) return;
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(text).then(() => {
                window.Toast?.success('Đã sao chép đường dẫn chia sẻ!');
            }).catch(() => window.prompt('Sao chép đường dẫn bên dưới:', text));
        } else {
            window.prompt('Sao chép đường dẫn bên dưới:', text);
        }
    };

    scopedList?.addEventListener('click', (e) => {
        const copyBtn = e.target.closest('.btn-copy-scoped-link');
        if (copyBtn) {
            copyTextWithFeedback(copyBtn.dataset.url || '');
            return;
        }

        const revokeBtn = e.target.closest('.btn-revoke-scoped-link');
        if (revokeBtn) {
            const row = revokeBtn.closest('.scoped-share-row');
            const id = Number(revokeBtn.dataset.id || row?.dataset.linkId || 0);
            if (!id) return;

            const runRevoke = async () => {
                const csrf = getCsrfToken();
                try {
                    const res = await fetch('index.php?page=api-share-link-revoke', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                        body: JSON.stringify({ id, csrf_token: csrf })
                    });
                    const data = await res.json();
                    if (data.success) {
                        const pill = row?.querySelector('.js-scoped-status-pill');
                        if (pill) {
                            pill.textContent = 'Đã thu hồi';
                            pill.classList.remove('is-on');
                            pill.classList.add('is-off');
                        }
                        row?.querySelector('.btn-copy-scoped-link')?.setAttribute('disabled', 'disabled');
                        row?.querySelector('.js-scoped-preview-btn')?.classList.add('disabled');
                        revokeBtn.remove();
                        window.Toast?.success(data.message || 'Đã thu hồi đường dẫn chia sẻ.');
                    } else {
                        window.Toast?.error(data.message || 'Không thể thu hồi đường dẫn.');
                    }
                } catch {
                    window.Toast?.error('Lỗi kết nối khi thu hồi đường dẫn.');
                }
            };

            if (window.Swal) {
                Swal.fire({
                    title: 'Thu hồi đường dẫn chia sẻ?',
                    text: 'Người nhận sẽ thấy thông báo "Đường dẫn chia sẻ không còn khả dụng" và không thể xem tiếp.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#71717a',
                    confirmButtonText: 'Thu hồi ngay',
                    cancelButtonText: 'Hủy'
                }).then((r) => { if (r.isConfirmed) runRevoke(); });
            } else {
                runRevoke();
            }
            return;
        }

        const regenBtn = e.target.closest('.btn-regen-scoped-link');
        if (regenBtn) {
            const row = regenBtn.closest('.scoped-share-row');
            const id = Number(regenBtn.dataset.id || row?.dataset.linkId || 0);
            if (!id) return;

            const runRegen = async () => {
                const csrf = getCsrfToken();
                try {
                    const res = await fetch('index.php?page=api-share-link-regenerate', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                        body: JSON.stringify({ id, csrf_token: csrf })
                    });
                    const data = await res.json();
                    if (data.success) {
                        window.Toast?.success(data.message || 'Đã tạo đường dẫn mới!');
                        setTimeout(() => window.location.reload(), 650);
                    } else {
                        window.Toast?.error(data.message || 'Không thể tạo đường dẫn mới.');
                    }
                } catch {
                    window.Toast?.error('Lỗi kết nối khi tạo lại đường dẫn.');
                }
            };

            if (window.Swal) {
                Swal.fire({
                    title: 'Tạo đường dẫn mới?',
                    text: 'Link cũ sẽ ngừng hoạt động ngay lập tức và được thay bằng link mới.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#c2410c',
                    cancelButtonColor: '#71717a',
                    confirmButtonText: 'Tạo link mới',
                    cancelButtonText: 'Hủy'
                }).then((r) => { if (r.isConfirmed) runRegen(); });
            } else {
                runRegen();
            }
            return;
        }

        const delBtn = e.target.closest('.btn-delete-scoped-link');
        if (delBtn) {
            const row = delBtn.closest('.scoped-share-row');
            const id = Number(delBtn.dataset.id || row?.dataset.linkId || 0);
            if (!id) return;

            const runDelete = async () => {
                const csrf = getCsrfToken();
                try {
                    const res = await fetch('index.php?page=api-share-link-delete', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                        body: JSON.stringify({ id, csrf_token: csrf })
                    });
                    const data = await res.json();
                    if (data.success) {
                        row?.remove();
                        if (!scopedList.querySelector('.scoped-share-row')) {
                            scopedEmpty?.classList.remove('d-none');
                            if (btnDeleteAllScoped) btnDeleteAllScoped.disabled = true;
                        }
                        window.Toast?.success(data.message || 'Đã xóa liên kết.');
                    } else {
                        window.Toast?.error(data.message || 'Không thể xóa liên kết.');
                    }
                } catch {
                    window.Toast?.error('Lỗi kết nối khi xóa liên kết.');
                }
            };

            if (window.Swal) {
                Swal.fire({
                    title: 'Xóa liên kết khỏi danh sách?',
                    text: 'Đường dẫn này sẽ bị xóa vĩnh viễn và không thể truy cập nữa.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#71717a',
                    confirmButtonText: 'Xóa',
                    cancelButtonText: 'Hủy'
                }).then((r) => { if (r.isConfirmed) runDelete(); });
            } else {
                runDelete();
            }
        }
    });
}

/**
 * ===== MODAL CHIA SẺ SỰ KIỆN / LỊCH THEO NGÀY =====
 */
function initScopedShareManager() {
    const modalEl = document.getElementById('shareLinkModal');
    if (!modalEl || !window.bootstrap) return;

    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    const idInput = document.getElementById('scopedShareId');
    const typeInput = document.getElementById('scopedShareType');
    const eventIdInput = document.getElementById('scopedShareEventId');
    const titleEl = document.getElementById('shareLinkModalTitle');
    const targetLabelEl = document.getElementById('scopedShareTargetLabel');
    const targetTitleEl = document.getElementById('scopedShareTargetTitle');
    const targetMetaEl = document.getElementById('scopedShareTargetMeta');
    const dayPickerWrap = document.getElementById('scopedShareDayPickerWrap');
    const dayInput = document.getElementById('scopedShareDayInput');
    const statusPill = document.getElementById('scopedShareStatusPill');
    const urlInput = document.getElementById('scopedShareUrlInput');
    const copyBtn = document.getElementById('btnCopyScopedShareUrl');
    const previewBtn = document.getElementById('btnPreviewScopedShare');
    const regenBtn = document.getElementById('btnRegenScopedShare');
    const revokeBtn = document.getElementById('btnRevokeScopedShare');

    let onChangedCallback = null;

    const setStatusUI = (isActive, url = '') => {
        if (urlInput) urlInput.value = url;
        if (previewBtn) {
            previewBtn.setAttribute('href', isActive && url ? url : '#');
            previewBtn.classList.toggle('disabled', !isActive || !url);
        }
        if (copyBtn) copyBtn.disabled = !isActive || !url;
        if (revokeBtn) revokeBtn.classList.toggle('d-none', !isActive);
        if (statusPill) {
            statusPill.textContent = isActive ? 'Đang hoạt động' : 'Đã thu hồi';
            statusPill.classList.toggle('is-on', isActive);
            statusPill.classList.toggle('is-off', !isActive);
        }
    };

    const formatDateViShort = (ymd) => {
        const parts = String(ymd || '').split('-');
        if (parts.length !== 3) return ymd;
        return `${parts[2]}/${parts[1]}/${parts[0]}`;
    };

    const requestCreateLink = async (payload) => {
        if (urlInput) urlInput.value = 'Đang tạo đường dẫn...';
        setStatusUI(false, '');
        const csrf = getCsrfToken();
        try {
            const res = await fetch('index.php?page=api-share-link-create', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ ...payload, csrf_token: csrf })
            });
            const data = await res.json();
            if (data.success && data.link) {
                if (idInput) idInput.value = String(data.link.id || '');
                setStatusUI(!!data.link.is_active, data.share_url || '');
                onChangedCallback?.();
            } else {
                setStatusUI(false, '');
                window.Toast?.error(data.message || 'Không thể tạo đường dẫn chia sẻ.');
            }
        } catch {
            setStatusUI(false, '');
            window.Toast?.error('Lỗi kết nối khi tạo đường dẫn chia sẻ.');
        }
    };

    window.openScopedShareModal = (opts = {}) => {
        const shareType = opts.type === 'day' ? 'day' : 'event';
        onChangedCallback = typeof opts.onChanged === 'function' ? opts.onChanged : null;

        if (typeInput) typeInput.value = shareType;
        if (idInput) idInput.value = '';

        if (shareType === 'event') {
            const evId = Number(opts.eventId || 0);
            if (!evId) return;
            if (eventIdInput) eventIdInput.value = String(evId);
            if (titleEl) titleEl.textContent = 'Chia sẻ sự kiện';
            if (targetLabelEl) targetLabelEl.textContent = 'SỰ KIỆN ĐƯỢC CHIA SẺ';
            if (targetTitleEl) targetTitleEl.textContent = opts.title || 'Sự kiện';
            if (targetMetaEl) targetMetaEl.textContent = opts.meta || '';
            dayPickerWrap?.classList.add('d-none');
            modal.show();
            requestCreateLink({ share_type: 'event', event_id: evId });
        } else {
            const ymd = opts.shareDate || new Date().toISOString().slice(0, 10);
            if (eventIdInput) eventIdInput.value = '';
            if (titleEl) titleEl.textContent = 'Chia sẻ lịch trong ngày';
            if (targetLabelEl) targetLabelEl.textContent = 'LỊCH TRÌNH TRONG NGÀY';
            if (targetTitleEl) targetTitleEl.textContent = `Ngày ${formatDateViShort(ymd)}`;
            if (targetMetaEl) targetMetaEl.textContent = 'Hiển thị toàn bộ sự kiện thuộc ngày này (chỉ xem).';
            if (dayInput) dayInput.value = ymd;
            dayPickerWrap?.classList.remove('d-none');
            modal.show();
            requestCreateLink({ share_type: 'day', share_date: ymd });
        }
    };

    dayInput?.addEventListener('change', () => {
        const ymd = dayInput.value;
        if (!ymd || typeInput?.value !== 'day') return;
        if (targetTitleEl) targetTitleEl.textContent = `Ngày ${formatDateViShort(ymd)}`;
        requestCreateLink({ share_type: 'day', share_date: ymd });
    });

    copyBtn?.addEventListener('click', () => {
        const link = urlInput?.value || '';
        if (!link) return;
        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(link).then(() => {
                window.Toast?.success('Đã sao chép đường dẫn chia sẻ!');
            }).catch(() => {
                urlInput?.select();
                window.Toast?.info('Liên kết: ' + link);
            });
        } else {
            urlInput?.select();
            document.execCommand?.('copy');
            window.Toast?.success('Đã sao chép đường dẫn chia sẻ!');
        }
    });

    regenBtn?.addEventListener('click', () => {
        const linkId = Number(idInput?.value || 0);
        if (!linkId) return;

        const runRegen = async () => {
            const csrf = getCsrfToken();
            try {
                const res = await fetch('index.php?page=api-share-link-regenerate', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({ id: linkId, csrf_token: csrf })
                });
                const data = await res.json();
                if (data.success && data.link) {
                    setStatusUI(true, data.share_url || '');
                    window.Toast?.success(data.message || 'Đã tạo đường dẫn mới!');
                    onChangedCallback?.();
                } else {
                    window.Toast?.error(data.message || 'Không thể tạo đường dẫn mới.');
                }
            } catch {
                window.Toast?.error('Lỗi kết nối khi tạo lại đường dẫn.');
            }
        };

        if (window.Swal) {
            Swal.fire({
                title: 'Tạo đường dẫn mới?',
                text: 'Link cũ sẽ ngừng hoạt động ngay lập tức.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#c2410c',
                cancelButtonColor: '#71717a',
                confirmButtonText: 'Tạo link mới',
                cancelButtonText: 'Hủy'
            }).then((r) => { if (r.isConfirmed) runRegen(); });
        } else {
            runRegen();
        }
    });

    revokeBtn?.addEventListener('click', () => {
        const linkId = Number(idInput?.value || 0);
        if (!linkId) return;

        const runRevoke = async () => {
            const csrf = getCsrfToken();
            try {
                const res = await fetch('index.php?page=api-share-link-revoke', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                    body: JSON.stringify({ id: linkId, csrf_token: csrf })
                });
                const data = await res.json();
                if (data.success) {
                    setStatusUI(false, urlInput?.value || '');
                    window.Toast?.success(data.message || 'Đã thu hồi đường dẫn.');
                    onChangedCallback?.();
                } else {
                    window.Toast?.error(data.message || 'Không thể thu hồi đường dẫn.');
                }
            } catch {
                window.Toast?.error('Lỗi kết nối khi thu hồi đường dẫn.');
            }
        };

        if (window.Swal) {
            Swal.fire({
                title: 'Thu hồi đường dẫn này?',
                text: 'Người nhận sẽ không thể xem nội dung qua đường dẫn này nữa.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#71717a',
                confirmButtonText: 'Thu hồi ngay',
                cancelButtonText: 'Hủy'
            }).then((r) => { if (r.isConfirmed) runRevoke(); });
        } else {
            runRevoke();
        }
    });
}

/**
 * ===== ĐỒNG HỒ POMODORO =====
 */
function initPomodoro() {
    const display = document.getElementById('timerDisplay');
    if (!display) return;
    const start = document.getElementById('timerStart');
    const reset = document.getElementById('timerReset');
    const caption = document.getElementById('timerCaption');
    const ring = document.querySelector('.timer-ring');
    const pomoCycles = document.getElementById('pomoCycles');
    const pomoProgress = document.getElementById('pomoProgressBar');
    const pomoTodayMinutes = document.getElementById('pomoTodayMinutes');
    const pomoAllTimeText = document.getElementById('pomoAllTimeText');
    const pomoSideText = document.getElementById('pomoSideText');
    const pomoHistoryTbody = document.getElementById('pomoHistoryTbody');
    const pomoHistoryEmpty = document.getElementById('pomoHistoryEmpty');
    const pomoHistoryTableWrap = document.getElementById('pomoHistoryTableWrap');

    let currentMode = 'focus';
    let currentMinutes = 25;
    let duration = 25 * 60;
    let remaining = duration;
    let interval = null;
    let endTimeMs = null;
    let isSaving = false;
    let completedCycles = parseInt(pomoCycles?.textContent || '0', 10) || 0;

    const getModeLabel = (mode) => {
        if (mode === 'short_break') return 'Nghỉ ngắn';
        if (mode === 'long_break') return 'Nghỉ dài';
        return 'Tập trung';
    };

    const updateSummaryUI = (summary, allTime) => {
        if (summary) {
            const cycles = Number(summary.cycles ?? 0);
            const goal = Math.max(1, Number(summary.goal ?? 4));
            const minutes = Number(summary.total_minutes ?? 0);
            const pct = Math.min(100, Number(summary.percent ?? Math.round((cycles / goal) * 100)));
            completedCycles = cycles;
            if (pomoCycles) pomoCycles.textContent = String(cycles);
            if (pomoTodayMinutes) pomoTodayMinutes.textContent = String(minutes);
            if (pomoProgress) pomoProgress.style.width = `${pct}%`;
            if (pomoSideText) {
                pomoSideText.textContent = cycles > 0
                    ? `Bạn đã hoàn thành ${cycles} phiên tập trung (${minutes} phút) hôm nay! Hãy tiếp tục duy trì nhịp độ hiệu quả.`
                    : 'Hoàn thành phiên đầu tiên để bắt đầu chuỗi tập trung hiệu quả của bạn hôm nay.';
            }
        }
        if (allTime && pomoAllTimeText) {
            pomoAllTimeText.textContent = `Tổng tích lũy: ${Number(allTime.cycles ?? 0)} phiên (${Number(allTime.total_minutes ?? 0)} phút)`;
        }
    };

    const prependSessionRow = (session) => {
        if (!session || !pomoHistoryTbody) return;
        pomoHistoryEmpty?.classList.add('d-none');
        pomoHistoryTableWrap?.classList.remove('d-none');

        const badgeClass = session.mode === 'focus' ? 'is-focus' : 'is-break';
        const tr = document.createElement('tr');
        tr.dataset.id = String(session.id);
        tr.innerHTML = `
            <td class="pomo-id-cell">#${Number(session.id)}</td>
            <td><span class="pomo-mode-pill ${badgeClass}">${escapeHtml(session.mode_label || getModeLabel(session.mode))}</span></td>
            <td><strong>${Number(session.duration_minutes)} phút</strong></td>
            <td class="text-muted">${escapeHtml(session.time_formatted || '')}</td>
            <td class="text-end">
                <button type="button" class="btn-pomo-del" data-id="${Number(session.id)}" title="Xóa bản ghi">
                    <i class="fa-regular fa-trash-can"></i>
                </button>
            </td>
        `;
        pomoHistoryTbody.prepend(tr);
    };

    const saveSessionToDb = async () => {
        if (isSaving) return;
        isSaving = true;
        try {
            const csrf = getCsrfToken();
            const res = await fetch('index.php?page=api-pomodoro-save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: JSON.stringify({
                    duration_minutes: currentMinutes,
                    mode: currentMode,
                    csrf_token: csrf
                })
            });
            const data = await res.json();
            if (data.success) {
                updateSummaryUI(data.summary, data.all_time);
                if (data.session) prependSessionRow(data.session);
                window.Toast?.success(data.message || 'Đã lưu phiên Pomodoro vào MySQL!', 'Pomodoro');
            } else {
                window.Toast?.error(data.message || 'Không thể lưu phiên Pomodoro vào CSDL.');
            }
        } catch (err) {
            window.Toast?.error('Lỗi kết nối khi lưu phiên Pomodoro vào MySQL.');
        } finally {
            isSaving = false;
        }
    };

    const render = () => {
        const min = Math.floor(remaining / 60).toString().padStart(2, '0');
        const sec = (remaining % 60).toString().padStart(2, '0');
        display.textContent = `${min}:${sec}`;
        const deg = duration > 0 ? ((duration - remaining) / duration) * 360 : 0;
        if (ring) {
            ring.style.background = `conic-gradient(var(--primary) ${deg}deg, var(--line) ${deg}deg)`;
        }
    };

    const stop = () => {
        clearInterval(interval);
        interval = null;
        endTimeMs = null;
        if (start) start.innerHTML = '<i class="fa-solid fa-play me-2"></i>Bắt đầu';
    };

    const handleComplete = () => {
        stop();
        remaining = 0;
        render();
        if (caption) caption.textContent = 'HOÀN THÀNH PHIÊN';
        if (localStorage.getItem('personalCalendarSound') !== 'false') {
            playNotificationChime();
        }
        saveSessionToDb();
    };

    start?.addEventListener('click', () => {
        if (interval) {
            if (endTimeMs) {
                remaining = Math.max(0, Math.ceil((endTimeMs - Date.now()) / 1000));
            }
            stop();
            if (caption) caption.textContent = 'ĐÃ TẠM DỪNG';
            return;
        }

        if (remaining <= 0) {
            remaining = duration;
        }

        endTimeMs = Date.now() + remaining * 1000;
        if (caption) {
            caption.textContent = currentMode === 'focus' ? 'ĐANG TẬP TRUNG' : 'ĐANG NGHỈ NGƠI';
        }
        start.innerHTML = '<i class="fa-solid fa-pause me-2"></i>Tạm dừng';

        interval = setInterval(() => {
            const left = Math.max(0, Math.ceil((endTimeMs - Date.now()) / 1000));
            if (left > 0) {
                remaining = left;
                render();
            } else {
                handleComplete();
            }
        }, 250);
    });

    reset?.addEventListener('click', () => {
        stop();
        remaining = duration;
        if (caption) caption.textContent = 'SẴN SÀNG TẬP TRUNG?';
        render();
    });

    document.querySelectorAll('.mode-btn').forEach(button => button.addEventListener('click', () => {
        stop();
        document.querySelectorAll('.mode-btn').forEach(item => item.classList.remove('active'));
        button.classList.add('active');
        currentMinutes = Number(button.dataset.minutes) || 25;
        currentMode = button.dataset.mode || 'focus';
        duration = currentMinutes * 60;
        remaining = duration;
        if (caption) caption.textContent = currentMode === 'focus' ? 'SẴN SÀNG TẬP TRUNG?' : 'SẴN SÀNG NGHỈ NGƠI?';
        render();
    }));

    pomoHistoryTbody?.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-pomo-del');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        if (!id) return;

        const doDelete = async () => {
            try {
                const csrf = getCsrfToken();
                const res = await fetch('index.php?page=api-pomodoro-delete', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrf
                    },
                    body: JSON.stringify({ id, csrf_token: csrf })
                });
                const data = await res.json();
                if (data.success) {
                    btn.closest('tr')?.remove();
                    if (pomoHistoryTbody.children.length === 0) {
                        pomoHistoryTableWrap?.classList.add('d-none');
                        pomoHistoryEmpty?.classList.remove('d-none');
                    }
                    updateSummaryUI(data.summary, data.all_time);
                    window.Toast?.success(data.message || 'Đã xóa phiên Pomodoro.');
                } else {
                    window.Toast?.error(data.message || 'Không thể xóa bản ghi.');
                }
            } catch (err) {
                window.Toast?.error('Lỗi kết nối khi xóa bản ghi Pomodoro.');
            }
        };

        if (window.Swal) {
            Swal.fire({
                title: 'Xóa bản ghi phiên này?',
                text: 'Số liệu thống kê Pomodoro sẽ được tính lại tương ứng.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#71717a',
                confirmButtonText: 'Xóa',
                cancelButtonText: 'Hủy'
            }).then(result => {
                if (result.isConfirmed) doDelete();
            });
        } else {
            doDelete();
        }
    });

    render();
}

/**
 * ===== BỘ ĐIỀU KHIỂN EVENT MODAL DÙNG CHUNG (HÔM NAY / SẮP TỚI / LỊCH) =====
 */
function initEventModalController() {
    const eventModalEl = document.getElementById('eventModal');
    const detailModalEl = document.getElementById('eventDetailModal');
    if (!eventModalEl && !detailModalEl) return;

    const eventModal = eventModalEl && window.bootstrap ? bootstrap.Modal.getOrCreateInstance(eventModalEl) : null;
    const detailModal = detailModalEl && window.bootstrap ? bootstrap.Modal.getOrCreateInstance(detailModalEl) : null;

    const eventForm = document.getElementById('eventForm');
    const btnOpenAddModal = document.getElementById('btnOpenAddModal');
    const btnDeleteEvent = document.getElementById('btnDeleteEvent');
    const btnDetailEdit = document.getElementById('btnDetailEdit');
    const btnDetailDelete = document.getElementById('btnDetailDelete');
    const btnDetailToggleStatus = document.getElementById('btnDetailToggleStatus');

    function syncDetailStatusUI(statusVal) {
        const isDone = statusVal === 'completed';
        const sBadge = document.getElementById('detailStatusBadge');
        if (sBadge) {
            if (isDone) {
                sBadge.textContent = 'Đã hoàn thành';
                sBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
            } else {
                sBadge.textContent = 'Chưa hoàn thành';
                sBadge.className = 'badge bg-warning-subtle text-warning border border-warning-subtle';
            }
        }
        if (btnDetailToggleStatus) {
            btnDetailToggleStatus.dataset.status = isDone ? 'completed' : 'pending';
            if (isDone) {
                btnDetailToggleStatus.className = 'btn btn-outline-secondary btn-sm';
                btnDetailToggleStatus.innerHTML = '<i class="fa-solid fa-rotate-left me-1"></i>Bỏ hoàn thành';
            } else {
                btnDetailToggleStatus.className = 'btn btn-outline-success btn-sm';
                btnDetailToggleStatus.innerHTML = '<i class="fa-regular fa-circle-check me-1"></i>Đánh dấu hoàn thành';
            }
        }
    }

    const startDateInput = document.getElementById('eventStartDate');
    const endDateInput = document.getElementById('eventEndDate');
    const multiDayToggle = document.getElementById('eventMultiDayToggle');
    const startDateCol = document.getElementById('eventStartDateCol');
    const startDateLabel = document.getElementById('eventStartDateLabel');
    const endDateCol = document.getElementById('eventEndDateCol');
    const timeInputsCol = document.getElementById('eventTimeInputsCol');
    const timeInputsLabel = document.getElementById('eventTimeInputsLabel');
    const multiDayHint = document.getElementById('eventMultiDayHint');
    const startTimeInput = document.getElementById('eventStartTime');
    const endTimeInput = document.getElementById('eventEndTime');
    const timeInputsWrap = document.getElementById('eventTimeInputsWrap');
    const allDayToggle = document.getElementById('eventAllDayToggle');
    const repeatSelect = document.getElementById('eventRepeatType');

    let currentSelectedEvent = null;

    function setEventMultiDayExpanded(expanded, endDateVal = '') {
        const baseStart = startDateInput?.value || getTodayYmd();
        if (multiDayToggle) multiDayToggle.checked = !!expanded;

        if (expanded) {
            if (startDateCol) startDateCol.className = 'col-6 col-sm-6';
            if (startDateLabel) startDateLabel.innerHTML = 'Từ ngày <span class="text-danger">*</span>';
            if (endDateCol) {
                endDateCol.className = 'col-6 col-sm-6';
                endDateCol.classList.remove('d-none');
            }
            if (timeInputsCol) {
                timeInputsCol.className = 'col-12 mt-2';
            }
            if (timeInputsLabel) {
                timeInputsLabel.textContent = 'Khung giờ trong ngày';
            }
            if (multiDayHint) multiDayHint.classList.remove('d-none');
            if (endDateInput) {
                endDateInput.min = baseStart;
                endDateInput.value = (endDateVal && endDateVal >= baseStart) ? endDateVal : baseStart;
            }
        } else {
            if (startDateCol) startDateCol.className = 'col-12 col-sm-5';
            if (startDateLabel) startDateLabel.innerHTML = 'Ngày thực hiện <span class="text-danger">*</span>';
            if (endDateCol) endDateCol.classList.add('d-none');
            if (timeInputsCol) {
                timeInputsCol.className = 'col-12 col-sm-7';
            }
            if (timeInputsLabel) {
                timeInputsLabel.textContent = 'Khung giờ';
            }
            if (multiDayHint) multiDayHint.classList.add('d-none');
            if (endDateInput) {
                endDateInput.value = baseStart;
                endDateInput.removeAttribute('min');
            }
        }
    }

    function syncEventAllDayUI() {
        const isAllDay = !!allDayToggle?.checked;
        if (startTimeInput) {
            startTimeInput.disabled = isAllDay;
            if (!isAllDay && !startTimeInput.value) startTimeInput.value = '08:00';
        }
        if (endTimeInput) {
            endTimeInput.disabled = isAllDay;
            if (!isAllDay && !endTimeInput.value) endTimeInput.value = '09:00';
        }
        timeInputsWrap?.classList.toggle('is-disabled', isAllDay);
        updateReminderPreview();
    }

    multiDayToggle?.addEventListener('change', () => {
        setEventMultiDayExpanded(multiDayToggle.checked, endDateInput?.value || startDateInput?.value || getTodayYmd());
    });

    allDayToggle?.addEventListener('change', syncEventAllDayUI);

    startDateInput?.addEventListener('change', () => {
        const sVal = startDateInput.value || getTodayYmd();
        if (!multiDayToggle?.checked) {
            if (endDateInput) endDateInput.value = sVal;
        } else if (endDateInput) {
            endDateInput.min = sVal;
            if (!endDateInput.value || endDateInput.value < sVal) {
                endDateInput.value = sVal;
            }
        }
        updateReminderPreview();
    });

    function updateReminderPreview() {
        const hasRem = document.getElementById('eventHasReminder')?.checked;
        const row = document.getElementById('reminderOptionsRow');
        const previewEl = document.getElementById('reminderPreviewText');
        if (row) row.style.display = hasRem ? 'flex' : 'none';
        if (!hasRem || !previewEl) return;

        const sDate = startDateInput?.value;
        const isAllDay = !!allDayToggle?.checked;
        const sTime = isAllDay ? '08:00' : (startTimeInput?.value || '08:00');
        const mins = parseInt(document.getElementById('eventReminderMinutes')?.value || '15', 10);

        if (sDate && sTime) {
            const startTs = new Date(`${sDate}T${sTime}:00`).getTime();
            if (!isNaN(startTs)) {
                const remindTs = new Date(startTs - (mins * 60 * 1000));
                const pad = n => String(n).padStart(2, '0');
                const timeStr = `${pad(remindTs.getHours())}:${pad(remindTs.getMinutes())}, ${pad(remindTs.getDate())}/${pad(remindTs.getMonth() + 1)}`;
                previewEl.innerHTML = `Nhắc lúc: <b>${timeStr}</b>`;
                return;
            }
        }
        previewEl.textContent = 'Sẽ nhắc trước giờ bắt đầu.';
    }

    document.getElementById('eventHasReminder')?.addEventListener('change', updateReminderPreview);
    document.getElementById('eventReminderMinutes')?.addEventListener('change', updateReminderPreview);
    startDateInput?.addEventListener('input', updateReminderPreview);
    startTimeInput?.addEventListener('input', updateReminderPreview);

    function openAddModal(startDate = null, endDate = null, allDay = false) {
        if (!eventForm) return;
        eventForm.reset();
        document.getElementById('eventId').value = '';
        const occInput = document.getElementById('eventOccurrenceDate');
        if (occInput) occInput.value = '';
        document.getElementById('eventModalLabel').innerHTML = '<i class="fa-regular fa-calendar-plus me-2 text-primary-accent"></i><span>Thêm lịch trình</span>';
        if (btnDeleteEvent) btnDeleteEvent.style.display = 'none';

        const now = startDate ? new Date(startDate) : new Date();
        const pad = (n) => String(n).padStart(2, '0');
        const sYmd = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;

        if (startDateInput) startDateInput.value = sYmd;
        if (repeatSelect) repeatSelect.value = 'none';

        let eYmd = sYmd;
        if (endDate) {
            const rawEnd = new Date(endDate);
            const inclusiveEnd = allDay ? new Date(rawEnd.getTime() - 86400000) : rawEnd;
            const calcEnd = `${inclusiveEnd.getFullYear()}-${pad(inclusiveEnd.getMonth() + 1)}-${pad(inclusiveEnd.getDate())}`;
            if (calcEnd >= sYmd) eYmd = calcEnd;
        }

        const isMulti = eYmd > sYmd;
        setEventMultiDayExpanded(isMulti, eYmd);

        if (allDay && startDate && endDate && isMulti) {
            if (allDayToggle) allDayToggle.checked = true;
            if (startTimeInput) startTimeInput.value = '08:00';
            if (endTimeInput) endTimeInput.value = '09:00';
        } else if (allDay || !startDate) {
            if (allDayToggle) allDayToggle.checked = false;
            if (startTimeInput) startTimeInput.value = '08:00';
            if (endTimeInput) endTimeInput.value = '09:00';
        } else {
            if (allDayToggle) allDayToggle.checked = false;
            const sh = pad(now.getHours());
            const sm = pad(now.getMinutes());
            if (startTimeInput) startTimeInput.value = `${sh}:${sm}`;
            if (endDate) {
                const endObj = new Date(endDate);
                if (endTimeInput) endTimeInput.value = `${pad(endObj.getHours())}:${pad(endObj.getMinutes())}`;
            } else {
                const endHour = pad((now.getHours() + 1) % 24);
                if (endTimeInput) endTimeInput.value = `${endHour}:${sm}`;
            }
        }
        syncEventAllDayUI();

        const reminderSwitch = document.getElementById('eventHasReminder');
        const reminderRow = document.getElementById('reminderOptionsRow');
        const reminderMinutesSelect = document.getElementById('eventReminderMinutes');
        if (reminderSwitch) reminderSwitch.checked = true;
        if (reminderRow) reminderRow.style.display = 'flex';
        if (reminderMinutesSelect) reminderMinutesSelect.value = '15';
        updateReminderPreview();

        eventModal?.show();
    }

    function openDetailModal(event) {
        currentSelectedEvent = event;
        const props = event.extendedProps || {};
        const titleEl = document.getElementById('detailTitle');
        if (titleEl) titleEl.textContent = event.title || '';

        const catBadge = document.getElementById('detailCategoryBadge');
        if (catBadge) {
            const c = props.category_color || '#c2410c';
            catBadge.textContent = props.category_name || 'Chưa phân loại';
            catBadge.style.backgroundColor = c + '20';
            catBadge.style.color = c;
            catBadge.style.border = `1px solid ${c}45`;
        }

        const timeEl = document.getElementById('detailTime');
        if (timeEl) {
            timeEl.textContent = `${props.start_formatted || ''} – ${props.end_formatted || ''}`;
        }

        const repRow = document.getElementById('detailRepeatRow');
        const repText = document.getElementById('detailRepeatText');
        const repMap = { daily: 'Hằng ngày', weekly: 'Hằng tuần', monthly: 'Hằng tháng' };
        if (repRow && repText) {
            const rType = props.repeat_type || 'none';
            if (repMap[rType]) {
                const isInstance = props.is_recur_instance ? ' (Chu kỳ lặp)' : ' (Sự kiện gốc)';
                repText.textContent = 'Lặp lại: ' + repMap[rType] + isInstance;
                repRow.style.display = 'flex';
            } else {
                repRow.style.display = 'none';
            }
        }

        const locRow = document.getElementById('detailLocationRow');
        const locSpan = document.getElementById('detailLocation');
        if (locRow && locSpan) {
            if (props.location) {
                locSpan.textContent = props.location;
                locRow.style.display = 'flex';
            } else {
                locRow.style.display = 'none';
            }
        }

        const remText = document.getElementById('detailReminderText');
        if (remText) {
            const rMin = props.reminder_minutes;
            const rMap = {
                0: 'Đúng giờ bắt đầu',
                5: 'Trước 5 phút',
                10: 'Trước 10 phút',
                15: 'Trước 15 phút',
                30: 'Trước 30 phút',
                60: 'Trước 1 giờ',
                1440: 'Trước 1 ngày'
            };
            if (rMin !== null && rMin !== undefined && rMin !== '') {
                remText.textContent = 'Nhắc nhở: ' + (rMap[rMin] || `${rMin} phút trước`);
            } else if (props.reminder_at) {
                remText.textContent = 'Nhắc nhở: ' + props.reminder_at;
            } else {
                remText.textContent = 'Không bật nhắc nhở';
            }
        }

        const pBadge = document.getElementById('detailPriorityBadge');
        if (pBadge) {
            const pMap = { high: ['Cao', 'high'], medium: ['Trung bình', 'medium'], low: ['Thấp', 'low'] };
            const pInfo = pMap[props.priority] || ['Trung bình', 'medium'];
            pBadge.textContent = 'Ưu tiên: ' + pInfo[0];
            pBadge.className = 'priority ' + pInfo[1];
        }

        syncDetailStatusUI(props.status || 'pending');

        const descEl = document.getElementById('detailDescription');
        if (descEl) {
            descEl.textContent = props.description ? props.description : 'Không có ghi chú.';
        }

        const btnDetailShareEvent = document.getElementById('btnDetailShareEvent');
        if (btnDetailShareEvent) {
            btnDetailShareEvent.style.display = getActiveShareToken() ? 'none' : 'inline-flex';
        }
        if (btnDetailDelete) btnDetailDelete.style.display = 'inline-block';
        detailModal?.show();
    }

    function openEditModal(event) {
        detailModal?.hide();
        const props = event.extendedProps || {};

        document.getElementById('eventId').value = props.parent_id || event.id;
        const occInput = document.getElementById('eventOccurrenceDate');
        if (occInput) {
            occInput.value = props.occurrence_date || (props.raw_start ? String(props.raw_start).replace(' ', 'T').split('T')[0] : '');
        }
        document.getElementById('eventTitle').value = event.title || '';
        document.getElementById('eventCategory').value = props.category_id || '';
        document.getElementById('eventLocation').value = props.location || '';
        document.getElementById('eventPriority').value = props.priority || 'medium';
        document.getElementById('eventStatus').value = props.status || 'pending';
        document.getElementById('eventDescription').value = props.description || '';
        document.getElementById('eventReminder').value = props.reminder_at || '';
        if (repeatSelect) repeatSelect.value = props.repeat_type || 'none';

        let sDate = getTodayYmd();
        let sTime = '08:00';
        let eDate = sDate;
        let eTime = '09:00';

        if (props.raw_start) {
            const parts = String(props.raw_start).replace(' ', 'T').split('T');
            if (parts[0]) sDate = parts[0];
            if (parts[1]) sTime = parts[1].substring(0, 5);
        }
        if (props.raw_end) {
            const parts = String(props.raw_end).replace(' ', 'T').split('T');
            if (parts[0]) eDate = parts[0];
            if (parts[1]) eTime = parts[1].substring(0, 5);
        }

        if (startDateInput) startDateInput.value = sDate;

        const isMultiDay = !!(eDate && sDate && eDate > sDate);
        setEventMultiDayExpanded(isMultiDay, eDate);

        const isAllDayTime = (sTime === '00:00' && (eTime === '23:59' || eTime === '00:00'));
        if (allDayToggle) allDayToggle.checked = isAllDayTime;
        if (!isAllDayTime) {
            if (startTimeInput) startTimeInput.value = sTime || '08:00';
            if (endTimeInput) endTimeInput.value = eTime || '09:00';
        }
        syncEventAllDayUI();

        const reminderSwitch = document.getElementById('eventHasReminder');
        const reminderMinutesSelect = document.getElementById('eventReminderMinutes');
        const reminderRow = document.getElementById('reminderOptionsRow');
        const hasRem = (props.reminder_minutes !== null && props.reminder_minutes !== undefined && props.reminder_minutes !== '') || !!props.reminder_at;
        if (reminderSwitch) reminderSwitch.checked = hasRem;
        if (reminderRow) reminderRow.style.display = hasRem ? 'flex' : 'none';
        if (reminderMinutesSelect && props.reminder_minutes !== null && props.reminder_minutes !== undefined && props.reminder_minutes !== '') {
            reminderMinutesSelect.value = String(props.reminder_minutes);
        }
        updateReminderPreview();

        document.getElementById('eventModalLabel').innerHTML = '<i class="fa-solid fa-pen-to-square me-2 text-primary-accent"></i><span>Chỉnh sửa lịch trình</span>';
        if (btnDeleteEvent) btnDeleteEvent.style.display = 'inline-block';

        setTimeout(() => eventModal?.show(), 180);
    }

    function confirmDeleteEvent(id) {
        if (!id) return;
        if (!window.Swal) {
            deleteEventApi(id);
            return;
        }

        Swal.fire({
            title: 'Xóa lịch trình này?',
            text: 'Lịch trình sẽ được chuyển khỏi danh sách hiện tại.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#71717a',
            confirmButtonText: '<i class="fa-solid fa-trash-can me-1"></i>Xóa',
            cancelButtonText: 'Hủy'
        }).then(result => {
            if (result.isConfirmed) {
                deleteEventApi(id);
            }
        });
    }

    function getActiveShareToken() {
        return document.getElementById('calendar')?.dataset.shareToken
            || document.getElementById('sharedCalendarToken')?.value
            || '';
    }

    function deleteEventApi(id) {
        const csrfToken = getCsrfToken();
        const shareToken = getActiveShareToken();
        const deleteUrl = shareToken ? 'index.php?page=api-shared-event-delete' : 'index.php?page=api-event-delete';
        const body = { id: id, csrf_token: csrfToken };
        if (shareToken) body.share_token = shareToken;

        fetch(deleteUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body)
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                window.refreshNotifications?.(data.unread_count);
                window.Toast?.success(data.message || 'Đã xóa lịch trình.');
                if (window.appCalendar) {
                    window.appCalendar.refetchEvents();
                } else {
                    setTimeout(() => window.location.reload(), 500);
                }
            } else {
                window.Toast?.error(data.message || 'Không thể xóa lịch trình.');
            }
        })
        .catch(() => {
            window.Toast?.error('Lỗi kết nối khi gửi yêu cầu xóa.');
        });
    }

    btnOpenAddModal?.addEventListener('click', () => openAddModal());

    document.querySelectorAll('.js-open-event-modal').forEach(btn => {
        btn.addEventListener('click', () => {
            const presetDate = btn.dataset.date;
            if (presetDate) {
                openAddModal(new Date(`${presetDate}T08:00:00`), null, true);
            } else {
                openAddModal();
            }
        });
    });

    document.querySelectorAll('.js-open-event-detail').forEach(link => {
        link.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const evId = link.dataset.eventId;
            const occDate = link.dataset.occurrenceDate || '';
            if (evId) window.openEventDetailById?.(evId, occDate);
        });
    });

    btnDetailEdit?.addEventListener('click', () => {
        if (currentSelectedEvent) openEditModal(currentSelectedEvent);
    });

    btnDetailToggleStatus?.addEventListener('click', () => {
        if (!currentSelectedEvent || btnDetailToggleStatus.disabled) return;
        const props = currentSelectedEvent.extendedProps || {};
        const rawTargetId = props.parent_id || currentSelectedEvent.id;
        const targetId = parseInt(String(rawTargetId || '0'), 10);
        if (!targetId) return;

        const targetOccDate = props.occurrence_date || (props.raw_start ? String(props.raw_start).replace(' ', 'T').slice(0, 10) : getTodayYmd());
        const nextStatus = (props.status === 'completed') ? 'pending' : 'completed';
        const csrfToken = getCsrfToken();
        const shareToken = getActiveShareToken();
        const saveUrl = shareToken ? 'index.php?page=api-shared-event-save' : 'index.php?page=api-event-save';
        const origHtml = btnDetailToggleStatus.innerHTML;

        btnDetailToggleStatus.disabled = true;
        btnDetailToggleStatus.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang lưu...';

        const params = new URLSearchParams({
            id: String(targetId),
            status: nextStatus,
            occurrence_date: targetOccDate,
            csrf_token: csrfToken,
            _partial: 'status'
        });
        if (shareToken) params.set('share_token', shareToken);

        fetch(saveUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-TOKEN': csrfToken
            },
            body: params
        })
        .then(res => {
            if (!res.ok) throw new Error('HTTP_' + res.status);
            return res.json();
        })
        .then(data => {
            if (!data.success) {
                btnDetailToggleStatus.innerHTML = origHtml;
                window.Toast?.error(data.message || 'Không thể cập nhật trạng thái lịch trình.');
                return;
            }

            if (typeof currentSelectedEvent.setExtendedProp === 'function') {
                currentSelectedEvent.setExtendedProp('status', nextStatus);
            } else {
                currentSelectedEvent.extendedProps = currentSelectedEvent.extendedProps || {};
                currentSelectedEvent.extendedProps.status = nextStatus;
            }
            syncDetailStatusUI(nextStatus);
            window.refreshNotifications?.(data.unread_count);
            window.refreshCompletedTodayProgress?.();

            // Đồng bộ hàng tương ứng nếu đang đứng trên Dashboard hoặc Sắp tới (đúng ngày occurrence_date)
            const matchingRows = document.querySelectorAll(`.today-row[data-id="${targetId}"][data-is-task="0"]`);
            matchingRows.forEach((todayRow) => {
                const rowOcc = todayRow.dataset.occurrenceDate || '';
                if (rowOcc && targetOccDate && rowOcc !== targetOccDate) {
                    return;
                }
                const isDone = nextStatus === 'completed';
                const cb = todayRow.querySelector('.task-check');
                if (cb) cb.checked = isDone;
                todayRow.classList.toggle('is-done', isDone);
                todayRow.dataset.status = nextStatus;
                if (todayRow.closest('#todayTimelineList')) {
                    if (isDone) {
                        startTodayRowPeelAndDrop(todayRow);
                    } else {
                        clearTodayRowPeelTimers(todayRow);
                        todayRow.classList.remove('is-peeling-drop', 'is-peel-collapsing', 'is-peel-removed');
                        todayRow.style.removeProperty('max-height');
                        document.getElementById('todayTimelineList')?.classList.remove('d-none');
                        document.getElementById('todayAllDoneState')?.classList.add('d-none');
                        syncTodayFirstVisibleRow();
                    }
                    updateTodayProgressUI();
                }
            });

            if (window.appCalendar) {
                window.appCalendar.refetchEvents();
            }
            window.Toast?.success(data.message || (nextStatus === 'completed' ? 'Đã đánh dấu hoàn thành!' : 'Đã chuyển về chưa hoàn thành!'));
        })
        .catch(() => {
            btnDetailToggleStatus.innerHTML = origHtml;
            window.Toast?.error('Lỗi kết nối khi cập nhật trạng thái lịch trình.');
        })
        .finally(() => {
            btnDetailToggleStatus.disabled = false;
        });
    });

    document.getElementById('btnDetailShareEvent')?.addEventListener('click', () => {
        if (!currentSelectedEvent) return;
        const props = currentSelectedEvent.extendedProps || {};
        const targetId = props.parent_id || currentSelectedEvent.id;
        const timeStr = `${props.start_formatted || ''} – ${props.end_formatted || ''}`.trim();
        const locStr = props.location ? ` · ${props.location}` : '';
        detailModal?.hide();
        setTimeout(() => {
            window.openScopedShareModal?.({
                type: 'event',
                eventId: targetId,
                title: currentSelectedEvent.title || 'Sự kiện',
                meta: `${timeStr}${locStr}`
            });
        }, 160);
    });

    btnDetailDelete?.addEventListener('click', () => {
        if (currentSelectedEvent) {
            detailModal?.hide();
            const targetId = currentSelectedEvent.extendedProps?.parent_id || currentSelectedEvent.id;
            confirmDeleteEvent(targetId);
        }
    });

    btnDeleteEvent?.addEventListener('click', () => {
        const id = document.getElementById('eventId')?.value;
        if (id) {
            eventModal?.hide();
            confirmDeleteEvent(id);
        }
    });

    eventForm?.addEventListener('submit', function(e) {
        e.preventDefault();

        const title = document.getElementById('eventTitle')?.value.trim() || '';
        const sDate = startDateInput?.value || getTodayYmd();
        const isMultiOpen = multiDayToggle ? multiDayToggle.checked : false;
        const eDate = isMultiOpen ? (endDateInput?.value || sDate) : sDate;

        const rawStartTime = startTimeInput?.value || '';
        const rawEndTime = endTimeInput?.value || '';
        const isAllDay = !!allDayToggle?.checked || (!rawStartTime && !rawEndTime);

        const sTimeFull = isAllDay ? '00:00:00' : `${rawStartTime || '08:00'}:00`;
        const eTimeFull = isAllDay ? '23:59:00' : `${rawEndTime || '09:00'}:00`;

        if (!title) {
            window.Toast?.warning('Vui lòng nhập tiêu đề lịch trình.', 'Thiếu thông tin');
            document.getElementById('eventTitle')?.focus();
            return;
        }

        if (eDate < sDate) {
            window.Toast?.warning('Ngày kết thúc phải bằng hoặc sau ngày thực hiện.', 'Thời gian chưa hợp lệ');
            endDateInput?.focus();
            return;
        }

        const startDateTime = new Date(`${sDate}T${sTimeFull}`);
        const endDateTime = new Date(`${eDate}T${eTimeFull}`);

        if (endDateTime <= startDateTime) {
            window.Toast?.warning('Giờ kết thúc phải sau giờ bắt đầu.', 'Thời gian chưa hợp lệ');
            endTimeInput?.focus();
            return;
        }

        const hasRem = document.getElementById('eventHasReminder')?.checked;
        const reminderMinutesVal = hasRem ? document.getElementById('eventReminderMinutes')?.value : null;
        const csrfToken = getCsrfToken();
        const idVal = document.getElementById('eventId')?.value || '';

        const occDateVal = document.getElementById('eventOccurrenceDate')?.value || '';
        const payload = {
            id: idVal,
            occurrence_date: occDateVal || sDate,
            csrf_token: csrfToken,
            title: title,
            category_id: document.getElementById('eventCategory')?.value || '',
            location: document.getElementById('eventLocation')?.value.trim() || '',
            start_time: `${sDate} ${sTimeFull}`,
            end_time: `${eDate} ${eTimeFull}`,
            repeat_type: repeatSelect?.value || 'none',
            priority: document.getElementById('eventPriority')?.value || 'medium',
            status: document.getElementById('eventStatus')?.value || 'pending',
            has_reminder: hasRem ? 1 : 0,
            reminder_minutes: reminderMinutesVal,
            description: document.getElementById('eventDescription')?.value.trim() || ''
        };

        const shareToken = getActiveShareToken();
        if (shareToken) {
            payload.share_token = shareToken;
        }
        const saveUrl = shareToken ? 'index.php?page=api-shared-event-save' : 'index.php?page=api-event-save';

        const submitBtn = document.getElementById('btnSaveEvent');
        const origBtnHtml = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Đang lưu...';

        fetch(saveUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origBtnHtml;

            if (data.success) {
                eventModal?.hide();
                window.refreshNotifications?.(data.unread_count);
                window.Toast?.success(data.message || (idVal ? 'Đã cập nhật lịch trình.' : 'Đã thêm lịch trình.'));
                if (window.appCalendar) {
                    window.appCalendar.refetchEvents();
                } else {
                    setTimeout(() => window.location.reload(), 500);
                }
            } else {
                window.Toast?.error(data.message || 'Không thể lưu lịch trình.');
            }
        })
        .catch(() => {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origBtnHtml;
            window.Toast?.error('Lỗi khi lưu lịch hoặc mất kết nối máy chủ.');
        });
    });

    window.openAddEventModal = openAddModal;
    window.openEditEventModal = openEditModal;
    window.openCalendarDetailModal = openDetailModal;
    window.confirmDeleteEventById = confirmDeleteEvent;
}

/**
 * ===== TÍCH HỢP FULLCALENDAR & EVENT CRUD =====
 */
function initFullCalendar() {
    const calendarEl = document.getElementById('calendar');
    if (!calendarEl || !window.FullCalendar) return;

    const csrfToken = getCsrfToken();
    const shareToken = calendarEl.dataset.shareToken || document.getElementById('sharedCalendarToken')?.value || '';

    const formatToSqlDateTime = (date) => {
        const d = new Date(date);
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
    };

    const formatToSqlDateOnly = (date) => {
        const d = new Date(date);
        const pad = (n) => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    };

    const hasCustomToolbar = !!document.getElementById('calendarToolbar');
    let selectedCategoryId = null;

    const initialView = calendarEl.dataset.initialView || 'dayGridMonth';
    const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: initialView,
        locale: 'vi',
        timeZone: 'local',
        views: {
            dayGridMonth: {
                type: 'dayGrid',
                duration: { weeks: 4 }, // Bắt đầu từ tuần hiện tại (bỏ các tuần chết trong quá khứ)
                buttonText: 'Tháng'
            }
        },
        allDaySlot: true,
        allDayText: 'Trong ngày',
        headerToolbar: hasCustomToolbar ? false : {
            left: 'prev,next today',
            center: 'title',
            right: 'timeGridDay,timeGridWeek,dayGridMonth'
        },
        buttonText: {
            today: 'Hôm nay',
            month: 'Tháng',
            week: 'Tuần',
            day: 'Ngày'
        },
        navLinks: true,
        selectable: true,
        selectMirror: true,
        editable: true,
        dragRevertDuration: 0,
        dragScroll: false,
        eventDragMinDistance: 5,
        dayMaxEvents: 2,
        moreLinkClick: 'popover',
        moreLinkText: function(num) {
            return `Xem thêm (${num})`;
        },
        dayCellContent: function(arg) {
            return String(arg.date.getDate());
        },
        dayCellDidMount: function(arg) {
            if (shareToken) return;
            const topEl = arg.el.querySelector('.fc-daygrid-day-top');
            if (!topEl || topEl.querySelector('.fc-day-share-btn')) return;

            const ymd = formatToSqlDateOnly(arg.date);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'fc-day-share-btn';
            btn.title = 'Chia sẻ ngày này';
            btn.setAttribute('aria-label', `Chia sẻ lịch ngày ${ymd}`);
            btn.innerHTML = '<i class="fa-solid fa-share-nodes"></i>';

            ['pointerdown', 'mousedown'].forEach((evt) => {
                btn.addEventListener(evt, (e) => {
                    e.stopPropagation();
                });
            });
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                window.openScopedShareModal?.({ type: 'day', shareDate: ymd });
            });

            topEl.prepend(btn);
        },
        events: function(fetchInfo, successCallback, failureCallback) {
            const url = new URL('index.php', window.location.href);
            url.searchParams.set('page', shareToken ? 'api-shared-events' : 'api-events');
            if (shareToken) {
                url.searchParams.set('token', shareToken);
            }
            url.searchParams.set('start', fetchInfo.startStr);
            url.searchParams.set('end', fetchInfo.endStr);
            if (selectedCategoryId) {
                url.searchParams.set('category_id', selectedCategoryId);
            }
            fetch(url.toString())
                .then(res => res.json())
                .then(data => successCallback(data))
                .catch(err => failureCallback(err));
        },
        eventTimeFormat: {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false
        },
        slotLabelFormat: {
            hour: '2-digit',
            minute: '2-digit',
            hour12: false
        },

        eventContent: function(arg) {
            const cleanTime = arg.timeText ? (arg.timeText.match(/\b\d{1,2}:\d{2}\b/)?.[0] || arg.timeText) : '';
            const props = arg.event.extendedProps || {};
            const isCompleted = props.status === 'completed';
            const doneBadge = isCompleted ? '<span class="fc-done-badge" title="Đã hoàn thành"><i class="fa-solid fa-check"></i></span>' : '';
            const isRecur = props.repeat_type && props.repeat_type !== 'none';
            const recurBadge = isRecur ? '<span class="fc-recur-badge" title="Lịch lặp lại" style="font-size: 10px; margin-right: 2px;">🔁</span>' : '';
            return {
                html: `<div class="fc-event-time">${cleanTime}</div><div class="fc-event-title">${doneBadge}${recurBadge}${escapeHtml(arg.event.title || '')}</div>`
            };
        },

        eventDidMount: function(info) {
            const props = info.event.extendedProps || {};
            info.el.classList.toggle('fc-event-completed', props.status === 'completed');
            const timeEl = info.el.querySelector('.fc-event-time');
            if (timeEl) {
                const raw = timeEl.textContent || '';
                const m = raw.match(/\b\d{1,2}:\d{2}\b/);
                if (m && raw !== m[0]) {
                    timeEl.textContent = m[0];
                }
            }
        },

        datesSet: function(info) {
            const titleEl = document.getElementById('calendarTitleText');
            if (titleEl) {
                titleEl.textContent = info.view.title;
            }
            const currentView = info.view.type;
            document.querySelectorAll('.view-seg-btn').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.view === currentView);
            });
        },

        select: function(info) {
            window.openAddEventModal?.(info.start, info.end, info.allDay);
            calendar.unselect();
        },

        eventClick: function(info) {
            info.jsEvent.preventDefault();
            window.openCalendarDetailModal?.(info.event);
        },

        eventDragStart: function(info) {
            window._draggingEventId = String(info.event.id);
            window._draggingEventDate = formatToSqlDateOnly(info.event.start);
            window._draggingEventStart = new Date(info.event.start);
            window._draggingEventEnd = info.event.end ? new Date(info.event.end) : null;
            window._draggingEventEl = info.el;
        },

        eventDragStop: function(info) {
            const dragId = window._draggingEventId;
            const origDate = window._draggingEventDate;
            const origStart = window._draggingEventStart;
            const origEnd = window._draggingEventEnd;
            const draggedEl = window._draggingEventEl;

            window._draggingEventId = null;
            window._draggingEventDate = null;
            window._draggingEventStart = null;
            window._draggingEventEnd = null;
            window._draggingEventEl = null;

            if (!dragId || !origDate) return;

            const clientX = info.jsEvent ? info.jsEvent.clientX : null;
            const clientY = info.jsEvent ? info.jsEvent.clientY : null;
            if (clientX === null || clientY === null) return;

            // Kiểm tra ngay phần tử bên dưới con trỏ khi thả
            const dropTarget = document.elementFromPoint(clientX, clientY);
            if (!dropTarget) return;

            const popoverEl = dropTarget.closest('.fc-popover');
            const dayCell = dropTarget.closest('.fc-daygrid-day');

            // Trường hợp 1: Thả ngay bên trong popover
            if (popoverEl) {
                handleSameDayEventMove(dragId, origDate, origStart, origEnd, popoverEl, null, clientY, draggedEl);
                return;
            }

            // Trường hợp 2: Thả trên ô ngày của lịch (cùng ngày)
            if (dayCell) {
                const targetDate = dayCell.dataset.date;
                if (targetDate && targetDate === origDate) {
                    handleSameDayEventMove(dragId, origDate, origStart, origEnd, null, dayCell, clientY, draggedEl);
                }
            }
        },

        eventDrop: function(info) {
            updateEventTime(info.event, info.revert);
        },

        eventResize: function(info) {
            updateEventTime(info.event, info.revert);
        }
    });

    calendar.render();
    window.appCalendar = calendar;

    // Kết nối các nút của Toolbar mới với FullCalendar API
    if (hasCustomToolbar) {
        document.getElementById('calBtnPrev')?.addEventListener('click', () => {
            calendar.prev();
        });
        document.getElementById('calBtnNext')?.addEventListener('click', () => {
            calendar.next();
        });
        document.getElementById('calBtnToday')?.addEventListener('click', () => {
            calendar.today();
        });
        document.getElementById('calBtnShareDay')?.addEventListener('click', () => {
            const activeDate = formatToSqlDateOnly(calendar.getDate());
            window.openScopedShareModal?.({ type: 'day', shareDate: activeDate });
        });

        document.querySelectorAll('.view-seg-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const targetView = btn.dataset.view;
                if (targetView) {
                    calendar.changeView(targetView);
                }
            });
        });

        document.querySelectorAll('.cat-chip').forEach(chip => {
            chip.addEventListener('click', () => {
                const catId = chip.dataset.categoryId;
                const catName = chip.dataset.name || 'Danh mục';

                if (selectedCategoryId === catId) {
                    selectedCategoryId = null;
                    chip.classList.remove('active');
                } else {
                    document.querySelectorAll('.cat-chip').forEach(c => c.classList.remove('active'));
                    selectedCategoryId = catId;
                    chip.classList.add('active');
                }

                calendar.refetchEvents();
            });
        });
    }

    document.getElementById('themeToggle')?.addEventListener('click', () => {
        setTimeout(() => calendar.updateSize(), 200);
    });

    function updateEventTime(event, revertCallback) {
        let start;
        let end;

        if (event.allDay) {
            const sYmd = formatToSqlDateOnly(event.start);
            const inclusiveEndObj = event.end ? new Date(event.end.getTime() - 86400000) : event.start;
            const eYmd = formatToSqlDateOnly(inclusiveEndObj);
            start = `${sYmd} 00:00:00`;
            end = `${eYmd} 23:59:00`;
        } else {
            start = formatToSqlDateTime(event.start);
            end = event.end ? formatToSqlDateTime(event.end) : formatToSqlDateTime(new Date(event.start.getTime() + 3600000));
        }

        const targetId = event.extendedProps?.parent_id || event.id;
        const timeUrl = shareToken ? 'index.php?page=api-shared-event-time' : 'index.php?page=api-event-time';
        const timeBody = {
            id: targetId,
            start_time: start,
            end_time: end,
            csrf_token: csrfToken
        };
        if (shareToken) timeBody.share_token = shareToken;

        fetch(timeUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(timeBody)
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                window.refreshNotifications?.(data.unread_count);
            } else {
                if (typeof revertCallback === 'function') revertCallback();
                window.Toast?.error(data.message || 'Không thể cập nhật thời gian.');
            }
        })
        .catch(() => {
            if (typeof revertCallback === 'function') revertCallback();
            window.Toast?.error('Lỗi kết nối khi cập nhật thời gian sự kiện.');
        });
    }

    // Xử lý kéo thả đổi vị trí và giờ giữa các sự kiện trong CÙNG 1 NGÀY (kể cả trong popover lẫn ngoài ô ngày)
    function handleSameDayEventMove(dragId, targetDate, origStart, origEnd, popoverEl, dayCell, clientY, draggedEl) {
        const allDayEvents = calendar.getEvents().filter(e => {
            return formatToSqlDateOnly(e.start) === targetDate && !e.allDay;
        });

        if (allDayEvents.length <= 1) return;

        const draggedEvent = calendar.getEventById(dragId);
        if (!draggedEvent) return;

        allDayEvents.sort((a, b) => a.start.getTime() - b.start.getTime());

        const otherEvents = allDayEvents.filter(e => String(e.id) !== String(dragId));
        if (otherEvents.length === 0) return;

        let targetIndex = otherEvents.length;

        // Nếu thả bên trong popover
        if (popoverEl) {
            const popoverBody = popoverEl.querySelector('.fc-popover-body') || popoverEl;
            const itemEls = Array.from(popoverBody.querySelectorAll('.fc-daygrid-event-harness, .fc-daygrid-event')).filter(el => {
                if (el.classList.contains('fc-event-dragging') || el.classList.contains('fc-event-mirror')) return false;
                if (draggedEl && (el === draggedEl || el.contains(draggedEl))) return false;
                return true;
            });

            if (itemEls.length > 0) {
                for (let i = 0; i < itemEls.length; i++) {
                    const rect = itemEls[i].getBoundingClientRect();
                    const midY = rect.top + rect.height / 2;
                    if (clientY < midY) {
                        targetIndex = i;
                        break;
                    }
                }
            }
        } else if (dayCell) {
            // Thả trên ô ngày của lưới lịch
            const eventEls = Array.from(dayCell.querySelectorAll('.fc-daygrid-event')).filter(el => {
                if (el.classList.contains('fc-event-dragging') || el.classList.contains('fc-event-mirror')) return false;
                if (el.classList.contains('fc-daygrid-more-link')) return false;
                if (draggedEl && el === draggedEl) return false;
                return true;
            });

            if (eventEls.length > 0) {
                for (let i = 0; i < eventEls.length; i++) {
                    const rect = eventEls[i].getBoundingClientRect();
                    const midY = rect.top + rect.height / 2;
                    if (clientY < midY) {
                        targetIndex = i;
                        break;
                    }
                }
            }
        }

        const durMs = origEnd ? (origEnd.getTime() - origStart.getTime()) : 3600000;
        let newStartTs;

        if (targetIndex === 0) {
            const firstStart = otherEvents[0].start.getTime();
            newStartTs = firstStart - 1800000; // 30 phút trước sự kiện đầu tiên
            const dayStartTs = new Date(`${targetDate}T00:00:00`).getTime();
            if (newStartTs < dayStartTs) {
                newStartTs = dayStartTs;
            }
        } else if (targetIndex >= otherEvents.length) {
            const lastEv = otherEvents[otherEvents.length - 1];
            const lastEnd = lastEv.end ? lastEv.end.getTime() : (lastEv.start.getTime() + 3600000);
            newStartTs = lastEnd + 900000; // 15 phút sau sự kiện cuối cùng
            const dayEndTs = new Date(`${targetDate}T23:59:00`).getTime();
            if (newStartTs + durMs > dayEndTs) {
                newStartTs = dayEndTs - durMs;
            }
        } else {
            const prevStart = otherEvents[targetIndex - 1].start.getTime();
            const nextStart = otherEvents[targetIndex].start.getTime();
            newStartTs = Math.round((prevStart + nextStart) / 2);
        }

        const remainder = newStartTs % 300000;
        if (remainder !== 0) {
            newStartTs -= remainder;
        }

        const newStartDate = new Date(newStartTs);
        const newEndDate = new Date(newStartTs + durMs);

        const pad = n => String(n).padStart(2, '0');
        const h = pad(newStartDate.getHours());
        const m = pad(newStartDate.getMinutes());
        const newTimeStr = `${h}:${m}`;

        // 1. TỨC THÌ (OPTIMISTIC UPDATE - 0ms):
        // Cập nhật ngày giờ trong FullCalendar EventApi ngay lập tức
        draggedEvent.setDates(newStartDate, newEndDate);

        // Hàm khử sạch chuỗi trùng lặp mốc giờ (ví dụ "22:2522:25" -> "22:25")
        const sanitizeTimes = (root) => {
            if (!root) return;
            root.querySelectorAll('.fc-event-time').forEach(el => {
                const raw = el.textContent || '';
                const m = raw.match(/\b\d{1,2}:\d{2}\b/);
                if (m && raw !== m[0]) {
                    el.textContent = m[0];
                }
            });
        };

        // Nếu popover đang mở, sắp xếp lại thẻ DOM bên trong popover ngay tức thì
        const currentPopover = popoverEl || document.querySelector('.fc-popover');
        if (currentPopover) {
            const popoverBody = currentPopover.querySelector('.fc-popover-body') || currentPopover;
            const targetHarness = (draggedEl && draggedEl.closest('.fc-daygrid-event-harness')) || draggedEl;
            if (targetHarness && popoverBody.contains(targetHarness)) {
                const timeEl = targetHarness.querySelector('.fc-event-time');
                if (timeEl) timeEl.textContent = newTimeStr;

                const misc = popoverBody.querySelector('.fc-more-popover-misc');
                if (misc) misc.remove();

                const otherHarnesses = Array.from(popoverBody.children).filter(child => {
                    return child !== targetHarness && child.classList.contains('fc-daygrid-event-harness');
                });
                if (targetIndex === 0) {
                    if (otherHarnesses.length > 0) {
                        popoverBody.insertBefore(targetHarness, otherHarnesses[0]);
                    } else {
                        popoverBody.prepend(targetHarness);
                    }
                } else if (targetIndex >= otherHarnesses.length) {
                    popoverBody.appendChild(targetHarness);
                } else {
                    popoverBody.insertBefore(targetHarness, otherHarnesses[targetIndex]);
                }
            }

            attachPopoverSanitizer();
        }

        // 2. LƯU DATABASE TRONG NỀN (BACKGROUND SYNC - KHÔNG CHẶN GIAO DIỆN)
        const sStr = formatToSqlDateTime(newStartDate);
        const eStr = formatToSqlDateTime(newEndDate);

        fetch('index.php?page=api-event-time', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                id: dragId,
                start_time: sStr,
                end_time: eStr,
                csrf_token: csrfToken
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                window.refreshNotifications?.(data.unread_count);
                attachPopoverSanitizer();
            } else {
                draggedEvent.setDates(origStart, origEnd);
                calendar.refetchEvents();
                window.Toast?.error(data.message || 'Không thể đổi vị trí lịch.');
            }
        })
        .catch(() => {
            draggedEvent.setDates(origStart, origEnd);
            calendar.refetchEvents();
            window.Toast?.error('Lỗi kết nối khi cập nhật vị trí lịch.');
        });
    }

    let popoverSanitizerObserver = null;
    function attachPopoverSanitizer() {
        const pop = document.querySelector('.fc-popover');
        if (!pop) {
            if (popoverSanitizerObserver) {
                popoverSanitizerObserver.disconnect();
                popoverSanitizerObserver = null;
            }
            return;
        }

        const clean = () => {
            const misc = pop.querySelector('.fc-more-popover-misc');
            if (misc) misc.remove();

            pop.querySelectorAll('.fc-event-time').forEach(el => {
                const raw = el.textContent || '';
                const m = raw.match(/\b\d{1,2}:\d{2}\b/);
                if (m && raw !== m[0]) {
                    el.textContent = m[0];
                }
            });
        };

        clean();

        if (popoverSanitizerObserver) {
            popoverSanitizerObserver.disconnect();
        }
        popoverSanitizerObserver = new MutationObserver(() => {
            clean();
        });
        popoverSanitizerObserver.observe(pop, {
            childList: true,
            subtree: true,
            characterData: true
        });
    }

    document.addEventListener('click', (e) => {
        if (e.target.closest('.fc-daygrid-more-link') || e.target.closest('.fc-popover')) {
            setTimeout(attachPopoverSanitizer, 30);
        } else {
            setTimeout(attachPopoverSanitizer, 80);
        }
    });

    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('action') === 'new') {
        window.openAddEventModal?.();
    }

    const deepLinkEventId = urlParams.get('event_id');
    if (deepLinkEventId) {
        setTimeout(() => {
            window.openEventDetailById?.(deepLinkEventId);
        }, 150);
        urlParams.delete('event_id');
        const cleanQuery = urlParams.toString();
        const cleanUrl = window.location.pathname + (cleanQuery ? `?${cleanQuery}` : '') + window.location.hash;
        window.history.replaceState({}, document.title, cleanUrl);
    }
}

/**
 * =========================================================================
 * ===== LIVE SEARCH TRÊN TOPBAR (TÌM KIẾM TRỰC TIẾP LỊCH TRÌNH CÁ NHÂN) =====
 * =========================================================================
 */
function initLiveSearch() {
    const searchBox   = document.getElementById('topbarSearchBox');
    const searchInput = document.getElementById('topbarSearchInput');
    const clearBtn    = document.getElementById('btnClearSearch');
    const kbdShortcut = document.getElementById('searchKbdShortcut');
    const dropdown    = document.getElementById('liveSearchDropdown');
    const listEl      = document.getElementById('liveSearchList');
    const countEl     = document.getElementById('liveSearchCount');

    if (!searchInput || !dropdown) return;

    let debounceTimer = null;
    let currentQuery  = '';
    let activeIndex   = -1;

    // 1. Phím tắt toàn cục ⌘ K / Ctrl + K để focus nhanh vào thanh tìm kiếm
    window.addEventListener('keydown', (e) => {
        if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            searchInput.focus();
            searchInput.select();
            if (searchInput.value.trim() && dropdown.classList.contains('d-none')) {
                performSearch(searchInput.value.trim());
            }
        }
    });

    // 2. Sự kiện 'input' với kỹ thuật Debounce 300ms theo từng ký tự
    searchInput.addEventListener('input', () => {
        const val = searchInput.value;
        const trimmed = val.trim();
        currentQuery = trimmed;

        // Cập nhật nút xóa nhanh
        if (val.length > 0) {
            clearBtn?.classList.remove('d-none');
            kbdShortcut?.classList.add('d-none');
        } else {
            clearBtn?.classList.add('d-none');
            kbdShortcut?.classList.remove('d-none');
        }

        clearTimeout(debounceTimer);

        // Khi xóa hết từ khóa, khôi phục trạng thái hiển thị ban đầu
        if (!trimmed) {
            hideDropdown();
            return;
        }

        debounceTimer = setTimeout(() => {
            performSearch(trimmed);
        }, 300);
    });

    // 3. Nút xóa nhanh nội dung tìm kiếm [x]
    clearBtn?.addEventListener('click', () => {
        searchInput.value = '';
        currentQuery = '';
        clearBtn.classList.add('d-none');
        kbdShortcut?.classList.remove('d-none');
        hideDropdown();
        searchInput.focus();
    });

    // 4. Điều hướng bằng phím: Escape để đóng, Mũi tên Lên/Xuống để duyệt, Enter để chọn
    searchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            hideDropdown();
            searchInput.blur();
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            navigateResults(1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            navigateResults(-1);
        } else if (e.key === 'Enter') {
            if (activeIndex >= 0) {
                e.preventDefault();
                const items = listEl.querySelectorAll('.live-search-item');
                if (items[activeIndex]) {
                    items[activeIndex].click();
                }
            }
        }
    });

    // 5. Đóng danh sách kết quả khi click chuột ra ngoài
    document.addEventListener('click', (e) => {
        if (searchBox && !searchBox.contains(e.target)) {
            hideDropdown();
        }
    });

    // 6. Mở lại dropdown khi focus nếu đã có từ khóa
    searchInput.addEventListener('focus', () => {
        if (searchInput.value.trim() && dropdown.classList.contains('d-none')) {
            performSearch(searchInput.value.trim());
        }
    });

    function showDropdown() {
        dropdown.classList.remove('d-none');
    }

    function hideDropdown() {
        dropdown.classList.add('d-none');
        activeIndex = -1;
    }

    // 7. Thực thi tìm kiếm qua API index.php?page=api-search
    function performSearch(query) {
        showDropdown();
        listEl.innerHTML = `
            <div class="live-search-loading">
                <i class="fa-solid fa-spinner fa-spin me-2 text-primary"></i> Đang tìm kiếm lịch trình...
            </div>
        `;
        if (countEl) countEl.textContent = '...';

        fetch(`index.php?page=api-search&q=${encodeURIComponent(query)}`)
            .then(res => res.json())
            .then(res => {
                // Đảm bảo kết quả trả về đúng với query hiện tại (chống race condition)
                if (query !== currentQuery) return;

                if (res.success && Array.isArray(res.data)) {
                    renderResults(res.data, query);
                } else {
                    renderEmpty(query);
                }
            })
            .catch(() => {
                listEl.innerHTML = `
                    <div class="live-search-empty text-danger">
                        <i class="fa-solid fa-circle-exclamation mb-2 fa-2x"></i>
                        <p class="mb-0">Có lỗi xảy ra khi kết nối máy chủ. Vui lòng thử lại sau.</p>
                    </div>
                `;
            });
    }

    // 8. Hiển thị danh sách kết quả tìm kiếm
    function renderResults(items, query) {
        if (!items || items.length === 0) {
            renderEmpty(query);
            return;
        }

        if (countEl) countEl.textContent = `${items.length} kết quả`;
        activeIndex = -1;

        listEl.innerHTML = items.map((item, index) => {
            const titleHtml = highlightLiveSearchText(item.title, query);
            const catColor = item.category_color || '#6658e8';
            const isTask = (item.type === 'task');

            // Huy hiệu loại (Lịch trình hoặc Công việc)
            const typeBadge = isTask
                ? `<span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size: 9.5px;"><i class="fa-solid fa-list-check me-1"></i>Công việc</span>`
                : `<span class="badge bg-light text-secondary border" style="font-size: 9.5px;"><i class="fa-regular fa-calendar-days me-1 text-primary"></i>Lịch trình</span>`;

            // Huy hiệu trạng thái
            let statusBadge = '';
            if (item.status === 'completed') {
                statusBadge = `<span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 10px;">Đã xong</span>`;
            } else if (item.status === 'in_progress') {
                statusBadge = `<span class="badge bg-info-subtle text-info border border-info-subtle" style="font-size: 10px;">Đang làm</span>`;
            } else if (item.status_color === 'danger') {
                statusBadge = `<span class="badge bg-danger-subtle text-danger border border-danger-subtle" style="font-size: 10px;">Quá hạn</span>`;
            } else {
                statusBadge = `<span class="badge bg-warning-subtle text-warning border border-warning-subtle" style="font-size: 10px;">Chờ xử lý</span>`;
            }

            return `
                <div class="live-search-item" data-id="${item.id}" data-type="${item.type || 'event'}" data-title="${escapeHtml(item.title)}" data-index="${index}" role="option" tabindex="-1">
                    <div class="live-search-item-left">
                        <span class="live-search-dot" style="background-color: ${catColor};"></span>
                        <div class="live-search-info">
                            <div class="d-flex align-items-center gap-1 mb-1">
                                ${typeBadge}
                                <div class="live-search-item-title fw-bold" title="${escapeHtml(item.title)}">${titleHtml}</div>
                            </div>
                            <div class="live-search-item-meta">
                                <span class="live-search-meta-pill text-primary fw-semibold">
                                    <i class="fa-regular fa-clock"></i> ${escapeHtml(item.date_formatted)} · ${escapeHtml(item.time_formatted)}
                                </span>
                                ${item.location ? `
                                    <span class="live-search-meta-pill">
                                        <i class="fa-solid fa-location-dot text-danger"></i> ${escapeHtml(item.location)}
                                    </span>
                                ` : ''}
                                ${item.category_name ? `
                                    <span class="live-search-meta-pill">
                                        <i class="fa-regular fa-folder" style="color: ${catColor}"></i> ${escapeHtml(item.category_name)}
                                    </span>
                                ` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="live-search-item-right">
                        ${statusBadge}
                    </div>
                </div>
            `;
        }).join('');

        // 9. Bấm vào kết quả để mở chi tiết tương ứng (Lịch trình hoặc Công việc)
        listEl.querySelectorAll('.live-search-item').forEach(el => {
            el.addEventListener('click', () => {
                const id = el.dataset.id;
                const type = el.dataset.type;
                const title = el.dataset.title || '';
                hideDropdown();

                if (type === 'task') {
                    if (window.location.href.includes('page=tasks')) {
                        const targetRow = document.querySelector(`.task-row[data-id="${id}"]`);
                        if (targetRow) {
                            targetRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            targetRow.style.setProperty('background-color', 'rgba(102, 88, 232, 0.15)', 'important');
                            setTimeout(() => targetRow.style.removeProperty('background-color'), 2500);
                        }
                    } else {
                        window.location.href = `index.php?page=tasks&search=${encodeURIComponent(title)}`;
                    }
                } else {
                    if (window.openEventDetailById) {
                        window.openEventDetailById(id);
                    }
                }
            });
        });
    }

    // 10. Hiển thị thông báo khi không tìm thấy kết quả
    function renderEmpty(query) {
        if (countEl) countEl.textContent = '0 kết quả';
        listEl.innerHTML = `
            <div class="live-search-empty">
                <div class="live-search-empty-icon">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </div>
                <div class="live-search-empty-title">Không tìm thấy kết quả phù hợp</div>
                <p class="live-search-empty-desc">Không có lịch trình hoặc công việc nào khớp với từ khóa "<strong>${escapeHtml(query)}</strong>".</p>
            </div>
        `;
    }

    // Điều hướng kết quả bằng phím mũi tên
    function navigateResults(direction) {
        const items = listEl.querySelectorAll('.live-search-item');
        if (!items.length) return;

        items.forEach(it => it.classList.remove('is-selected'));
        activeIndex += direction;

        if (activeIndex < 0) activeIndex = items.length - 1;
        if (activeIndex >= items.length) activeIndex = 0;

        items[activeIndex]?.classList.add('is-selected');
        items[activeIndex]?.scrollIntoView({ block: 'nearest' });
    }
}

/**
 * Mở đúng lịch tương ứng qua ID và hiển thị modal chi tiết
 */
window.openEventDetailById = function(eventId, occurrenceDate = '') {
    if (!eventId) return;

    const occQuery = occurrenceDate ? `&occurrence_date=${encodeURIComponent(occurrenceDate)}` : '';
    fetch(`index.php?page=api-event-detail&id=${encodeURIComponent(eventId)}${occQuery}`)
        .then(res => res.json())
        .then(res => {
            if (res.success && res.data) {
                const ev = res.data;
                const modalEl = document.getElementById('eventDetailModal');

                // Nếu đang ở trang có FullCalendar, di chuyển lịch đến ngày sự kiện
                if (window.appCalendar && ev.start_time) {
                    window.appCalendar.gotoDate(ev.start_time);
                }

                // Nếu có hàm của FullCalendar trên trang calendar/week/month
                if (window.openCalendarDetailModal) {
                    const resolvedOcc = ev.occurrence_date || occurrenceDate || (ev.start_time ? ev.start_time.slice(0, 10) : '');
                    const fcObj = {
                        id: ev.id,
                        title: ev.title,
                        extendedProps: {
                            category_id: ev.category_id,
                            category_name: ev.category_name,
                            category_color: ev.category_color,
                            location: ev.location,
                            priority: ev.priority,
                            status: ev.status,
                            description: ev.description,
                            reminder_at: ev.reminder_at,
                            reminder_minutes: ev.reminder_minutes,
                            repeat_type: ev.repeat_type || 'none',
                            occurrence_date: resolvedOcc,
                            raw_start: ev.start_time ? ev.start_time.replace(' ', 'T') : '',
                            raw_end: ev.end_time ? ev.end_time.replace(' ', 'T') : '',
                            start_formatted: ev.start_formatted || ev.start_time,
                            end_formatted: ev.end_formatted || ev.end_time
                        }
                    };
                    window.openCalendarDetailModal(fcObj);
                    return;
                }

                // Fallback nếu đang ở trang khác (Dashboard, Tasks, Categories...)
                if (modalEl) {
                    document.getElementById('detailTitle').textContent = ev.title;

                    const catBadge = document.getElementById('detailCategoryBadge');
                    if (catBadge) {
                        catBadge.textContent = ev.category_name || 'Chưa phân loại';
                        const c = ev.category_color || '#6658e8';
                        catBadge.style.backgroundColor = c + '25';
                        catBadge.style.color = c;
                        catBadge.style.border = `1px solid ${c}55`;
                    }

                    const timeEl = document.getElementById('detailTime');
                    if (timeEl) {
                        timeEl.textContent = `${ev.start_time || ''} - ${ev.end_time || ''}`;
                    }

                    const locRow = document.getElementById('detailLocationRow');
                    const locSpan = document.getElementById('detailLocation');
                    if (locRow && locSpan) {
                        if (ev.location && ev.location.trim()) {
                            locSpan.textContent = ev.location;
                            locRow.style.display = 'flex';
                        } else {
                            locRow.style.display = 'none';
                        }
                    }

                    const remText = document.getElementById('detailReminderText');
                    if (remText) {
                        const rMin = ev.reminder_minutes;
                        const rMap = {
                            0: 'Đúng giờ sự kiện bắt đầu',
                            5: 'Trước 5 phút',
                            10: 'Trước 10 phút',
                            15: 'Trước 15 phút',
                            30: 'Trước 30 phút',
                            60: 'Trước 1 giờ',
                            1440: 'Trước 1 ngày'
                        };
                        if (rMin !== null && rMin !== undefined) {
                            remText.textContent = 'Nhắc nhở: ' + (rMap[rMin] || `${rMin} phút trước`);
                        } else if (ev.reminder_at) {
                            remText.textContent = 'Nhắc nhở: ' + ev.reminder_at;
                        } else {
                            remText.textContent = 'Không bật nhắc nhở';
                        }
                    }

                    const pBadge = document.getElementById('detailPriorityBadge');
                    if (pBadge) {
                        const pMap = { high: ['Cao', 'high'], medium: ['Trung bình', 'medium'], low: ['Thấp', 'low'] };
                        const pInfo = pMap[ev.priority] || ['Trung bình', 'medium'];
                        pBadge.textContent = 'Ưu tiên: ' + pInfo[0];
                        pBadge.className = 'priority ' + pInfo[1];
                    }

                    const sBadge = document.getElementById('detailStatusBadge');
                    if (sBadge) {
                        if (ev.status === 'completed') {
                            sBadge.textContent = 'Đã hoàn thành';
                            sBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
                        } else {
                            sBadge.textContent = 'Chưa hoàn thành';
                            sBadge.className = 'badge bg-warning-subtle text-warning border border-warning-subtle';
                        }
                    }

                    const descEl = document.getElementById('detailDescription');
                    if (descEl) {
                        descEl.textContent = ev.description || 'Không có mô tả chi tiết.';
                    }

                    // Ẩn nút xóa/sửa khi ở trang khác (tránh thiếu eventForm)
                    const btnEdit = document.getElementById('btnDetailEdit');
                    const btnDelete = document.getElementById('btnDetailDelete');
                    if (btnEdit) {
                        btnEdit.onclick = () => {
                            window.location.href = `index.php?page=calendar&event_id=${ev.id}`;
                        };
                    }
                    if (btnDelete) {
                        btnDelete.style.display = 'none';
                    }

                    const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                    modal.show();
                } else {
                    window.location.href = `index.php?page=calendar&event_id=${ev.id}`;
                }
            } else {
                window.Toast?.error(res.message || 'Không tìm thấy chi tiết lịch trình.');
            }
        })
        .catch(() => {
            window.Toast?.error('Lỗi kết nối khi tải chi tiết lịch trình.');
        });
};

/**
 * Highlight từ khóa tìm kiếm (hỗ trợ cả có dấu và không dấu)
 */
function highlightLiveSearchText(text, query) {
    if (!text) return '';
    if (!query) return escapeHtml(text);

    const normText = removeVietnameseTones(text);
    const normQuery = removeVietnameseTones(query);

    const idx = normText.indexOf(normQuery);
    if (idx === -1) {
        return escapeHtml(text);
    }

    const before = text.substring(0, idx);
    const match = text.substring(idx, idx + query.length);
    const after = text.substring(idx + query.length);

    return `${escapeHtml(before)}<span class="live-search-highlight">${escapeHtml(match)}</span>${escapeHtml(after)}`;
}

/**
 * Bỏ dấu tiếng Việt phục vụ so sánh không dấu
 */
function removeVietnameseTones(str) {
    if (!str) return '';
    return str.normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/đ/g, 'd').replace(/Đ/g, 'D')
        .toLowerCase();
}
