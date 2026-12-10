<?php
$isValid = !empty($shareInfo);
$isCollaborator = !empty($isCollaborator);
$canEdit = $isValid && $isCollaborator && !empty($canEdit);
$ownerName = $isValid ? (string)$shareInfo['owner_name'] : 'Personal Calendar';
$ownerInitial = mb_strtoupper(mb_substr($ownerName, 0, 1, 'UTF-8'));
$showDetails = $isValid && !empty($shareInfo['show_details']);
$tokenParam = $isValid ? (string)$shareInfo['token'] : '';
$collaboratorEmail = (string)($collaboratorEmail ?? '');
$categories = $categories ?? [];
$csrfToken = (string)($csrfToken ?? '');

$cssToastVer = @file_exists('public/assets/css/toast.css') ? filemtime('public/assets/css/toast.css') : time();
$cssStyleVer = @file_exists('public/assets/css/style.css') ? filemtime('public/assets/css/style.css') : time();
$jsToastVer = @file_exists('public/assets/js/toast.js') ? filemtime('public/assets/js/toast.js') : time();
$jsAppVer = @file_exists('public/assets/js/app.js') ? filemtime('public/assets/js/app.js') : time();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <?php if ($canEdit && $csrfToken !== ''): ?>
        <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <title><?= $isValid ? ('Lịch của ' . htmlspecialchars($ownerName)) : 'Liên kết không hợp lệ' ?> | Personal Calendar</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.css" rel="stylesheet">
    <link href="public/assets/css/toast.css?v=<?= $cssToastVer ?>" rel="stylesheet">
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
            <?php if ($canEdit): ?>
                <span class="public-readonly-badge" style="background: rgba(194, 65, 12, 0.12); color: #c2410c; border-color: rgba(194, 65, 12, 0.3);">
                    <i class="fa-solid fa-pen-to-square"></i><span>Quyền chỉnh sửa (Can edit)</span>
                </span>
                <button type="button" class="btn btn-primary-soft btn-sm" id="btnOpenAddModal">
                    <i class="fa-solid fa-plus me-1"></i><span>Thêm lịch mới</span>
                </button>
            <?php else: ?>
                <span class="public-readonly-badge">
                    <i class="fa-solid fa-eye"></i><span><?= $isCollaborator ? 'Chỉ xem (Cộng tác viên)' : 'Chỉ xem (Read-only)' ?></span>
                </span>
            <?php endif; ?>
            <button type="button" class="icon-btn theme-toggle" id="<?= $canEdit ? 'themeToggle' : 'publicThemeToggle' ?>" title="Đổi giao diện Sáng / Tối">
                <i class="fa-regular fa-moon"></i>
            </button>
            <a href="index.php?page=login" class="btn btn-sm btn-light">
                <i class="fa-solid fa-right-to-bracket me-1"></i>Đăng nhập
            </a>
        </div>
    </header>

    <main class="public-main">
        <?php if (!$isValid): ?>
            <div class="panel public-error-card">
                <div class="empty-icon"><i class="fa-solid fa-link-slash"></i></div>
                <h1>Liên kết chia sẻ không tồn tại hoặc đã bị tắt</h1>
                <p>Chủ sở hữu lịch trình có thể đã thu hồi quyền cộng tác viên, tạm tắt chế độ chia sẻ công khai hoặc vừa đổi sang liên kết bảo mật mới.</p>
                <a href="index.php?page=login" class="btn btn-primary-soft mt-2">
                    <i class="fa-solid fa-arrow-left me-2"></i>Quay về trang đăng nhập
                </a>
            </div>
        <?php else: ?>
            <section class="panel public-owner-bar mb-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="avatar public-owner-avatar"><?= htmlspecialchars($ownerInitial) ?></div>
                    <div>
                        <div class="eyebrow"><span class="eyebrow-dot"></span><?= $isCollaborator ? 'Lịch cộng tác viên' : 'Lịch công khai' ?></div>
                        <h1 class="public-owner-title">Lịch trình của <?= htmlspecialchars($ownerName) ?></h1>
                    </div>
                </div>
                <div class="public-owner-meta">
                    <?php if ($isCollaborator && $collaboratorEmail !== ''): ?>
                        <span class="select-chip">
                            <i class="fa-regular fa-envelope me-1"></i><?= htmlspecialchars($collaboratorEmail) ?>
                        </span>
                    <?php endif; ?>
                    <span class="select-chip">
                        <i class="fa-solid fa-globe me-1"></i>Múi giờ: Asia/Ho_Chi_Minh (+07:00)
                    </span>
                    <span class="select-chip">
                        <i class="fa-solid <?= $canEdit ? 'fa-pen-to-square' : ($showDetails ? 'fa-unlock' : 'fa-user-shield') ?> me-1"></i>
                        <?= $canEdit ? 'Được phép thêm, sửa, xóa lịch trình' : ($showDetails ? 'Hiển thị chi tiết sự kiện' : 'Chế độ bảo mật (Chỉ báo Bận)') ?>
                    </span>
                </div>
            </section>

            <?php if ($canEdit): ?>
                <input type="hidden" id="sharedCalendarToken" value="<?= htmlspecialchars($tokenParam, ENT_QUOTES, 'UTF-8') ?>">
                <?php
                $data = [
                    'categories'      => $categories,
                    'csrf_token'      => $csrfToken,
                    'is_collaborator' => true,
                ];
                require __DIR__ . '/../partials/calendar_toolbar.php';
                ?>
                <div class="calendar-wrapper has-custom-toolbar">
                    <div id="calendar" data-initial-view="dayGridMonth" data-share-token="<?= htmlspecialchars($tokenParam, ENT_QUOTES, 'UTF-8') ?>"></div>
                </div>
            <?php else: ?>
                <div class="calendar-toolbar-card mb-3">
                    <div class="toolbar-controls-bar">
                        <div class="controls-left">
                            <button type="button" class="cal-nav-btn" id="pubBtnPrev" title="Thời gian trước"><i class="fa-solid fa-chevron-left"></i></button>
                            <button type="button" class="cal-nav-btn" id="pubBtnNext" title="Thời gian tiếp theo"><i class="fa-solid fa-chevron-right"></i></button>
                            <button type="button" class="cal-today-btn" id="pubBtnToday">
                                <span class="today-icon"><i class="fa-solid fa-calendar-day"></i></span>
                                <span>Hôm Nay</span>
                            </button>
                        </div>
                        <div class="controls-center">
                            <span class="title-divider-line"></span>
                            <div class="calendar-title-badge">
                                <span class="cal-center-icon"><i class="fa-solid fa-calendar-days"></i></span>
                                <span id="pubCalendarTitleText"></span>
                            </div>
                            <span class="title-divider-line"></span>
                        </div>
                        <div class="controls-right">
                            <div class="view-segmented-control" role="group" aria-label="Chế độ xem lịch chia sẻ">
                                <button type="button" class="view-seg-btn" data-view="timeGridDay"><span>Ngày</span></button>
                                <button type="button" class="view-seg-btn" data-view="timeGridWeek"><span>Tuần</span></button>
                                <button type="button" class="view-seg-btn active" data-view="dayGridMonth"><span>Tháng</span></button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="calendar-wrapper has-custom-toolbar">
                    <div id="publicCalendar" data-token="<?= htmlspecialchars($tokenParam, ENT_QUOTES, 'UTF-8') ?>" data-is-collaborator="<?= $isCollaborator ? '1' : '0' ?>"></div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>
