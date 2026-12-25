# Là Mộc — vận hành đơn đặt làm

## Khi chưa có bảng giá

Sale mở **Tổng quan → Tạo đơn hàng** hoặc chọn mẫu từ **Thư viện mẫu**. Chọn khách có sẵn hoặc nhập khách mới, ngày hẹn và từng mẫu. Khách gửi mẫu riêng thì cần ảnh. Điền kích thước thành phẩm theo thứ tự dài × rộng × cao (mm), màu và số lượng. Bấm **Lưu đơn**. Mã xuất hiện trong danh sách; chọn **Tất cả đơn** để bỏ lọc đơn vừa tạo.

Chưa cần tiền cọc, giá bán hoặc giữ kho. Hai nguồn giá nhà cung cấp chỉ để tra cứu và đối chiếu. Không lấy giá thành phẩm của nhà cung cấp để tính vật tư sản xuất. Các ô giá Chị Thơm giữ theo bản Excel, trang và dòng; kiểm tra đơn vị trong tài liệu gốc, đặc biệt với giá trích từ PDF.

## Khi có phôi và sơn

1. **Kho → Phôi gỗ & sơn** trên thanh điều hướng: nhập theo từng lô. Gỗ cần tên, dài × rộng × dày (mm), số phôi nguyên và đồng/phôi. Sơn cần tên và màu, số lít và đồng/lít. Giá và tồn kho là hai thông tin riêng: chỉ ghi nhập lượng kho thực nhận. Màn hình hiện tại nhập từng lô, chưa có trình đọc tự động bảng giá phôi/sơn chưa biết cấu trúc.
2. **Sale → mở mã đơn → Cập nhật mẫu**: chọn đúng lô và giá khách đã chọn. Nhập từng chi tiết cấu tạo, kích thước và số lượng trên một sản phẩm, đường cưa, số lớp, độ phủ (m²/lít/lớp) và hao hụt sơn (%). Kiểm tra cấu tạo khi tái sử dụng mẫu đã duyệt, nhất là khi đổi kích thước. Đính kèm bản vẽ PDF hoặc ảnh. **Tính dự toán** để xem trước, **Cập nhật** để lưu. Đơn đã lưu không tự đổi lô khi nhập giá mới.
3. **Quản lý → Duyệt và phân công**: đối chiếu bản vẽ, định mức và tồn; chọn thợ từng bước, nhập giá công theo giờ của ba nhóm. Khi duyệt, hệ thống tạo lệnh và giữ vật tư cho từng dòng. Nếu thiếu, kiểm tra lô khác phù hợp với lựa chọn của khách hoặc bổ sung hàng rồi cập nhật dòng trước khi duyệt.
4. **Kho → Xác nhận xuất kho**: trừ lượng đã giữ. Mỗi dòng hiện dùng một lô gỗ và một lô sơn. Khi thợ báo vượt dự toán, **Xuất bổ sung** cấp đúng phần thiếu từ lô đã duyệt nếu còn đủ. Không tự chuyển sang lô có giá khác.
5. **Sale hoặc quản lý → Bàn giao**: ghi phần phát sinh riêng của mỗi đợt, gồm số lượng, giờ, phôi và lít sơn. Nếu đợt này không dùng vật tư thì ghi 0. Không nhập lại số cộng dồn. Ví dụ bào nhận 20, giao 14 thì bào còn 6 và phay nhận được 14. Tổng giờ và vật tư đã dùng để sửa hàng vẫn tính vào chi phí thực tế.
6. **Kiểm tra**: ghi số lượng đạt hoặc trả sửa và lý do. Hàng trả sửa quay về bước cuối trước QC, cần bàn giao và kiểm lại. Khi dòng đủ số lượng đạt, kho đo phần gỗ còn dùng được và ghi nhận trong **Đối chiếu kho**. Gỗ dư tạo lô mới theo quy cách thực đo; sơn dư trả lô cũ. Không cộng cả lượng hao hụt vào tồn tái sử dụng.
7. **Sale → Bảng giá**: chỉ mở sau khi mọi dòng đủ sản lượng đạt QC. Nhập chi vận chuyển và khoản khác cho cả dòng, sau đó nhập giá bán cho **một sản phẩm**. Phân bổ phí chung một lần để tránh cộng lặp. Xem tổng cả đơn trước khi chốt. Giá đã chốt không sửa trực tiếp từ quy trình đơn cũ.
8. **Lập phiếu giao → In phiếu → Xác nhận giao hàng**: một phiếu cho toàn đơn, xuất trạng thái đã giao khi khách nhận đủ. Không dùng phiếu giao cho khách để ghi các đợt bàn giao giữa thợ.

## Quy tắc tính

