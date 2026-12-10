<?php
require_once __DIR__ . '/app/Core/Database.php';

$isDebug = strtolower(Database::env('APP_DEBUG', 'false')) === 'true';
ini_set('display_errors', $isDebug ? '1' : '0');
error_reporting($isDebug ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_STRICT));

set_exception_handler(function (Throwable $e) use ($isDebug) {
    error_log('[App Error] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    if ($isDebug) {
        echo '<div style="font-family:monospace;padding:20px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;margin:20px;border-radius:8px;">';
        echo '<strong>Lỗi hệ thống:</strong> ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '<br>';
        echo '<small>' . htmlspecialchars($e->getFile() . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8') . '</small>';
        echo '</div>';
    } else {
        echo 'Đã xảy ra lỗi kết nối máy chủ hoặc cơ sở dữ liệu. Vui lòng kiểm tra lại cấu hình tệp .env (hoặc tạm bật APP_DEBUG=true trong .env để xem chi tiết lỗi).';
    }
    exit;
});

header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/app/Core/Auth.php';
require_once __DIR__ . '/app/Controllers/AuthController.php';
require_once __DIR__ . '/app/Controllers/DashboardController.php';
require_once __DIR__ . '/app/Controllers/EventController.php';
require_once __DIR__ . '/app/Controllers/TaskController.php';
require_once __DIR__ . '/app/Controllers/NotificationController.php';
require_once __DIR__ . '/app/Controllers/HabitController.php';
require_once __DIR__ . '/app/Controllers/PomodoroController.php';
require_once __DIR__ . '/app/Controllers/ShareController.php';
require_once __DIR__ . '/app/Controllers/AdminController.php';

Auth::init();

$rawPage = $_GET['page'] ?? 'dashboard';
$page = is_string($rawPage) ? trim($rawPage) : 'dashboard';

// 1. Định tuyến các trang Xác thực (Auth)
if ($page === 'login') {
    (new AuthController())->showLogin();
    exit;
}
if ($page === 'login-post') {
    (new AuthController())->login();
    exit;
}
if ($page === 'register') {
    (new AuthController())->showRegister();
    exit;
}
if ($page === 'register-post') {
    (new AuthController())->register();
    exit;
}
if ($page === 'logout') {
    (new AuthController())->logout();
    exit;
}

// 1.5. Định tuyến trang & API Chia sẻ công khai / Cộng tác viên (dùng token bảo mật, không cần đăng nhập chủ lịch)
if ($page === 'public-calendar') {
    session_write_close();
    (new ShareController())->showPublicCalendar();
    exit;
}
if ($page === 'shared-calendar') {
    Auth::csrfToken();
    session_write_close();
    (new ShareController())->showSharedCalendar();
    exit;
}
if (in_array($page, ['api-public-events', 'api-shared-events'], true)) {
    session_write_close();
    try {
        if ($page === 'api-shared-events') {
            (new ShareController())->apiSharedEvents();
        } else {
            (new ShareController())->apiPublicEvents();
        }
    } catch (\Throwable $e) {
        error_log('[Public API Error] ' . $e->getMessage());
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'message' => 'Đã xảy ra lỗi khi tải lịch chia sẻ.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
if (in_array($page, ['api-shared-event-save', 'api-shared-event-time', 'api-shared-event-delete'], true)) {
    Auth::csrfToken();
    session_write_close();
    try {
        $shareCtrl = new ShareController();
        if ($page === 'api-shared-event-save') {
            $shareCtrl->apiSharedEventSave();
        } elseif ($page === 'api-shared-event-time') {
            $shareCtrl->apiSharedEventTime();
        } else {
            $shareCtrl->apiSharedEventDelete();
        }
    } catch (\Throwable $e) {
        error_log('[Shared Edit API Error] ' . $e->getMessage());
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'message' => 'Đã xảy ra lỗi máy chủ khi cập nhật lịch chia sẻ.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// 2. Bảo vệ tất cả các trang yêu cầu đăng nhập & đồng bộ trạng thái tài khoản
if (Auth::check() && !Auth::syncSessionUser(Database::getConnection())) {
    if (str_starts_with($page, 'api-')) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Tài khoản đã bị khóa hoặc không hợp lệ.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
if (str_starts_with($page, 'api-') && !Auth::check()) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'], JSON_UNESCAPED_UNICODE);
    exit;
}
Auth::requireLogin();
Auth::csrfToken();
if (str_starts_with($page, 'api-') && $page !== 'api-settings-save' && $page !== 'api-change-password') {
    session_write_close();
}

// 3. Định tuyến các API JSON (bọc try/catch ẩn SQL & stacktrace khi lỗi bất ngờ)
if (str_starts_with($page, 'api-')) {
    try {
        // 3.1. Sự kiện & Lịch trình & Dashboard
        if ($page === 'api-dashboard-completed-today') {
            (new DashboardController())->apiCompletedToday();
            exit;
        }
        if ($page === 'api-events') {
            (new EventController())->apiEvents();
            exit;
        }
        if ($page === 'api-event-detail') {
            (new EventController())->apiDetail();
            exit;
        }
        if ($page === 'api-search') {
            (new EventController())->apiSearch();
            exit;
        }
        if ($page === 'api-event-save') {
            (new EventController())->save();
            exit;
        }
        if ($page === 'api-event-time') {
            (new EventController())->updateTime();
            exit;
        }
        if ($page === 'api-event-delete') {
            (new EventController())->delete();
            exit;
        }

        // 3.2. Danh mục
        if ($page === 'api-category-save') {
            (new EventController())->apiCategorySave();
            exit;
        }
        if ($page === 'api-category-delete') {
            (new EventController())->apiCategoryDelete();
            exit;
        }

        // 3.3. Công việc nâng cao (Tasks)
        if ($page === 'api-tasks-list') {
            (new TaskController())->apiList();
            exit;
        }
        if ($page === 'api-task-detail') {
            (new TaskController())->apiDetail();
            exit;
        }
        if ($page === 'api-task-save') {
            (new TaskController())->save();
            exit;
        }
        if ($page === 'api-task-status') {
            (new TaskController())->updateStatus();
            exit;
        }
        if ($page === 'api-task-delete') {
            (new TaskController())->delete();
            exit;
        }
        if ($page === 'api-task-restore') {
            (new TaskController())->restore();
            exit;
        }
        if ($page === 'api-task-force-delete') {
            (new TaskController())->forceDelete();
            exit;
        }
        if ($page === 'api-trash-empty') {
            (new TaskController())->emptyTrash();
            exit;
        }

        // 3.4. Trung tâm thông báo & Nhắc nhở thông minh
        if ($page === 'api-notifications') {
            (new NotificationController())->apiList();
            exit;
        }
        if ($page === 'api-notification-read') {
            (new NotificationController())->markRead();
            exit;
        }
        if ($page === 'api-notifications-read-all') {
            (new NotificationController())->markAllRead();
            exit;
        }
        if ($page === 'api-notification-delete') {
            (new NotificationController())->delete();
            exit;
        }
        if ($page === 'api-notifications-delete-all') {
            (new NotificationController())->deleteAll();
            exit;
        }
        if ($page === 'api-reminders-check') {
            (new NotificationController())->checkReminders();
            exit;
        }
        if ($page === 'api-notifications-test') {
            (new NotificationController())->apiTest();
            exit;
        }

        // 3.5. Thói quen (Habits)
        if ($page === 'api-habit-save') {
            (new HabitController())->save();
            exit;
        }
        if ($page === 'api-habit-toggle') {
            (new HabitController())->toggle();
            exit;
        }
        if ($page === 'api-habit-delete') {
            (new HabitController())->delete();
            exit;
        }

        // 3.6. Đồng hồ Pomodoro
        if ($page === 'api-pomodoro-save') {
            (new PomodoroController())->save();
            exit;
        }
        if ($page === 'api-pomodoro-list') {
            (new PomodoroController())->apiList();
            exit;
        }
        if ($page === 'api-pomodoro-delete') {
            (new PomodoroController())->delete();
            exit;
        }

        // 3.7. Chia sẻ lịch (Public Token & Cộng tác viên)
        if ($page === 'api-share-public-toggle') {
            (new ShareController())->apiTogglePublic();
            exit;
        }
        if ($page === 'api-share-regenerate') {
            (new ShareController())->apiRegenerateToken();
            exit;
        }
        if ($page === 'api-share-invite') {
            (new ShareController())->apiInvite();
            exit;
        }
        if ($page === 'api-share-revoke') {
            (new ShareController())->apiRevoke();
            exit;
        }
        if ($page === 'api-share-link-create') {
            (new ShareController())->apiScopedLinkCreate();
            exit;
        }
        if ($page === 'api-share-link-revoke') {
            (new ShareController())->apiScopedLinkRevoke();
            exit;
        }
        if ($page === 'api-share-link-regenerate') {
            (new ShareController())->apiScopedLinkRegenerate();
            exit;
        }
        if ($page === 'api-share-link-delete') {
            (new ShareController())->apiScopedLinkDelete();
            exit;
        }
        if ($page === 'api-share-link-delete-all') {
            (new ShareController())->apiScopedLinkDeleteAll();
            exit;
        }

        // 3.8. Cài đặt hệ thống & Bảo mật tài khoản
        if ($page === 'api-settings-save') {
            (new EventController())->apiSettingsSave();
            exit;
        }
        if ($page === 'api-change-password') {
            (new AuthController())->apiChangePassword();
            exit;
        }

        // 3.9. Quản trị viên (Admin RBAC)
        if ($page === 'api-admin-user-role') {
            (new AdminController())->apiUserToggleRole();
            exit;
        }
        if ($page === 'api-admin-user-status') {
            (new AdminController())->apiUserToggleStatus();
            exit;
        }
        if ($page === 'api-admin-user-reset-password') {
            (new AdminController())->apiUserResetPassword();
            exit;
        }
        if ($page === 'api-admin-user-delete') {
            (new AdminController())->apiUserDelete();
            exit;
        }
        if ($page === 'api-admin-category-save') {
            (new AdminController())->apiSystemCategorySave();
            exit;
        }
        if ($page === 'api-admin-category-delete') {
            (new AdminController())->apiSystemCategoryDelete();
            exit;
        }

        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Endpoint API không tồn tại.'], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (\Throwable $e) {
        error_log(sprintf(
            '[API Error] page=%s user=%s: %s in %s:%d',
            $page,
            (string)(Auth::id() ?? 'guest'),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'message' => 'Đã xảy ra lỗi hệ thống.'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// 4. Danh sách các trang hợp lệ trong hệ thống
if ($page === 'today') {
    $page = 'dashboard';
} elseif ($page === 'agenda') {
    $page = 'tasks';
} elseif ($page === 'statistics') {
    $page = 'habits';
}

$allowed = [
    'dashboard', 'calendar', 'week', 'month', 'agenda',
    'tasks', 'upcoming', 'habits', 'share',
    'trash', 'settings',
    'admin-users', 'admin-overview', 'admin-categories'
];

if (!in_array($page, $allowed, true)) {
    $page = 'dashboard';
}

// 5. Chuẩn bị dữ liệu cho View theo từng Controller
$data = [];
$eventController = new EventController();
$taskController = new TaskController();

if ($page === 'dashboard') {
    $controller = new DashboardController();
    $data = $controller->index();
} elseif (in_array($page, ['calendar', 'week', 'month', 'agenda'], true)) {
    $data = $eventController->index();
} elseif ($page === 'tasks') {
    $data = $taskController->index();
} elseif ($page === 'upcoming') {
    $data = $taskController->upcomingData();
} elseif ($page === 'trash') {
    $data = $taskController->trashData();
} elseif ($page === 'habits') {
    $data = (new HabitController())->index();
} elseif ($page === 'settings') {
    $data = $eventController->settingsData();
} elseif ($page === 'share') {
    $data = (new ShareController())->index();
} elseif ($page === 'pomodoro') {
    $data = (new PomodoroController())->index();
} elseif ($page === 'admin-users') {
    $data = (new AdminController())->usersData();
} elseif ($page === 'admin-overview') {
    $data = (new AdminController())->overviewData();
} elseif ($page === 'admin-categories') {
    $data = (new AdminController())->categoriesData();
}

$pageTitles = [
    'dashboard'        => 'Hôm nay',
    'calendar'         => 'Lịch',
    'week'             => 'Lịch tuần',
    'month'            => 'Lịch tháng',
    'agenda'           => 'Tasks',
    'tasks'            => 'Tasks',
    'upcoming'         => 'Sắp tới',
    'habits'           => 'Thói quen & Thống kê',
    'share'            => 'Chia sẻ lịch',
    'pomodoro'         => 'Pomodoro',
    'trash'            => 'Thùng rác',
    'settings'         => 'Cài đặt',
    'admin-users'      => 'Quản lý người dùng',
    'admin-overview'   => 'Thống kê hệ thống',
    'admin-categories' => 'Danh mục hệ thống'
];

$pageTitle = $pageTitles[$page] ?? 'Personal Calendar';

$viewMap = [
    'admin-users'      => 'admin_users',
    'admin-overview'   => 'admin_overview',
    'admin-categories' => 'admin_categories',
];
$viewFile = $viewMap[$page] ?? $page;

// 6. Hiển thị Layout và Trang tương ứng
require __DIR__ . '/app/Views/layouts/header.php';
require __DIR__ . '/app/Views/pages/' . $viewFile . '.php';
require __DIR__ . '/app/Views/layouts/footer.php';
