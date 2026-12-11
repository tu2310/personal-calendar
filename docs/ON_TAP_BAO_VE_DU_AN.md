# Tài Liệu Ôn Tập Bảo Vệ Dự Án — Personal Calendar

> Đối chiếu từ mã nguồn thực tế của repo (đồng bộ tới commit `5a89861`: thêm `event_occurrence_completions`, `share_links`, `shared_scope_view.php` và `11` file kiểm thử trong `tests/`; trước đó khảo sát nền ở `41b5a1c`).  
> Xem thêm tổng quan cơ bản tại [HUONG_DAN_DU_AN.md](HUONG_DAN_DU_AN.md) và đặc tả yêu cầu tại [SRS.md](SRS.md).

---

## 1. Giới thiệu dự án trong 30 giây

> "Đây là ứng dụng web quản lý thời gian và năng suất cá nhân, viết bằng **PHP 8+ thuần theo mô hình MVC**, dùng **MySQL qua PDO**. Ứng dụng gộp lịch trình, công việc có hạn chót, thói quen, thông báo nhắc lịch và chia sẻ lịch cộng tác vào một nơi, có phân quyền **Quản trị viên (Admin)**. Giao diện dùng Bootstrap 5, FullCalendar 6 và JavaScript gọi API JSON nên các thao tác nhanh không cần tải lại toàn bộ trang."

---

## 2. Kiến trúc hệ thống (Câu hay bị hỏi nhất)

- **Cổng điều phối duy nhất ([index.php](../index.php)):** Mọi request từ trình duyệt đều đi qua `index.php`, đọc tham số `?page=...` rồi phân luồng về đúng Controller.
- **Thứ tự xử lý trong `index.php`:**
  1. Các route công khai (không cần đăng nhập): `login`, `register`, `public-calendar`, `shared-calendar` (và các API chia sẻ công khai/cộng tác bằng token).
  2. Chặn đăng nhập bằng `Auth::requireLogin()`.
  3. Nhóm API tiền tố `api-*` trả về dữ liệu `JSON`.
  4. Nhóm trang & API quản trị (`admin-*`), kiểm tra thêm `Auth::requireAdmin()`.
  5. Nhóm trang giao diện HTML: ghép `header.php` + `pages/<trang>.php` + `footer.php`.
- **Phân tầng MVC:**
  - **Model (`app/Models/`):** Quản lý truy vấn SQL qua PDO (`Task`, `Event`, `User`, `Share`, `Habit`, `Notification`, `PomodoroSession`, `Category`).
  - **Controller (`app/Controllers/`):** Nhận request, kiểm tra dữ liệu đầu vào (validate), kiểm tra quyền/CSRF, gọi Model và trả về dữ liệu hoặc JSON.
  - **View (`app/Views/`):** Chỉ đảm nhiệm hiển thị HTML, không viết câu lệnh SQL trực tiếp.
- **Mô hình lai (Hybrid MVC + JSON API):**
  - Mở trang mới → PHP render đầy đủ HTML ở server.
  - Thao tác nhanh trên trang đang mở (tick hoàn thành việc, kéo thả sự kiện, tìm kiếm tức thì) → JS dùng `fetch()` gọi `api-*`, nhận JSON rồi cập nhật đúng phần giao diện đó.

---

## 3. Cơ sở dữ liệu (11 bảng)

Định nghĩa schema tại [database/personal_calendar.sql](../database/personal_calendar.sql) (bản deploy hosting tại [database/personal_calendar_hosting.sql](../database/personal_calendar_hosting.sql)).

| Bảng | Vai trò chính |
|---|---|
| `users` | Lưu tài khoản, mật khẩu băm, `role` (`user`/`admin`), trạng thái khóa/mở khóa |
| `categories` | Danh mục màu sắc (gồm danh mục riêng của user và danh mục hệ thống do Admin quản lý) |
| `events` | Sự kiện/lịch trình: thời gian bắt đầu/kết thúc, `repeat_type`, trạng thái |
| `tasks` | Công việc cần làm: `due_date`, `end_date`, `start_time`/`end_time`, độ ưu tiên, trạng thái, xóa mềm (`deleted_at`) |
| `reminders`, `notifications` | Cấu hình nhắc lịch và danh sách thông báo trong Trung tâm thông báo |
| `habits`, `habit_logs` | Danh sách thói quen và lịch sử đánh dấu hoàn thành theo ngày |
| `shares`, `assignments` | Lưu Share Token chia sẻ lịch công khai và danh sách cộng tác viên (quyền xem / sửa) |
| `pomodoro_sessions` | Lưu các phiên tập trung Pomodoro (đã ẩn khỏi menu chính ở commit `5b5dcb0`) |

> **Điểm nhấn cần nêu:** Mọi bảng dữ liệu nghiệp vụ đều gắn khóa `user_id` để cô lập dữ liệu giữa các tài khoản.

---

## 4. Cơ chế bảo mật (Thầy cô chắc chắn hỏi)

Tập trung chủ yếu tại [app/Core/Auth.php](../app/Core/Auth.php) và các Controller:

- **Băm mật khẩu:** Dùng `password_hash()` (bcrypt) khi lưu và `password_verify()` khi đăng nhập — tuyệt đối không lưu mật khẩu dạng chữ thường.
- **Bảo vệ Session:**
  - Gọi `session_regenerate_id(true)` ngay khi đăng nhập để chống chiếm phiên (*Session Fixation*).
  - Bật cờ `HttpOnly` cho cookie phiên để JS phía trình duyệt không đọc được cookie.
  - Hàm `Auth::syncSessionUser()` đối chiếu lại trạng thái tài khoản từ DB, nên khi Admin khóa tài khoản thì phiên đang đăng nhập của người đó lập tức bị đăng xuất.
- **Chống CSRF:** Mọi request `POST` thay đổi dữ liệu phải kèm `csrf_token` hợp lệ. Token sinh bằng `random_bytes(32)` và so sánh an toàn theo thời gian hằng (`hash_equals()`).
- **Chống SQL Injection:** 100% câu truy vấn dùng **PDO Prepared Statement** (tham số hóa). Các phần không tham số hóa được như `ORDER BY` hay `repeat_type` đều lọc qua danh sách cho phép (*allowlist*).
- **Chống IDOR (Truy cập trái phép dữ liệu người khác):** Mọi lệnh đọc/sửa/xóa theo `id` luôn đi kèm điều kiện sở hữu `WHERE id = :id AND user_id = :userId`.
- **Chống XSS:** Dữ liệu xuất ra PHP View đều qua `htmlspecialchars()`; chuỗi render động bằng JS đi qua `escapeHtml()`.
- **Phân quyền Admin (RBAC):** Kiểm tra `Auth::requireAdmin()` trực tiếp ở phía server cho từng trang và từng API (không chỉ ẩn nút ở giao diện).
- **Hardening khi triển khai:** File [.htaccess](../.htaccess) chặn truy cập trực tiếp vào file/thư mục nhạy cảm; [scripts/bootstrap-db.php](../scripts/bootstrap-db.php) trả lỗi `403` nếu bị gọi qua HTTP thay vì CLI.

---

## 5. Các luồng nghiệp vụ trọng tâm nên thuộc

1. **Đăng nhập:** `POST index.php?page=login-post` → [AuthController.php](../app/Controllers/AuthController.php) kiểm tra CSRF & `password_verify()` → `Auth::login()` đổi session ID → chuyển hướng vào `dashboard` (màn **Hôm nay**).
2. **Kéo thả đổi lịch sự kiện:** FullCalendar bắt sự kiện kéo thả → [app.js](../public/assets/js/app.js) gọi `fetch` đến `api-event-time` → [EventController.php](../app/Controllers/EventController.php) cập nhật `UPDATE ... WHERE id = ? AND user_id = ?` → trả JSON → hiển thị Toast xác nhận.
3. **Tick hoàn thành trên màn Hôm nay:** Gọi `api-task-status` → giao diện chạy hiệu ứng vật lý 4 nhịp (gạch ngang → góc trái gỡ lệch xuống → góc phải gỡ lệch xuống → rơi xuống đáy rồi biến mất) và thu gọn dòng mượt. Thanh tiến độ `"Hoàn thành X/Y việc hôm nay"` vẫn tính đủ cả việc đã xong, kể cả khi tải lại trang (F5).
4. **Xóa mềm & Thùng rác:** `api-task-delete` đánh dấu bản ghi đã xóa thay vì xóa cứng ngay, chuyển sang trang **Thùng rác** để người dùng có thể khôi phục (`api-task-restore`) hoặc xóa vĩnh viễn (`api-task-force-delete`).
5. **Sự kiện lặp lại (Recurring Events):** DB chỉ lưu 1 bản ghi gốc kèm `repeat_type` (`daily`/`weekly`/`monthly`). Khi `api-events` truy vấn theo khung ngày hiển thị, [Event.php](../app/Models/Event.php) mới mở rộng thành các bản sao ảo theo chu kỳ — tránh làm phình dữ liệu trong DB.
6. **Chia sẻ lịch & Gửi email mời:** [ShareController.php](../app/Controllers/ShareController.php) hỗ trợ 2 chế độ:
   - Link công khai `public-calendar?token=...` (chỉ xem).
   - Mời cộng tác viên qua email (`api-share-invite`, gửi bằng [Mailer.php](../app/Core/Mailer.php) viết thuần SMTP không cần thư viện ngoài); cộng tác viên có quyền `edit` được sửa trực tiếp qua `api-shared-event-save` / `api-shared-event-time`.
   - Chủ lịch có thể thu hồi quyền (`api-share-revoke`) hoặc đổi mới token (`api-share-regenerate`).
