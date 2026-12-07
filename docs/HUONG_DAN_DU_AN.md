# Tài Liệu Học & Phân Tích Dự Án Personal Calendar

> Tài liệu hướng dẫn hiểu toàn bộ dự án **Personal Calendar** theo từng giai đoạn, dành cho người mới học PHP MVC.

---

## GIAI ĐOẠN 1: TỔNG QUAN DỰ ÁN

### 1. Dự án này dùng để làm gì?
**Personal Calendar** là một **ứng dụng web quản lý thời gian và năng suất cá nhân**. Thay vì chỉ ghi chép lịch hẹn đơn thuần, dự án gộp nhiều công cụ phục vụ công việc hằng ngày vào cùng một chỗ:
- Lên lịch các sự kiện/cuộc hẹn theo ngày, tuần, tháng.
- Quản lý danh sách công việc cần làm (**Tasks** – *đầu việc cần hoàn thành*) kèm hạn chót (**Deadline**).
- Theo dõi thói quen (**Habits**), nhận thông báo nhắc nhở, và chia sẻ lịch cho người khác xem hoặc cùng chỉnh sửa.

---

### 2. Đối tượng sử dụng là ai?
Dựa trên mã nguồn thực tế trong [index.php](../index.php), [header.php](../app/Views/layouts/header.php) và [AdminController.php](../app/Controllers/AdminController.php), hệ thống phục vụ 4 nhóm đối tượng:
1. **Khách vãng lai (Guest):** Người chưa đăng nhập, chỉ vào được trang Đăng nhập, Đăng ký, hoặc mở các đường dẫn lịch được chia sẻ công khai.
2. **Người dùng cá nhân (User):** Đối tượng chính. Sau khi đăng nhập, mỗi người có một không gian làm việc riêng biệt (dữ liệu được tách biệt theo mã người dùng `user_id`).
3. **Người được chia sẻ lịch / Cộng tác viên (Viewer / Editor):** Người nhận đường dẫn chia sẻ (**Share Token**) để xem lịch công khai hoặc cộng tác chỉnh sửa lịch mà không cần đăng nhập bằng tài khoản của chủ lịch.
4. **Quản trị viên (Admin):** Người có quyền quản lý danh sách người dùng (khóa/mở khóa tài khoản, đổi quyền, đặt lại mật khẩu), xem thống kê toàn hệ thống và quản lý danh mục hệ thống.

---

### 3. Dự án có những chức năng chính nào?
Dự án gồm các nhóm chức năng chính sau:
- **Xác thực & Tài khoản:** Đăng ký, đăng nhập, đăng xuất, đổi mật khẩu, cài đặt cá nhân (giao diện Sáng/Tối – *Light/Dark Mode*).
- **Quản lý Lịch trình (Events):** Xem lịch theo ngày/tuần/tháng/danh sách, thêm/sửa/xóa sự kiện, kéo thả (**Drag & Drop**) đổi ngày giờ trực tiếp trên lịch, sự kiện lặp lại (**Recurring Events**), phân loại theo danh mục màu sắc.
- **Quản lý Công việc (Tasks) & Thùng rác (Trash):** Tạo đầu việc, đặt mức độ ưu tiên và hạn hoàn thành, đánh dấu hoàn thành, lọc việc sắp tới (**Upcoming**). Khi xóa sẽ đưa vào **Thùng rác** (*Soft Delete* – xóa mềm để có thể khôi phục hoặc xóa vĩnh viễn).
- **Tìm kiếm nhanh (Live Search):** Gõ từ khóa trên thanh tìm kiếm (hoặc bấm `Ctrl + K`) để tìm ngay lịch trình/công việc mà không cần tải lại trang.
- **Bảng điều khiển & Hiệu suất (Dashboard, Habits, Statistics):** Trang **Hôm nay** tổng hợp lịch và việc trong ngày; theo dõi chuỗi thói quen hằng ngày; biểu đồ thống kê tiến độ. *(Lưu ý: tính năng đồng hồ tập trung Pomodoro hiện đã được ẩn khỏi menu giao diện chính ở commit `5b5dcb0`, nhưng các file Controller/Model/API liên quan vẫn còn trong mã nguồn).*
- **Thông báo & Nhắc nhở (Notifications):** Chuông thông báo trong web và hệ thống kiểm tra nhắc nhở tự động cho lịch sắp diễn ra.
- **Chia sẻ lịch & Gửi email (Share & Mailer):** Tạo link xem lịch công khai hoặc mời cộng tác viên qua email (kèm quyền chỉ xem hoặc được chỉnh sửa).
- **Quản trị hệ thống (Admin):** Quản lý người dùng, thống kê hệ thống, quản lý danh mục dùng chung.