</div>

<?php if ($isValid && $canEdit): ?>
    <?php require_once __DIR__ . '/../partials/event_modals.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.11/locales/vi.global.min.js"></script>
    <script src="public/assets/js/toast.js?v=<?= $jsToastVer ?>"></script>
    <script src="public/assets/js/app.js?v=<?= $jsAppVer ?>"></script>
<?php elseif ($isValid): ?>
<!-- MODAL XEM CHI TIẾT SỰ KIỆN CHIA SẺ (CHỈ ĐỌC) -->
<div class="modal fade" id="publicEventModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-bottom-0 pb-0">
                <span class="badge rounded-pill px-3 py-2 fw-semibold" id="pubDetailCategory" style="font-size: 11px;"></span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
            </div>
            <div class="modal-body pt-3 pb-4 px-4">
                <h4 class="fw-bold mb-3" id="pubDetailTitle"></h4>
                <div class="d-flex flex-column gap-2 text-muted" style="font-size: 13px;">
                    <div class="d-flex align-items-center gap-2">
                        <i class="fa-regular fa-clock text-primary" style="width: 18px;"></i>
                        <span id="pubDetailTime" class="fw-medium"></span>
                    </div>
                    <div class="d-flex align-items-center gap-2" id="pubDetailRepeatRow" style="display: none !important;">
                        <i class="fa-solid fa-repeat text-primary" style="width: 18px;"></i>
                        <span id="pubDetailRepeat"></span>
                    </div>
                    <div class="d-flex align-items-center gap-2" id="pubDetailLocationRow" style="display: none !important;">
                        <i class="fa-solid fa-location-dot text-danger" style="width: 18px;"></i>
                        <span id="pubDetailLocation"></span>
                    </div>
                </div>
                <div class="mt-3 p-3 rounded border" id="pubDetailDescWrap" style="background: var(--surface-2); display: none;">
                    <small class="text-muted d-block mb-1 fw-bold" style="font-size: 11px;">CHI TIẾT</small>
                    <div id="pubDetailDesc" style="white-space: pre-wrap; font-size: 13px;"></div>
                </div>
            </div>
            <div class="modal-footer justify-content-between py-2 px-4">
                <small class="text-muted"><i class="fa-solid fa-lock me-1"></i>Chế độ chỉ xem</small>
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Đóng</button>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.11/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.11/locales/vi.global.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const themeBtn = document.getElementById('publicThemeToggle');
    const syncThemeIcon = () => {
        if (!themeBtn) return;
        themeBtn.innerHTML = document.body.classList.contains('dark')
            ? '<i class="fa-regular fa-sun"></i>'
            : '<i class="fa-regular fa-moon"></i>';
    };
    syncThemeIcon();
    themeBtn?.addEventListener('click', () => {
        document.body.classList.toggle('dark');
        document.documentElement.classList.toggle('dark', document.body.classList.contains('dark'));
        localStorage.setItem('personalCalendarTheme', document.body.classList.contains('dark') ? 'dark' : 'light');
        syncThemeIcon();
    });

    const calEl = document.getElementById('publicCalendar');
    if (!calEl || !window.FullCalendar) return;

    const token = calEl.dataset.token || '';
    const isCollab = calEl.dataset.isCollaborator === '1';
    const detailModalEl = document.getElementById('publicEventModal');
    const detailModal = detailModalEl && window.bootstrap ? bootstrap.Modal.getOrCreateInstance(detailModalEl) : null;
    const escapeHtml = (str) => String(str || '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));

    const calendar = new FullCalendar.Calendar(calEl, {
        initialView: 'dayGridMonth',
        locale: 'vi',
        firstDay: 1,
        height: 'auto',
        headerToolbar: false,
        editable: false,
        selectable: false,
        dayMaxEvents: 4,
        moreLinkClick: 'popover',
        eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
        events: function(fetchInfo, successCallback, failureCallback) {
            const url = new URL('index.php', window.location.href);
            url.searchParams.set('page', isCollab ? 'api-shared-events' : 'api-public-events');
            url.searchParams.set('token', token);
            url.searchParams.set('start', fetchInfo.startStr);
            url.searchParams.set('end', fetchInfo.endStr);
            fetch(url.toString())
                .then(res => {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then(data => successCallback(Array.isArray(data) ? data : []))
                .catch(err => failureCallback(err));
        },
        datesSet: function(info) {
            const titleEl = document.getElementById('pubCalendarTitleText');
            if (titleEl) titleEl.textContent = info.view.title;
            document.querySelectorAll('.view-seg-btn').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.view === info.view.type);
            });
        },
        eventContent: function(arg) {
            const cleanTime = arg.timeText ? (arg.timeText.match(/\b\d{1,2}:\d{2}\b/)?.[0] || arg.timeText) : '';
            const props = arg.event.extendedProps || {};
            const isRecur = props.repeat_type && props.repeat_type !== 'none';
            const recurBadge = isRecur ? '<span class="fc-recur-badge" title="Lịch lặp lại">🔁</span>' : '';
            return {
                html: `<div class="fc-event-time">${cleanTime}</div><div class="fc-event-title">${recurBadge}${escapeHtml(arg.event.title || '')}</div>`
            };
        },
        eventClick: function(info) {
            info.jsEvent.preventDefault();
            if (!detailModal) return;
            const ev = info.event;
            const props = ev.extendedProps || {};
            const catEl = document.getElementById('pubDetailCategory');
            if (catEl) {
                const c = props.category_color || '#c2410c';
                catEl.textContent = props.category_name || 'Lịch trình';
                catEl.style.backgroundColor = c + '20';
                catEl.style.color = c;
                catEl.style.border = `1px solid ${c}45`;
            }
            document.getElementById('pubDetailTitle').textContent = ev.title || '';
            document.getElementById('pubDetailTime').textContent = `${props.start_formatted || ''} – ${props.end_formatted || ''}`;

            const repRow = document.getElementById('pubDetailRepeatRow');
            const repText = document.getElementById('pubDetailRepeat');
            const repMap = { daily: 'Lặp lại: Hằng ngày', weekly: 'Lặp lại: Hằng tuần', monthly: 'Lặp lại: Hằng tháng' };
            if (repRow && repText) {
                if (repMap[props.repeat_type]) {
                    repText.textContent = repMap[props.repeat_type];
                    repRow.style.setProperty('display', 'flex', 'important');
                } else {
                    repRow.style.setProperty('display', 'none', 'important');
                }
            }

            const locRow = document.getElementById('pubDetailLocationRow');
            const locEl = document.getElementById('pubDetailLocation');
            if (locRow && locEl) {
                if (props.location) {
                    locEl.textContent = props.location;
                    locRow.style.setProperty('display', 'flex', 'important');
                } else {
                    locRow.style.setProperty('display', 'none', 'important');
                }
            }

            const descWrap = document.getElementById('pubDetailDescWrap');
            const descEl = document.getElementById('pubDetailDesc');
            if (descWrap && descEl) {
                if (props.description) {
                    descEl.textContent = props.description;
                    descWrap.style.display = 'block';
                } else {
                    descWrap.style.display = 'none';
                }
            }

            detailModal.show();
        }
    });

    calendar.render();

    document.getElementById('pubBtnPrev')?.addEventListener('click', () => calendar.prev());
    document.getElementById('pubBtnNext')?.addEventListener('click', () => calendar.next());
    document.getElementById('pubBtnToday')?.addEventListener('click', () => calendar.today());
    document.querySelectorAll('.view-seg-btn').forEach(btn => {
        btn.addEventListener('click', () => calendar.changeView(btn.dataset.view));
    });
});
</script>
<?php else: ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php endif; ?>
</body>
</html>