7. **Quản trị hệ thống (Admin):** [AdminController.php](../app/Controllers/AdminController.php) cho phép xem thống kê tổng quan, khóa/mở khóa tài khoản, đổi quyền `user`/`admin`, đặt lại mật khẩu, xóa user và quản lý danh mục dùng chung.

---

## 6. Câu hỏi phản biện thường gặp & Gợi ý trả lời

| Câu hỏi hội đồng | Gợi ý trả lời ngắn gọn, đúng trọng tâm |
|---|---|
| **Vì sao không dùng Laravel mà viết PHP thuần?** | Để hiểu rõ cơ chế nền tảng (Front Controller routing, MVC, Session, CSRF, PDO) thay vì phụ thuộc framework. Code nhẹ, dễ triển khai trên shared hosting PHP tiêu chuẩn. |
| **Vì sao dùng PDO thay vì `mysqli`?** | PDO hỗ trợ Prepared Statement nhất quán, bật được `ERRMODE_EXCEPTION` để gom lỗi sạch, và dễ chuyển đổi sang hệ quản trị CSDL khác nếu cần. |
| **Hai người cùng sửa một sự kiện (khi chia sẻ lịch) thì xử lý thế nào?** | Hiện tại theo cơ chế người lưu sau ghi đè (*last-write-wins*). Hướng cải tiến là thêm cột `version` (*optimistic locking*) và trả mã `409 Conflict` khi phiên bản không khớp. |
| **Vì sao chọn xóa mềm (*Soft Delete*) thay vì xóa hẳn?** | Giúp người dùng khôi phục khi lỡ tay xóa nhầm qua trang Thùng rác; mọi câu truy vấn danh sách chính luôn lọc bỏ bản ghi đã xóa. |
| **Nhắc lịch hoạt động ra sao? Tắt trình duyệt có nhắc không?** | Hiện JS định kỳ gọi `api-reminders-check`, server kiểm tra lịch sắp tới rồi ghi bảng `notifications` để hiện chuông & Toast. Hạn chế là cần mở tab trình duyệt; hướng nâng cấp là dùng Cron Job / Web Push phía server. |
| **Dự án đã kiểm thử những gì?** | Có sẵn các bộ kiểm thử trong thư mục `tests/`: `test_phase3_suite.php` (30 ca), `notification_flows_test.php` (28 ca), `live_http_e2e_flows.php` (24 ca), cùng các file kiểm thử mới cho Admin RBAC (`test_admin_rbac.php`), Chia sẻ (`test_public_share.php`), Mailer (`test_mailer.php`), Lặp sự kiện (`test_recurring_events.php`) và Pomodoro (`test_pomodoro_db.php`). |
| **Giao diện có hỗ trợ điện thoại không?** | Có, thiết kế theo hướng **mobile-first** từ độ rộng `360px` không tràn ngang, vùng chạm nút tích tối thiểu `44px`, hỗ trợ chuyển đổi Sáng/Tối (*Light/Dark Mode*). |

---

## 7. Hạn chế & Hướng phát triển (Nên chủ động nêu trước)

Chủ động trình bày rõ giới hạn hiện tại sẽ giúp hội đồng đánh giá cao tính trung thực và tư duy kỹ thuật:

1. **Rate Limit đăng nhập:** Chưa giới hạn số lần nhập sai mật khẩu theo IP/tài khoản (hướng tới bổ sung giới hạn 5 lần/15 phút).
2. **Nhắc lịch nền:** Phụ thuộc tab trình duyệt đang mở; hướng nâng cấp chạy Cron Job server + gửi thông báo Web Push / Email nhắc tự động.
3. **Đồng bộ khi nhiều người cùng sửa:** Nâng cấp từ ghi đè sang *optimistic locking* bằng cột `version`.
4. **Dọn mã nguồn không dùng & tài khoản mẫu:** Chức năng Pomodoro đã ẩn khỏi menu nhưng còn mã nguồn cũ; tài khoản mẫu local `admin/admin` cần đổi hoặc tắt seed trước khi đưa lên production.

---

## 8. Kịch bản demo bảo vệ khuyến nghị (5–7 phút)

1. **Đăng nhập:** Vào `http://127.0.0.1:8080`, trình bày nhanh luồng xác thực.
2. **Màn Hôm nay (`Hôm nay`):** Tick hoàn thành 1 công việc để demo hiệu ứng gỡ trái → gỡ phải → rơi biến mất, chỉ rõ thanh tiến độ `Hoàn thành X/Y` tự cập nhật và F5 không bị hiện lại việc đã xong.
3. **Lịch (`Lịch`):** Kéo thả đổi giờ một sự kiện trực tiếp trên FullCalendar và tạo 1 sự kiện lặp hằng tuần.
4. **Công việc & Thùng rác (`Tasks` → `Thùng rác`):** Xóa 1 việc rồi sang Thùng rác khôi phục lại.
5. **Chia sẻ lịch (`Chia sẻ`):** Bật link chia sẻ công khai và mở thử trên tab ẩn danh để chứng minh khách xem được lịch mà không cần đăng nhập.
6. **Phân quyền Quản trị (`Admin`):** Đăng nhập tài khoản Admin, khóa thử 1 tài khoản user và mở lại tab user đó để chứng minh cơ chế `syncSessionUser()` đá phiên ngay lập tức.
7. **Kiểm thử tự động:** Chạy nhanh `npm run lint` và `npm test` trên terminal để chứng minh hệ thống có kiểm thử thực tế.

---

## 9. Ngân Hàng Câu Hỏi Phản Biện Khó Từ Hội Đồng (48 Câu Kèm Bằng Chứng)

### Đánh giá nhanh rủi ro bảo vệ
- **Tổng quan đối chiếu repo (`41b5a1c`):** `11` bảng DB, `44` file PHP trong `app/`, ~`70` route trong `index.php`, `public/assets/js/app.js` ~`4.150` dòng, `16` commit từ `2` tác giả (Tú `12` commit, Vinh `4` commit).
- **Mức rủi ro bị đánh trượt nếu không chuẩn bị kỹ: TRUNG BÌNH – CAO**, chủ yếu vì:
  1. Có các commit rất lớn gộp trong 1 ngày (`7` commit ngày `01/12`, `b34f945` thêm `2.140` dòng, `48affca` tên `upddtae` thêm `6.469` dòng) → hội đồng dễ hỏi sâu để kiểm chứng sinh viên có tự hiểu code hay không.
  2. Logic sự kiện lặp (`recurring events`) có lỗi dễ lộ ngay khi demo kéo thả / tích hoàn thành một buổi đơn lẻ.
  3. Tài liệu `SRS.md` còn lệch một số điểm so với mã nguồn hiện tại; toàn bộ repo chưa dùng database transaction và `npm test` mới chạy tự động `1/8` file test.

---

### 9.1. 10 câu chí mạng nhất (`A1–A10`)

#### `[A1]` `[Mức độ: Chí mạng]`
- **Câu hỏi:** "Em tạo cho tôi một sự kiện lặp hằng ngày. Bây giờ kéo riêng buổi ngày mai sang 15h. Chuyện gì xảy ra với buổi hôm nay và các buổi còn lại?"
- **Bằng chứng trong repo:** `public/assets/js/app.js:3440` (`targetId = event.extendedProps?.parent_id || event.id`), `app/Controllers/EventController.php:212` (`(int)explode('_recur_', $rawId)[0]` luôn cập nhật bản ghi gốc), `app/Models/Event.php:256` (chỉ có `repeat_type`, chưa có bảng ngoại lệ từng buổi).
- **Vì sao khó:** Kéo một buổi ảo sẽ dời mốc gốc của cả chuỗi; hệ thống chưa hỗ trợ sửa riêng một buổi đơn lẻ.
- **Câu hỏi nối tiếp:** "Google Calendar hỏi 'chỉ sự kiện này / tất cả'. Muốn làm được như vậy, em thiết kế lại CSDL thế nào?"
- **Cần chuẩn bị sẵn:** Demo trực tiếp trên trang `Lịch` và vẽ sẵn thiết kế bảng ngoại lệ `event_exceptions`.

#### `[A2]` `[Mức độ: Chí mạng]`
- **Câu hỏi:** "Tôi tích hoàn thành buổi chạy bộ hôm nay của một sự kiện lặp hằng ngày. Mở ngày mai ra, nó đã hoàn thành chưa?"
- **Bằng chứng trong repo:** `status` lưu trên bản ghi gốc; `app/Models/Event.php:108` copy nguyên `$item = $e` cho mọi buổi lặp; `app/Controllers/DashboardController.php:100` đọc trạng thái từ `$ev['status']`.
- **Vì sao khó:** Tích hoàn thành 1 buổi làm toàn bộ chuỗi sự kiện lặp chuyển sang `completed`.
- **Câu hỏi nối tiếp:** "Commit `1752d48` lại tự reset `completed` về `pending` khi dời lịch. Hai luật này có đá nhau không?"
- **Cần chuẩn bị sẵn:** Demo trực tiếp và giải thích rõ diff của commit `1752d48`.

#### `[A3]` `[Mức độ: Chí mạng]`
- **Câu hỏi:** "Commit `b34f945` tên 'trang quản trị' có 22 file, 2.140 dòng, làm trong một lần. Commit `48affca` tên 'upddtae' có 6.469 dòng. Ai viết? Mở `AdminController.php` và giải thích `countActiveAdmins()` dùng để làm gì, không nhìn tài liệu."
- **Bằng chứng trong repo:** `git log --stat`, `app/Controllers/AdminController.php:158,192,257`.
- **Vì sao khó:** Nhịp commit dồn khối lượng lớn dễ khiến hội đồng nghi ngờ mức độ tự làm chủ mã nguồn.
- **Câu hỏi nối tiếp:** "Em có dùng công cụ AI không? Phần nào em tự viết, phần nào em tự rà soát và sửa lại?"
- **Cần chuẩn bị sẵn:** Bảng phân công rõ giữa Tú và Vinh, nắm chắc từng hàm trong `AdminController.php`, trả lời trung thực quy trình kiểm chứng code.