---

### 4. & 5. Các công nghệ sử dụng và nhiệm vụ của từng công nghệ

Trong một ứng dụng web, có 2 phía: **Backend** (*máy chủ phía sau*, nơi xử lý logic và lưu trữ dữ liệu) và **Frontend** (*giao diện phía trước*, những gì người dùng nhìn thấy và bấm vào trên trình duyệt).

#### Nhóm công nghệ Backend (Phía máy chủ)
1. **PHP 8+:** Ngôn ngữ lập trình chính chạy trên máy chủ. Nhiệm vụ: tiếp nhận yêu cầu từ trình duyệt, kiểm tra đăng nhập/bảo mật, xử lý nghiệp vụ (thêm/sửa/xóa lịch, tính thống kê) và trả về trang HTML hoặc dữ liệu JSON (*định dạng văn bản nhẹ dùng để trao đổi dữ liệu*).
2. **MySQL:** Hệ quản trị cơ sở dữ liệu quan hệ. Nhiệm vụ: lưu trữ bền vững toàn bộ dữ liệu như tài khoản người dùng, sự kiện, công việc, danh mục, thói quen, thông báo... dưới dạng các bảng.
3. **PDO (PHP Data Objects):** Bộ thư viện tích hợp sẵn trong PHP giúp kết nối và giao tiếp với MySQL (xem trong [Database.php](../app/Core/Database.php)). Nhiệm vụ: thực thi câu lệnh SQL an toàn bằng kỹ thuật **Prepared Statement** (*câu lệnh chuẩn bị trước*) để chống bị chèn mã độc SQL.
4. **Kiến trúc MVC (Model – View – Controller):** Mô hình tổ chức code thành 3 phần tách biệt (dữ liệu – giao diện – điều phối) để mã nguồn rõ ràng, dễ bảo trì.
5. **Native PHP SMTP Mailer ([Mailer.php](../app/Core/Mailer.php)):** Bộ gửi email viết bằng PHP thuần (không cần cài thư viện ngoài) để gửi email mời cộng tác chia sẻ lịch qua giao thức SMTP (như Gmail/Zoho).

#### Nhóm công nghệ Frontend (Phía trình duyệt)
6. **HTML5 & CSS3:** HTML tạo bộ khung nội dung trang web; CSS trang trí màu sắc, bố cục, chế độ Sáng/Tối (nằm trong [style.css](../public/assets/css/style.css) và [toast.css](../public/assets/css/toast.css)).
7. **Bootstrap 5.3:** Bộ khung CSS/JS có sẵn (nhúng qua CDN trong [header.php](../app/Views/layouts/header.php) và [footer.php](../app/Views/layouts/footer.php)). Nhiệm vụ: giúp chia cột bố cục nhanh, tạo hộp thoại bật lên (**Modal**), nút bấm, form nhập liệu tương thích cả máy tính và điện thoại.
8. **JavaScript (ES6+):** Ngôn ngữ chạy trực tiếp trên trình duyệt (nằm ở [app.js](../public/assets/js/app.js), [admin.js](../public/assets/js/admin.js), [toast.js](../public/assets/js/toast.js)). Nhiệm vụ: bắt sự kiện người dùng bấm nút/gõ phím, gọi ngầm lên máy chủ bằng `fetch()` (*gửi yêu cầu ngầm không làm tải lại cả trang*), và cập nhật giao diện ngay lập tức.
9. **FullCalendar 6.1:** Thư viện JavaScript chuyên dụng để vẽ giao diện lịch tháng/tuần/ngày, hỗ trợ kéo thả sự kiện và hiển thị tiếng Việt.
10. **Chart.js 4.4:** Thư viện JavaScript dùng để vẽ các biểu đồ thống kê (ví dụ biểu đồ hiệu suất theo tuần).
11. **SweetAlert2 & FontAwesome 6.5:** SweetAlert2 tạo hộp thoại xác nhận đẹp (ví dụ hỏi xác nhận trước khi xóa); FontAwesome cung cấp các biểu tượng icon.