- Dự toán gỗ = tổng thể tích chi tiết × sản lượng / thể tích một phôi. Số phôi cần giữ lấy theo phương án cắt thử: ưu tiên chi tiết lớn, cắt theo thớ cố định, trừ đường cưa, không tự xoay hoặc nối. Đây là ước tính để kỹ thuật kiểm tra, chưa bảo đảm phương án cắt tối ưu.
- Sơn dự kiến = tổng diện tích 6 mặt từng chi tiết (m²) × số lớp × (1 + hao hụt / 100) / độ phủ. Kho cấp theo 0,01 lít, làm tròn lên. Giá sơn căn cứ số lít thực dùng ghi tới 0,001 lít.
- Giá gợi ý cả dòng = phôi thực dùng × giá mỗi phôi × 1,5 + tổng (giờ thực tế mỗi nhóm × đơn giá giờ nhóm) + lít sơn thực dùng × giá mỗi lít + vận chuyển + chi khác. Hệ số 1,5 chỉ áp dụng một lần cho gỗ. Giá bán cả đơn = tổng (giá Sale chốt mỗi sản phẩm × số lượng từng dòng).
- Ví dụ minh họa: thực dùng 1,2 phôi giá 1.000.000 đ/phôi thì tiền gỗ là 1.800.000 đ. Nếu cắt đủ từ 2 phôi, kho giữ 2. Chênh lệch 0,8 phôi gồm cả phần có thể dùng lại và phần hao hụt. Kho chỉ nhập lại phần đo được và còn sử dụng được.
- Tiến độ một bước = số đã giao / số đặt của dòng. Tiến độ sản xuất của dòng là trung bình các bước được giao và QC; tiến độ đơn tính theo số lượng từng dòng. Giao khách có cột riêng. Ví dụ 14/20 = 70% tại bước đó, chưa có nghĩa toàn đơn hoàn thành 70%.

## Thay đổi và tác động

| Thay đổi | Lý do và tác dụng đối với xưởng | Liên kết với phần khác |
|---|---|---|
| Trang đăng nhập, logo, biểu mẫu giữa màn hình | Nhận diện đúng thương hiệu, giữ danh sách bên dưới khi nhập. Mã sinh lúc lưu giảm nhập sai; các giá trị phân loại dùng danh sách chọn. | Dùng chung cho biểu mẫu dữ liệu, màn hình nghiệp vụ và đề xuất BOM. Tên, ghi chú, số đo vẫn nhập tay. |
| Thư viện mẫu và nhiều mẫu trong một đơn | Sale tra mẫu có sẵn hoặc lưu ảnh khách gửi, tránh gộp nhầm quy cách. | Từng mẫu có bản vẽ, dự toán, lệnh, số lượng và giá riêng; cùng khách, ngày hẹn và phiếu giao. |
| Kho phôi, sơn, mẫu cấu tạo và duyệt kỹ thuật | Phân biệt lượng sử dụng và số phôi nguyên phải chuẩn bị. Cảnh báo khi nhiều dòng dùng chung một lô. | Dùng tồn thực trừ phần đã giữ; giữ và xuất là hai thao tác riêng. Giá nhà cung cấp không tự điền giá sản xuất. |
| Phân công và tài khoản thợ | Thợ xem đúng việc, bản vẽ và số lượng còn làm trên điện thoại. | Quản trị chọn nhân viên đang làm việc cho tài khoản Xưởng. Thợ chỉ đọc, không thấy giá và thông tin khách. Sale/quản lý ghi thay, có lịch sử người giao, người nhận và người nhập. |
| Bàn giao từng đợt và QC | Bước kế tiếp có thể nhận từng phần, tránh đợi đủ cả đơn hoặc giao vượt lượng đã nhận. | 05: cắt, bào, phay, làm mộng, lắp ráp, chà nhám. 06: sơn, phủ bảo vệ; lắp phụ kiện và đệm khi có phân công. Nhật ký công, kiểm tra và tiến độ cập nhật theo đợt. |
| Đối chiếu kho và tính giá sau sản xuất | Giữ dự toán ban đầu để đối chiếu số dùng thực; quản lý phần dư và chi phí sửa. | Giá giờ theo nhóm, không dùng lương từng người. Sale quyết định giá. Cập nhật đơn và chi tiết khi chốt, lập phiếu sau đó. |
| Tổng quan tiến độ, cảnh báo, phiếu giao | Quản lý lọc khách, đơn, tháng, trạng thái và xem điểm chậm theo công đoạn. | Xác nhận giao cập nhật số đã giao và trạng thái. Các chỉ số bàn giao nội bộ của hệ thống cũ vẫn tách riêng với giao khách. |
| Trợ lý AI | Tra cứu rủi ro và đề xuất định mức để quản lý xem xét. | Dùng cấu hình OpenAI-compatible trong `.env`; thiếu khóa hoặc dịch vụ lỗi thì phân tích nội bộ. Nhận diện ảnh cần mô hình hỗ trợ ảnh. Duyệt đề xuất ghi nhận quyết định, không tự đổi giá, tồn hay lịch. |
| Gỡ Đánh giá KPI | Bỏ chấm điểm, khóa kỳ đánh giá và theo dõi cải thiện để giảm thao tác ngoài sản xuất. | Giữ chỉ số vận hành, báo cáo, kỳ kế toán và số liệu lịch sử. |
| Gỡ Hỗ trợ quyết định | Bỏ cấu hình biểu đồ, dự báo và quy trình xử lý cảnh báo chuyên biệt trùng nhu cầu theo dõi. | Giữ cảnh báo thiếu vật tư, chậm đơn, báo cáo và hỏi đáp AI. |
| Gỡ Bù trừ lợi nhuận quý | Bỏ mô phỏng và chốt bù trừ quý để tập trung vào chi phí thực của đơn. | Giữ chi phí, hoạt động nội bộ và bảng dữ liệu cũ. |

## Lưu ý triển khai

Schema nền đã được hợp nhất cho cơ sở dữ liệu khởi tạo mới; hai migration sau thêm dữ liệu xưởng và liên kết thợ. Không chạy `migrate:fresh` trên cơ sở dữ liệu đang vận hành. Kiểm thử tự động dùng SQLite trong bộ nhớ hoặc cơ sở dữ liệu MariaDB thử nghiệm riêng có thể xóa tạo lại. Tệp ảnh và bản vẽ khách nằm trên ổ lưu trữ riêng của Laravel; cần lưu cả tệp lẫn cơ sở dữ liệu khi sao lưu.