#### `[A4]` `[Mức độ: Chí mạng]`
- **Câu hỏi:** "Hai admin cùng lúc hạ quyền lẫn nhau. Hệ thống có còn admin nào không?"
- **Bằng chứng trong repo:** `app/Controllers/AdminController.php:158` kiểm tra `countActiveAdmins() <= 1` rồi mới gọi `updateRole()`; tìm `beginTransaction|FOR UPDATE|rollBack` trong `app/Models/` và `app/Controllers/` không có kết quả nào.
- **Vì sao khó:** Lỗi *check-then-act* (race condition) kinh điển do thiếu transaction và khóa bản ghi.
- **Câu hỏi nối tiếp:** "Viết lại bằng một câu `UPDATE` có điều kiện hoặc transaction + `SELECT ... FOR UPDATE` thì thế nào?"
- **Cần chuẩn bị sẵn:** Giải thích rõ race condition và viết nháp cách khóa giao dịch.

#### `[A5]` `[Mức độ: Chí mạng]`
- **Câu hỏi:** "README in công khai tài khoản `admin/admin`, và form đăng nhập bỏ qua kiểm tra định dạng email riêng cho chữ `'admin'`. Đây có phải cửa hậu không? Đưa lên deploy thì sao?"
- **Bằng chứng trong repo:** `README.md:24-25`, `app/Controllers/AuthController.php:56` (`$email !== 'admin'`), seed admin tại `scripts/bootstrap-db.php:261-263`; không tìm thấy cơ chế rate limit/lockout trong `app/Controllers/` và `index.php`.
- **Vì sao khó:** Kết hợp mật khẩu mặc định công khai + ngoại lệ login + không chống brute-force trên tài khoản đặc quyền cao nhất.
- **Câu hỏi nối tiếp:** "Mật khẩu tối thiểu 6 ký tự (`AuthController.php:159`) đã đủ an toàn chưa?"
- **Cần chuẩn bị sẵn:** Quy trình đổi/tắt tài khoản mặc định trước khi deploy và phương án thêm rate limit theo IP + tài khoản.

#### `[A6]` `[Mức độ: Nặng]`
- **Câu hỏi:** "SRS ghi Pomodoro nằm trên Dashboard và có 'Web Push'. Mở cho tôi xem."
- **Bằng chứng trong repo:** `docs/SRS.md:22,75,118`; commit `5b5dcb0` đã ẩn Pomodoro khỏi menu nhưng route vẫn mở ở `index.php:257-266,391`; không tìm thấy Service Worker (`sw.js`) hay `PushManager`, thực tế chỉ dùng `new Notification()` (`public/assets/js/app.js:556,1891,1934`) kết hợp `setInterval(checkReminders, 30000)` (`app.js:587`).
- **Vì sao khó:** Tài liệu đặc tả mô tả tính năng không tồn tại hoặc đã bị gỡ khỏi giao diện chính.
- **Câu hỏi nối tiếp:** "Tắt tab trình duyệt rồi thì có còn nhận thông báo nhắc lịch không?"
- **Cần chuẩn bị sẵn:** Phân biệt rõ Browser Notification API (polling) với Web Push (Service Worker + VAPID), sẵn sàng phương án đồng bộ lại `SRS.md`.

#### `[A7]` `[Mức độ: Nặng]`
- **Câu hỏi:** "Một user mở 3 tab cùng lúc. Mỗi tab 30 giây gọi kiểm tra nhắc một lần. Có bị tạo thông báo trùng không?"
- **Bằng chứng trong repo:** `app/Models/Notification.php:192,222` dùng `INSERT ... WHERE NOT EXISTS`; bảng `notifications` trong `database/personal_calendar.sql` chỉ có index thường, chưa có `UNIQUE KEY`.
- **Vì sao khó:** `WHERE NOT EXISTS` không ngăn được 2 request chạy đồng thời cùng chèn 1 bản ghi giống nhau.
- **Câu hỏi nối tiếp:** "Nếu thêm khóa `UNIQUE`, em đặt trên những cột nào?"
- **Cần chuẩn bị sẵn:** Đề xuất cột ngày/khóa duy nhất `UNIQUE(user_id, reference_type, reference_id, dedupe_date)`.

#### `[A8]` `[Mức độ: Nặng]`
- **Câu hỏi:** "Admin xóa một user. Những bảng nào mất dữ liệu? Người đó đang chia sẻ lịch cho người khác thì sao? Có khôi phục được không?"
- **Bằng chứng trong repo:** `app/Models/User.php` (`deleteById` dùng `DELETE FROM users` — xóa cứng); hàng loạt ràng buộc `ON DELETE CASCADE` tại `database/personal_calendar.sql:26,42,82,125,150,190,223,280,293`.
- **Vì sao khó:** Task có xóa mềm (Thùng rác) nhưng xóa User lại xóa cứng toàn bộ dây chuyền dữ liệu không thể hoàn tác.
- **Câu hỏi nối tiếp:** "Hệ thống có ghi nhật ký (*audit log*) hành động admin xóa user không?"
- **Cần chuẩn bị sẵn:** Sơ đồ khóa ngoại `ON DELETE CASCADE` / `ON DELETE SET NULL`.

#### `[A9]` `[Mức độ: Nặng]`
- **Câu hỏi:** "Bảng `public_shares` nằm ở đâu trong file schema chính? Tại sao Model lại chạy `CREATE TABLE` và `ALTER TABLE` ngay trong constructor?"
- **Bằng chứng trong repo:** `app/Models/Share.php:12-15` gọi `ensureSchema()` trong `__construct()`, `:29` chạy `CREATE TABLE`, `:47` chạy `ALTER TABLE`; bảng `public_shares` chỉ có trong `database/personal_calendar_hosting.sql:12,250`, thiếu trong `database/personal_calendar.sql`.
- **Vì sao khó:** Chạy DDL ngay trong runtime gây chi phí `SHOW COLUMNS` mỗi request và làm 2 file schema lệch nhau.
- **Câu hỏi nối tiếp:** "Tài khoản MySQL trên hosting bị giới hạn quyền `ALTER` thì chuyện gì xảy ra?"
- **Cần chuẩn bị sẵn:** Giải thích nguyên nhân tự tạo bảng và cách tách về quy trình migration chuẩn.

#### `[A10]` `[Mức độ: Nặng]`
- **Câu hỏi:** "Lệnh `npm test` thực sự chạy những file test nào?"
- **Bằng chứng trong repo:** `scripts/dev.mjs:265` chỉ chạy duy nhất `tests/test_phase3_suite.php` (7 file test còn lại phải chạy tay); `tests/test_phase3_suite.php:42-44` chạy trực tiếp vào CSDL thật `personal_calendar` với user cố định `id=1` và `id=6`.
- **Vì sao khó:** Độ phủ tự động thấp hơn số file test có trong repo và test dùng chung DB thật.
- **Câu hỏi nối tiếp:** "Có bài test nào kiểm tra lỗi `A1` hoặc `A2` không?"
- **Cần chuẩn bị sẵn:** Biết cách chạy tay từng file trong `tests/` và trình bày cách tách DB test riêng.

---

### 9.2. 30 câu hỏi theo nhóm chuyên sâu (`B1–B30`)

#### Nhóm Nghiệp vụ (`B1–B5`)
- **`[B1]` `[Khó]`** *"Sự kiện lặp hằng tháng tạo ngày 31. Tháng 2 thì sự kiện rơi vào ngày nào?"*
  - **Bằng chứng:** `app/Models/Event.php:161-162` (`min($origDay, $daysInMonth)`).
  - **Nối tiếp:** "Sang tháng 3 nó có quay lại đúng ngày 31 không?" · **Chuẩn bị:** Chạy `tests/test_recurring_events.php`.
- **`[B2]` `[Nặng]`** *"Sự kiện lặp có ngày kết thúc chuỗi không? Một sự kiện lặp tạo từ năm 2020 thì hệ thống xử lý ra sao?"*
  - **Bằng chứng:** Chưa có cột `repeat_until`/`count` (`Event.php:256`); `Event.php:35` tải mọi sự kiện lặp không lọc ngày kết thúc.
  - **Nối tiếp:** "Nếu 1 user có 1.000 sự kiện lặp từ nhiều năm trước thì sao?" · **Chuẩn bị:** Đề xuất bổ sung cột `repeat_until`.
- **`[B3]` `[Khó]`** *"Vì sao dời một sự kiện đã hoàn thành sang hôm nay thì nó tự quay về `pending`? Luật này lấy từ đâu?"*
  - **Bằng chứng:** Commit `1752d48` trong `app/Controllers/EventController.php`.
  - **Nối tiếp:** "Nếu dời sang một ngày khác trong quá khứ thì sao?" · **Chuẩn bị:** Giải thích rõ lý do nghiệp vụ đồng bộ với màn `Hôm nay`.
- **`[B4]` `[Khó]`** *"Admin đặt lại mật khẩu bằng cách tự gõ mật khẩu mới. Vậy admin biết mật khẩu của user?"*
  - **Bằng chứng:** `app/Controllers/AdminController.php:211+` nhận `new_password` trực tiếp từ input của admin.
  - **Nối tiếp:** "User có bị bắt buộc đổi mật khẩu ở lần đăng nhập kế tiếp không?" · **Chuẩn bị:** Đề xuất quy trình token reset qua email hoặc cờ `must_change_password`.
