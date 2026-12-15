<?php

/*
|--------------------------------------------------------------------------
| Quy trình quản trị đơn hàng hàng rời — TO-BE V3.3
|--------------------------------------------------------------------------
| Cấu hình dùng chung cho API, giao diện và cổng kiểm soát.
| Mã trạng thái giữ dạng ASCII để ổn định khi lưu trữ.
*/

return [
    'version' => 'V3.3',

    'stages' => [
        1 => ['ten' => 'Tiếp nhận nhu cầu', 'bo_phan' => 'Sales', 'mo_ta' => 'Ghi nhận nhu cầu vào hồ sơ cơ hội bán hàng dùng chung.'],
        2 => ['ten' => 'Tư vấn và làm rõ nhu cầu', 'bo_phan' => 'Sales · Supply', 'mo_ta' => 'Tư vấn mẫu, quy cách, số lượng, hạn giao; kiểm tra tồn khả dụng và khả năng cung ứng.'],
        3 => ['ten' => 'Xác nhận đơn hàng và báo giá', 'bo_phan' => 'Sales · Kế toán', 'mo_ta' => 'Lập báo giá, thống nhất giá và điều kiện thanh toán trước khi xác nhận đơn chính thức.'],
        4 => ['ten' => 'Xác nhận đặt cọc và bàn giao', 'bo_phan' => 'Sales · Kế toán · Supply', 'mo_ta' => 'Kế toán xác nhận khoản đã nhận; Sales bàn giao hồ sơ đủ điều kiện cho Supply.'],
        5 => ['ten' => 'Lựa chọn phương án và lập kế hoạch', 'bo_phan' => 'Sales · Supply', 'mo_ta' => 'Đánh giá Make/Buy/Hybrid theo 6 tiêu chí; chốt trách nhiệm, mốc tiến độ.'],
        6 => ['ten' => 'Triển khai cung ứng', 'bo_phan' => 'Xưởng · Thu mua', 'mo_ta' => 'Theo dõi tiến độ, chi phí và xử lý phát sinh theo từng dòng đơn hàng.'],
        7 => ['ten' => 'Giao hàng và lắp đặt', 'bo_phan' => 'Sales · Giao hàng', 'mo_ta' => 'Kiểm tra hàng trước giao, giao nhiều đợt nếu cần, ghi nhận kết quả giao nhận.'],
        8 => ['ten' => 'Nghiệm thu và bàn giao', 'bo_phan' => 'Sales · Kế toán · Supply', 'mo_ta' => 'Phân biệt đã giao, đã nghiệm thu và đã thanh toán; xử lý công nợ nếu có.'],
        9 => ['ten' => 'Đổi trả và bảo hành', 'bo_phan' => 'Sales · Kỹ thuật · Supply', 'mo_ta' => 'Ghi nhận phản ánh, phân loại nguyên nhân, xác định đầu mối xử lý và lưu hồ sơ.'],
    ],

    /*
    | Cổng kiểm soát: sau_giai_doan là mốc tối thiểu đạt được khi cổng được xác nhận.
    | vai_tro là đầu mối chịu trách nhiệm xác nhận chính.
    */
    'gates' => [
        'CG01' => [
            'ten' => 'Thông tin đơn hàng và căn cứ tính giá',
            'giai_doan' => 2, 'sau_giai_doan' => 3, 'vai_tro' => 'Sales',
            'dieu_kien' => 'Khách hàng, dòng sản phẩm, số lượng, hạn giao và căn cứ giá đã đủ.',
        ],
        'CG02' => [
            'ten' => 'Khả năng đáp ứng yêu cầu và hạn giao',
            'giai_doan' => 2, 'sau_giai_doan' => 3, 'vai_tro' => 'Supply',
            'dieu_kien' => 'Từng dòng có tồn khả dụng, phương án cung ứng hoặc xác nhận khả năng đáp ứng.',
        ],
        'CG03' => [
            'ten' => 'Xác nhận đơn hàng và đặt cọc',
            'giai_doan' => 3, 'sau_giai_doan' => 4, 'vai_tro' => 'Sales · Kế toán',
            'dieu_kien' => 'Báo giá đã duyệt; khoản cọc bắt buộc đã được Kế toán xác nhận.',
        ],
        'CG04' => [
            'ten' => 'Hồ sơ bàn giao Sales – Supply',
            'giai_doan' => 4, 'sau_giai_doan' => 5, 'vai_tro' => 'Supply',
            'dieu_kien' => 'Bàn giao TH2 đã được Supply tiếp nhận, đủ dữ liệu bắt buộc.',
        ],
        'CG05' => [
            'ten' => 'Xác nhận kế hoạch cung ứng',
            'giai_doan' => 5, 'sau_giai_doan' => 6, 'vai_tro' => 'Sales · Supply',
            'dieu_kien' => 'Phương án Make/Buy/Hybrid, trách nhiệm và mốc tiến độ đã được duyệt.',
        ],
        'CG06' => [
            'ten' => 'Xác nhận phương án xử lý phát sinh',
            'giai_doan' => 6, 'sau_giai_doan' => 7, 'vai_tro' => 'Sales · Supply',
            'dieu_kien' => 'Không còn phát sinh mở; thay đổi ảnh hưởng cam kết đã được khách thống nhất.',
        ],
        'CG07' => [
            'ten' => 'Kiểm tra hàng trước khi giao',
            'giai_doan' => 7, 'sau_giai_doan' => 8, 'vai_tro' => 'Sales · Xưởng · Thu mua',
            'dieu_kien' => 'Các dòng đã đủ hàng/giữ hàng; chất lượng đạt; hồ sơ giao hàng sẵn sàng.',
        ],
        'CG08' => [
            'ten' => 'Giao hàng, thanh toán và hồ sơ',
            'giai_doan' => 8, 'sau_giai_doan' => 9, 'vai_tro' => 'Sales · Kế toán',
            'dieu_kien' => 'Đã giao đủ, nghiệm thu đạt, thanh toán đủ hoặc được duyệt công nợ.',
        ],
    ],

    /*
    | 5 nhóm tích hợp Sales – Supply. Mỗi nhóm trả lời 10 câu hỏi quản trị.
    */
    'integrations' => [
        'TH1' => [
            'ten' => 'Thông tin và khả năng cung ứng',
            'giai_doan' => '2–3',
            'cau_hoi' => [
                'Điều kiện kích hoạt: đơn đặc biệt, đơn lớn, đơn gấp hoặc cần tham vấn khả năng cung ứng.',
                'Người khởi tạo: Sales phụ trách cơ hội/đơn hàng.',
                'Người tiếp nhận: đầu mối Supply (Xưởng hoặc Thu mua theo phương án).',
                'Đầu vào: mã cơ hội, sản phẩm, quy cách, số lượng, hạn giao, yêu cầu đặc biệt.',
                'Công việc: kiểm tra tồn khả dụng, năng lực xưởng/NCC, thời gian dự kiến.',
                'Đầu ra: khả năng đáp ứng dự kiến và thời gian dự kiến (chưa phải cam kết).',
                'Quyết định: Supply xác nhận khả năng; Sales quyết định tư vấn khách.',
                'Thời hạn phản hồi: theo mức độ phức tạp (mặc định 4 giờ làm việc).',
                'Ngoại lệ: không đáp ứng được thì Sales trao đổi lại hoặc kết thúc cơ hội.',
                'Công cụ: hồ sơ đơn hàng dùng chung và bàn giao TH1 trên hệ thống.',
            ],
        ],
        'TH2' => [
            'ten' => 'Bàn giao thông tin, công việc và trách nhiệm',
            'giai_doan' => '4–5',
            'cau_hoi' => [
                'Điều kiện kích hoạt: đơn đã xác nhận, đủ điều kiện triển khai (CG03 đạt).',
                'Người khởi tạo: Sales phụ trách đơn hàng.',
                'Người tiếp nhận: đầu mối điều phối Supply.',
                'Đầu vào: mã đơn, mã sản phẩm, số lượng, quy cách, hình ảnh, hạn giao, yêu cầu đặc biệt.',
                'Công việc: kiểm tra hồ sơ, xác nhận tiếp nhận hoặc yêu cầu bổ sung.',
                'Đầu ra: yêu cầu cung ứng đã được xác nhận tiếp nhận.',
                'Quyết định: Supply chấp nhận/yêu cầu bổ sung; Sales chịu trách nhiệm bổ sung.',
                'Thời hạn phản hồi: theo mức độ phức tạp (mặc định 4 giờ làm việc).',
                'Ngoại lệ: thiếu thông tin, sai quy cách, trùng yêu cầu, không khả thi.',
                'Công cụ: hồ sơ đơn hàng chung; bàn giao TH2 có checklist bắt buộc.',
            ],
            'checklist_bat_buoc' => [
                'ma_don' => 'Mã đơn hàng',
                'san_pham' => 'Mã sản phẩm / phiên bản',
                'so_luong' => 'Số lượng',
                'quy_cach' => 'Quy cách / màu sắc / kích thước',
                'hinh_anh' => 'Hình ảnh hoặc bản vẽ',
                'han_giao' => 'Hạn giao đã cam kết',
                'yeu_cau_dac_biet' => 'Yêu cầu đặc biệt',
            ],
        ],
        'TH3' => [
            'ten' => 'Ra quyết định và lập kế hoạch cung ứng',
            'giai_doan' => '5',
            'cau_hoi' => [
                'Điều kiện kích hoạt: hồ sơ bàn giao TH2 đã được tiếp nhận.',
                'Người khởi tạo: Supply (Xưởng/Thu mua).',
                'Người tiếp nhận: Sales và quản lý Supply.',
                'Đầu vào: yêu cầu cung ứng, tồn khả dụng, năng lực, chi phí, rủi ro.',
                'Công việc: chấm 6 tiêu chí Make/Buy/Hybrid; lập trách nhiệm và mốc tiến độ.',
                'Đầu ra: quyết định phương án và kế hoạch cung ứng được xác nhận.',
                'Quyết định: Sales và Supply cùng xác nhận; quản lý phê duyệt nếu vượt thẩm quyền.',
                'Thời hạn phản hồi: mặc định 8 giờ làm việc với đơn tiêu chuẩn.',
                'Ngoại lệ: không đạt cam kết thì thương lượng lại, tăng chi phí hoặc hủy đơn có kiểm soát.',
                'Công cụ: bảng quyết định cung ứng và bàn giao TH3.',
            ],
        ],
        'TH4' => [
            'ten' => 'Theo dõi tiến độ và xử lý phát sinh',
            'giai_doan' => '6',
            'cau_hoi' => [
                'Điều kiện kích hoạt: có rủi ro, trễ mốc, thiếu vật tư, thay đổi yêu cầu hoặc phát sinh chi phí.',
                'Người khởi tạo: bất kỳ bên nào phát hiện (Sales, Xưởng, Thu mua).',
                'Người tiếp nhận: đầu mối Supply và Sales phụ trách đơn.',
                'Đầu vào: mã đơn/dòng, mốc bị ảnh hưởng, nguyên nhân, ảnh hưởng cam kết.',
                'Công việc: đánh giá ảnh hưởng, đề xuất phương án, xác nhận với khách nếu cần.',
                'Đầu ra: phương án xử lý đã xác nhận và mốc tiến độ cập nhật.',
                'Quyết định: Sales và Supply cùng xác nhận; khách xác nhận nếu đổi cam kết.',
                'Thời hạn phản hồi: mặc định 4 giờ làm việc kể từ khi ghi nhận.',
                'Ngoại lệ: chưa xác nhận thì Supply đánh giá lại; không để vòng lặp vô thời hạn.',
                'Công cụ: bàn giao TH4, nhật ký điều chỉnh và trạng thái dòng đơn.',
            ],
        ],
        'TH5' => [
            'ten' => 'Bàn giao hàng hóa, phản hồi kết quả nghiệm thu',
            'giai_doan' => '7–8',
            'cau_hoi' => [
                'Điều kiện kích hoạt: hàng đã tập kết đủ và Sales kiểm tra trước giao (CG07).',
                'Người khởi tạo: Sales phụ trách giao hàng.',
                'Người tiếp nhận: Supply, kế toán và khách hàng.',
                'Đầu vào: phiếu giao hàng, kết quả kiểm tra, chứng từ thanh toán.',
                'Công việc: giao/lắp đặt, thu tiền, ghi nhận nghiệm thu và phản hồi cho Supply.',
                'Đầu ra: đã giao, đã nghiệm thu, đã thanh toán hoặc công nợ được duyệt.',
                'Quyết định: Sales xác nhận giao; Kế toán xác nhận tiền; khách xác nhận nghiệm thu.',
                'Thời hạn phản hồi: phản hồi nghiệm thu trong 24 giờ sau giao.',
                'Ngoại lệ: giao không thành công, hư hỏng, lắp đặt chưa xong thì mở xử lý tiếp.',
                'Công cụ: phiếu giao hàng nhiều đợt, bàn giao TH5 và hồ sơ thanh toán.',
            ],
        ],
    ],

    /*
    | Ba kịch bản vận hành của cùng một quy trình.
    */
    'complexity' => [
        'DON_GIAN' => [
            'ten' => 'Đơn giản',
            'mo_ta' => 'Đơn nhỏ, sản phẩm thông dụng, có thể đáp ứng từ tồn kho.',
            'gates' => ['CG01', 'CG02', 'CG03', 'CG07', 'CG08'],
        ],
        'TIEU_CHUAN' => [
            'ten' => 'Tiêu chuẩn',
            'mo_ta' => 'Đơn có cấu hình riêng nhưng không quá lớn, cần phối hợp Sales – Supply.',
            'gates' => ['CG01', 'CG02', 'CG03', 'CG04', 'CG05', 'CG07', 'CG08'],
        ],
        'PHUC_TAP' => [
            'ten' => 'Phức tạp',
            'mo_ta' => 'Đơn lớn, nhiều dòng, nhiều nguồn cung, cần kiểm soát phát sinh chặt chẽ.',
            'gates' => ['CG01', 'CG02', 'CG03', 'CG04', 'CG05', 'CG06', 'CG07', 'CG08'],
        ],
    ],

    'supply_methods' => [
        'MAKE' => 'Tự sản xuất (Make)',
        'BUY' => 'Thu mua (Buy)',
        'HYBRID' => 'Kết hợp Make + Buy',
    ],

    'supply_status' => [
        'CHO_CUNG_UNG' => 'Chờ cung ứng',
        'DANG_CUNG_UNG' => 'Đang cung ứng',
        'DU_HANG' => 'Đủ hàng',
        'DA_GIAO' => 'Đã giao',
        'HUY' => 'Đã hủy',
    ],

    'criteria' => [
        'gia_von' => ['ten' => 'Giá vốn cung ứng', 'mo_ta' => 'So sánh chi phí thực tế của Make và Buy.'],
        'thoi_gian' => ['ten' => 'Thời gian đáp ứng', 'mo_ta' => 'Khả năng đáp ứng hạn giao đã cam kết.'],
        'nang_luc' => ['ten' => 'Năng lực hiện có', 'mo_ta' => 'Công suất xưởng hoặc năng lực nhà cung cấp.'],
        'chat_luong' => ['ten' => 'Khả năng đáp ứng chất lượng', 'mo_ta' => 'Mức độ phù hợp tiêu chuẩn kỹ thuật.'],
        'von_luu_dong' => ['ten' => 'Nhu cầu vốn lưu động', 'mo_ta' => 'Ảnh hưởng dòng tiền và thời gian thu hồi vốn.'],
        'rui_ro' => ['ten' => 'Rủi ro cung ứng', 'mo_ta' => 'Mức độ ổn định nguồn cung và khả năng xử lý phát sinh.'],
    ],

    'gate_status' => [
        'CHUA_DAT' => 'Chưa đạt',
        'DA_DAT' => 'Đã đạt',
        'MIEN_TRU' => 'Miễn trừ',
    ],

    'handover_status' => [
        'CHO_TIEP_NHAN' => 'Chờ tiếp nhận',
        'DA_TIEP_NHAN' => 'Đã tiếp nhận',
        'YEU_CAU_BO_SUNG' => 'Yêu cầu bổ sung',
        'TU_CHOI' => 'Từ chối',
        'DA_DONG' => 'Đã đóng',
    ],

    'payment_status' => [
        'CHUA_THANH_TOAN' => 'Chưa thanh toán',
        'THANH_TOAN_MOT_PHAN' => 'Thanh toán một phần',
        'DA_THANH_TOAN' => 'Đã thanh toán',
        'CONG_NO' => 'Công nợ được duyệt',
    ],

    'delivery_status' => [
        'CHUA_GIAO' => 'Chưa giao',
        'GIAO_MOT_PHAN' => 'Giao một phần',
        'DA_GIAO' => 'Đã giao',
    ],

    'acceptance_status' => [
        'CHUA_NGHIEM_THU' => 'Chưa nghiệm thu',
        'DAT' => 'Đạt',
        'KHONG_DAT' => 'Không đạt',
    ],

    'payment_types' => [
        'COC' => 'Tiền cọc',
        'THANH_TOAN' => 'Thanh toán',
        'TAT_TOAN' => 'Tất toán',
        'HOAN' => 'Hoàn tiền',
    ],

    'payment_methods' => [
        'TIEN_MAT' => 'Tiền mặt',
        'CHUYEN_KHOAN' => 'Chuyển khoản',
        'THE' => 'Thẻ',
        'KHAC' => 'Khác',
    ],

    'delivery_methods' => [
        'KHACH_TU_NHAN' => 'Khách tự nhận tại cửa hàng',
        'SALES_GIAO' => 'Sales trực tiếp giao',
        'XE_CONG_TY' => 'Xe công ty giao / lắp đặt',
        'THUE_NGOAI' => 'Thuê đơn vị vận tải',
        'NCC_GIAO_THANG' => 'Nhà cung cấp giao thẳng',
    ],

    'after_sales_causes' => [
        'TU_VAN_SAI' => ['ten' => 'Tư vấn hoặc xác nhận sai yêu cầu', 'dau_moi' => 'Sales'],
        'LOI_SAN_XUAT' => ['ten' => 'Lỗi sản xuất', 'dau_moi' => 'Xưởng'],
        'LOI_HANG_MUA' => ['ten' => 'Lỗi hàng mua', 'dau_moi' => 'Thu mua – Nhà cung cấp'],
        'HU_HONG_VAN_CHUYEN' => ['ten' => 'Hư hỏng khi vận chuyển', 'dau_moi' => 'Bộ phận giao hàng'],
        'LOI_LAP_DAT' => ['ten' => 'Lỗi kỹ thuật lắp đặt', 'dau_moi' => 'Kỹ thuật'],
        'SU_DUNG_SAI' => ['ten' => 'Sử dụng sai hướng dẫn', 'dau_moi' => 'Sales – Kỹ thuật'],
    ],

    'kpi' => [
        ['ma' => 'DH01', 'ten' => 'Thời gian phản hồi khả năng cung ứng', 'nhom' => 'Tốc độ', 'don_vi' => 'giờ', 'nguon' => 'Bàn giao TH1', 'trach_nhiem' => 'Supply', 'muc_tieu' => 4, 'huong' => 'THAP_TOT'],
        ['ma' => 'DH02', 'ten' => 'Thời gian từ xác nhận đơn đến bàn giao Supply', 'nhom' => 'Tốc độ', 'don_vi' => 'giờ', 'nguon' => 'Đơn hàng + bàn giao TH2', 'trach_nhiem' => 'Sales', 'muc_tieu' => 4, 'huong' => 'THAP_TOT'],
        ['ma' => 'DH03', 'ten' => 'Tổng thời gian thực hiện đơn hàng', 'nhom' => 'Tốc độ', 'don_vi' => 'ngày', 'nguon' => 'Đơn hàng đã đóng', 'trach_nhiem' => 'Sales · Supply', 'muc_tieu' => 30, 'huong' => 'THAP_TOT'],
        ['ma' => 'DH04', 'ten' => 'Tỷ lệ hồ sơ bàn giao đạt ngay lần đầu', 'nhom' => 'Chất lượng thông tin', 'don_vi' => '%', 'nguon' => 'Bàn giao TH2', 'trach_nhiem' => 'Sales', 'muc_tieu' => 95, 'huong' => 'CAO_TOT'],
        ['ma' => 'DH05', 'ten' => 'Tỷ lệ đơn hàng phải điều chỉnh kế hoạch', 'nhom' => 'Chất lượng phối hợp', 'don_vi' => '%', 'nguon' => 'Bàn giao TH3', 'trach_nhiem' => 'Supply', 'muc_tieu' => 10, 'huong' => 'THAP_TOT'],
        ['ma' => 'DH06', 'ten' => 'Tỷ lệ đơn hàng giao đúng hạn', 'nhom' => 'Tiến độ', 'don_vi' => '%', 'nguon' => 'Phiếu giao hàng', 'trach_nhiem' => 'Sales · Supply', 'muc_tieu' => 95, 'huong' => 'CAO_TOT'],
        ['ma' => 'DH07', 'ten' => 'Tỷ lệ sản phẩm đạt kiểm tra đầu tiên', 'nhom' => 'Chất lượng cung ứng', 'don_vi' => '%', 'nguon' => 'Kiểm tra chất lượng', 'trach_nhiem' => 'Xưởng · Thu mua', 'muc_tieu' => 98, 'huong' => 'CAO_TOT'],
        ['ma' => 'DH08', 'ten' => 'Tỷ lệ đơn hàng vượt chi phí cung ứng kế hoạch', 'nhom' => 'Hiệu quả tài chính', 'don_vi' => '%', 'nguon' => 'Dòng đơn hàng', 'trach_nhiem' => 'Supply · Kế toán', 'muc_tieu' => 5, 'huong' => 'THAP_TOT'],
        ['ma' => 'DH09', 'ten' => 'Tỷ lệ đơn hàng phát sinh khiếu nại', 'nhom' => 'Dịch vụ khách hàng', 'don_vi' => '%', 'nguon' => 'Hồ sơ sau bán', 'trach_nhiem' => 'Sales', 'muc_tieu' => 3, 'huong' => 'THAP_TOT'],
        ['ma' => 'DH10', 'ten' => 'Thời gian xử lý đổi trả, bảo hành', 'nhom' => 'Sau bán hàng', 'don_vi' => 'ngày', 'nguon' => 'Hồ sơ sau bán', 'trach_nhiem' => 'Sales · Kỹ thuật', 'muc_tieu' => 7, 'huong' => 'THAP_TOT'],
    ],
];
