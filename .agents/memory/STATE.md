# STATE — Personal Calendar

## Việc vừa hoàn tất (2026-12-11)
- Đồng bộ `origin/main` tới commit `5a89861` (`thêm chia sẻ`, gồm `event_occurrence_completions` & `share_links`) và cập nhật bộ 48 câu hỏi + đáp án bảo vệ vào `docs/ON_TAP_BAO_VE_DU_AN.md`.
- Thực hiện 2 yêu cầu người dùng đã xác nhận:
  1. **Xóa hoàn toàn tính năng & file Admin** (`AdminController.php`, `admin_overview.php`, `admin_users.php`, `admin_categories.php`, `admin.js`, `tests/test_admin_rbac.php` + toàn bộ route, sidebar, badge, CSS Admin trong `index.php`, `header.php`, `footer.php`, `Auth.php`, `AuthController.php`, `User.php`, `Category.php`, `style.css`), giữ nguyên đăng nhập user thường, tài khoản seed `admin/admin`, 7 danh mục mặc định `user_id IS NULL` và schema DB.
  2. **Khóa toàn bộ luồng chia sẻ sang chế độ thuần CHỈ XEM (read-only)** đúng 1 lịch/sự kiện đã chia sẻ, bỏ hoàn toàn quyền chỉnh sửa cộng tác viên (`index.php:93-102`, `ShareController.php`, `Share.php`, `share.php`, `public_calendar.php`, `app.js`, `tests/test_public_share.php`).
- Kiểm định chốt đạt **`SECURITY: PASS`** & **`[QA PASS]`**: `npm run db:setup` OK, `npm run lint` (`53` file PHP) OK, `node --check public/assets/js/app.js` OK, `100/100` ca kiểm thử chạy sạch (`test_phase3_suite` 30/30, `test_public_share` 17/17, `test_recurring_events` 13/13, `test_dashboard_completed_today` 5/5, `test_sync_dashboard_calendar` 16/16, `test_scoped_share` 19/19), 0 tham chiếu chết, 0 bản ghi `[TEST]` tồn đọng.

## Việc tồn đọng / Bước tiếp theo
- Chưa `git commit` / `git push` (chờ người dùng yêu cầu).
- Có thể cập nhật lại `docs/ON_TAP_BAO_VE_DU_AN.md` bỏ phần Admin nếu người dùng muốn bản tài liệu bảo vệ khớp 100% bản không còn Admin.