- **`[B5]` `[Khó]`** *"Mời cộng tác viên mà email gửi thất bại thì quyền đã được cấp trong DB chưa?"*
  - **Bằng chứng:** `app/Controllers/ShareController.php:215` gọi `addOrUpdateCollaborator()` trước rồi mới gửi mail đồng bộ (`app/Core/Mailer.php:10`, timeout `15s`).
  - **Nối tiếp:** "Nếu SMTP bị treo 15 giây thì giao diện người dùng hiển thị gì?" · **Chuẩn bị:** Demo ca không cấu hình SMTP.

#### Nhóm Kiến trúc & CSDL (`B6–B10`)
- **`[B6]` `[Nặng]`** *"`index.php` có khoảng 70 nhánh `if`. Thêm 20 trang nữa thì em mở rộng thế nào?"*
  - **Bằng chứng:** `index.php` (routing tuần tự bằng `if/elseif`).
  - **Nối tiếp:** "Đặt nhầm thứ tự `Auth::requireLogin()` sai một dòng thì hậu quả là gì?" · **Chuẩn bị:** Nắm thứ tự các tầng trong `index.php` và đề xuất bảng route (*route map*).
- **`[B7]` `[Khó]`** *"Có hai file schema `personal_calendar.sql` và `personal_calendar_hosting.sql`. File nào là chuẩn?"*
  - **Bằng chứng:** `public_shares` chỉ có ở `personal_calendar_hosting.sql`.
  - **Nối tiếp:** "Khi thêm cột mới thì hiện tại phải sửa ở mấy nơi?" · **Chuẩn bị:** Giải thích cơ chế đồng bộ `bootstrap-db.php` và kế hoạch chuẩn hóa 1 nguồn schema.
- **`[B8]` `[Khó]`** *"Vì sao `shares` và `public_shares` tách làm hai bảng? Bảng `assignments` dùng để làm gì?"*
  - **Bằng chứng:** `app/Models/Share.php:29,47`, `database/personal_calendar.sql:26`.
  - **Nối tiếp:** "Vẽ nhanh ERD của cụm chia sẻ lịch." · **Chuẩn bị:** Sơ đồ ERD cụm `users — shares — public_shares — assignments`.
- **`[B9]` `[Khó]`** *"`app.js` hơn 4.000 dòng dồn trong một file. Em tổ chức và tách module thế nào?"*
  - **Bằng chứng:** `public/assets/js/app.js` (~`4.154` dòng).
  - **Nối tiếp:** "Hàm `escapeHtml` từng bị khai báo trùng, vì sao xảy ra lỗi đó?" · **Chuẩn bị:** Sơ đồ các khối chức năng trong `app.js` và hướng tách ES Modules.
- **`[B10]` `[Khó]`** *"Thư mục `lich-todo-ui/` (43 file) còn dùng không?"*
  - **Bằng chứng:** `git ls-files lich-todo-ui` (`43` file).
  - **Nối tiếp:** "Pomodoro đã ẩn khỏi menu sao vẫn còn giữ route mở ở `index.php`?" · **Chuẩn bị:** Danh mục mã nguồn mẫu/cũ cần dọn trước khi nghiệm thu.

#### Nhóm Bảo mật (`B11–B16`)
- **`[B11]` `[Nặng]`** *"Cookie phiên có cờ `Secure` và `SameSite` không?"*
  - **Bằng chứng:** `app/Core/Auth.php:13-14` mới đặt `session.cookie_httponly` và `session.use_only_cookies`.
  - **Nối tiếp:** "Thời gian hết hạn (idle timeout) của phiên là bao lâu?" · **Chuẩn bị:** Cấu hình `session_set_cookie_params` chuẩn cho HTTPS.
- **`[B12]` `[Nặng]`** *"Link cộng tác `sc_...` có thời hạn không? Lộ link qua email bị chuyển tiếp thì sao?"*
  - **Bằng chứng:** `app/Models/Share.php:78,240` (không có cột `expires_at`, truyền token qua URL).
  - **Nối tiếp:** "Khi chủ lịch bấm thu hồi thì mất bao lâu link cũ hết hiệu lực?" · **Chuẩn bị:** Demo `api-share-revoke`.
- **`[B13]` `[Khó]`** *"Cộng tác viên không đăng nhập thì CSRF token lấy từ đâu?"*
  - **Bằng chứng:** `app/Controllers/ShareController.php:517-546` (`requireCollaboratorEditor()`).
  - **Nối tiếp:** "Nếu chủ lịch hạ quyền từ `edit` xuống `view` trong lúc cộng tác viên đang mở tab thì request tiếp theo ra sao?" · **Chuẩn bị:** Giải thích vòng đời PHP session ẩn danh.
- **`[B14]` `[Khó]`** *"Cộng tác viên quyền `edit` có xóa được sự kiện của chủ lịch không? Có ghi lại ai đã xóa không?"*
  - **Bằng chứng:** `app/Controllers/ShareController.php:576-579` gọi `deleteForUser($ownerId)`.
  - **Nối tiếp:** "Sự kiện bị xóa đi vào Thùng rác hay mất hẳn?" · **Chuẩn bị:** Demo xóa sự kiện từ link cộng tác viên và kiểm tra Thùng rác.
- **`[B15]` `[Khó]`** *"Admin có tự khóa hoặc tự xóa chính mình được không?"*
  - **Bằng chứng:** `app/Controllers/AdminController.php:192,257` (chặn khi là admin hoạt động cuối cùng).
  - **Nối tiếp:** "Nếu hệ thống có 2 admin thì admin A có tự khóa mình được không?" · **Chuẩn bị:** Mở `AdminController.php:174-265` kiểm tra điều kiện `$targetId === $adminId`.
- **`[B16]` `[Khó]`** *"Email gửi đi có chèn tên người mời. Có bị chèn HTML hay email header injection không?"*
  - **Bằng chứng:** `app/Controllers/ShareController.php:238` (`htmlspecialchars`), `app/Core/Mailer.php` tự dựng header SMTP.
  - **Nối tiếp:** "Vì sao em tự viết SMTP Mailer mà không dùng PHPMailer?" · **Chuẩn bị:** Mở đoạn tạo header của `Mailer.php` kiểm tra xử lý ký tự `\r\n`.

#### Nhóm Dữ liệu & Đồng thời (`B17–B20`)
- **`[B17]` `[Nặng]`** *"Hosting không cho phép `SET time_zone` thì `CURDATE()` của MySQL và `date()` của PHP lệch nhau. Màn 'Hôm nay' có bị sai không?"*
  - **Bằng chứng:** `app/Core/Database.php:5,81-83` (bắt ngoại lệ bỏ qua nếu `SET time_zone` bị chặn).
  - **Nối tiếp:** "Lưu thời gian bằng UTC rồi đổi khi hiển thị có tốt hơn không?" · **Chuẩn bị:** Giải thích cách đồng bộ múi giờ PHP và MySQL.
- **`[B18]` `[Khó]`** *"Hai cộng tác viên cùng mở và sửa một sự kiện cùng lúc thì chuyện gì xảy ra?"*
  - **Bằng chứng:** Không có cột `version`, không có transaction trong repo.
  - **Nối tiếp:** "Khi nào API nên trả mã `409 Conflict`?" · **Chuẩn bị:** Đề xuất cơ chế *optimistic locking*.
- **`[B19]` `[Khó]`** *"Người dùng bấm nút Lưu 2 lần liên tiếp thật nhanh. Có bị tạo 2 sự kiện trùng nhau không?"*
  - **Bằng chứng:** Chưa có `idempotency key` ở phía backend.
  - **Nối tiếp:** "Phía frontend đang chặn bấm đúp bằng cách nào?" · **Chuẩn bị:** Chỉ đoạn khóa nút submit trong `app.js`.
- **`[B20]` `[Khó]`** *"Xóa một danh mục thì các sự kiện thuộc danh mục đó ra sao?"*
  - **Bằng chứng:** `database/personal_calendar.sql:81` (`ON DELETE SET NULL`).
  - **Nối tiếp:** "Còn khi admin xóa danh mục hệ thống thì sao?" · **Chuẩn bị:** Demo xóa danh mục đang có sự kiện gắn kèm.

#### Nhóm AI / ML
- **Không áp dụng:** Repo không chứa thành phần AI/ML (đã rà soát `app/` và `docs/SRS.md`). Điểm duy nhất liên quan là câu hỏi về mức độ sử dụng công cụ AI hỗ trợ viết code (xem `[A3]`).

#### Nhóm Kiểm thử & Chất lượng (`B21–B23`)
- **`[B21]` `[Nặng]`** *"`test_admin_rbac.php` chỉ có khoảng 15 dòng kiểm tra. Có test ca user thường gọi thẳng API admin không?"*
  - **Bằng chứng:** Đếm dòng assert trong `tests/test_admin_rbac.php`.
  - **Nối tiếp:** "Trong bộ test có ca kiểm tra chống IDOR giữa User A và User B không?" · **Chuẩn bị:** Mở và chạy trực tiếp `tests/test_admin_rbac.php` và `tests/test_phase3_suite.php`.
- **`[B22]` `[Khó]`** *"Test chạy xong có tự dọn sạch dữ liệu không? Chạy 2 lần liên tiếp có đều pass không?"*
  - **Bằng chứng:** `tests/test_phase3_suite.php:42-44` chạy trực tiếp trên DB local `personal_calendar`.
  - **Nối tiếp:** "Dự án có chạy test tự động (CI) mỗi khi push không?" · **Chuẩn bị:** Demo chạy test 2 lần liên tiếp.
- **`[B23]` `[Khó]`** *"`test_mailer.php` có gửi email thật ra ngoài mỗi lần chạy không?"*
  - **Bằng chứng:** `tests/test_mailer.php`.
  - **Nối tiếp:** "Có mock kết nối SMTP không?" · **Chuẩn bị:** Mở sẵn `tests/test_mailer.php` để giải thích.

