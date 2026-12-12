# STATE.md — Personal Calendar (`Lich_ca_nhan`)
Cập nhật: 2026-12-12 07:25 (+07:00)

## Đã hoàn thành (`main`, 12 commit local từ `5a89861..166f5ff`, chưa push)
- `db07559`: Bỏ module Admin, khóa chia sẻ chỉ xem (`view`), cập nhật `docs/ON_TAP_BAO_VE_DU_AN.md`.
- `d6b9171..166f5ff` (11 commit): Sửa toàn bộ lỗi QA/Bảo mật/Dữ liệu/Chức năng/UI-UX (`BUG-01..05, 07..12`, `UI-01..07`, `Category::getAll()` fail-closed):
  - `scripts/router.php` + `scripts/dev.mjs` chặn 403 file nhạy cảm trên local dev server.
  - Session cookie `HttpOnly; SameSite=Lax`, `use_strict_mode=1`, `verifyCsrf(mixed)`, 5 HTTP security headers, login rate-limit 5 lần/15p HTTP 429, `api-change-password` chống TypeError array CSRF + `session_regenerate_id`.
  - `EventController`: strict date validation (chặn `2026-02-31`), HTTP `422`/`404`, `GET_LOCK` + `Idempotency-Key` + dedup 5 giây chống double-submit song song.
  - Xóa link 404 FullCalendar v6 CSS (`0` lỗi 404/console), sửa copy xóa mềm vào Thùng rác, mở rộng checkbox Hôm nay `44×44px`, Toast `bottom-end`, chặn `::picker-icon` mũi tên kép `<select>`, sửa tràn ngang & tap target `≥ 44px` ở `768`/`390px`, thêm A11y mật khẩu & header.

## Cổng kiểm định
- `SECURITY: PASS` (0 Critical/High; còn ghi nhận Medium/Low hardening tùy chọn).
- `[QA PASS]`: `npm run lint` (54 PHP files), `node --check`, **100/100** test PHP active PASS, 11/11 live router PASS, 14/14 live API/Security PASS.
- Hồi quy trình duyệt (`1440 / 768 / 390`): 0 lỗi console/404, 0 tràn ngang, đã xác minh trực quan ảnh chụp cuối.

## Việc đang chờ người dùng quyết định
1. (Đã xong 2026-12-12 13:30) Đã xóa sạch 4 tài khoản `[TEST]` (`users.id IN (39, 40, 41, 42)`) và toàn bộ bản ghi con cascade trong DB local `personal_calendar` (`0` dòng `[TEST]` còn sót).
2. Quyết định triển khai `BUG-06` (Quên mật khẩu) hoặc đổi native `<input type="time">` sang picker 24h (nếu muốn bỏ AM/PM trên Windows locale EN-US).
3. Đồng bộ lại `docs/ON_TAP_BAO_VE_DU_AN.md` (bỏ phần nhắc Admin nếu cần khớp 100% mã nguồn mới).