#### Công cụ hỗ trợ chạy & kiểm thử
12. **Node.js Runner ([package.json](../package.json), [scripts/dev.mjs](../scripts/dev.mjs)):** Công cụ dòng lệnh giúp lập trình viên gõ 1 lệnh `npm run dev` là tự bật MySQL, tự khởi tạo/cập nhật bảng dữ liệu và chạy server PHP ở cổng `8080`.

---

### 6. Kiến trúc tổng thể của dự án

Dự án đi theo mô hình **Web Server truyền thống kết hợp API JSON hiện đại** (*Hybrid MVC*):
- Toàn bộ mọi yêu cầu từ trình duyệt đều đi qua **một cửa duy nhất** là file [index.php](../index.php).
- Nếu người dùng mở một trang web (ví dụ bấm menu sang trang *Lịch* hoặc *Hôm nay*), PHP sẽ lấy dữ liệu từ MySQL rồi ghép vào file giao diện HTML và trả về **cả trang web hoàn chỉnh**.
- Nếu người dùng thao tác nhanh trên trang đang mở (ví dụ kéo thả sự kiện, gõ tìm kiếm, tick hoàn thành việc), JavaScript sẽ gọi ngầm lên các đường dẫn có tiền tố `api-...` (như `index.php?page=api-event-save`), PHP xử lý xong chỉ trả về một mẩu dữ liệu **JSON** gọn nhẹ, sau đó JavaScript tự vẽ lại đúng phần giao diện đó mà không tải lại cả trang.

#### Sơ đồ luồng tổng thể

```text
[Trình duyệt của người dùng]
  (HTML + CSS/Bootstrap + JS + FullCalendar + Chart.js)
         │
         ├─── (1) Mở trang web (VD: index.php?page=dashboard)
         │          └──► PHP trả về trang HTML hoàn chỉnh
         │
         └─── (2) Thao tác ngầm không tải lại trang (VD: fetch đến index.php?page=api-search)
                    └──► PHP trả về dữ liệu JSON để JS tự cập nhật màn hình
         │
         ▼
[Cửa ngõ điều phối: index.php]  <-- Kiểm tra đăng nhập (Auth), phân luồng (Router)
         │
         ▼
[Controller] (app/Controllers/*) <-- Tiếp nhận yêu cầu, kiểm tra dữ liệu đầu vào
         │
         ▼
[Model] (app/Models/*) + [PDO] (app/Core/Database.php) <-- Tạo câu lệnh SQL an toàn
         │
         ▼
[Cơ sở dữ liệu MySQL] <-- Lưu và truy vấn các bảng dữ liệu
```

#### Ví dụ minh họa thực tế trong dự án
Khi người dùng mở trang Lịch (`index.php?page=calendar`) và **kéo một sự kiện từ thứ Hai sang thứ Tư**:
1. Thư viện **FullCalendar** (JavaScript) trên trình duyệt nhận biết hành động kéo thả.
2. **JavaScript** ([app.js](../public/assets/js/app.js)) gửi một yêu cầu ngầm (`fetch`) kèm ngày giờ mới đến `index.php?page=api-event-time`.
3. File [index.php](../index.php) kiểm tra xem người dùng đã đăng nhập chưa, rồi chuyển yêu cầu đó cho `EventController` (`updateTime()`).
4. `EventController` gọi `Event` Model dùng **PDO** chạy câu lệnh cập nhật ngày giờ mới vào **MySQL** (chỉ cập nhật đúng sự kiện thuộc về người dùng đang đăng nhập).
5. PHP trả về JSON báo thành công -> JavaScript hiển thị thông báo nổi (*Toast*) góc màn hình báo đã lưu xong.

---

### Câu hỏi kiểm tra kiến thức (Giai đoạn 1)

1. Dự án **Personal Calendar** giải quyết những nhu cầu nào ngoài việc chỉ xem lịch?
2. Trong dự án này, **PHP + MySQL** đóng vai trò ở phía nào (Frontend hay Backend), còn **FullCalendar + Bootstrap + JavaScript** đóng vai trò ở phía nào?
3. **PDO** dùng để làm gì trong dự án, và tại sao dự án dùng PDO kết hợp *Prepared Statement* thay vì ghép chuỗi SQL trực tiếp?
4. Tại sao nói dự án kết hợp cả **trả về trang HTML** và **trả về JSON (API)**? Cho 1 ví dụ về thao tác không cần tải lại toàn bộ trang.
5. Khi người dùng truy cập bất kỳ đường dẫn nào của website (dù là xem trang hay gọi API), file PHP đầu tiên tiếp nhận yêu cầu là file nào?