#### Nhóm Triển khai & Vận hành (`B24–B26`)
- **`[B24]` `[Nặng]`** *"File `.htaccess` đang chặn những gì? Nếu chuyển từ Apache sang Nginx thì sao?"*
  - **Bằng chứng:** `.htaccess` (commit `809cb68`).
  - **Nối tiếp:** "Thư mục `tests/` và `scripts/` có bị truy cập qua URL trên web không?" · **Chuẩn bị:** Mở `.htaccess` đọc từng rule.
- **`[B25]` `[Khó]`** *"Sao lưu CSDL định kỳ thế nào? Log lỗi ứng dụng ghi ở đâu?"*
  - **Bằng chứng:** Không tìm thấy script backup hay cấu hình logger tập trung trong `scripts/` và `app/Core/`.
  - **Nối tiếp:** "Nếu phát sinh lỗi 500 trên môi trường production thì em phát hiện bằng cách nào?" · **Chuẩn bị:** Trình bày phương án `mysqldump` định kỳ và file error log PHP.
- **`[B26]` `[Khó]`** *"Khi chưa có file `.env` thì ứng dụng tự kết nối MySQL bằng tài khoản nào?"*
  - **Bằng chứng:** `app/Core/Database.php:64-65` mặc định `root` và mật khẩu rỗng `''`.
  - **Nối tiếp:** "Thiếu biến môi trường ở production thì ứng dụng nên chạy fallback hay dừng hẳn?" · **Chuẩn bị:** Giải thích nguyên tắc fail-closed cấu hình môi trường.

#### Nhóm Pháp lý & Đạo đức (`B27–B29`)
- **`[B27]` `[Nặng]`** *"Trong file test của repo có lưu một địa chỉ email cá nhân thật. Em có quyền đưa thông tin cá nhân đó lên kho GitHub công khai không?"*
  - **Bằng chứng:** `tests/test_phase3_suite.php:44` (chứa dữ liệu email cá nhân thật; cần thay bằng dữ liệu giả như `test@example.com`).
  - **Nối tiếp:** "Dữ liệu đã lỡ nằm trong lịch sử Git rồi thì xử lý thế nào?" · **Chuẩn bị:** Đổi sang email giả và nắm nguyên tắc bảo vệ dữ liệu cá nhân (Nghị định 13/2023/NĐ-CP).
- **`[B28]` `[Khó]`** *"Hệ thống lưu email của người được mời cộng tác (chưa hề đăng ký tài khoản). Họ đã đồng ý chưa?"*
  - **Bằng chứng:** Cột `shares.shared_email`.
  - **Nối tiếp:** "Nếu họ yêu cầu xóa email của họ khỏi hệ thống thì quy trình thế nào?" · **Chuẩn bị:** Trình bày cơ chế thu hồi chia sẻ xóa bản ghi `shares`.
- **`[B29]` `[Khó]`** *"Admin xem được số lượng sự kiện và công việc của từng user. Admin có xem được nội dung riêng tư trong lịch của user không?"*
  - **Bằng chứng:** `app/Controllers/AdminController.php:99-106` (chỉ `COUNT(*)`, không truy vấn tiêu đề/mô tả sự kiện).
  - **Nối tiếp:** "Có ghi log mỗi khi admin thao tác trên tài khoản user không?" · **Chuẩn bị:** Mở `app/Views/pages/admin_users.php` chứng minh phạm vi hiển thị.

#### Nhóm Hiểu code (`B30`)
- **`[B30]` `[Nặng]`** *"`Auth::syncSessionUser()` được gọi ở đâu? Mỗi request người dùng tốn thêm bao nhiêu truy vấn DB?"*
  - **Bằng chứng:** `app/Core/Auth.php:85-130`.
  - **Nối tiếp:** "Nếu bỏ hàm này đi thì sau khi admin bấm khóa tài khoản, user đó còn dùng tiếp được bao lâu?" · **Chuẩn bị:** Mở `index.php` chỉ rõ điểm gọi và giải thích đánh đổi giữa hiệu năng vs hiệu lực khóa tức thì.

---

### 9.3. 8 câu kiểm tra hiểu code trực tiếp (`C1–C8`)

| ID | Đoạn code cần mở | Câu hỏi trực tiếp & Câu nối tiếp |
|---|---|---|
| **`C1`** | `app/Models/Event.php:98-119` | Giải thích `$skip = floor($diff / $step)`. Nếu bỏ dòng này và có sự kiện từ năm 2015 thì vòng lặp chạy bao nhiêu lần? |
| **`C2`** | `app/Models/Event.php:150-158` | Vì sao tính nhảy tháng lại dùng `$diffMonths - 1` mà không phải `$diffMonths`? Nếu sự kiện kéo dài 3 ngày vắt qua đầu tháng thì có đủ không? |
| **`C3`** | `app/Controllers/EventController.php:212` | Giải thích `(int)explode('_recur_', $rawId)[0]`. Nếu client gửi `id = "abc"` thì kết quả bằng mấy và API có trả `422` không? |
| **`C4`** | `app/Models/Share.php:169-185` | Bỏ regex `^pc_[a-f0-9]{32}$` ở dòng 172 thì có bị SQL Injection không? Nếu không, vậy regex đó chặn được điều gì? |
| **`C5`** | `app/Models/Notification.php:192-230` | `INSERT ... WHERE NOT EXISTS` ở dòng 222 hoạt động ra sao? Nếu viết lại bằng `INSERT IGNORE` thì bảng DB cần bổ sung gì? |
| **`C6`** | `app/Core/Database.php:73-81` | `PDO::ATTR_EMULATE_PREPARES => false` ở dòng 77 có ý nghĩa gì? Nếu đổi sang `true` thì câu truy vấn dùng `LIMIT :lim` hoạt động khác thế nào? |
| **`C7`** | `app/Core/Mailer.php:102-150` | Ở bước `STARTTLS` (dòng 146–147), nếu `stream_socket_enable_crypto()` thất bại mà code vẫn chạy tiếp bước `AUTH` thì nguy hiểm gì? Giải thích cờ `verify_peer`. |
| **`C8`** | `app/Controllers/AdminController.php:333-357` | Bỏ duy nhất dòng `Auth::requireAdmin(true)` ở dòng 333 thì user thường có thể làm được những gì? Mở test chứng minh cơ chế chặn này. |

---

### 9.4. Top 10 điểm yếu dễ bị hội đồng bắt nhất

| # | Điểm yếu | Bằng chứng trong repo | Mức độ |
|---|---|---|---|
| 1 | Kéo thả 1 buổi lặp làm dời cả chuỗi gốc | `app.js:3440`, `EventController.php:212` | **Chí mạng** |
| 2 | Tích hoàn thành 1 buổi lặp làm cả chuỗi thành `completed` | `Event.php:108`, `DashboardController.php:100` | **Chí mạng** |
| 3 | Commit dồn khối lượng lớn trong 1 ngày | `b34f945`, `48affca`, `7` commit ngày `01/12` | **Chí mạng** |
| 4 | Không có database transaction; lỗi check-then-act ở quyền admin | Không tìm thấy `beginTransaction`; `AdminController.php:158` | **Nặng** |
| 5 | Tài khoản `admin/admin` công khai, ngoại lệ login, thiếu rate limit | `README.md:24-25`, `AuthController.php:56` | **Nặng** |
| 6 | `SRS.md` ghi Pomodoro trên Dashboard & Web Push nhưng thực tế không có | `docs/SRS.md:22,75,118`, commit `5b5dcb0` | **Nặng** |
| 7 | Chạy DDL (`CREATE/ALTER TABLE`) trong runtime; 2 file SQL schema lệch nhau | `Share.php:15,29,47`, `personal_calendar*.sql` | **Nặng** |
| 8 | `npm test` chỉ chạy `1/8` file test; test chạy trực tiếp trên DB thật | `scripts/dev.mjs:265`, `test_phase3_suite.php:42-44` | **Nặng** |
| 9 | Chứa địa chỉ email cá nhân thật trong file test | `tests/test_phase3_suite.php:44` | **Nặng** |
| 10 | Cookie phiên thiếu `Secure`/`SameSite`; link cộng tác viên không hết hạn | `Auth.php:13-14`, `Share.php:78` | **Khó** |

---

## 10. Bộ Gợi Ý Trả Lời Chuẩn Hội Đồng (Đầy Đủ 48 Câu — Đồng Bộ Commit `5a89861`)

> **Lưu ý cập nhật sau commit `5a89861` (`thêm chia sẻ`):**
> - Lỗi chí mạng **`[A2]` đã được vá triệt để** nhờ bổ sung bảng `event_occurrence_completions` ([migration_recurring_completions.sql](../database/migration_recurring_completions.sql)) với `UNIQUE KEY (event_id, occurrence_date)` → tích hoàn thành 1 buổi lặp chỉ áp dụng cho đúng ngày đó, ngày mai vẫn giữ `pending` độc lập.
> - Bổ sung chức năng **Chia sẻ theo phạm vi** (`share_links` — chia sẻ **1 sự kiện cụ thể** hoặc **lịch theo 1 ngày**, xem [migration_share_links.sql](../database/migration_share_links.sql) và [shared_scope_view.php](../app/Views/pages/shared_scope_view.php)), API `api-dashboard-completed-today`, cùng `3` bộ test mới (`test_dashboard_completed_today.php`, `test_scoped_share.php`, `test_sync_dashboard_calendar.php` → tổng `11` file test trong `tests/`).
> - Có **5 câu bẫy mà code thực tế làm tốt hơn câu hỏi gài**: **`A2`** (đã vá ở `5a89861`), **`B14`**, **`B15`**, **`B16`/`C7`**, **`B21`/`C8`** — hãy mở đúng dòng code để phản biện tự tin trước hội đồng.

---

### 10.1. Gợi ý trả lời 10 câu chí mạng (`A1–A10`)

- **`[A1]` Kéo thả 1 buổi của sự kiện lặp hằng ngày:**
  - *Trả lời thẳng:* Khi kéo buổi ngày mai sang `15h`, JS gửi `parent_id` (`app.js`) và `EventController.php` tách lấy ID gốc, nên **mốc gốc của cả chuỗi bị dời sang ngày/giờ mới** và toàn bộ các buổi lặp dịch theo (phiên bản hiện tại chưa hỗ trợ sửa giờ riêng 1 buổi đơn lẻ).
  - *Đáp câu nối tiếp (thiết kế giống Google Calendar):* Mở rộng thêm bảng `event_exceptions(id, parent_event_id, original_date, action ENUM('modified','cancelled'), new_start, new_end, new_title)`. Khi `expandRecurringEvents()` sinh buổi ảo, nếu gặp `original_date` bị `cancelled` thì bỏ qua, nếu `modified` thì ghi đè thời gian riêng cho ngày đó.

- **`[A2]` Tích hoàn thành 1 buổi của sự kiện lặp hằng ngày *(ĐÃ ĐƯỢC VÁ Ở `5a89861` — PHẢN BIỆN LẠI NGAY!)*:**
  - *Trả lời thẳng:* **Ngày mai VẪN CHƯA hoàn thành (vẫn là `pending`)!** Ở commit `5a89861`, nhóm đã tách trạng thái hoàn thành từng buổi sang bảng riêng **`event_occurrence_completions`** ([migration_recurring_completions.sql](../database/migration_recurring_completions.sql)) có khóa duy nhất `UNIQUE KEY uniq_event_occ (event_id, occurrence_date)`. Khi tích xong buổi hôm nay, hệ thống chỉ ghi nhận cho cặp `(event_id, ngày hôm nay)`, còn khuôn mẫu gốc vẫn giữ `pending` nên các buổi khác hoàn toàn độc lập.
  - *Đáp câu nối tiếp (`1752d48`):* Commit `1752d48` áp dụng cho sự kiện đơn lẻ (khi dời 1 sự kiện quá khứ đã xong sang hôm nay/tương lai thì reset về `pending` để hiện lại trên `Hôm nay`), không xung đột với bảng `event_occurrence_completions` của sự kiện lặp.

- **`[A3]` Commit lớn (`b34f945`, `48affca`, `5a89861`, 7 commit ngày 01/12) & giải thích `countActiveAdmins()`:**
  - *Trả lời thẳng:* Nêu rõ phân công giữa 2 thành viên (Tú phụ trách chính Backend/Admin/Share/Recurring, Vinh phụ trách UI/UX, Dev Runner, kiểm thử) và thừa nhận thẳng: nhóm làm nhiều phần cục bộ rồi mới gộp commit nên phát sinh commit lớn (rút kinh nghiệm chia nhỏ commit theo tính năng). Nếu có dùng công cụ AI hỗ trợ viết khung/test thì nói trung thực nhưng khẳng định nhóm tự đọc hiểu, tự sửa lỗi và tự viết test kiểm chứng.
  - *Giải thích `countActiveAdmins()` (`AdminController.php:158,192,257`):* Đếm số tài khoản có `role = 'admin'` và `status = 'active'`. Trước khi hạ quyền, khóa hoặc xóa một admin đang hoạt động, nếu `countActiveAdmins() <= 1` thì chặn và trả `422` để tránh hệ thống rơi vào tình trạng còn `0` quản trị viên.

- **`[A4]` Hai admin cùng hạ quyền lẫn nhau (Race Condition):**
  - *Trả lời thẳng:* Thừa nhận thẳng đây là lỗ hổng *check-then-act*: `AdminController.php:158` chạy `SELECT COUNT(*)` rồi mới chạy `UPDATE`, chưa bọc transaction. Nếu 2 admin bấm hạ quyền nhau ở cùng mili-giây, cả hai đều đọc được `count = 2` rồi cùng hạ quyền đối phương → hệ thống mất sạch admin.
  - *Đáp câu nối tiếp:* Bọc trong `$db->beginTransaction()` và khóa bản ghi bằng `SELECT id FROM users WHERE role = 'admin' AND status = 'active' FOR UPDATE`, kiểm tra `count($rows) > 1` rồi mới `UPDATE` và `commit()`.

- **`[A5]` Tài khoản mặc định `admin/admin`, ngoại lệ login & thiếu Rate Limit:**
  - *Trả lời thẳng:* `admin/admin` (`README.md:24-25`, `bootstrap-db.php:261-263`) là dữ liệu seed để chạy nhanh ở local, còn ngoại lệ `$email !== 'admin'` (`AuthController.php:56`) cho phép gõ nhanh `admin` khi test. Thừa nhận thẳng: **trước khi lên production bắt buộc tắt/xóa seed mặc định, bỏ ngoại lệ `'admin'` và bổ sung Rate Limit**.
  - *Đáp câu nối tiếp:* Mật khẩu tối thiểu 6 ký tự (`AuthController.php:159`) mới phù hợp demo; bản production cần tối thiểu `8–12` ký tự kết hợp giới hạn đăng nhập sai `5 lần / 15 phút` theo IP + tài khoản.

- **`[A6]` Lệch tài liệu `SRS.md` (Pomodoro trên Dashboard & Web Push):**
  - *Trả lời thẳng:* Thừa nhận `docs/SRS.md` viết ở giai đoạn đầu chưa kịp cập nhật 2 thay đổi: (1) Pomodoro đã được ẩn khỏi menu chính ở `5b5dcb0` (cần dọn route nếu không dùng nữa); (2) nhắc lịch thực tế là **Browser Notification API** (`new Notification()`) kết hợp polling mỗi `30s` (`setInterval(checkReminders, 30000)`), **không phải Web Push** (không có Service Worker/VAPID).
  - *Đáp câu nối tiếp:* Tắt tab trình duyệt sẽ **không nhận được nhắc**; muốn nhắc nền cần bổ sung Service Worker + Push API + Cron Job server.

- **`[A7]` Mở 3 tab cùng polling `api-reminders-check` → trùng thông báo?**
  - *Trả lời thẳng:* Hiện `Notification.php:222` dùng `INSERT ... WHERE NOT EXISTS (...)` nhưng bảng `notifications` mới có index thường chứ chưa có `UNIQUE KEY`. Nếu 3 tab gửi request đồng thời ở cùng một tích tắc vẫn có rủi ro tạo trùng.
  - *Đáp câu nối tiếp:* Thêm cột ngày chống trùng `dedupe_date DATE` và đặt `UNIQUE KEY uniq_notif_daily (user_id, reference_type, reference_id, dedupe_date)`, sau đó dùng `INSERT IGNORE` (hoặc bắt mã lỗi trùng `23000`).

- **`[A8]` Admin xóa user (`ON DELETE CASCADE`):**
  - *Trả lời thẳng:* `User::deleteById()` xóa cứng (`DELETE FROM users WHERE id = :id`). Nhờ `ON DELETE CASCADE`, MySQL tự động xóa toàn bộ dữ liệu liên quan (`events`, `event_occurrence_completions`, `tasks`, `categories`, `notifications`, `reminders`, `shares`, `share_links`, `habits`, `habit_logs`, `pomodoro_sessions`, `assignments`), nên mọi link chia sẻ của user đó cũng bị hủy ngay và **không thể khôi phục**.
  - *Đáp câu nối tiếp:* Hiện chưa có bảng `audit_logs`; hướng nâng cấp là chuyển `users` sang xóa mềm (`deleted_at`) kèm lưu nhật ký thao tác admin.

- **`[A9]` `public_shares` lệch file SQL & `Share::__construct()` chạy DDL:**
  - *Trả lời thẳng:* `Share.php:15` gọi `ensureSchema()` là giải pháp tiện lợi tạm thời để máy mới pull về không lỗi thiếu bảng nếu quên chạy migration. Thừa nhận đây là **anti-pattern ở production** vì tốn truy vấn `SHOW COLUMNS` mỗi request và làm 2 file SQL lệch nhau (`personal_calendar.sql` vs `personal_calendar_hosting.sql`).
  - *Đáp câu nối tiếp:* Nếu user MySQL trên hosting bị chặn quyền `CREATE`/`ALTER`, constructor sẽ ném `PDOException` làm lỗi trang Chia sẻ. Cách đúng là hợp nhất 1 file schema chuẩn + chạy migration 1 lần duy nhất lúc deploy (`scripts/bootstrap-db.php`).

- **`[A10]` `npm test` chỉ chạy `1/11` file test & dùng DB thật:**
  - *Trả lời thẳng:* Hiện `scripts/dev.mjs:265` mới chạy tự động `tests/test_phase3_suite.php` (`30` ca), còn `10` file test khác (gồm `test_admin_rbac.php`, `test_public_share.php`, `test_scoped_share.php`, `test_dashboard_completed_today.php`, `test_sync_dashboard_calendar.php`, `test_recurring_events.php`, `test_mailer.php`, `test_pomodoro_db.php`, `notification_flows_test.php`, `live_http_e2e_flows.php`) đang chạy bằng PHP CLI và dùng chung DB local `personal_calendar`.
  - *Đáp câu nối tiếp:* Lỗi `A2` nay đã có test đồng bộ ở `tests/test_dashboard_completed_today.php` và `tests/test_sync_dashboard_calendar.php`; hướng cải tiến tiếp là tách `.env.testing` trỏ sang DB test riêng và gom tất cả vào `npm test`.

---

### 10.2. Gợi ý trả lời 30 câu theo nhóm (`B1–B30`)

#### Nghiệp vụ (`B1–B5`)
- **`[B1]` Lặp hằng tháng ngày 31 vào tháng 2:** `Event.php:161-162` lấy `min($origDay, $daysInMonth)` nên tháng 2 rơi vào **28/02** (hoặc **29/02** năm nhuận). *Nối tiếp:* Sang tháng 3 **có quay lại đúng 31/03** vì luôn đối chiếu từ `$origDay = 31` ban đầu.
- **`[B2]` Sự kiện lặp vô hạn từ năm 2020:** Hiện chưa có cột `repeat_until` / `repeat_count`, và `Event.php:35` tải mọi sự kiện có `repeat_type != 'none'` (dù `expandRecurringEvents()` đã nhảy bằng `$skip`). *Nối tiếp:* Với `1.000` sự kiện lặp sẽ tăng tải PHP; hướng vá là thêm `repeat_until` + index `(user_id, repeat_type, repeat_until)`.
- **`[B3]` Commit `1752d48` tự reset `completed` → `pending`:** Giúp sự kiện đơn lẻ từ quá khứ khi được kéo dời sang hôm nay/tương lai tự mở lại trạng thái chờ làm để hiện trên màn `Hôm nay`. *Nối tiếp:* Nếu dời sang ngày khác trong quá khứ thì giữ nguyên `completed`.
- **`[B4]` Admin tự nhập `new_password` khi reset:** `AdminController.php:211-238` cho phép cấp mật khẩu tạm (6–128 ký tự) để hỗ trợ nhanh khi local chưa bật SMTP. Thừa nhận nhược điểm là admin biết mật khẩu tạm và user chưa bị buộc đổi lại; hướng nâng cấp là gửi link reset 1 lần qua email hoặc thêm cờ `must_change_password = 1`.
- **`[B5]` Mời cộng tác viên nhưng gửi mail lỗi:** `ShareController.php:215` ghi bảng `shares` trước rồi mới gọi `Mailer::send()`, nên **quyền và link `sc_...` vẫn đã được tạo** (chủ lịch có thể copy gửi tay). *Nối tiếp:* Vì gửi mail đồng bộ timeout `15s` (`Mailer.php:10`), SMTP treo sẽ làm request chờ tối đa 15s rồi trả cảnh báo; hướng nâng cấp là gửi mail bất đồng bộ qua queue/cron.

#### Kiến trúc & CSDL (`B6–B10`)
- **`[B6]` `index.php` nhiều nhánh `if`:** Ở quy mô đồ án, Front Controller tuần tự giúp dễ nhìn luồng bảo vệ từ trên xuống. *Nối tiếp:* Đặt nhầm `Auth::requireLogin()` xuống sau `api-*` sẽ làm lộ toàn bộ API cho khách; khi mở rộng cần tách thành bảng route (*route map*) kèm middleware.
- **`[B7]` Hai file SQL schema lệch nhau:** `personal_calendar_hosting.sql` tách riêng cho môi trường shared hosting nên dễ lệch với `personal_calendar.sql` (cần chuẩn hóa về 1 nguồn schema + thư mục `database/migrations/` chạy tuần tự).
- **`[B8]` Tách `shares`, `public_shares`, `share_links` và bảng `assignments`:**
  - `public_shares`: **1-1 với user** — quản lý link chia sẻ toàn bộ lịch công khai (`is_enabled`, `show_details`).
  - `shares`: **1-N với user** — danh sách cộng tác viên theo `shared_email` kèm quyền `view`/`edit` và `access_token` riêng (`sc_...`).
  - `share_links` *(mới ở `5a89861`)*: **1-N với user** — chia sẻ phạm vi hẹp theo **1 sự kiện** (`share_type='event'`) hoặc **1 ngày cụ thể** (`share_type='day'`), có `is_active` và `revoked_at`.
  - **`assignments` (trả lời trung thực):** Bảng thừa từ thiết kế schema ban đầu, hiện không có file PHP nào trong `app/` sử dụng — cần xóa gọn ở đợt dọn DB.
- **`[B9]` `app.js` lớn dồn 1 file:** Gộp chung 1 file để chạy trực tiếp không cần build tool/bundler. *Nối tiếp:* Lỗi trùng `escapeHtml` từng xảy ra khi ghép code mới vào cuối file mà không rà đầu file (đã vá còn duy nhất `app.js:6`); hướng cải tiến là tách thành các ES Modules theo tính năng.
- **`[B10]` `lich-todo-ui/` (43 file) và route Pomodoro:** `lich-todo-ui/` là prototype giao diện tĩnh ban đầu (không được app PHP gọi tới); Pomodoro đã ẩn khỏi menu ở `5b5dcb0` nhưng chưa gỡ route — cả hai cần dọn sạch khi đóng gói phát hành.

#### Bảo mật (`B11–B16`)
- **`[B11]` Cookie phiên thiếu `Secure` / `SameSite`:** `Auth.php:13-14` mới bật `HttpOnly` và `use_only_cookies` để chạy thuận tiện trên HTTP local (`127.0.0.1:8080`). Lên HTTPS cần cấu hình `session_set_cookie_params(['secure' => true, 'httponly' => true, 'samesite' => 'Lax'])`. *Nối tiếp:* Thời gian timeout hiện theo mặc định PHP (`session.gc_maxlifetime` = 24 phút), nên bổ sung kiểm tra idle timeout chủ động trong `Auth::init()`.
- **`[B12]` Link cộng tác `sc_...` (và `share_links`) không hết hạn & nằm trên URL:** Token sinh bằng CSPRNG 128-bit (`bin2hex(random_bytes(16))`) khó đoán, nhưng chưa có `expires_at` và nằm trên query string. *Nối tiếp:* Khi chủ lịch bấm Thu hồi (`api-share-revoke` / `api-share-link-revoke`), quyền mất hiệu lực **ngay lập tức** (`404`). Hướng cải tiến: bổ sung `expires_at` và header `Referrer-Policy: no-referrer`.
- **`[B13]` CSRF của cộng tác viên không đăng nhập:** `Auth::init()` tạo PHP session ẩn danh cho trình duyệt mở trang `shared-calendar` và nhúng `csrf_token` vào trang; mọi lệnh ghi đi qua `requireCollaboratorEditor()` (`ShareController.php:517-546`) đều kiểm tra `POST` + CSRF + đọc lại `role === 'edit'` từ DB. *Nối tiếp:* Chủ lịch đổi quyền sang `view` thì ngay request kế tiếp bị chặn `403`.
- **`[B14]` Cộng tác viên quyền `edit` xóa sự kiện *(Điểm cộng từ code thật!)*:** Có thể xóa qua `deleteForUser($ownerId)`, **nhưng `Event::delete()` dùng xóa mềm (`deleted_at = NOW()`)** nên sự kiện đi vào **Thùng rác (`trash.php`)** và chủ lịch vẫn khôi phục lại được. Hạn chế cần nêu: chưa có bảng audit log ghi tên cộng tác viên nào đã xóa.
- **`[B15]` Admin tự khóa / tự xóa chính mình *(BẪY — PHẢN BIỆN LẠI NGAY!)*:** **KHÔNG ĐƯỢC**, kể cả khi có nhiều admin! Cả 3 API đều có chốt chặn `if ($targetId === $adminId)` trả **`422`** trước cả check `countActiveAdmins()`: tự đổi quyền (`AdminController.php:148-150`), tự khóa (`:182-184`, đã test ca 11 tại `test_admin_rbac.php:179`), tự xóa (`:248-250`).
- **`[B16]` Email HTML / Header Injection & tự viết Mailer *(Điểm cộng từ code thật!)*:**
  - HTML escape bằng `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` (`ShareController.php:238`).
  - Header SMTP chặn CR/LF injection qua `Mailer::sanitizeHeaderValue()` (`Mailer.php:162`, có unit test ở `tests/test_mailer.php:33-38`) và mã hóa `From`/`Subject` theo chuẩn UTF-8 Base64.
  - *Vì sao không dùng PHPMailer:* Để dự án chạy thuần PHP không cần cài Composer/vendor trên shared hosting miễn phí; với dự án thương mại lớn nên dùng PHPMailer/Symfony Mailer.

#### Dữ liệu & Đồng thời (`B17–B20`)
- **`[B17]` Hosting chặn `SET time_zone`:** `Database.php:5` đặt PHP là `+07:00`, còn `:81-83` nuốt lỗi nếu MySQL chặn `SET time_zone`. Nếu MySQL đang để UTC thì `CURDATE()` sẽ lệch 7 tiếng so với PHP `date('Y-m-d')` (0h–7h sáng màn `Hôm nay` bị lệch ngày). *Nối tiếp:* Hướng chuẩn là lưu toàn bộ thời gian bằng **UTC** trong DB, truyền mốc ngày từ PHP nhất quán và quy đổi sang múi giờ người dùng khi hiển thị.
- **`[B18]` Hai cộng tác viên cùng sửa 1 sự kiện:** Hiện dùng *last-write-wins*. *Nối tiếp:* Trả **`409 Conflict`** khi thêm cột `version`, client gửi `version` đã đọc và server chỉ `UPDATE ... WHERE id = :id AND version = :v`; nếu `rowCount() === 0` thì báo xung đột.
- **`[B19]` Bấm Lưu 2 lần liên tiếp:** Backend chưa có `idempotency key`. *Nối tiếp:* Frontend `app.js` khóa (disable) nút gửi trong lúc `fetch()` chạy để chặn bấm đúp cơ bản; lên production cần thêm `X-Idempotency-Key` phía server.
- **`[B20]` Xóa danh mục thì sự kiện ra sao:** Khóa ngoại `fk_events_category` là `ON DELETE SET NULL` (`personal_calendar.sql:81`), nên **sự kiện không bị mất**, chỉ đặt `category_id = NULL` (áp dụng giống nhau khi Admin xóa danh mục hệ thống).

#### Kiểm thử & Chất lượng (`B21–B23`)
- **`[B21]` `test_admin_rbac.php` & test IDOR *(PHẢN BIỆN LẠI NGAY!)*:** `tests/test_admin_rbac.php` chạy **27 ca E2E HTTP thật** qua cURL + cookie jar: ca `9` (`:166`) chặn user thường vào trang admin (`302`), ca `10` (`:172`) chặn user thường gọi API admin (`403 Forbidden`), ca `11` (`:179`) chặn admin tự khóa (`422`), ca `23` (`:280`) chặn user thường xóa danh mục hệ thống (`403`). Còn kiểm thử **IDOR** giữa User A và User B nằm trong `tests/test_phase3_suite.php` và `tests/live_http_e2e_flows.php`.
- **`[B22]` Dọn dữ liệu sau test & CI:** Các file test đều xóa bản ghi test ở cuối file (ví dụ ca `25` của `test_admin_rbac.php` xóa user test) nên chạy lặp nhiều lần vẫn pass. *Nối tiếp:* Chưa có GitHub Actions CI; có thể thêm workflow chạy `npm run lint` + tất cả file `tests/` trên container MySQL.
- **`[B23]` `test_mailer.php` có gửi mail thật không *(PHẢN BIỆN LẠI NGAY!)*:** **KHÔNG!** `tests/test_mailer.php:1-71` là unit test thuần kiểm tra cục bộ `isConfigured()`, chặn CR/LF header injection, tạo MIME Base64/dot-stuffing và từ chối email sai định dạng trước khi kết nối SMTP.

#### Triển khai & Vận hành (`B24–B26`)
- **`[B24]` `.htaccess` chặn gì & lên Nginx:** Mở `.htaccess:1-18`: (1) `Options -Indexes` tắt duyệt thư mục; (2) `<FilesMatch>` chặn `.env*`, `.git*`, `.htaccess`, `package*.json`, `README.md`; (3) `RedirectMatch 403 ^/(app|database|scripts|tests|docs)(/|$)` chặn truy cập web vào mã nguồn, SQL và cả thư mục **`tests/`**. *Nối tiếp:* Nginx không đọc `.htaccess`, cần viết lại bằng khối `location ... { deny all; }` hoặc đặt web root vào thư mục `public/`.
- **`[B25]` Sao lưu CSDL & Log lỗi:** Hiện chưa có script backup tự động hay logger riêng (dùng error log mặc định của PHP/Apache). *Nối tiếp:* Lên production cài cron chạy `mysqldump` nén theo ngày sang bộ nhớ ngoài, tắt `display_errors=Off` và theo dõi file log lỗi 500.
- **`[B26]` Thiếu `.env` kết nối bằng user nào:** `Database.php:64-65` mặc định `root` / mật khẩu rỗng để chạy tiện ở local. *Nối tiếp:* Production phải fail-closed (kiểm tra đủ biến môi trường lúc khởi động, thiếu thì dừng ngay thay vì fallback `root`).

#### Pháp lý & Đạo đức (`B27–B29`)
- **`[B27]` Email cá nhân thật trong `tests/test_phase3_suite.php:44`:** Thừa nhận sơ suất trong dữ liệu test mẫu, cần đổi sang email giả (`user1@example.com`). *Nối tiếp:* Để xóa hẳn khỏi lịch sử Git đã push công khai phải viết lại lịch sử bằng `git filter-repo` (rồi force push và clone lại) nhằm tuân thủ bảo vệ dữ liệu cá nhân (Nghị định 13/2023/NĐ-CP).
- **`[B28]` Lưu `shared_email` người chưa đăng ký:** Chỉ lưu nhằm định danh lời mời từ chủ lịch. *Nối tiếp:* Chủ lịch bấm Thu hồi (`api-share-revoke`) sẽ xóa bản ghi khỏi `shares`; hướng cải tiến là đặt link tự hủy/từ chối ngay trong email mời.
- **`[B29]` Admin có xem được nội dung riêng tư trong lịch user không:** **Không.** `AdminController.php:99-106` chỉ đếm tổng số (`COUNT(*)`), không truy vấn tiêu đề hay mô tả sự kiện/công việc của user. *Nối tiếp:* Cần bổ sung bảng `admin_audit_logs` ghi vết mọi hành động quản trị.

#### Hiểu code (`B30`)
- **`[B30]` `Auth::syncSessionUser()`:** Được gọi tại `index.php:119` trên mỗi request đã đăng nhập, tốn thêm `1` câu `SELECT ... WHERE id = :id LIMIT 1` theo khóa chính (rất nhanh). *Nối tiếp:* Nếu bỏ đi, tài khoản bị Admin khóa hoặc hạ quyền vẫn giữ quyền cũ trong `$_SESSION` cho đến khi hết phiên/tự đăng xuất.

---

### 10.3. Gợi ý trả lời 8 câu kiểm tra hiểu code trực tiếp (`C1–C8`)

1. **`[C1]` `Event.php:98-119` (`$skip = floor($diff / $step)`):** Tính số chu kỳ cần nhảy thẳng từ ngày gốc `origStartTs` đến sát khung hiển thị `windowStartTs`. Nếu bỏ dòng này và có sự kiện lặp hằng ngày từ năm 2015 xem năm 2026, vòng `while` phải chạy vô ích hơn **4.000 vòng** cho 1 sự kiện thay vì vài chục vòng.
2. **`[C2]` `Event.php:150-158` (`$diffMonths - 1`):** Lùi lại `1` tháng trước tháng bắt đầu của khung xem để bắt được sự kiện lặp hằng tháng bắt đầu cuối tháng trước nhưng kéo dài vắt sang đầu tháng này (ví dụ `30/11 → 02/12` khi xem tháng 12). Với sự kiện kéo dài 3 ngày là **đủ** (vì lùi hẳn 28–31 ngày), chỉ thiếu nếu sự kiện kéo dài hơn 1 tháng.
3. **`[C3]` `EventController.php:212-217` (`explode('_recur_', $rawId)[0]`):** Tách ID số của sự kiện cha trước chuỗi `_recur_YYYYMMDD`. Nếu gửi `"abc"`, `(int)"abc"` ra `0` → rơi vào `if ($id <= 0)` trả `{"success": false, "message": "ID không hợp lệ."}`. *(Nói trung thực: `apiDetail()` ở dòng 215 hiện chưa đặt `http_response_code(422)` nên status vẫn là `200`, còn `updateTimeForUser()` và `deleteForUser()` đã trả đúng `422`.)*
4. **`[C4]` `Share.php:169-185` (regex `^pc_[a-f0-9]{32}$`):** Bỏ regex vẫn **không bị SQL Injection** vì dòng 185 đã dùng PDO Prepared Statement. Regex đóng vai trò *defense-in-depth*: loại sớm input rác/sai tiền tố ngay ở PHP để không tốn 1 truy vấn xuống MySQL và tách biệt token công khai `pc_` khỏi token cộng tác `sc_`.
5. **`[C5]` `Notification.php:192-230` (`INSERT ... WHERE NOT EXISTS`):** Kiểm tra trong ngày chưa có thông báo trùng `(user_id, reference_type, reference_id)` rồi mới chèn trong 1 lệnh SQL. Nếu đổi sang `INSERT IGNORE` thì bảng `notifications` **bắt buộc phải có `UNIQUE KEY`** trên bộ cột chống trùng (kèm ngày). Ở mức cô lập `REPEATABLE READ` của InnoDB, thiếu `UNIQUE KEY` thì 2 giao dịch song song vẫn có thể cùng chèn trùng.
6. **`[C6]` `Database.php:73-81` (`ATTR_EMULATE_PREPARES => false`):** Ép PDO dùng Prepared Statement thật ở MySQL server thay vì PHP tự ghép chuỗi giả lập (an toàn SQLi cao nhất và giữ đúng kiểu dữ liệu). Với `LIMIT :lim`, khi đặt `false` bắt buộc bind kiểu số nguyên (`bindValue(':lim', $limit, PDO::PARAM_INT)` như ở `Event.php:475,521`), nếu chỉ truyền mảng `execute(['lim' => 10])` MySQL sẽ báo lỗi cú pháp vì hiểu là chuỗi `'10'`.
7. **`[C7]` `Mailer.php:102-156` (`STARTTLS` & `verify_peer`) *(Điểm cộng từ code thật!)*:** Nếu `stream_socket_enable_crypto()` thất bại mà chạy tiếp `AUTH LOGIN` thì mật khẩu SMTP sẽ bị gửi đi dạng chữ thường (Base64 dễ giải mã). Thực tế `Mailer.php:152-154` **đã fail-closed**: nếu `!$cryptoOk` thì ném ngay `RuntimeException` để đóng socket, tuyệt đối không chạy `AUTH`. Còn `verify_peer => true` (cùng `verify_peer_name => true`, `allow_self_signed => false` tại `:108-110`) buộc xác thực chứng chỉ TLS của máy chủ SMTP để chống tấn công trung gian (**MITM**).
8. **`[C8]` `AdminController.php:333-357` (`Auth::requireAdmin(true)`):** Đây là chốt chặn tập trung cho toàn bộ 6 API quản trị; nếu bỏ dòng `333`, bất kỳ user thường nào đã đăng nhập và có CSRF token của chính mình đều có thể gọi API tự nâng quyền lên Admin, khóa/xóa người khác hoặc xóa danh mục hệ thống. Test chứng minh: `tests/test_admin_rbac.php:172` (ca `10` → HTTP `403`) và `:280` (ca `23` → HTTP `403`).
