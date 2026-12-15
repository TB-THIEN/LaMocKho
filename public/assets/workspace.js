/* Là Mộc ERP — workspace controllers (PDM · Kho · MRP) */
(() => {
    'use strict';

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
    const metaContent = (name) => ($(`meta[name="${name}"]`)?.content || '').trim();

    let TOKEN = metaContent('api-token');
    const API_BASE = (metaContent('api-base') || '/api').replace(/\/+$/, '');
    const CSRF = metaContent('csrf-token');
    const nf = new Intl.NumberFormat('vi-VN');

    function esc(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    class ApiError extends Error {
        constructor(message, status, data) {
            super(message);
            this.status = status;
            this.data = data;
        }
    }

    function extractError(data, status) {
        if (data && typeof data === 'object') {
            if (data.errors && typeof data.errors === 'object') {
                const first = Object.values(data.errors).flat().filter(Boolean)[0];
                if (first) return first;
            }
            if (data.message) return data.message;
        }
        if (typeof data === 'string' && data && !data.includes('<html')) return data;
        return `Không thể hoàn tất yêu cầu (${status}).`;
    }

    let tokenRefresh = null;

    async function refreshSessionToken() {
        if (!tokenRefresh) {
            const base = API_BASE.replace(/\/api\/?$/, '');
            tokenRefresh = fetch(`${base}/phien/api-token`, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
                credentials: 'same-origin',
            }).then(async (response) => {
                if (!response.ok) return null;
                const data = await response.json().catch(() => null);
                if (data?.token) TOKEN = data.token;
                return data?.token || null;
            }).catch(() => null).finally(() => {
                window.setTimeout(() => { tokenRefresh = null; }, 0);
            });
        }

        return tokenRefresh;
    }

    async function parseApiResponse(response) {
        const type = response.headers.get('content-type') || '';
        return type.includes('application/json')
            ? response.json().catch(() => null)
            : response.text();
    }

    async function api(path, options = {}) {
        const headers = { Accept: 'application/json', ...(options.headers || {}) };
        if (TOKEN) headers.Authorization = `Bearer ${TOKEN}`;
        let body = options.body;
        if (body && typeof body !== 'string' && !(body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(body);
        }
        const method = (options.method || 'GET').toUpperCase();
        if (!['GET', 'HEAD'].includes(method) && CSRF) headers['X-CSRF-TOKEN'] = CSRF;

        const send = () => fetch(API_BASE + path, { ...options, method, headers, body });
        let response = await send();
        let data = await parseApiResponse(response);

        // Token web hết hạn: xin token mới rồi thử lại, tránh tải lại cả trang.
        if (response.status === 401) {
            const fresh = await refreshSessionToken();
            if (fresh) {
                headers.Authorization = `Bearer ${fresh}`;
                response = await send();
                data = await parseApiResponse(response);
            }
        }

        if (!response.ok) {
            if (response.status === 401) {
                toast('Phiên làm việc đã hết hạn. Vui lòng tải lại trang để đăng nhập lại.', 'error');
            }
            throw new ApiError(extractError(data, response.status), response.status, data);
        }
        return data;
    }

    function toast(message, type = 'success') {
        const stack = document.getElementById('toast-stack');
        if (!stack || !message) return;
        const el = document.createElement('div');
        el.className = 'toast' + (type === 'error' ? ' is-error' : type === 'info' ? ' is-info' : '');
        el.innerHTML = `<span class="toast-dot"></span><span>${esc(message)}</span>`;
        el.addEventListener('click', () => el.remove());
        stack.appendChild(el);
        window.setTimeout(() => {
            el.style.opacity = '0';
            el.style.transform = 'translateY(6px)';
            window.setTimeout(() => el.remove(), 260);
        }, 4800);
    }

    function formatMoney(value) {
        const number = Number(value);
        if (value === null || value === undefined || value === '' || !Number.isFinite(number)) return '—';
        return nf.format(Math.round(number)) + ' đ';
    }

    function formatNumber(value, digits = 0) {
        const number = Number(value);
        if (value === null || value === undefined || value === '' || !Number.isFinite(number)) return '—';
        return new Intl.NumberFormat('vi-VN', { maximumFractionDigits: digits }).format(number);
    }

    function formatDate(value) {
        if (!value) return '—';
        const text = String(value).slice(0, 10);
        if (/^\d{4}-\d{2}-\d{2}$/.test(text)) {
            const [y, m, d] = text.split('-');
            return `${d}/${m}/${y}`;
        }
        return esc(value);
    }

    function formatDateTime(value) {
        if (!value) return '—';
        const raw = String(value);
        if (raw.length <= 10) return formatDate(value);
        const date = new Date(raw.replace(' ', 'T'));
        if (Number.isNaN(date.getTime())) return esc(value);
        return `${formatDate(value)} ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    }

    const LABELS = {
        version: { NHAP: 'Nháp', CHO_DUYET: 'Chờ duyệt', DA_DUYET: 'Đã duyệt', TU_CHOI: 'Từ chối' },
        stock: { KHADUNG: 'Khả dụng', HET_KHA_DUNG: 'Hết khả dụng', DANG_GIU: 'Đang giữ', DA_XUAT: 'Đã xuất', GIAI_PHONG: 'Đã giải phóng', NHAP: 'Nháp', DA_DUYET: 'Đã duyệt', DA_DONG: 'Đã đóng' },
        mrp: { DE_XUAT: 'Đề xuất mua', TRE_HAN: 'Trễ hạn', DU_HANG: 'Đủ hàng', LOI_DINH_MUC: 'Lỗi định mức', DA_TAO_YEU_CAU: 'Đã tạo yêu cầu' },
        purchase: { NHAP: 'Nháp', CHO_DUYET: 'Chờ duyệt', DA_DUYET: 'Đã duyệt', DA_DAT: 'Đã đặt', MOT_PHAN: 'Nhận một phần', DA_NHAN: 'Đã nhận', TU_CHOI: 'Từ chối', DONG: 'Đã đóng', DANG_MUA: 'Đang mua' },
        movement: { NHAP: 'Nhập', XUAT: 'Xuất', TRA: 'Hoàn trả', DIEU_CHINH: 'Điều chỉnh', PHE_LIEU: 'Phế liệu' },
        request: { NHAP: 'Nháp', CHO_BO_SUNG: 'Chờ bổ sung', DU_THONG_TIN: 'Đủ thông tin', DA_XAC_NHAN: 'Đã xác nhận', TU_CHOI: 'Từ chối', DONG: 'Đã đóng' },
        order: { NHAP: 'Nháp', CHOT: 'Đã chốt', DANG_SAN_XUAT: 'Đang sản xuất', CHO_GIAO: 'Chờ giao', DA_GIAO: 'Đã giao', HUY: 'Đã hủy' },
        work: { NHAP: 'Nháp', CHO_VAT_TU: 'Chờ vật tư', SAN_SANG: 'Sẵn sàng', DANG_LAM: 'Đang sản xuất', CHO_NGHIEM_THU: 'Chờ nghiệm thu', DONG: 'Đã đóng', HUY: 'Đã hủy' },
        task: { CHUA_LAM: 'Chưa làm', DANG_LAM: 'Đang làm', DA_XONG: 'Đã xong' },
        schedule: { DU_KIEN: 'Dự kiến', DA_XAC_NHAN: 'Đã xác nhận', HOAN_THANH: 'Hoàn thành' },
        attendance: { DU_MAT: 'Đủ mặt', VANG_CO_PHEP: 'Vắng có phép', VANG_KHONG_PHEP: 'Vắng không phép' },
        skill: { THAP: 'Thấp', TRUNG_BINH: 'Trung bình', CAO: 'Cao', CHUYEN_GIA: 'Chuyên gia' },
        price: { DE_XUAT: 'Đề xuất', THUONG_LUONG: 'Thương lượng', DA_DUYET: 'Đã duyệt', TU_CHOI: 'Từ chối' },
        day_type: { LAM_VIEC: 'Làm việc', NGHI: 'Nghỉ', PHEP: 'Nghỉ phép' },
        labor: { TRUC_TIEP: 'Trực tiếp', CHUAN_BI: 'Chuẩn bị', LAM_LAI: 'Làm lại', BAO_HANH: 'Bảo hành', NOI_BO: 'Nội bộ', BAO_DUONG: 'Bảo dưỡng', DAO_TAO: 'Đào tạo' },
        group: { CHINH: 'Chính', PHU: 'Phụ', SON: 'Sơn' },
        priority: { THAP: 'Thấp', BINH_THUONG: 'Bình thường', CAO: 'Cao', GAP: 'Gấp' },
        request_type: { SAN_XUAT_MOI: 'Sản xuất mới', PHUC_CHE: 'Phục chế', SHOWROOM: 'Showroom', BAO_HANH: 'Bảo hành', BAO_DUONG: 'Bảo dưỡng', HO_TRO: 'Hỗ trợ nội bộ' },
        customer_type: { CA_NHAN: 'Cá nhân', DOANH_NGHIEP: 'Doanh nghiệp', DAI_LY: 'Đại lý' },
        active: { HOAT_DONG: 'Hoạt động', TAM_DUNG: 'Tạm dừng', KHOA: 'Đã khóa' },
        line: { CHO: 'Chờ', CHOT: 'Đã chốt', DA_XAC_NHAN: 'Đã xác nhận', DA_GIAO: 'Đã giao', HUY: 'Đã hủy' },
        quality: { CHO_KIEM: 'Chờ kiểm', DAT: 'Đạt', KHONG_DAT: 'Không đạt' },
        defect: { MO: 'Đang mở', DA_XU_LY: 'Đã xử lý' },
        delivery: { CHO_NGHIEM_THU: 'Chờ nghiệm thu', DA_NHAN: 'Đã nhận', TU_CHOI: 'Từ chối' },
        incident: { LAM_LAI: 'Làm lại', BAO_HANH: 'Bảo hành', THAY_DOI: 'Thay đổi yêu cầu', PHUC_CHE: 'Phục chế' },
        share: { DE_XUAT: 'Đề xuất', DA_DUYET: 'Đã duyệt', TU_CHOI: 'Từ chối' },
        responsibility: { XUONG: 'Xưởng', KHACH: 'Khách hàng', NHAN_VIEN: 'Nhân viên', BAO_HIEM: 'Bảo hiểm', KHAC: 'Khác' },
        record: { NHAP: 'Nháp', CHO_DUYET: 'Chờ duyệt', DA_DUYET: 'Đã duyệt', TU_CHOI: 'Từ chối', DONG: 'Đã đóng' },
        period_type: { THANG: 'Tháng', QUY: 'Quý', NAM: 'Năm' },
        period: { MO: 'Đang mở', DA_CHOT: 'Đã chốt' },
        cost_object: { LENH: 'Lệnh sản xuất', DON_HANG: 'Đơn hàng', SAN_PHAM: 'Sản phẩm', XUONG: 'Toàn xưởng', KHAC: 'Khác' },
        role_assign: { ADMIN: 'Quản trị viên', QUAN_LY: 'Quản lý xưởng', SALE: 'Kinh doanh', KHO: 'Thủ kho', THU_MUA: 'Thu mua', XUONG: 'Xưởng sản xuất', KE_TOAN: 'Kế toán' },
        quote_state: {
            NHAP: 'Nháp', TINH_DU_TOAN: 'Đã tính dự toán', XUONG_DE_XUAT: 'Xưởng đề xuất',
            THUONG_LUONG: 'Đang thương lượng', THONG_NHAT: 'Đã thống nhất', CHO_DUYET: 'Chờ duyệt',
            DA_DUYET: 'Đã duyệt', TRA_SUA: 'Trả sửa', TU_CHOI: 'Từ chối',
        },
        cost_line_type: { NVL: 'Nguyên vật liệu', NHAN_CONG: 'Nhân công', VAN_CHUYEN: 'Vận chuyển', MAY_MOC: 'Máy móc', QUAN_LY: 'Chi phí quản lý', KHAC: 'Khác' },
        offer_side: { HE_THONG: 'Hệ thống', XUONG: 'Xưởng', VP: 'Văn phòng' },
        approval_decision: { DUYET: 'Duyệt', TRA_SUA: 'Trả sửa', TU_CHOI: 'Từ chối' },
        case_type: { BAO_HANH: 'Bảo hành', LAM_LAI: 'Làm lại', THAY_DOI: 'Thay đổi yêu cầu', PHUC_CHE: 'Phục chế có thu phí' },
        case_state: {
            MOI: 'Mới tiếp nhận', DANG_DANH_GIA: 'Đang đánh giá', CHO_DUYET: 'Chờ duyệt',
            DA_DUYET: 'Đã duyệt', DANG_THUC_HIEN: 'Đang thực hiện', CHO_NGHIEM_THU: 'Chờ nghiệm thu',
            HOAN_THANH: 'Hoàn thành', DONG: 'Đã đóng', TU_CHOI: 'Từ chối',
        },
        cause_group: {
            NGUYEN_LIEU: 'Nguyên liệu', TAY_NGHE: 'Tay nghề', MAY_MOC: 'Máy móc', THIET_KE: 'Thiết kế',
            VAN_CHUYEN: 'Vận chuyển', KHACH_HANG: 'Khách hàng', NHA_CUNG_CAP: 'Nhà cung cấp', CHUA_XAC_DINH: 'Chưa xác định',
        },
        severity: { THAP: 'Thấp', TRUNG_BINH: 'Trung bình', CAO: 'Cao', NGHIEM_TRONG: 'Nghiêm trọng' },
        cause_state: { CHUA_XAC_DINH: 'Chưa xác định', DA_XAC_DINH: 'Đã xác định', DA_BAC_BO: 'Đã bác bỏ' },
        case_party: { XUONG: 'Xưởng', VP: 'Văn phòng', KHACH_HANG: 'Khách hàng', NHA_CUNG_CAP: 'Nhà cung cấp', BAO_HIEM: 'Bảo hiểm' },
        allocation_state: { CHO_XAC_NHAN: 'Chờ xác nhận', DA_XAC_NHAN: 'Đã xác nhận', TU_CHOI: 'Từ chối' },
        rework_state: { CHUA_LAM: 'Chưa làm', DANG_LAM: 'Đang làm', HOAN_THANH: 'Hoàn thành', HUY: 'Đã hủy' },
        rework_result: { DAT: 'Đạt', KHONG_DAT: 'Không đạt' },
        kpi_scope: {
            XUONG: 'Toàn xưởng', NHOM: 'Nhóm thợ', CONG_DOAN: 'Công đoạn',
            LENH: 'Lệnh sản xuất', NHAN_VIEN: 'Cá nhân', DON_HANG: 'Đơn hàng',
        },
        kpi_source: {
            LENH_CONG: 'Định mức & giờ công lệnh', NHAT_KY_CONG: 'Nhật ký giờ công',
            KIEM_TRA: 'Kiểm tra chất lượng', CHI_PHI: 'Chi phí & phân bổ',
            BAN_GIAO: 'Bàn giao nội bộ', DON_HANG: 'Đơn hàng', BAO_HANH: 'Bảo hành / làm lại',
            NHAP_TAY: 'Nhập có xác nhận',
        },
        kpi_formula: {
            NANG_SUAT_GIO: 'Năng suất giờ', TY_LE_DAT: 'Tỷ lệ đạt', TY_LE_LOI: 'Tỷ lệ lỗi',
            GIO_THUC_TE: 'Tổng giờ thực tế', GIO_DINH_MUC: 'Tổng giờ định mức', CHI_PHI: 'Tổng chi phí',
            GIA_TRI_BAN_GIAO: 'Giá trị bàn giao', DOANH_THU: 'Doanh thu', TIEN_DO_LENH: 'Tiến độ lệnh',
            CHI_PHI_BAO_HANH: 'Chi phí bảo hành', NHAP_TAY: 'Nhập tay có xác nhận',
        },
        kpi_direction: { CAO_TOT: 'Cao là tốt', CAO_XAU: 'Cao là xấu' },
        kpi_data_state: {
            THUC_TE: 'Thực tế', DU_BAO: 'Dự báo', TAM_TINH: 'Tạm tính', THIEU_DU_LIEU: 'Thiếu dữ liệu',
        },
        kpi_eval: {
            TOT: 'Tốt', TRONG_NGUONG: 'Trong ngưỡng',
            CAN_CAI_THIEN: 'Cần cải thiện', CHUA_DU_DU_LIEU: 'Chưa đủ dữ liệu',
        },
        kpi_group: {
            NHAN_SU: 'Nhân sự & năng suất', CHAT_LUONG: 'Chất lượng',
            TIEN_DO: 'Tiến độ', TAI_CHINH: 'Tài chính', KHACH_HANG: 'Khách hàng',
        },
        improvement_state: {
            DE_XUAT: 'Đề xuất', DANG_LAM: 'Đang thực hiện', CHO_KET_QUA: 'Chờ kết quả',
            HOAN_THANH: 'Hoàn thành', HUY: 'Đã hủy',
        },
        note_visibility: { NOI_BO: 'Nội bộ', QUAN_LY: 'Quản lý', ADMIN: 'Quản trị' },
        widget_type: { KPI: 'Chỉ số', CHART: 'Biểu đồ', TABLE: 'Bảng', ALERT: 'Cảnh báo' },
        widget_size: { NHO: 'Nhỏ', VUA: 'Vừa', RONG: 'Rộng' },
        alert_state: { MO: 'Đang mở', DA_XEM: 'Đã xem', DA_XU_LY: 'Đã xử lý', BO_QUA: 'Bỏ qua' },
        alert_level: { THAP: 'Thấp', TRUNG_BINH: 'Trung bình', CAO: 'Cao', NGHIEM_TRONG: 'Nghiêm trọng' },
        internal_party: { XUONG: 'Xưởng', VP: 'Văn phòng' },
        internal_price_state: { NHAP: 'Nháp', CHO_DUYET: 'Chờ duyệt', DA_DUYET: 'Đã duyệt', TRA_SUA: 'Trả sửa', TU_CHOI: 'Từ chối' },
        cost_scope: { XUONG: 'Xưởng', VP: 'Văn phòng' },
        cost_category_kind: { TRUC_TIEP: 'Trực tiếp', GIAN_TIEP: 'Gián tiếp' },
        cost_reliability: { CHAC_CHAN: 'Chắc chắn', TAM_TINH: 'Tạm tính' },
        profit_scope: { XUONG: 'Xưởng', VP: 'Văn phòng', TOAN_LM: 'Toàn Là Mộc' },
        acceptance_state: { DA_CHAP_NHAN: 'Đã chấp nhận', HUY: 'Đã hủy' },
        quarter_state: { MO: 'Đang mở', DA_CHOT: 'Đã chốt' },
        result_type: { DOANH_THU: 'Doanh thu', CHI_PHI: 'Chi phí', TIEN_COC: 'Tiền cọc (dòng tiền)' },
        forecast_state: { DU_KIEN: 'Dự kiến', CHOT: 'Đã chốt', CHUYEN_KY: 'Chuyển kỳ', HUY: 'Đã hủy' },
        forecast_confidence: { CAO: 'Cao', TRUNG_BINH: 'Trung bình', THAP: 'Thấp' },
        intake_state: { NHAP: 'Nháp', CHO_DUYET: 'Chờ duyệt', DA_DUYET: 'Đã duyệt', TRA_SUA: 'Trả sửa', TU_CHOI: 'Từ chối' },
        commitment_state: { DU_KIEN: 'Dự kiến', DA_XAC_NHAN: 'Đã xác nhận', THAY_DOI: 'Đã thay đổi', HUY: 'Đã hủy' },
        aps_state: { DU_KIEN: 'Dự kiến', CHO_DUYET: 'Chờ duyệt', DA_XAC_NHAN: 'Đã xác nhận', HOAN_THANH: 'Hoàn thành', HUY: 'Đã hủy' },
        aps_task_state: { DU_KIEN: 'Dự kiến', DANG_LAM: 'Đang làm', HOAN_THANH: 'Hoàn thành', HUY: 'Đã hủy' },
        mes_state: { CHUA_LAM: 'Chưa làm', DANG_LAM: 'Đang làm', CHO: 'Đang chờ', DA_XONG: 'Đã xong', HUY: 'Đã hủy' },
        mes_log_state: { NHAP: 'Chờ xác nhận', DA_XAC_NHAN: 'Đã xác nhận', TRA_SUA: 'Trả sửa' },
        issue_type: { CHO_NGUYEN_LIEU: 'Chờ nguyên liệu', CHO_MAY: 'Chờ máy', HONG_DUNG_CU: 'Hỏng dụng cụ', THIEU_NHAN_LUC: 'Thiếu nhân lực', KHAC: 'Khác' },
        issue_state: { MO: 'Đang mở', DA_XU_LY: 'Đã xử lý' },
        complexity: { DON_GIAN: 'Đơn giản', TIEU_CHUAN: 'Tiêu chuẩn', PHUC_TAP: 'Phức tạp' },
        gate_status: { CHUA_DAT: 'Chưa đạt', DA_DAT: 'Đã đạt', MIEN_TRU: 'Miễn trừ' },
        handover_status: { CHO_TIEP_NHAN: 'Chờ tiếp nhận', DA_TIEP_NHAN: 'Đã tiếp nhận', YEU_CAU_BO_SUNG: 'Yêu cầu bổ sung', TU_CHOI: 'Từ chối', DA_DONG: 'Đã đóng' },
        payment_status: { CHUA_THANH_TOAN: 'Chưa thanh toán', THANH_TOAN_MOT_PHAN: 'Thanh toán một phần', DA_THANH_TOAN: 'Đã thanh toán', CONG_NO: 'Công nợ được duyệt' },
        payment_record_status: { CHO_XAC_NHAN: 'Chờ xác nhận', DA_XAC_NHAN: 'Đã xác nhận', TU_CHOI: 'Từ chối' },
        delivery_status: { CHUA_GIAO: 'Chưa giao', GIAO_MOT_PHAN: 'Giao một phần', DA_GIAO: 'Đã giao' },
        acceptance_status: { CHUA_NGHIEM_THU: 'Chưa nghiệm thu', DAT: 'Đạt', KHONG_DAT: 'Không đạt' },
        supply_method: { MAKE: 'Tự sản xuất', BUY: 'Thu mua', HYBRID: 'Make + Buy' },
        supply_status: { CHO_CUNG_UNG: 'Chờ cung ứng', DANG_CUNG_UNG: 'Đang cung ứng', DU_HANG: 'Đủ hàng', DA_GIAO: 'Đã giao', HUY: 'Đã hủy' },
        hold_status: { DANG_GIU: 'Đang giữ', DA_XUAT: 'Đã xuất', DA_NHA: 'Đã nhả' },
        payment_type: { COC: 'Tiền cọc', THANH_TOAN: 'Thanh toán', TAT_TOAN: 'Tất toán', HOAN: 'Hoàn tiền' },
        payment_method: { TIEN_MAT: 'Tiền mặt', CHUYEN_KHOAN: 'Chuyển khoản', THE: 'Thẻ', KHAC: 'Khác' },
        delivery_method: { KHACH_TU_NHAN: 'Khách tự nhận', SALES_GIAO: 'Sales trực tiếp giao', XE_CONG_TY: 'Xe công ty giao / lắp đặt', THUE_NGOAI: 'Thuê vận tải', NCC_GIAO_THANG: 'NCC giao thẳng' },
        after_sales_cause: { TU_VAN_SAI: 'Tư vấn / xác nhận sai', LOI_SAN_XUAT: 'Lỗi sản xuất', LOI_HANG_MUA: 'Lỗi hàng mua', HU_HONG_VAN_CHUYEN: 'Hư hỏng vận chuyển', LOI_LAP_DAT: 'Lỗi lắp đặt', SU_DUNG_SAI: 'Sử dụng sai' },
        after_sales_type: { BAO_HANH: 'Bảo hành', DOI_TRA: 'Đổi trả' },
        after_sales_state: { MOI: 'Mới tiếp nhận', DANG_DANH_GIA: 'Đang đánh giá', CHO_DUYET: 'Chờ duyệt', DA_DUYET: 'Đã duyệt', DANG_THUC_HIEN: 'Đang thực hiện', CHO_NGHIEM_THU: 'Chờ nghiệm thu', DA_DONG: 'Đã đóng', TU_CHOI: 'Từ chối' },
        priority_scope: { MAC_DINH: 'Mặc định', LENH: 'Theo lệnh', GIAI_DOAN: 'Theo giai đoạn', THOI_KY: 'Theo thời kỳ' },
        work_group: { CHINH: 'Chính', PHU: 'Phụ', SON: 'Sơn' },
        dashboard_role: { ALL: 'Tất cả vai trò', ADMIN: 'Quản trị viên', QUAN_LY: 'Quản lý xưởng', SALE: 'Kinh doanh', KHO: 'Thủ kho', THU_MUA: 'Thu mua', XUONG: 'Xưởng sản xuất', KE_TOAN: 'Kế toán' },
    };

    function labelOf(set, value) {
        return (LABELS[set] && LABELS[set][value]) || value || '—';
    }

    function badge(value, set) {
        if (!value) return '<span class="cell-muted">—</span>';
        return `<span class="badge tone-${badgeTone(value)}">${esc(labelOf(set, value))}</span>`;
    }

    function badgeTone(value) {
        const raw = String(value || '').toUpperCase();
        if (['DA_DUYET', 'HOAT_DONG', 'HOAN_THANH', 'DA_NHAN', 'KHADUNG', 'DU_HANG', 'DA_XONG', 'CHOT', 'DA_GIAO', 'DAT', 'DA_CHOT', 'DA_XU_LY', 'DONG', 'THONG_NHAT', 'DA_XAC_DINH', 'DA_XAC_NHAN', 'DA_TIEP_NHAN', 'DA_THANH_TOAN', 'DA_DONG', 'TOT', 'DON_GIAN', 'MAKE'].includes(raw)) return 'green';
        if (['NHAP', 'CHO_DUYET', 'CHO', 'DANG_MUA', 'DANG_GIU', 'DE_XUAT', 'MOT_PHAN', 'DA_DAT', 'DA_TAO_YEU_CAU', 'TAM_TINH', 'CHO_VAT_TU', 'SAN_SANG', 'CHO_NGHIEM_THU', 'DU_THONG_TIN', 'CHO_BO_SUNG', 'DANG_LAM', 'DU_KIEN', 'DANG_SAN_XUAT', 'CHO_GIAO', 'THUONG_LUONG', 'TRUNG_BINH', 'MO', 'CHO_KIEM', 'TAM_DUNG', 'TINH_DU_TOAN', 'XUONG_DE_XUAT', 'TRA_SUA', 'MOI', 'DANG_DANH_GIA', 'DANG_THUC_HIEN', 'CHUA_LAM', 'CHO_XAC_NHAN', 'CHUA_XAC_DINH', 'THAP', 'CAO', 'CHO_TIEP_NHAN', 'YEU_CAU_BO_SUNG', 'GIAO_MOT_PHAN', 'THANH_TOAN_MOT_PHAN', 'CHUA_NGHIEM_THU', 'CHUA_GIAO', 'CHUA_THANH_TOAN', 'DANG_CUNG_UNG', 'CHO_CUNG_UNG', 'CONG_NO', 'TIEU_CHUAN', 'TRONG_NGUONG', 'BUY'].includes(raw)) return 'amber';
        if (['TRE_HAN', 'LOI_DINH_MUC', 'CANH_BAO', 'KHONG_DAT', 'KHOA', 'NGHIEM_TRONG', 'CAN_CAI_THIEN', 'PHUC_TAP'].includes(raw)) return 'red';
        if (['TU_CHOI', 'HUY', 'HET_KHA_DUNG', 'DA_XUAT', 'VANG_KHONG_PHEP'].includes(raw)) return 'red';
        if (['VANG_CO_PHEP', 'PHEP', 'NGHI'].includes(raw)) return 'gray';
        return 'gray';
    }

    function icon(name) {
        const paths = {
            plus: '<path d="M12 5v14M5 12h14"/>',
            close: '<path d="M6 6l12 12M18 6 6 18"/>',
            eye: '<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/>',
            edit: '<path d="M4 20h4l11-11-4-4L4 16v4Z"/><path d="m14 5 4 4"/>',
            trash: '<path d="M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6M14 11v6"/>',
            check: '<path d="M20 6 9 17l-5-5"/>',
            arrows: '<path d="M7 4v16M7 4 3 8M7 4l4 4"/><path d="M17 20V4M17 20l-4-4M17 20l4-4"/>',
            box: '<path d="m21 8-9-5-9 5v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5"/><path d="M12 13v8"/>',
            clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            alert: '<path d="M12 3 2 21h20L12 3Z"/><path d="M12 9v5M12 18h.01"/>',
            download: '<path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M4 20h16"/>',
            refresh: '<path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/>',
            layers: '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5"/><path d="m3 17 9 5 9-5"/>',
            clipboard: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6M9 14h6M9 18h4"/>',
            receipt: '<path d="M5 3v18l3-2 4 2 4-2 3 2V3l-3 2-4-2-4 2-3-2Z"/><path d="M9 9h6M9 13h6"/>',
            tag: '<path d="M20 12 12 20 3 11V3h8l9 9Z"/><circle cx="7.5" cy="7.5" r="1.3"/>',
            wrench: '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.2 2.2-2.8-2.8 2-2.4Z"/>',
        };
        return `<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths[name] || '<circle cx="12" cy="12" r="9"/>'}</svg>`;
    }

    function refreshBtn(module) {
        return `<button class="btn btn-sm btn-refresh" type="button" data-${module}="refresh">${icon('refresh')} Làm mới</button>`;
    }

    function emptyRow(colspan, text = 'Không có dữ liệu phù hợp.') {
        return `<tr><td colspan="${colspan}" class="ws-empty-cell">${esc(text)}</td></tr>`;
    }

    function table(headers, rows, opts = {}) {
        const head = headers.map((h) => `<th class="${h.num ? 'num' : ''}">${esc(h.label)}</th>`).join('');
        const body = Array.isArray(rows) ? rows.join('') : String(rows ?? '');
        return `<div class="ws-table-wrap"><table class="ws-table"><thead><tr>${head}</tr></thead><tbody>${body || emptyRow(headers.length, opts.empty)}</tbody></table></div>`;
    }

    /* ---------------------------------------------------------------------
       Modal framework
       --------------------------------------------------------------------- */
    let modalState = null;

    function openModal({ title, eyebrow = 'Là Mộc', body = '', footer = '', wide = false, onClose = null }) {
        closeModal();
        const wrap = document.createElement('div');
        wrap.className = 'ws-modal';
        wrap.innerHTML = `<div class="ws-modal-card${wide ? ' is-wide' : ''}" role="dialog" aria-modal="true">
            <header class="ws-modal-head">
                <div><span class="eyebrow">${esc(eyebrow)}</span><h2>${esc(title)}</h2></div>
                <button class="icon-btn" type="button" data-close aria-label="Đóng">${icon('close')}</button>
            </header>
            <div class="ws-modal-body">${body}</div>
            ${footer ? `<footer class="ws-modal-foot">${footer}</footer>` : ''}
        </div>`;
        wrap.addEventListener('click', (event) => {
            if (event.target === wrap || event.target.closest('[data-close]')) closeModal(false);
        });
        document.body.appendChild(wrap);
        document.body.style.overflow = 'hidden';
        modalState = { wrap, onClose };
        return wrap;
    }

    function closeModal(result) {
        const state = modalState;
        if (!state) return;
        modalState = null;
        state.wrap.remove();
        document.body.style.overflow = '';
        if (state.onClose) state.onClose(result);
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && modalState) closeModal(false);
    });

    function confirmAction({ title, text, okText = 'Đồng ý', danger = false }) {
        return new Promise((resolve) => {
            openModal({
                title,
                eyebrow: 'Xác nhận',
                body: `<p class="ws-confirm-text">${esc(text)}</p>`,
                footer: `<button class="btn btn-ghost" type="button" data-cancel>Hủy</button><button class="btn ${danger ? 'btn-danger' : 'btn-primary'}" type="button" data-ok>${esc(okText)}</button>`,
                onClose: (value) => resolve(value === true),
            });
            const wrap = modalState.wrap;
            $('[data-ok]', wrap).addEventListener('click', () => closeModal(true));
            $('[data-cancel]', wrap).addEventListener('click', () => closeModal(false));
        });
    }

    function fieldHtml(field) {
        const id = `wsf-${field.name}`;
        const value = field.value ?? '';
        const required = field.required ? 'required' : '';
        const full = field.full || field.type === 'textarea' ? ' is-full' : '';
        const help = field.help ? `<span class="help">${esc(field.help)}</span>` : '';
        const label = `<label for="${id}">${esc(field.label)}${field.required ? '<span class="req">*</span>' : ''}</label>`;

        if (field.type === 'checkbox') {
            return `<div class="field check-field${full}" data-field="${field.name}">
                <input type="checkbox" id="${id}" name="${field.name}" ${Number(value) ? 'checked' : ''}>
                <label for="${id}">${esc(field.label)}</label>${help}
            </div>`;
        }

        let control;
        if (field.type === 'select') {
            if (field.options) {
                control = `<select id="${id}" name="${field.name}" ${required}>
                    <option value="">— Chọn —</option>
                    ${Object.entries(field.options).map(([v, l]) => `<option value="${esc(v)}" ${String(v) === String(value) ? 'selected' : ''}>${esc(l)}</option>`).join('')}
                </select>`;
            } else {
                control = `<select id="${id}" name="${field.name}" data-resource="${esc(field.resource || '')}" data-field="${esc(field.name)}" data-value="${esc(value)}" ${required} disabled>
                    <option value="">— Đang tải —</option>
                </select>`;
            }
        } else if (field.type === 'textarea') {
            control = `<textarea id="${id}" name="${field.name}" ${required}>${esc(value)}</textarea>`;
        } else {
            const type = field.type === 'number' ? 'number' : field.type === 'money' ? 'number' : field.type || 'text';
            const step = type === 'number' ? (field.step || 'any') : '';
            const min = field.min !== undefined ? `min="${field.min}"` : '';
            control = `<input id="${id}" name="${field.name}" type="${type}" value="${esc(value)}" ${required} ${step ? `step="${step}"` : ''} ${min} placeholder="${esc(field.placeholder || '')}">`;
        }

        return `<div class="field${full}" data-field="${field.name}">${label}${control}${help}</div>`;
    }

    async function hydrateSelects(root) {
        const selects = $$('select[data-resource]', root).filter((s) => s.dataset.resource);
        await Promise.all(selects.map(async (select) => {
            const current = select.dataset.value || '';
            try {
                const data = await api(`/resources/${encodeURIComponent(select.dataset.resource)}/options/${encodeURIComponent(select.dataset.field)}`);
                select.innerHTML = '<option value="">— Chọn —</option>' + (data.options || []).map((option) => {
                    const text = option.code ? `${option.code} · ${option.label}` : option.label;
                    return `<option value="${esc(option.id)}">${esc(text)}</option>`;
                }).join('');
                select.value = current;
                select.disabled = false;
            } catch (error) {
                select.innerHTML = '<option value="">Không tải được danh sách</option>';
                select.disabled = false;
            }
        }));
    }

    function collectForm(form, fields) {
        const payload = {};
        fields.forEach((field) => {
            const input = form.elements[field.name];
            if (!input) return;
            if (field.type === 'checkbox') {
                payload[field.name] = input.checked ? 1 : 0;
                return;
            }
            const value = input.value;
            if (value === '') {
                payload[field.name] = null;
                return;
            }
            payload[field.name] = value;
        });
        return payload;
    }

    function showFormError(form, error) {
        const box = $('.form-alert', form);
        if (box) {
            box.hidden = false;
            box.textContent = error.message;
        }
        const errors = error.data?.errors;
        if (errors && typeof errors === 'object') {
            Object.entries(errors).forEach(([name, messages]) => {
                const wrapper = form.querySelector(`[data-field="${name}"]`);
                if (!wrapper) return;
                wrapper.classList.add('has-error');
                if (!wrapper.querySelector('.field-error')) {
                    const span = document.createElement('span');
                    span.className = 'field-error';
                    span.textContent = Array.isArray(messages) ? messages[0] : String(messages);
                    wrapper.appendChild(span);
                }
            });
        }
    }

    function formModal({ title, eyebrow = 'Biểu mẫu', fields, submitText = 'Lưu', intro = '', wide = false, onSubmit }) {
        const wrap = openModal({
            title,
            eyebrow,
            wide,
            body: `<form class="ws-form" novalidate>${intro ? `<p class="ws-form-intro">${intro}</p>` : ''}<div class="form-alert" hidden></div><div class="form-grid">${fields.map(fieldHtml).join('')}</div></form>`,
            footer: `<button class="btn btn-ghost" type="button" data-cancel>Hủy</button><button class="btn btn-primary" type="submit" form="ws-form" id="ws-submit">${esc(submitText)}</button>`,
        });
        if (!wrap) return null;
        const form = $('.ws-form', wrap);
        form.id = 'ws-form';
        hydrateSelects(wrap);
        $('[data-cancel]', wrap).addEventListener('click', () => closeModal(false));
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            $$('.field-error', form).forEach((el) => el.remove());
            $$('.has-error', form).forEach((el) => el.classList.remove('has-error'));
            const alert = $('.form-alert', form);
            if (alert) alert.hidden = true;
            const button = $('#ws-submit', wrap);
            const original = button.textContent;
            button.disabled = true;
            button.textContent = 'Đang lưu…';
            try {
                await onSubmit(collectForm(form, fields));
                if (modalState && modalState.wrap === wrap) closeModal(true);
            } catch (error) {
                showFormError(form, error);
                button.disabled = false;
                button.textContent = original;
            }
        });
        window.setTimeout(() => {
            const first = form.querySelector('input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
            first?.focus();
        }, 120);
        return wrap;
    }

    function reasonModal({ title, label = 'Lý do', submitText = 'Xác nhận', onSubmit }) {
        formModal({
            title,
            eyebrow: 'Bắt buộc ghi lý do',
            fields: [{ name: 'ly_do', label, type: 'textarea', required: true, full: true }],
            submitText,
            onSubmit,
        });
    }

    function busy(button, work) {
        if (!button) return work();
        const original = button.innerHTML;
        button.disabled = true;
        return Promise.resolve(work()).finally(() => {
            button.disabled = false;
            button.innerHTML = original;
        });
    }

    /* ---------------------------------------------------------------------
       Module 1 · PDM workspace
       --------------------------------------------------------------------- */
    const pdmState = { rows: [], selected: null, data: null, tab: 'overview', q: '', status: '' };

    function initPdm() {
        $('#pdm-create')?.addEventListener('click', createPdmVersion);

        let timer = null;
        $('#pdm-search')?.addEventListener('input', (event) => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                pdmState.q = event.target.value.trim();
                loadPdmVersions();
            }, 300);
        });
        $('#pdm-status')?.addEventListener('change', (event) => {
            pdmState.status = event.target.value;
            loadPdmVersions();
        });
        $('#pdm-refresh')?.addEventListener('click', () => {
            loadPdmStats();
            loadPdmVersions();
        });
        $('#pdm-version-list')?.addEventListener('click', (event) => {
            const card = event.target.closest('[data-version]');
            if (card) selectPdmVersion(Number(card.dataset.version));
        });
        $('#pdm-detail')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-pdm-tab]');
            if (tab) {
                pdmState.tab = tab.dataset.pdmTab;
                renderPdmDetail();
                return;
            }
            const action = event.target.closest('[data-pdm]');
            if (action) {
                const fn = {
                    edit: editPdmHeader,
                    clone: clonePdmVersion,
                    submit: submitPdmVersion,
                    approve: approvePdmVersion,
                    reject: rejectPdmVersion,
                    compare: comparePdmVersion,
                    'add-component': addPdmComponent,
                    'add-bom': addPdmBom,
                    'add-labor': addPdmLabor,
                }[action.dataset.pdm];
                if (fn) fn();
                return;
            }
            const del = event.target.closest('[data-del-res]');
            if (del) deletePdmLine(del.dataset.delRes, Number(del.dataset.delId));
        });

        loadPdmStats();
        loadPdmVersions();
    }

    async function loadPdmStats() {
        try {
            const { data } = await api('/pdm/stats');
            const cards = [
                { label: 'Sản phẩm', value: data.san_pham, icon: 'box' },
                { label: 'Biến thể', value: data.bien_the, icon: 'layers' },
                { label: 'Phiên bản', value: data.tong_phien_ban, icon: 'clock' },
                { label: 'Dòng BOM', value: data.bom_dong, icon: 'box' },
                { label: 'Định mức công', value: data.cong_dong, icon: 'clock' },
            ];
            $('#pdm-stats').innerHTML = `<div class="kpi-grid">${cards.map((card) => `
                <div class="kpi-card tone-green">
                    <span class="kpi-icon">${icon(card.icon)}</span>
                    <span class="kpi-label">${esc(card.label)}</span>
                    <span class="kpi-value">${formatNumber(card.value)}</span>
                    <small>Hồ sơ kỹ thuật đang hoạt động</small>
                </div>`).join('')}</div>`;
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadPdmVersions() {
        const list = $('#pdm-version-list');
        if (!list) return;
        if (!pdmState.rows.length) list.innerHTML = '<div class="ws-loading">Đang tải…</div>';
        try {
            const params = new URLSearchParams({ limit: '100' });
            if (pdmState.q) params.set('q', pdmState.q);
            if (pdmState.status) params.set('trang_thai', pdmState.status);
            const data = await api('/pdm/versions?' + params.toString());
            pdmState.rows = data.rows || [];
            $('#pdm-count').textContent = `${formatNumber(data.total ?? pdmState.rows.length)} phiên bản`;
            renderPdmList();
            if (!pdmState.selected && pdmState.rows.length) {
                await selectPdmVersion(pdmState.rows[0].id);
            } else if (pdmState.selected && !pdmState.rows.some((row) => Number(row.id) === Number(pdmState.selected))) {
                pdmState.selected = null;
                pdmState.data = null;
                $('#pdm-detail').innerHTML = `<div class="ws-empty"><div class="empty-illustration">${icon('layers')}</div><h3>Chọn một phiên bản</h3><p>Chọn phiên bản bên trái để xem cấu tạo, BOM, định mức công và chi phí.</p></div>`;
            }
        } catch (error) {
            list.innerHTML = `<div class="ws-empty"><h3>Không tải được phiên bản</h3><p>${esc(error.message)}</p></div>`;
        }
    }

    function renderPdmList() {
        const list = $('#pdm-version-list');
        if (!pdmState.rows.length) {
            list.innerHTML = `<div class="ws-empty"><h3>Chưa có phiên bản</h3><p>Tạo phiên bản kỹ thuật đầu tiên cho biến thể sản phẩm.</p><button class="btn btn-primary" type="button" data-empty-create>${icon('plus')} Tạo phiên bản</button></div>`;
            $('[data-empty-create]', list)?.addEventListener('click', createPdmVersion);
            return;
        }
        list.innerHTML = pdmState.rows.map((row) => `
            <button type="button" class="ws-card${Number(row.id) === Number(pdmState.selected) ? ' is-active' : ''}" data-version="${row.id}">
                <div class="ws-card-top">
                    <span class="ws-code">${esc(row.ma)}</span>
                    ${badge(row.trang_thai, 'version')}
                </div>
                <strong>${esc(row.san_pham_ten || row.bien_the_ten || '—')}</strong>
                <small>${esc(row.bien_the_ma || '')}${row.kich_thuoc ? ' · ' + esc(row.kich_thuoc) : ''}</small>
                <div class="ws-card-foot">
                    <span>BOM ${formatNumber(row.so_bom)} · Công ${formatNumber(row.so_cong)} · Lô ${formatNumber(row.so_luong_lo, 2)}</span>
                    <span>${formatDate(row.updated_date)}</span>
                </div>
            </button>`).join('');
    }

    async function selectPdmVersion(id) {
        if (!id) return;
        pdmState.selected = id;
        $$('#pdm-version-list [data-version]').forEach((el) => {
            el.classList.toggle('is-active', Number(el.dataset.version) === Number(id));
        });
        $('#pdm-detail').innerHTML = '<div class="ws-loading">Đang tải hồ sơ kỹ thuật…</div>';
        try {
            const { data } = await api('/pdm/versions/' + id);
            pdmState.data = data;
            renderPdmDetail();
        } catch (error) {
            $('#pdm-detail').innerHTML = `<div class="ws-empty"><h3>Không tải được phiên bản</h3><p>${esc(error.message)}</p></div>`;
        }
    }

    function costCard(label, value, hint) {
        return `<div class="cost-card"><span>${esc(label)}</span><b>${value}</b>${hint ? `<small>${esc(hint)}</small>` : ''}</div>`;
    }

    function renderPdmDetail() {
        const data = pdmState.data;
        if (!data) return;
        const v = data.version;
        const writable = data.can_edit;
        const tabs = [
            ['overview', 'Tổng quan'],
            ['components', `Cấu tạo · ${data.components.length}`],
            ['bom', `BOM · ${data.bom.length}`],
            ['labor', `Công · ${data.labor.length}`],
            ['history', 'Lịch sử'],
        ];
        const actions = [];
        if (writable) actions.push(`<button class="btn btn-sm btn-outline" type="button" data-pdm="edit">${icon('edit')} Sửa hồ sơ</button>`);
        actions.push(`<button class="btn btn-sm btn-outline" type="button" data-pdm="clone">${icon('arrows')} Sao chép</button>`);
        if (v.trang_thai !== 'DA_DUYET' && !Number(v.khoa_snapshot)) actions.push(`<button class="btn btn-sm btn-outline" type="button" data-pdm="submit">${icon('check')} Trình duyệt</button>`);
        if (data.can_approve) actions.push(`<button class="btn btn-sm btn-primary" type="button" data-pdm="approve">${icon('check')} Duyệt</button>`);
        if (v.trang_thai === 'CHO_DUYET') actions.push(`<button class="btn btn-sm btn-danger" type="button" data-pdm="reject">Từ chối</button>`);
        if (data.previous_approved) actions.push(`<button class="btn btn-sm btn-ghost" type="button" data-pdm="compare">${icon('arrows')} So sánh</button>`);

        $('#pdm-detail').innerHTML = `
            <div class="ws-detail-head">
                <div class="ws-detail-copy">
                    <div class="ws-detail-top"><span class="ws-code">${esc(v.ma)}</span>${badge(v.trang_thai, 'version')}${Number(v.khoa_snapshot) ? '<span class="ws-lock">Đã khóa snapshot</span>' : ''}</div>
                    <h2>${esc(v.ten)}</h2>
                    <p>${esc(v.san_pham_ma || '')} · ${esc(v.san_pham_ten || '')}${v.bien_the_ma ? ' · ' + esc(v.bien_the_ma) : ''}</p>
                </div>
                <div class="ws-actions">${actions.join('')}</div>
            </div>
            <div class="ws-meta-row">
                <span class="meta-chip">Lô sản xuất <b>${formatNumber(v.so_luong_lo, 2)}</b></span>
                <span class="meta-chip">Kích thước <b>${esc(v.kich_thuoc || '—')}</b></span>
                <span class="meta-chip">Vật liệu <b>${esc(v.vat_lieu || '—')}</b></span>
                <span class="meta-chip">Cập nhật <b>${formatDateTime(v.updated_date)}</b></span>
                ${v.ngay_duyet ? `<span class="meta-chip">Duyệt <b>${formatDateTime(v.ngay_duyet)}</b></span>` : ''}
            </div>
            <nav class="tabs ws-detail-tabs">${tabs.map(([key, label]) => `<button type="button" class="tab${pdmState.tab === key ? ' is-active' : ''}" data-pdm-tab="${key}">${esc(label)}</button>`).join('')}</nav>
            <div class="ws-detail-body">${renderPdmTab(data, writable)}</div>`;
    }

    function renderPdmTab(data, writable) {
        const v = data.version;
        const batch = Math.max(0.001, Number(v.so_luong_lo) || 1);
        if (pdmState.tab === 'components') {
            const rows = data.components.map((line) => `<tr>
                <td class="num">${formatNumber(line.so_thu_tu)}</td>
                <td><span class="cell-main">${esc(line.ten_chi_tiet)}</span>${line.cach_lien_ket ? `<span class="cell-sub">${esc(line.cach_lien_ket)}</span>` : ''}</td>
                <td class="num">${formatNumber(line.so_luong, 2)}</td>
                <td>${esc(line.kich_thuoc || '—')}</td>
                <td>${esc(line.dung_sai || '—')}</td>
                <td>${esc(line.quy_cach_ma || '—')}</td>
                <td class="cell-actions">${writable ? `<button class="icon-btn danger" type="button" data-del-res="cau-tao" data-del-id="${line.id}" title="Xóa">${icon('trash')}</button>` : ''}</td>
            </tr>`);
            return `<div class="ws-section-head"><h3>Cấu tạo & cấu kiện</h3>${writable ? `<button class="btn btn-sm btn-primary" type="button" data-pdm="add-component">${icon('plus')} Thêm cấu tạo</button>` : ''}</div>
                ${table([{ label: 'TT', num: true }, { label: 'Chi tiết' }, { label: 'SL', num: true }, { label: 'Kích thước' }, { label: 'Dung sai' }, { label: 'Quy cách' }, { label: '' }], rows, { empty: 'Chưa có cấu tạo.' })}`;
        }

        if (pdmState.tab === 'bom') {
            const rows = data.bom.map((line) => {
                const unitQty = Number(line.so_luong_moi_chiec) + Number(line.so_luong_moi_lo) / batch;
                const unitCost = unitQty * (1 + Number(line.hao_hut_pct) / 100) * Number(line.don_gia);
                return `<tr>
                    <td><span class="cell-main">${esc(line.vat_tu_ma || '—')}</span><span class="cell-sub">${esc(line.vat_tu_ten || '')}</span></td>
                    <td>${esc(line.quy_cach_ten || line.quy_cach_ma || '—')}</td>
                    <td class="num">${formatNumber(line.so_luong_moi_chiec, 3)}</td>
                    <td class="num">${formatNumber(line.so_luong_moi_lo, 3)}</td>
                    <td class="num">${formatNumber(line.hao_hut_pct, 1)}%</td>
                    <td class="num">${formatMoney(line.don_gia)}</td>
                    <td class="num cell-money">${formatMoney(unitCost)}</td>
                    <td class="cell-actions">${writable ? `<button class="icon-btn danger" type="button" data-del-res="dinh-muc-nvl" data-del-id="${line.id}" title="Xóa">${icon('trash')}</button>` : ''}</td>
                </tr>`;
            });
            return `<div class="ws-section-head"><h3>Định mức nguyên vật liệu</h3>${writable ? `<button class="btn btn-sm btn-primary" type="button" data-pdm="add-bom">${icon('plus')} Thêm dòng BOM</button>` : ''}</div>
                ${table([{ label: 'Vật tư' }, { label: 'Quy cách' }, { label: 'SL/chiếc', num: true }, { label: 'SL/lô', num: true }, { label: 'Hao hụt', num: true }, { label: 'Đơn giá', num: true }, { label: 'Tiền/chiếc', num: true }, { label: '' }], rows, { empty: 'Chưa có dòng BOM.' })}
                <p class="ws-note">Chi phí NVL/chiếc tính cả hao hụt và phần chia theo lô ${formatNumber(batch, 2)} chiếc.</p>`;
        }

        if (pdmState.tab === 'labor') {
            const rows = data.labor.map((line) => {
                const hours = Number(line.gio_moi_chiec) + Number(line.gio_moi_lo) / batch;
                const unitCost = hours * Number(line.don_gia_gio);
                return `<tr>
                    <td class="num">${formatNumber(line.so_thu_tu)}</td>
                    <td>${badge(line.nhom_tho, null)}</td>
                    <td><span class="cell-main">${esc(line.cong_doan)}</span></td>
                    <td class="num">${formatNumber(line.gio_moi_chiec, 3)}</td>
                    <td class="num">${formatNumber(line.gio_moi_lo, 3)}</td>
                    <td class="num">${formatNumber(line.thoi_gian_cho_phut, 1)}</td>
                    <td class="num">${formatMoney(line.don_gia_gio)}</td>
                    <td class="num cell-money">${formatMoney(unitCost)}</td>
                    <td class="cell-actions">${writable ? `<button class="icon-btn danger" type="button" data-del-res="dinh-muc-cong" data-del-id="${line.id}" title="Xóa">${icon('trash')}</button>` : ''}</td>
                </tr>`;
            });
            const laborLabels = { CHINH: 'Chính', PHU: 'Phụ', SON: 'Sơn' };
            return `<div class="ws-section-head"><h3>Định mức công theo nhóm thợ</h3>${writable ? `<button class="btn btn-sm btn-primary" type="button" data-pdm="add-labor">${icon('plus')} Thêm định mức công</button>` : ''}</div>
                ${table([{ label: 'TT', num: true }, { label: 'Nhóm thợ' }, { label: 'Công đoạn' }, { label: 'Giờ/chiếc', num: true }, { label: 'Giờ/lô', num: true }, { label: 'Chờ (phút)', num: true }, { label: 'Đơn giá giờ', num: true }, { label: 'Tiền/chiếc', num: true }, { label: '' }], rows, { empty: 'Chưa có định mức công.' })}`;
        }

        if (pdmState.tab === 'history') {
            const rows = data.history.map((row) => `<tr>
                <td><span class="cell-main">${esc(row.ma)}</span><span class="cell-sub">${esc(row.ten || '')}</span></td>
                <td>${badge(row.trang_thai, 'version')}</td>
                <td>${esc(row.phien_ban_so || '—')}</td>
                <td>${formatDateTime(row.ngay_duyet)}</td>
                <td>${formatDateTime(row.updated_date)}</td>
            </tr>`);
            return `<div class="ws-section-head"><h3>Lịch sử phiên bản cùng biến thể</h3></div>
                ${table([{ label: 'Phiên bản' }, { label: 'Trạng thái' }, { label: 'Đợt' }, { label: 'Ngày duyệt' }, { label: 'Cập nhật' }], rows, { empty: 'Chưa có lịch sử.' })}`;
        }

        const cost = data.cost;
        const errors = data.validation_errors;
        const validation = errors.length
            ? `<div class="ws-alert is-warn"><b>Chưa thể trình duyệt</b><ul>${errors.map((e) => `<li>${esc(e)}</li>`).join('')}</ul></div>`
            : `<div class="ws-alert is-ok"><b>Hồ sơ đầy đủ điều kiện duyệt</b><span>Cấu tạo, BOM và định mức công đã sẵn sàng.${v.trang_thai === 'DA_DUYET' ? ' Phiên bản đã được khóa snapshot.' : ''}</span></div>`;

        return `${validation}
            <div class="cost-grid">
                ${costCard('Chi phí NVL / chiếc', formatMoney(cost.chi_phi_nvl_don_vi))}
                ${costCard('Chi phí công / chiếc', formatMoney(cost.chi_phi_cong_don_vi))}
                ${costCard('Tổng giá thành / chiếc', formatMoney(cost.tong_don_vi), 'Đơn vị tính: đồng')}
                ${costCard('Tổng giá thành / lô', formatMoney(cost.tong_lo), `Lô ${formatNumber(cost.so_luong_lo, 2)} chiếc`)}
                ${costCard('Giờ công / chiếc', formatNumber(cost.gio_don_vi, 2) + ' h')}
                ${costCard('Cảnh báo giá', `${formatNumber(cost.thieu_gia_nvl)} NVL · ${formatNumber(cost.thieu_gia_cong)} công`, 'Dòng chưa có đơn giá')}
            </div>
            <div class="ws-overview-grid">
                <div class="ws-overview-block">
                    <h4>Tiêu chuẩn chất lượng</h4>
                    <p>${esc(v.tieu_chuan_chat_luong || 'Chưa ghi tiêu chuẩn chất lượng.')}</p>
                    <h4>Dung sai</h4>
                    <p>${esc(v.dung_sai || 'Chưa ghi dung sai.')}</p>
                    <h4>Bản vẽ</h4>
                    <p>${esc(v.ban_ve || 'Chưa đính kèm bản vẽ.')}</p>
                    <h4>Lý do thay đổi</h4>
                    <p>${esc(v.ly_do_thay_doi || '—')}</p>
                </div>
                <div class="ws-overview-block">
                    <h4>Ghi chú</h4>
                    <p>${esc(v.ghi_chu || '—')}</p>
                    ${data.previous_approved ? `<h4>So với bản duyệt gần nhất</h4><p>${esc(data.previous_approved.ma)} · ${formatDate(data.previous_approved.ngay_duyet)}</p>` : ''}
                    <h4>Kiểm soát</h4>
                    <p>${writable ? 'Cho phép chỉnh sửa hồ sơ và định mức.' : 'Hồ sơ đã duyệt: mọi thay đổi phải tạo phiên bản mới.'}</p>
                </div>
            </div>`;
    }

    function pdmReload(id) {
        loadPdmStats();
        loadPdmVersions().then(() => {
            if (id) selectPdmVersion(id);
        });
    }

    function createPdmVersion() {
        formModal({
            title: 'Tạo phiên bản kỹ thuật',
            eyebrow: 'PDM · Phiên bản',
            submitText: 'Tạo phiên bản',
            fields: [
                { name: 'bien_the_id', label: 'Biến thể sản phẩm', type: 'select', resource: 'phien-ban', required: true },
                { name: 'so_luong_lo', label: 'Số lượng lô sản xuất', type: 'number', value: 10, required: true, min: 0.001 },
                { name: 'tieu_chuan_chat_luong', label: 'Tiêu chuẩn chất lượng', type: 'textarea', full: true },
                { name: 'dung_sai', label: 'Dung sai', type: 'text', placeholder: 'Ví dụ: ±1mm' },
                { name: 'ban_ve', label: 'Bản vẽ', type: 'text', placeholder: 'Mã hoặc đường dẫn bản vẽ' },
                { name: 'ly_do_thay_doi', label: 'Lý do tạo mới', type: 'text' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api('/pdm/versions', { method: 'POST', body: payload });
                toast(res.message || 'Đã tạo phiên bản mới.');
                pdmState.selected = res.data.version.id;
                pdmReload(res.data.version.id);
            },
        });
    }

    function editPdmHeader() {
        const v = pdmState.data?.version;
        if (!v) return;
        formModal({
            title: 'Sửa hồ sơ ' + v.ma,
            eyebrow: 'PDM · Hồ sơ phiên bản',
            submitText: 'Lưu thay đổi',
            intro: 'Chỉ phiên bản chưa duyệt mới được chỉnh sửa. Phiên bản đã duyệt là bất biến.',
            fields: [
                { name: 'ten', label: 'Tên phiên bản', type: 'text', value: v.ten, required: true },
                { name: 'so_luong_lo', label: 'Số lượng lô sản xuất', type: 'number', value: v.so_luong_lo, required: true, min: 0.001 },
                { name: 'tieu_chuan_chat_luong', label: 'Tiêu chuẩn chất lượng', type: 'textarea', value: v.tieu_chuan_chat_luong, full: true },
                { name: 'dung_sai', label: 'Dung sai', type: 'text', value: v.dung_sai },
                { name: 'ban_ve', label: 'Bản vẽ', type: 'text', value: v.ban_ve },
                { name: 'ly_do_thay_doi', label: 'Lý do thay đổi', type: 'text', value: v.ly_do_thay_doi },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', value: v.ghi_chu, full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api('/pdm/versions/' + v.id, { method: 'PUT', body: payload });
                toast(res.message || 'Đã cập nhật hồ sơ.');
                pdmReload(v.id);
            },
        });
    }

    async function clonePdmVersion() {
        const v = pdmState.data?.version;
        if (!v) return;
        const ok = await confirmAction({
            title: 'Sao chép phiên bản?',
            text: `Tạo phiên bản nháp mới từ ${v.ma}, bao gồm cấu tạo, BOM và định mức công.`,
            okText: 'Sao chép',
        });
        if (!ok) return;
        try {
            const res = await api(`/pdm/versions/${v.id}/clone`, { method: 'POST', body: { ly_do_thay_doi: 'Sao chép từ ' + v.ma } });
            toast(res.message || 'Đã sao chép phiên bản.');
            pdmState.selected = res.data.version.id;
            pdmReload(res.data.version.id);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function submitPdmVersion() {
        const v = pdmState.data?.version;
        if (!v) return;
        const ok = await confirmAction({ title: 'Trình duyệt phiên bản?', text: `${v.ma} sẽ chuyển sang trạng thái Chờ duyệt và không thể chỉnh sửa định mức.`, okText: 'Trình duyệt' });
        if (!ok) return;
        try {
            const res = await api(`/pdm/versions/${v.id}/submit`, { method: 'POST' });
            toast(res.message || 'Đã trình duyệt.');
            pdmReload(v.id);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function approvePdmVersion() {
        const v = pdmState.data?.version;
        if (!v) return;
        const ok = await confirmAction({ title: 'Duyệt phiên bản?', text: `${v.ma} sẽ được khóa snapshot và trở thành bất biến.`, okText: 'Duyệt và khóa' });
        if (!ok) return;
        try {
            const res = await api(`/pdm/versions/${v.id}/approve`, { method: 'POST', body: {} });
            toast(res.message || 'Đã duyệt phiên bản.');
            pdmReload(v.id);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function rejectPdmVersion() {
        const v = pdmState.data?.version;
        if (!v) return;
        reasonModal({
            title: 'Từ chối ' + v.ma,
            label: 'Lý do từ chối',
            submitText: 'Từ chối phiên bản',
            onSubmit: async (payload) => {
                const res = await api(`/pdm/versions/${v.id}/reject`, { method: 'POST', body: payload });
                toast(res.message || 'Đã từ chối phiên bản.');
                pdmReload(v.id);
            },
        });
    }

    async function comparePdmVersion() {
        const data = pdmState.data;
        if (!data?.previous_approved) return;
        try {
            const res = await api(`/pdm/versions/${data.version.id}/compare/${data.previous_approved.id}`);
            renderCompare(res.data);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function renderCompare(data) {
        const diff = (value) => {
            const number = Number(value);
            if (Math.abs(number) < 0.0001) return '<span class="cell-muted">0</span>';
            return `<b class="${number > 0 ? 'is-up' : 'is-down'}">${number > 0 ? '+' : ''}${formatNumber(number, 3)}</b>`;
        };
        const bomRows = data.bom.map((line) => `<tr>
            <td>${esc(line.vat_tu)}</td>
            <td>${esc(line.quy_cach || '—')}</td>
            <td class="num">${formatNumber(line.so_luong_a, 3)}</td>
            <td class="num">${formatNumber(line.so_luong_b, 3)}</td>
            <td class="num">${diff(line.chenh_lech)}</td>
        </tr>`);
        const laborRows = data.labor.map((line) => `<tr>
            <td>${esc(line.nhom_tho || '—')}</td>
            <td>${esc(line.cong_doan || '—')}</td>
            <td class="num">${formatNumber(line.gio_a, 3)}</td>
            <td class="num">${formatNumber(line.gio_b, 3)}</td>
            <td class="num">${diff(line.chenh_lech)}</td>
        </tr>`);
        openModal({
            title: 'So sánh phiên bản',
            eyebrow: 'PDM · Đối chiếu định mức',
            wide: true,
            body: `<div class="compare-head">
                    <div><span class="ws-code">${esc(data.left.ma)}</span><b>${formatMoney(data.left.cost.tong_don_vi)}</b><small>Giá thành/chiếc</small></div>
                    <span class="compare-arrow">${icon('arrows')}</span>
                    <div><span class="ws-code">${esc(data.right.ma)}</span><b>${formatMoney(data.right.cost.tong_don_vi)}</b><small>Giá thành/chiếc</small></div>
                </div>
                <h4 class="ws-compare-title">Chênh lệch BOM</h4>
                ${table([{ label: 'Vật tư' }, { label: 'Quy cách' }, { label: 'SL cũ', num: true }, { label: 'SL mới', num: true }, { label: 'Chênh lệch', num: true }], bomRows, { empty: 'Không có dòng BOM.' })}
                <h4 class="ws-compare-title">Chênh lệch định mức công</h4>
                ${table([{ label: 'Nhóm thợ' }, { label: 'Công đoạn' }, { label: 'Giờ cũ', num: true }, { label: 'Giờ mới', num: true }, { label: 'Chênh lệch', num: true }], laborRows, { empty: 'Không có định mức công.' })}`,
            footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>`,
        });
    }

    function pdmLineModal({ title, fields, resource, successText }) {
        const v = pdmState.data?.version;
        if (!v) return;
        formModal({
            title,
            eyebrow: 'PDM · ' + v.ma,
            submitText: 'Thêm dòng',
            fields,
            onSubmit: async (payload) => {
                await api('/resources/' + resource, { method: 'POST', body: { phien_ban_id: v.id, ...payload } });
                toast(successText);
                pdmReload(v.id);
            },
        });
    }

    function addPdmComponent() {
        pdmLineModal({
            title: 'Thêm cấu tạo',
            resource: 'cau-tao',
            successText: 'Đã thêm cấu tạo.',
            fields: [
                { name: 'so_thu_tu', label: 'Số thứ tự', type: 'number', value: (pdmState.data?.components.length || 0) + 1 },
                { name: 'ten_chi_tiet', label: 'Tên chi tiết', type: 'text', required: true },
                { name: 'so_luong', label: 'Số lượng', type: 'number', value: 1 },
                { name: 'kich_thuoc', label: 'Kích thước', type: 'text', placeholder: '40 x 40 x 800 mm' },
                { name: 'dung_sai', label: 'Dung sai', type: 'text' },
                { name: 'quy_cach_id', label: 'Quy cách', type: 'select', resource: 'cau-tao' },
                { name: 'cach_lien_ket', label: 'Cách liên kết', type: 'text', placeholder: 'Mộng, vít, keo…' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
        });
    }

    function addPdmBom() {
        pdmLineModal({
            title: 'Thêm dòng định mức NVL',
            resource: 'dinh-muc-nvl',
            successText: 'Đã thêm dòng BOM.',
            fields: [
                { name: 'vat_tu_id', label: 'Vật tư', type: 'select', resource: 'dinh-muc-nvl', required: true },
                { name: 'quy_cach_id', label: 'Quy cách', type: 'select', resource: 'dinh-muc-nvl' },
                { name: 'don_vi_tinh', label: 'Đơn vị tính', type: 'text' },
                { name: 'so_luong_moi_chiec', label: 'Số lượng mỗi chiếc', type: 'number', required: true, step: '0.0001' },
                { name: 'so_luong_moi_lo', label: 'Số lượng mỗi lô', type: 'number', step: '0.0001', value: 0 },
                { name: 'hao_hut_pct', label: 'Hao hụt %', type: 'number', step: '0.01', value: 0 },
                { name: 'don_gia', label: 'Đơn giá', type: 'number', step: '1', value: 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
        });
    }

    function addPdmLabor() {
        pdmLineModal({
            title: 'Thêm định mức công',
            resource: 'dinh-muc-cong',
            successText: 'Đã thêm định mức công.',
            fields: [
                { name: 'so_thu_tu', label: 'Số thứ tự', type: 'number', value: (pdmState.data?.labor.length || 0) + 1 },
                { name: 'nhom_tho', label: 'Nhóm thợ', type: 'select', required: true, options: { CHINH: 'Chính', PHU: 'Phụ', SON: 'Sơn' } },
                { name: 'cong_doan', label: 'Công đoạn', type: 'text', required: true, placeholder: 'Lắp ráp, chà nhám…' },
                { name: 'gio_moi_chiec', label: 'Giờ mỗi chiếc', type: 'number', required: true, step: '0.001' },
                { name: 'gio_moi_lo', label: 'Giờ mỗi lô', type: 'number', step: '0.001', value: 0 },
                { name: 'thoi_gian_cho_phut', label: 'Thời gian chờ (phút)', type: 'number', step: '1', value: 0 },
                { name: 'don_gia_gio', label: 'Đơn giá giờ', type: 'number', step: '1', value: 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
        });
    }

    async function deletePdmLine(resource, id) {
        const ok = await confirmAction({
            title: 'Xóa dòng định mức?',
            text: 'Dòng này sẽ được ẩn khỏi phiên bản hiện tại. Thao tác không thể hoàn tác trên giao diện.',
            okText: 'Xóa dòng',
            danger: true,
        });
        if (!ok) return;
        try {
            await api(`/resources/${resource}/${id}`, { method: 'DELETE' });
            toast('Đã xóa dòng định mức.');
            selectPdmVersion(pdmState.selected);
            loadPdmVersions();
        } catch (error) {
            toast(error.message, 'error');
        }
    }


    /* ---------------------------------------------------------------------
       Module 2 · Warehouse workspace
       --------------------------------------------------------------------- */
    const whState = { tab: 'summary', summaryQ: '', low: false, lotsQ: '', lotsStatus: '', lotsAvailable: false, rows: {}, lookups: null };

    function initWarehouse() {
        $('#wh-receive')?.addEventListener('click', openWhReceive);
        $('#wh-stocktake')?.addEventListener('click', openStocktakeCreate);
        $('#wh-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            event.preventDefault();
            whState.tab = tab.dataset.tab;
            $$('#wh-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadWhPanel();
        });
        $('#wh-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-wh]');
            if (!action) return;
            const id = Number(action.dataset.id);
            const name = action.dataset.wh;
            if (name === 'lot-filter') {
                whState.lotsQ = action.dataset.q || '';
                whState.tab = 'lots';
                $$('#wh-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el.dataset.tab === 'lots'));
                loadWhPanel();
                return;
            }
            if (name === 'issue') openWhIssue(id);
            if (name === 'return') openWhReturn(id);
            if (name === 'adjust') openWhAdjust(id);
            if (name === 'hold') openWhHold(id);
            if (name === 'history') openWhLotHistory(id);
            if (name === 'release') releaseWhHold(id);
            if (name === 'stocktake-detail') openStocktakeDetail(id);
            if (name === 'stocktake-post') postStocktake(id);
        });
        loadWhStats();
        loadWhPanel();
    }

    async function loadWhStats() {
        try {
            const data = await api('/kho/summary');
            const stats = data.stats || {};
            $('#wh-stats').innerHTML = `<div class="kpi-grid">${[
                ['Vật tư', formatNumber(stats.vat_tu), 'box'],
                ['Lô đang lưu', formatNumber(stats.lo), 'layers'],
                ['Giá trị tồn', formatMoney(stats.gia_tri_ton), 'box'],
                ['Đang giữ', formatNumber(stats.dang_giu, 2), 'clock'],
                ['Dưới định mức', formatNumber(stats.duoi_dinh_muc), 'alert'],
            ].map(([label, value, ic]) => `<div class="kpi-card tone-green"><span class="kpi-icon">${icon(ic)}</span><span class="kpi-label">${esc(label)}</span><span class="kpi-value">${value}</span><small>Cập nhật từ sổ kho</small></div>`).join('')}</div>`;
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function whLookups() {
        if (!whState.lookups) whState.lookups = await api('/kho/lookups');
        return whState.lookups;
    }

    function loadWhPanel() {
        if (whState.tab === 'summary') return loadWhSummary();
        if (whState.tab === 'lots') return loadWhLots();
        if (whState.tab === 'holds') return loadWhHolds();
        if (whState.tab === 'stocktakes') return loadWhStocktakes();
        return loadWhTransactions();
    }

    async function loadWhSummary() {
        const panel = $('#wh-panel');
        panel.innerHTML = `<div class="data-toolbar">
                <div class="toolbar-search"><span class="search-icon">${icon('eye')}</span><input type="search" id="wh-summary-q" value="${esc(whState.summaryQ)}" placeholder="Tìm mã, tên vật tư, quy cách…"></div>
                <label class="check-inline"><input type="checkbox" id="wh-low" ${whState.low ? 'checked' : ''}> Chỉ dòng dưới định mức</label>
                <button class="btn btn-sm btn-refresh" type="button" id="wh-summary-refresh">${icon('refresh')} Làm mới</button>
            </div><div id="wh-body"><div class="ws-loading">Đang tải tồn kho…</div></div>`;

        const input = $('#wh-summary-q');
        let timer = null;
        input.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                whState.summaryQ = input.value.trim();
                refreshWhSummary(true);
            }, 300);
        });
        $('#wh-low').addEventListener('change', (event) => {
            whState.low = event.target.checked;
            refreshWhSummary();
        });
        $('#wh-summary-refresh').addEventListener('click', () => refreshWhSummary());

        try {
            const data = await api(`/kho/summary?q=${encodeURIComponent(whState.summaryQ)}&low_stock=${whState.low ? 1 : 0}`);
            renderWhSummary(data);
        } catch (error) {
            $('#wh-body').innerHTML = `<div class="ws-empty"><h3>Không tải được tồn kho</h3><p>${esc(error.message)}</p></div>`;
        }
    }

    async function refreshWhSummary(refocus = false) {
        const body = $('#wh-body');
        if (!body) return;
        try {
            const data = await api(`/kho/summary?q=${encodeURIComponent(whState.summaryQ)}&low_stock=${whState.low ? 1 : 0}`);
            renderWhSummary(data);
            if (refocus) {
                const input = $('#wh-summary-q');
                input?.focus();
                input?.setSelectionRange(input.value.length, input.value.length);
            }
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function renderWhSummary(data) {
        whState.rows.summary = data.rows || [];
        const rows = whState.rows.summary.map((row) => `<tr>
            <td><span class="cell-main">${esc(row.vat_tu_ma)}</span><span class="cell-sub">${esc(row.vat_tu_ten)}</span></td>
            <td>${esc([row.quy_cach_ma, row.quy_cach_ten].filter(Boolean).join(' · ') || '—')}${row.dai_mm ? `<span class="cell-sub">${formatNumber(row.dai_mm)} × ${formatNumber(row.rong_mm)} × ${formatNumber(row.day_mm)} mm</span>` : ''}</td>
            <td class="num">${formatNumber(row.ton_thuc_te, 2)}</td>
            <td class="num">${formatNumber(row.dang_giu, 2)}</td>
            <td class="num cell-strong">${formatNumber(row.kha_dung, 2)}</td>
            <td class="num">${formatNumber(row.ton_toi_thieu, 2)}</td>
            <td class="num cell-money">${formatMoney(row.gia_tri_ton)}</td>
            <td>${row.duoi_dinh_muc ? '<span class="badge tone-red">Dưới định mức</span>' : '<span class="badge tone-green">Đủ tồn</span>'}</td>
            <td class="cell-actions"><button class="btn-link" type="button" data-wh="lot-filter" data-q="${esc(row.vat_tu_ma)}">Xem lô</button></td>
        </tr>`);
        $('#wh-body').innerHTML = `${table([{ label: 'Vật tư' }, { label: 'Quy cách' }, { label: 'Tồn thực tế', num: true }, { label: 'Đang giữ', num: true }, { label: 'Khả dụng', num: true }, { label: 'Tối thiểu', num: true }, { label: 'Giá trị tồn', num: true }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Không có vật tư phù hợp.' })}<p class="ws-note">Tồn khả dụng = tồn thực tế của lô khả dụng − lượng đang giữ chưa xuất. Lô chờ kiểm không được tính.</p>`;
    }

    async function loadWhLots() {
        const panel = $('#wh-panel');
        panel.innerHTML = `<div class="data-toolbar">
                <div class="toolbar-search"><span class="search-icon">${icon('eye')}</span><input type="search" id="wh-lots-q" value="${esc(whState.lotsQ)}" placeholder="Tìm mã lô, vật tư, vị trí…"></div>
                <select class="filter-select" id="wh-lots-status">
                    <option value="">Trạng thái · Tất cả</option>
                    <option value="KHADUNG" ${whState.lotsStatus === 'KHADUNG' ? 'selected' : ''}>Khả dụng</option>
                    <option value="HET_KHA_DUNG" ${whState.lotsStatus === 'HET_KHA_DUNG' ? 'selected' : ''}>Hết khả dụng</option>
                </select>
                <label class="check-inline"><input type="checkbox" id="wh-lots-avail" ${whState.lotsAvailable ? 'checked' : ''}> Còn tồn</label>
                <button class="btn btn-sm btn-refresh" type="button" id="wh-lots-refresh">${icon('refresh')} Làm mới</button>
            </div><div id="wh-body"><div class="ws-loading">Đang tải lô…</div></div>`;

        const input = $('#wh-lots-q');
        let timer = null;
        input.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                whState.lotsQ = input.value.trim();
                refreshWhLots(true);
            }, 300);
        });
        $('#wh-lots-status').addEventListener('change', (event) => {
            whState.lotsStatus = event.target.value;
            refreshWhLots();
        });
        $('#wh-lots-avail').addEventListener('change', (event) => {
            whState.lotsAvailable = event.target.checked;
            refreshWhLots();
        });
        $('#wh-lots-refresh').addEventListener('click', () => refreshWhLots());

        await refreshWhLots();
    }

    async function refreshWhLots(refocus = false) {
        const body = $('#wh-body');
        if (!body) return;
        try {
            const params = new URLSearchParams({ q: whState.lotsQ, limit: '300' });
            if (whState.lotsStatus) params.set('trang_thai', whState.lotsStatus);
            if (whState.lotsAvailable) params.set('available', '1');
            const data = await api('/kho/lots?' + params.toString());
            whState.rows.lots = data.rows || [];
            const rows = whState.rows.lots.map((lot) => `<tr>
                <td><span class="cell-main">${esc(lot.ma_lo)}</span><span class="cell-sub">${esc(lot.vi_tri || 'Chưa xếp vị trí')}</span></td>
                <td><span class="cell-main">${esc(lot.vat_tu_ma)}</span><span class="cell-sub">${esc(lot.vat_tu_ten)}</span></td>
                <td>${esc(lot.quy_cach_ma || '—')}${lot.dai_mm ? `<span class="cell-sub">${formatNumber(lot.dai_mm)} × ${formatNumber(lot.rong_mm)} × ${formatNumber(lot.day_mm)} mm</span>` : ''}</td>
                <td class="num">${formatNumber(lot.so_luong_con, 2)}</td>
                <td class="num">${formatNumber(lot.dang_giu, 2)}</td>
                <td class="num cell-strong">${formatNumber(lot.kha_dung, 2)}</td>
                <td class="num">${formatMoney(lot.don_gia)}</td>
                <td>${badge(lot.trang_thai, 'stock')}</td>
                <td class="cell-actions">
                    <button class="icon-btn" type="button" data-wh="issue" data-id="${lot.id}" title="Xuất kho">${icon('arrows')}</button>
                    <button class="icon-btn" type="button" data-wh="return" data-id="${lot.id}" title="Hoàn trả">${icon('download')}</button>
                    <button class="icon-btn" type="button" data-wh="adjust" data-id="${lot.id}" title="Điều chỉnh">${icon('edit')}</button>
                    <button class="icon-btn" type="button" data-wh="history" data-id="${lot.id}" title="Lịch sử lô">${icon('eye')}</button>
                </td>
            </tr>`);
            body.innerHTML = table([{ label: 'Lô' }, { label: 'Vật tư' }, { label: 'Quy cách' }, { label: 'Tồn', num: true }, { label: 'Giữ', num: true }, { label: 'Khả dụng', num: true }, { label: 'Đơn giá', num: true }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Không có lô phù hợp.' });
            if (refocus) {
                const input = $('#wh-lots-q');
                input?.focus();
                input?.setSelectionRange(input.value.length, input.value.length);
            }
        } catch (error) {
            body.innerHTML = `<div class="ws-empty"><h3>Không tải được lô</h3><p>${esc(error.message)}</p></div>`;
        }
    }

    async function loadWhHolds() {
        const panel = $('#wh-panel');
        panel.innerHTML = '<div class="ws-loading">Đang tải lượng giữ…</div>';
        try {
            const data = await api('/kho/holds?trang_thai=DANG_GIU');
            whState.rows.holds = data.rows || [];
            const rows = whState.rows.holds.map((hold) => `<tr>
                <td><span class="cell-main">${esc(hold.ma_lo || '—')}</span><span class="cell-sub">${esc(hold.vat_tu_ma || '')} · ${esc(hold.vat_tu_ten || '')}</span></td>
                <td>${esc(hold.lenh_ma || '#' + hold.lenh_id)}</td>
                <td class="num">${formatNumber(hold.so_luong_giu, 2)}</td>
                <td class="num">${formatNumber(hold.so_luong_da_xuat, 2)}</td>
                <td class="num cell-strong">${formatNumber(hold.con_giu, 2)}</td>
                <td>${formatDate(hold.ngay_can)}</td>
                <td>${badge(hold.trang_thai, 'stock')}</td>
                <td class="cell-actions"><button class="btn-link danger" type="button" data-wh="release" data-id="${hold.id}">Giải phóng</button></td>
            </tr>`);
            panel.innerHTML = `${table([{ label: 'Lô / vật tư' }, { label: 'Lệnh' }, { label: 'Đã giữ', num: true }, { label: 'Đã xuất', num: true }, { label: 'Còn giữ', num: true }, { label: 'Ngày cần' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có lượng giữ nào đang hiệu lực.' })}<p class="ws-note">Lượng giữ chưa xuất bị trừ khỏi tồn khả dụng để tránh cấp phát trùng.</p>`;
        } catch (error) {
            panel.innerHTML = `<div class="ws-empty"><h3>Không tải được lượng giữ</h3><p>${esc(error.message)}</p></div>`;
        }
    }

    async function loadWhStocktakes() {
        const panel = $('#wh-panel');
        panel.innerHTML = '<div class="ws-loading">Đang tải phiếu kiểm kê…</div>';
        try {
            const data = await api('/kho/stocktakes');
            whState.rows.stocktakes = data.rows || [];
            const rows = whState.rows.stocktakes.map((row) => `<tr>
                <td><span class="cell-main">${esc(row.ma)}</span><span class="cell-sub">${esc(row.ky || '')}</span></td>
                <td>${formatDate(row.ngay_kiem)}</td>
                <td class="num">${formatNumber(row.so_dong)}</td>
                <td>${esc(row.nguoi_kiem_ten || '—')}</td>
                <td>${formatDateTime(row.ngay_chot)}</td>
                <td>${badge(row.trang_thai, 'stock')}</td>
                <td class="cell-actions">
                    <button class="btn-link" type="button" data-wh="stocktake-detail" data-id="${row.id}">Xem</button>
                    ${row.trang_thai === 'NHAP' ? `<button class="btn-link" type="button" data-wh="stocktake-post" data-id="${row.id}">Chốt</button>` : ''}
                </td>
            </tr>`);
            panel.innerHTML = `${table([{ label: 'Phiếu' }, { label: 'Ngày kiểm' }, { label: 'Số dòng', num: true }, { label: 'Người kiểm' }, { label: 'Ngày chốt' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có phiếu kiểm kê.' })}<p class="ws-note">Mọi chênh lệch khi chốt kiểm kê bắt buộc có lý do và được ghi thành giao dịch điều chỉnh.</p>`;
        } catch (error) {
            panel.innerHTML = `<div class="ws-empty"><h3>Không tải được kiểm kê</h3><p>${esc(error.message)}</p></div>`;
        }
    }

    async function openStocktakeDetail(id) {
        try {
            const { data } = await api('/kho/stocktakes/' + id);
            const header = data.header;
            const rows = data.lines.map((line) => `<tr>
                <td><span class="cell-main">${esc(line.ma_lo)}</span><span class="cell-sub">${esc(line.vat_tu_ma)} · ${esc(line.vat_tu_ten)}</span></td>
                <td class="num">${formatNumber(line.so_luong_he_thong, 2)}</td>
                <td class="num">${formatNumber(line.so_luong_thuc_te, 2)}</td>
                <td class="num">${Number(line.chenh_lech) === 0 ? '<span class="cell-muted">0</span>' : `<b class="${Number(line.chenh_lech) > 0 ? 'is-up' : 'is-down'}">${Number(line.chenh_lech) > 0 ? '+' : ''}${formatNumber(line.chenh_lech, 2)}</b>`}</td>
                <td>${esc(line.ly_do || '—')}</td>
            </tr>`);
            openModal({
                title: 'Phiếu kiểm kê ' + header.ma,
                eyebrow: 'Kho · Chi tiết kiểm kê',
                wide: true,
                body: `<div class="ws-meta-row"><span class="meta-chip">Kỳ <b>${esc(header.ky || '—')}</b></span><span class="meta-chip">Ngày kiểm <b>${formatDate(header.ngay_kiem)}</b></span><span class="meta-chip">Trạng thái <b>${esc(labelOf('stock', header.trang_thai))}</b></span><span class="meta-chip">Người kiểm <b>${esc(header.nguoi_kiem_ten || '—')}</b></span></div>
                    ${table([{ label: 'Lô / vật tư' }, { label: 'Hệ thống', num: true }, { label: 'Thực tế', num: true }, { label: 'Chênh lệch', num: true }, { label: 'Lý do' }], rows, { empty: 'Phiếu chưa có dòng.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>${header.trang_thai === 'NHAP' ? '<button class="btn btn-primary" type="button" data-post>Chốt phiếu</button>' : ''}`,
            });
            const wrap = modalState.wrap;
            $('[data-post]', wrap)?.addEventListener('click', () => {
                closeModal();
                postStocktake(id);
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function openStocktakeCreate() {
        try {
            const lookups = await whLookups();
            const lots = (lookups.lots || []).map((lot) => ({ id: lot.id, label: `${lot.ma_lo} · ${lot.vat_tu_ma} · còn ${formatNumber(lot.so_luong_con, 2)}` }));
            if (!lots.length) {
                toast('Chưa có lô nào còn tồn để kiểm kê.', 'error');
                return;
            }
            const options = Object.fromEntries(lots.map((lot) => [lot.id, lot.label]));
            const lineHtml = () => `<div class="kk-line" data-kk-line>
                <div class="field"><label>Lô vật tư</label><select data-kk-lot required><option value="">— Chọn lô —</option>${Object.entries(options).map(([id, label]) => `<option value="${id}">${esc(label)}</option>`).join('')}</select></div>
                <div class="field"><label>Số lượng thực tế</label><input type="number" step="any" min="0" data-kk-qty required></div>
                <div class="field"><label>Lý do chênh lệch</label><input type="text" data-kk-reason placeholder="Bắt buộc nếu lệch"></div>
                <button class="icon-btn danger" type="button" data-kk-remove title="Xóa dòng">${icon('trash')}</button>
            </div>`;

            openModal({
                title: 'Tạo phiếu kiểm kê',
                eyebrow: 'Kho · Kiểm kê định kỳ',
                wide: true,
                body: `<form class="ws-form" id="kk-form" novalidate><div class="form-alert" hidden></div>
                    <div class="form-grid">
                        <div class="field"><label for="kk-ky">Kỳ kiểm kê</label><input id="kk-ky" name="ky" type="text" value="${esc(new Date().toLocaleDateString('vi-VN', { month: '2-digit', year: 'numeric' }))}"></div>
                        <div class="field"><label for="kk-date">Ngày kiểm</label><input id="kk-date" name="ngay_kiem" type="date" value="${new Date().toISOString().slice(0, 10)}"></div>
                        <div class="field is-full"><label for="kk-note">Ghi chú</label><textarea id="kk-note" name="ghi_chu"></textarea></div>
                    </div>
                    <div class="ws-section-head"><h3>Dòng kiểm kê</h3><button class="btn btn-sm btn-outline" type="button" data-add>${icon('plus')} Thêm dòng</button></div>
                    <div id="kk-lines" class="kk-lines">${lineHtml()}</div></form>`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Hủy</button><button class="btn btn-primary" type="button" data-save>Lưu phiếu nháp</button>`,
            });
            const wrap = modalState.wrap;
            const form = $('#kk-form', wrap);
            const lines = $('#kk-lines', wrap);
            const bindRemove = () => {
                $$('[data-kk-remove]', lines).forEach((button) => {
                    button.onclick = () => {
                        if ($$('[data-kk-line]', lines).length > 1) button.closest('[data-kk-line]').remove();
                    };
                });
            };
            bindRemove();
            $('[data-add]', wrap).addEventListener('click', () => {
                lines.insertAdjacentHTML('beforeend', lineHtml());
                bindRemove();
            });
            $('[data-save]', wrap).addEventListener('click', async (event) => {
                const button = event.currentTarget;
                button.disabled = true;
                try {
                    const payload = {
                        ky: $('#kk-ky', wrap).value,
                        ngay_kiem: $('#kk-date', wrap).value || null,
                        ghi_chu: $('#kk-note', wrap).value || null,
                        lines: $$('[data-kk-line]', lines).map((row) => ({
                            lo_vat_tu_id: Number($('[data-kk-lot]', row).value),
                            so_luong_thuc_te: $('[data-kk-qty]', row).value,
                            ly_do: $('[data-kk-reason]', row).value || null,
                        })),
                    };
                    if (payload.lines.some((line) => !line.lo_vat_tu_id || line.so_luong_thuc_te === '')) {
                        toast('Cần chọn lô và nhập số lượng thực tế cho mỗi dòng.', 'error');
                        return;
                    }
                    const res = await api('/kho/stocktakes', { method: 'POST', body: payload });
                    toast(res.data?.message || 'Đã tạo phiếu kiểm kê.');
                    closeModal();
                    loadWhStats();
                    loadWhPanel();
                } catch (error) {
                    const box = $('.form-alert', form);
                    if (box) {
                        box.hidden = false;
                        box.textContent = error.message;
                    }
                    toast(error.message, 'error');
                } finally {
                    button.disabled = false;
                }
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function postStocktake(id) {
        const ok = await confirmAction({
            title: 'Chốt phiếu kiểm kê?',
            text: 'Hệ thống sẽ ghi nhận điều chỉnh tồn kho theo số lượng thực tế và lý do đã ghi. Thao tác không thể hoàn tác.',
            okText: 'Chốt phiếu',
        });
        if (!ok) return;
        try {
            const res = await api(`/kho/stocktakes/${id}/post`, { method: 'POST', body: {} });
            toast(res.data?.message || 'Đã chốt phiếu kiểm kê.');
            loadWhStats();
            loadWhPanel();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadWhTransactions() {
        const panel = $('#wh-panel');
        panel.innerHTML = `<div class="data-toolbar">
                <select class="filter-select" id="wh-tx-type">
                    <option value="">Loại giao dịch · Tất cả</option>
                    ${Object.entries(LABELS.movement).map(([v, l]) => `<option value="${v}">${esc(l)}</option>`).join('')}
                </select>
                <button class="btn btn-sm btn-refresh" type="button" id="wh-tx-refresh">${icon('refresh')} Làm mới</button>
            </div><div id="wh-body"><div class="ws-loading">Đang tải giao dịch…</div></div>`;
        const load = async () => {
            const type = $('#wh-tx-type').value;
            try {
                const data = await api('/kho/transactions' + (type ? '?loai=' + encodeURIComponent(type) : ''));
                whState.rows.transactions = data.rows || [];
                const rows = whState.rows.transactions.map((row) => `<tr>
                    <td><span class="cell-main">${esc(row.ma_gd)}</span><span class="cell-sub">${formatDateTime(row.ngay_gd)}</span></td>
                    <td>${badge(row.loai, 'movement')}</td>
                    <td><span class="cell-main">${esc(row.ma_lo || '—')}</span><span class="cell-sub">${esc(row.vat_tu_ma || '')} · ${esc(row.vat_tu_ten || '')}</span></td>
                    <td class="num">${formatNumber(row.so_luong_truoc, 2)}</td>
                    <td class="num">${formatNumber(row.so_luong, 2)}</td>
                    <td class="num cell-strong">${formatNumber(row.so_luong_sau, 2)}</td>
                    <td>${esc(row.ly_do || '—')}</td>
                </tr>`);
                $('#wh-body').innerHTML = table([{ label: 'Giao dịch' }, { label: 'Loại' }, { label: 'Lô / vật tư' }, { label: 'Trước', num: true }, { label: 'Số lượng', num: true }, { label: 'Sau', num: true }, { label: 'Lý do' }], rows, { empty: 'Chưa có giao dịch kho.' });
            } catch (error) {
                $('#wh-body').innerHTML = `<div class="ws-empty"><h3>Không tải được giao dịch</h3><p>${esc(error.message)}</p></div>`;
            }
        };
        $('#wh-tx-type').addEventListener('change', load);
        $('#wh-tx-refresh').addEventListener('click', load);
        load();
    }

    async function openWhLotHistory(id) {
        try {
            const data = await api('/kho/transactions?lo_vat_tu_id=' + id);
            const rows = (data.rows || []).map((row) => `<tr>
                <td><span class="cell-main">${esc(row.ma_gd)}</span><span class="cell-sub">${formatDate(row.ngay_gd)}</span></td>
                <td>${badge(row.loai, 'movement')}</td>
                <td class="num">${formatNumber(row.so_luong_truoc, 2)}</td>
                <td class="num">${formatNumber(row.so_luong, 2)}</td>
                <td class="num">${formatNumber(row.so_luong_sau, 2)}</td>
                <td>${esc(row.ly_do || '—')}</td>
                <td>${formatMoney(row.don_gia)}</td>
            </tr>`);
            openModal({
                title: 'Lịch sử giao dịch lô',
                eyebrow: 'Kho · Sổ kho',
                wide: true,
                body: table([{ label: 'Giao dịch' }, { label: 'Loại' }, { label: 'Trước', num: true }, { label: 'Số lượng', num: true }, { label: 'Sau', num: true }, { label: 'Lý do' }, { label: 'Đơn giá', num: true }], rows, { empty: 'Lô chưa có giao dịch.' }),
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>`,
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function selectOptions(rows, valueKey, labelKey) {
        return Object.fromEntries(rows.map((row) => [row[valueKey], row[labelKey]]));
    }

    function afterWhMutation(message) {
        if (message) toast(message);
        whState.lookups = null;
        loadWhStats();
        loadWhPanel();
    }

    async function openWhReceive() {
        try {
            const lookups = await whLookups();
            if (!(lookups.materials || []).length) {
                toast('Chưa có vật tư. Hãy tạo vật tư trong danh mục trước.', 'error');
                return;
            }
            const materialOptions = Object.fromEntries(lookups.materials.map((m) => [m.id, `${m.ma} · ${m.ten}`]));
            const specOptions = Object.fromEntries(lookups.specs.map((s) => [s.id, `${s.ma} · ${s.ten}`]));
            const supplierOptions = Object.fromEntries(lookups.suppliers.map((s) => [s.id, s.ten]));
            formModal({
                title: 'Nhập kho theo lô',
                eyebrow: 'Kho · Nhập vật tư',
                submitText: 'Nhập kho',
                fields: [
                    { name: 'vat_tu_id', label: 'Vật tư', type: 'select', required: true, options: materialOptions },
                    { name: 'quy_cach_id', label: 'Quy cách', type: 'select', options: specOptions },
                    { name: 'nha_cung_cap_id', label: 'Nhà cung cấp', type: 'select', options: supplierOptions },
                    { name: 'so_luong', label: 'Số lượng nhập', type: 'number', required: true, min: 0.001, step: '0.001' },
                    { name: 'don_gia', label: 'Đơn giá', type: 'number', step: '1', value: 0 },
                    { name: 'vi_tri', label: 'Vị trí lưu kho', type: 'text', placeholder: 'Kệ A1 · Giá 2' },
                    { name: 'dai_mm', label: 'Dài (mm)', type: 'number', step: 'any' },
                    { name: 'rong_mm', label: 'Rộng (mm)', type: 'number', step: 'any' },
                    { name: 'day_mm', label: 'Dày (mm)', type: 'number', step: 'any' },
                    { name: 'so_tam', label: 'Số tấm', type: 'number', step: '1' },
                    { name: 'ngay_nhap', label: 'Ngày nhập', type: 'date', value: new Date().toISOString().slice(0, 10) },
                    { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
                ],
                onSubmit: async (payload) => {
                    const res = await api('/kho/receive', { method: 'POST', body: payload });
                    afterWhMutation(res.data?.message || 'Đã nhập kho.');
                },
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function openWhIssue(lotId) {
        try {
            const lookups = await whLookups();
            const lotOptions = Object.fromEntries((lookups.lots || []).map((lot) => [lot.id, `${lot.ma_lo} · ${lot.vat_tu_ma} · còn ${formatNumber(lot.so_luong_con, 2)}`]));
            const orderOptions = Object.fromEntries((lookups.work_orders || []).map((w) => [w.id, `${w.ma} · ${w.muc_dich || ''}`]));
            formModal({
                title: 'Xuất kho theo lô',
                eyebrow: 'Kho · Xuất vật tư',
                submitText: 'Xuất kho',
                intro: 'Hệ thống chặn xuất vượt tồn khả dụng và tự trừ lượng đang giữ nếu có.',
                fields: [
                    { name: 'lo_vat_tu_id', label: 'Lô xuất', type: 'select', required: true, options: lotOptions, value: lotId || '' },
                    { name: 'so_luong', label: 'Số lượng xuất', type: 'number', required: true, min: 0.001, step: '0.001' },
                    { name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', options: orderOptions },
                    { name: 'ngay_gd', label: 'Ngày giao dịch', type: 'date', value: new Date().toISOString().slice(0, 10) },
                    { name: 'ly_do', label: 'Lý do xuất', type: 'text', value: 'Xuất sản xuất' },
                    { name: 'doi_tuong', label: 'Đối tượng nhận', type: 'text' },
                    { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
                ],
                onSubmit: async (payload) => {
                    const res = await api('/kho/issue', { method: 'POST', body: payload });
                    afterWhMutation(res.data?.message || 'Đã xuất kho.');
                },
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function openWhReturn(lotId) {
        try {
            const lookups = await whLookups();
            const lotOptions = Object.fromEntries((lookups.lots || []).map((lot) => [lot.id, `${lot.ma_lo} · ${lot.vat_tu_ma}`]));
            formModal({
                title: 'Hoàn trả vật tư',
                eyebrow: 'Kho · Nhập hoàn trả',
                submitText: 'Hoàn trả',
                fields: [
                    { name: 'lo_vat_tu_id', label: 'Lô nhận hoàn trả', type: 'select', required: true, options: lotOptions, value: lotId || '' },
                    { name: 'so_luong', label: 'Số lượng trả', type: 'number', required: true, min: 0.001, step: '0.001' },
                    { name: 'ngay_gd', label: 'Ngày giao dịch', type: 'date', value: new Date().toISOString().slice(0, 10) },
                    { name: 'ly_do', label: 'Lý do', type: 'text', value: 'Hoàn trả vật tư' },
                    { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
                ],
                onSubmit: async (payload) => {
                    const res = await api('/kho/return', { method: 'POST', body: payload });
                    afterWhMutation(res.data?.message || 'Đã hoàn trả.');
                },
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function openWhAdjust(lotId) {
        try {
            const lookups = await whLookups();
            const lot = (lookups.lots || []).find((row) => Number(row.id) === Number(lotId));
            const lotOptions = Object.fromEntries((lookups.lots || []).map((row) => [row.id, `${row.ma_lo} · ${row.vat_tu_ma} · hệ thống ${formatNumber(row.so_luong_con, 2)}`]));
            formModal({
                title: 'Điều chỉnh tồn lô',
                eyebrow: 'Kho · Điều chỉnh có lý do',
                submitText: 'Ghi nhận điều chỉnh',
                intro: 'Điều chỉnh bắt buộc ghi lý do và không được thấp hơn lượng đang giữ.',
                fields: [
                    { name: 'lo_vat_tu_id', label: 'Lô vật tư', type: 'select', required: true, options: lotOptions, value: lotId || '' },
                    { name: 'so_luong_thuc_te', label: 'Số lượng thực tế', type: 'number', required: true, min: 0, step: '0.001', value: lot ? lot.so_luong_con : '' },
                    { name: 'ly_do', label: 'Lý do điều chỉnh', type: 'textarea', required: true, full: true },
                ],
                onSubmit: async (payload) => {
                    const res = await api('/kho/adjust', { method: 'POST', body: payload });
                    afterWhMutation(res.data?.message || 'Đã điều chỉnh tồn kho.');
                },
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function openWhHold(lotId) {
        try {
            const lookups = await whLookups();
            if (!(lookups.work_orders || []).length) {
                toast('Chưa có lệnh sản xuất để gắn lượng giữ. Hãy tạo lệnh trước.', 'error');
                return;
            }
            const lotOptions = Object.fromEntries((lookups.lots || []).map((lot) => [lot.id, `${lot.ma_lo} · ${lot.vat_tu_ma} · còn ${formatNumber(lot.so_luong_con, 2)}`]));
            const orderOptions = Object.fromEntries(lookups.work_orders.map((w) => [w.id, `${w.ma} · ${w.muc_dich || ''}`]));
            formModal({
                title: 'Giữ vật tư cho lệnh',
                eyebrow: 'Kho · Cấp phát',
                submitText: 'Giữ vật tư',
                fields: [
                    { name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', required: true, options: orderOptions },
                    { name: 'lo_vat_tu_id', label: 'Lô vật tư', type: 'select', required: true, options: lotOptions, value: lotId || '' },
                    { name: 'so_luong_giu', label: 'Số lượng giữ', type: 'number', required: true, min: 0.001, step: '0.001' },
                    { name: 'ngay_can', label: 'Ngày cần', type: 'date' },
                    { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
                ],
                onSubmit: async (payload) => {
                    const res = await api('/kho/hold', { method: 'POST', body: payload });
                    afterWhMutation(res.data?.message || 'Đã giữ vật tư.');
                },
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function releaseWhHold(id) {
        const ok = await confirmAction({ title: 'Giải phóng lượng giữ?', text: 'Lượng giữ sẽ trả về tồn khả dụng của lô.', okText: 'Giải phóng' });
        if (!ok) return;
        try {
            const res = await api(`/kho/holds/${id}/release`, { method: 'POST', body: { ly_do: 'Giải phóng thủ công' } });
            afterWhMutation(res.data?.message || 'Đã giải phóng lượng giữ.');
        } catch (error) {
            toast(error.message, 'error');
        }
    }



    /* ---------------------------------------------------------------------
       Module 3 · MRP workspace
       --------------------------------------------------------------------- */
    const mrpState = { tab: 'run', versions: [], runs: [], results: null };

    function initMrp() {
        $('#mrp-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            mrpState.tab = tab.dataset.tab;
            $$('#mrp-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadMrpPanel();
        });
        $('#mrp-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-mrp]');
            if (!action) return;
            const id = Number(action.dataset.id);
            const name = action.dataset.mrp;
            if (name === 'add-demand') addDemandRow();
            if (name === 'remove-demand') action.closest('[data-demand]')?.remove();
            if (name === 'run') runMrp(action);
            if (name === 'view-run') viewMrpRun(id);
            if (name === 'create-request') createMrpRequest();
            if (name === 'line-detail') showMrpLine(id);
            if (name === 'request-detail') openMrpRequest(id);
            if (name === 'request-approve') approveMrpRequest(id);
            if (name === 'request-reject') rejectMrpRequest(id);
            if (name === 'request-orders') createMrpOrders(id);
            if (name === 'order-detail') openMrpOrder(id);
            if (name === 'order-approve') approveMrpOrder(id);
            if (name === 'order-receive') openMrpReceive(id);
            if (name === 'refresh') loadMrpPanel();
        });
        loadMrpVersions().then(() => {
            loadMrpPanel();
            loadMrpRuns();
        });
    }

    async function loadMrpVersions() {
        try {
            const data = await api('/mrp/versions');
            mrpState.versions = data.rows || [];
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadMrpRuns() {
        try {
            const data = await api('/mrp/runs');
            mrpState.runs = data.rows || [];
        } catch (error) {
            mrpState.runs = [];
        }
    }

    function loadMrpPanel() {
        if (mrpState.tab === 'requests') return loadMrpRequests();
        if (mrpState.tab === 'orders') return loadMrpOrders();
        return renderMrpRunPanel();
    }

    function mrpVersionOptions() {
        return Object.fromEntries(mrpState.versions.map((v) => [v.id, `${v.san_pham_ten || v.san_pham_ma} · ${v.bien_the_ma} · ${v.ma} (${v.so_bom} BOM)`]));
    }

    function demandRowHtml() {
        const options = mrpVersionOptions();
        const date = new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10);
        return `<div class="demand-row" data-demand>
            <div class="field"><label>Phiên bản đã duyệt</label><select data-demand-version required><option value="">— Chọn phiên bản —</option>${Object.entries(options).map(([id, label]) => `<option value="${id}">${esc(label)}</option>`).join('')}</select></div>
            <div class="field"><label>Số lượng cần</label><input type="number" min="0.001" step="any" data-demand-qty required></div>
            <div class="field"><label>Ngày cần</label><input type="date" value="${date}" data-demand-date required></div>
            <button class="icon-btn danger" type="button" data-mrp="remove-demand" title="Xóa dòng">${icon('trash')}</button>
        </div>`;
    }

    function renderMrpRunPanel() {
        const panel = $('#mrp-panel');
        const runs = mrpState.runs.slice(0, 8);
        panel.innerHTML = `
            <div class="ws-run-grid">
                <section class="data-card ws-run-builder">
                    <div class="ws-section-head"><h3>Nhu cầu sản xuất</h3><button class="btn btn-sm btn-outline" type="button" data-mrp="add-demand">${icon('plus')} Thêm dòng</button></div>
                    <div class="form-grid ws-run-meta">
                        <div class="field"><label for="mrp-scope">Phạm vi / tên đợt</label><input id="mrp-scope" type="text" placeholder="MRP tuần 50"></div>
                        <div class="field"><label for="mrp-buffer">Đệm duyệt & kiểm nhận (ngày)</label><input id="mrp-buffer" type="number" min="0" max="60" value="2"></div>
                    </div>
                    <div id="mrp-demands" class="demand-list">${demandRowHtml()}</div>
                    <div class="ws-run-actions">
                        <span class="ws-note">Chỉ phiên bản đã duyệt và khóa snapshot mới được dùng để bung BOM.</span>
                        <button class="btn btn-primary" type="button" data-mrp="run">${icon('clock')} Chạy MRP</button>
                    </div>
                </section>
                <aside class="data-card ws-run-history">
                    <div class="ws-section-head"><h3>Lần chạy gần đây</h3></div>
                    ${runs.length ? `<div class="mini-list">${runs.map((run) => `<button type="button" class="mini-row as-button" data-mrp="view-run" data-id="${run.id}">
                        <div class="mini-row-main"><b>${esc(run.ma)}</b><small>${formatDateTime(run.thoi_diem)} · ${formatNumber(run.so_dong)} dòng · thiếu ${formatNumber(run.tong_thieu, 2)}</small></div>
                        <span class="badge tone-${Number(run.so_de_xuat) ? 'amber' : 'green'}">${formatNumber(run.so_de_xuat)} đề xuất</span>
                    </button>`).join('')}</div>` : '<div class="panel-empty">Chưa có lần chạy MRP nào.</div>'}
                </aside>
            </div>
            <div id="mrp-result" class="ws-mrp-result"></div>`;

        if (mrpState.results) {
            renderMrpResults(mrpState.results);
        } else {
            $('#mrp-result').innerHTML = '';
        }
    }

    async function runMrp(button) {
        if (!mrpState.versions.length) {
            toast('Chưa có phiên bản đã duyệt để chạy MRP.', 'error');
            return;
        }
        const demands = $$('[data-demand]', $('#mrp-demands')).map((row) => ({
            phien_ban_id: Number($('[data-demand-version]', row).value),
            so_luong: $('[data-demand-qty]', row).value,
            ngay_can: $('[data-demand-date]', row).value,
        })).filter((row) => row.phien_ban_id && Number(row.so_luong) > 0 && row.ngay_can);

        if (!demands.length) {
            toast('Cần ít nhất một dòng nhu cầu có phiên bản, số lượng và ngày cần.', 'error');
            return;
        }

        await busy(button, async () => {
            try {
                const res = await api('/mrp/run', {
                    method: 'POST',
                    body: {
                        pham_vi: $('#mrp-scope')?.value || ('MRP ' + new Date().toLocaleString('vi-VN')),
                        buffer_days: Number($('#mrp-buffer')?.value || 2),
                        demands,
                    },
                });
                mrpState.results = res.data;
                toast('Đã chạy MRP ' + res.data.dot.ma + '.');
                renderMrpResults(res.data);
                await loadMrpRuns();
                const history = $('.ws-run-history');
                if (history) {
                    const runs = mrpState.runs.slice(0, 8);
                    history.innerHTML = `<div class="ws-section-head"><h3>Lần chạy gần đây</h3></div>${runs.length ? `<div class="mini-list">${runs.map((run) => `<button type="button" class="mini-row as-button" data-mrp="view-run" data-id="${run.id}">
                        <div class="mini-row-main"><b>${esc(run.ma)}</b><small>${formatDateTime(run.thoi_diem)} · ${formatNumber(run.so_dong)} dòng · thiếu ${formatNumber(run.tong_thieu, 2)}</small></div>
                        <span class="badge tone-${Number(run.so_de_xuat) ? 'amber' : 'green'}">${formatNumber(run.so_de_xuat)} đề xuất</span>
                    </button>`).join('')}</div>` : '<div class="panel-empty">Chưa có lần chạy MRP nào.</div>'}`;
                }
            } catch (error) {
                toast(error.message, 'error');
            }
        });
    }

    async function viewMrpRun(id) {
        try {
            const res = await api('/mrp/runs/' + id);
            mrpState.results = res.data;
            if (mrpState.tab !== 'run') {
                mrpState.tab = 'run';
                $$('#mrp-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el.dataset.tab === 'run'));
                renderMrpRunPanel();
            }
            renderMrpResults(res.data);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function renderMrpResults(data) {
        const wrap = $('#mrp-result');
        if (!wrap) return;
        const dot = data.dot || {};
        const lines = data.lines || [];
        const actionable = lines.filter((line) => ['DE_XUAT', 'TRE_HAN'].includes(line.trang_thai) && Number(line.so_luong_thieu) > 0);
        const rows = lines.map((line) => {
            const checkable = ['DE_XUAT', 'TRE_HAN'].includes(line.trang_thai) && Number(line.so_luong_thieu) > 0;
            return `<tr>
                <td class="num">${checkable ? `<input type="checkbox" class="ws-check" data-mrp-line value="${line.id}" checked>` : ''}</td>
                <td><span class="cell-main">${esc(line.vat_tu_ma || '—')}</span><span class="cell-sub">${esc(line.vat_tu_ten || line.ghi_chu || '')}</span></td>
                <td class="num">${formatNumber(line.so_luong_can, 2)}</td>
                <td class="num">${formatNumber(line.so_luong_kha_dung, 2)}</td>
                <td class="num">${formatNumber(line.so_luong_dang_mua, 2)}</td>
                <td class="num cell-strong ${Number(line.so_luong_thieu) > 0 ? 'is-down' : ''}">${formatNumber(line.so_luong_thieu, 2)}</td>
                <td>${formatDate(line.ngay_can)}</td>
                <td>${formatDate(line.ngay_dat_de_xuat)}</td>
                <td>${esc(line.nha_cung_cap_ten || '—')}${line.lead_time_ngay ? `<span class="cell-sub">${formatNumber(line.lead_time_ngay)} ngày</span>` : ''}</td>
                <td>${badge(line.trang_thai, 'mrp')}</td>
                <td class="cell-actions">${line.loai === 'NHU_CAU' ? `<button class="icon-btn" type="button" data-mrp="line-detail" data-id="${line.id}" title="Chi tiết">${icon('eye')}</button>` : ''}</td>
            </tr>`;
        });

        wrap.innerHTML = `<section class="data-card">
            <div class="ws-section-head">
                <div class="ws-section-title"><h3>Kết quả ${esc(dot.ma || '')}</h3><span class="ws-note">${formatDateTime(dot.thoi_diem)} · ${esc(dot.pham_vi || '')}</span></div>
                <div class="ws-actions">
                    ${dot.ghi_chu ? `<span class="badge tone-amber">Có cảnh báo</span>` : ''}
                    ${actionable.length ? `<button class="btn btn-sm btn-primary" type="button" data-mrp="create-request">${icon('receipt')} Tạo yêu cầu mua</button>` : ''}
                </div>
            </div>
            ${actionable.length ? `<div class="ws-inline-bar"><label class="check-inline"><input type="checkbox" class="ws-check" data-check-all checked> Chọn tất cả dòng thiếu</label><span class="ws-note">${formatNumber(actionable.length)} dòng có thể đề xuất mua</span></div>` : ''}
            ${table([{ label: '', num: true }, { label: 'Vật tư' }, { label: 'Nhu cầu', num: true }, { label: 'Khả dụng', num: true }, { label: 'Đang mua', num: true }, { label: 'Thiếu', num: true }, { label: 'Ngày cần' }, { label: 'Hạn đặt' }, { label: 'NCC đề xuất' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Không có dòng nhu cầu.' })}
            ${dot.ghi_chu ? `<div class="ws-alert is-warn"><b>Cảnh báo khi chạy</b><span>${esc(dot.ghi_chu)}</span></div>` : ''}
        </section>`;

        const all = $('[data-check-all]', wrap);
        all?.addEventListener('change', () => {
            $$('[data-mrp-line]', wrap).forEach((box) => { box.checked = all.checked; });
        });
    }

    function showMrpLine(id) {
        const line = (mrpState.results?.lines || []).find((row) => Number(row.id) === Number(id));
        if (!line) return;
        const detail = line.chi_tiet || {};
        const demandRows = (detail.nhu_cau || []).map((row) => `<tr><td>${esc(row.phien_ban_ma)}</td><td class="num">${formatNumber(row.so_luong, 2)}</td><td class="num">${formatNumber(row.vat_tu_so_luong, 3)}</td><td>${formatDate(row.ngay_can)}</td></tr>`);
        const timelineRows = (detail.dong_thoi_gian || []).map((row) => `<tr><td>${formatDate(row.ngay)}</td><td class="num">${formatNumber(row.nhu_cau, 2)}</td><td class="num">${formatNumber(row.nhan_ve, 2)}</td><td class="num">${formatNumber(row.ton_sau, 2)}</td><td class="num">${formatNumber(row.thieu_luy_ke, 2)}</td></tr>`);
        openModal({
            title: line.vat_tu_ma + ' · ' + (line.vat_tu_ten || ''),
            eyebrow: 'MRP · Chi tiết thiếu hụt',
            wide: true,
            body: `<div class="ws-meta-row">
                    <span class="meta-chip">Khả dụng <b>${formatNumber(detail.ton_kha_dung, 2)}</b></span>
                    <span class="meta-chip">Đang mua <b>${formatNumber(detail.dang_mua, 2)}</b></span>
                    <span class="meta-chip">Lead time <b>${formatNumber(detail.lead_time)} ngày</b></span>
                    <span class="meta-chip">Đệm <b>${formatNumber(detail.buffer_ngay)} ngày</b></span>
                </div>
                <h4 class="ws-compare-title">Nhu cầu theo phiên bản</h4>
                ${table([{ label: 'Phiên bản' }, { label: 'SL sản xuất', num: true }, { label: 'Nhu cầu vật tư', num: true }, { label: 'Ngày cần' }], demandRows, { empty: 'Không có nhu cầu.' })}
                <h4 class="ws-compare-title">Dòng thời gian tồn kho</h4>
                ${table([{ label: 'Ngày' }, { label: 'Nhu cầu', num: true }, { label: 'Nhận về', num: true }, { label: 'Tồn sau', num: true }, { label: 'Thiếu lũy kế', num: true }], timelineRows, { empty: 'Không có dòng thời gian.' })}`,
            footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>`,
        });
    }

    async function createMrpRequest() {
        if (!mrpState.results?.dot) return;
        const lineIds = $$('[data-mrp-line]:checked').map((box) => Number(box.value));
        const ok = await confirmAction({
            title: 'Tạo yêu cầu mua?',
            text: lineIds.length
                ? `Tạo yêu cầu mua từ ${lineIds.length} dòng thiếu hụt đang chọn. Yêu cầu sẽ ở trạng thái chờ duyệt.`
                : 'Tạo yêu cầu mua cho toàn bộ dòng thiếu hụt của lần chạy này. Yêu cầu sẽ ở trạng thái chờ duyệt.',
            okText: 'Tạo yêu cầu',
        });
        if (!ok) return;
        try {
            const res = await api('/mrp/requests', {
                method: 'POST',
                body: { mrp_dot_id: mrpState.results.dot.id, line_ids: lineIds.length ? lineIds : null },
            });
            toast(res.data?.message || 'Đã tạo yêu cầu mua.');
            mrpState.tab = 'requests';
            $$('#mrp-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el.dataset.tab === 'requests'));
            loadMrpPanel();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function switchMrpTab(tab) {
        mrpState.tab = tab;
        $$('#mrp-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el.dataset.tab === tab));
        loadMrpPanel();
    }

    async function loadMrpRequests() {
        const panel = $('#mrp-panel');
        panel.innerHTML = '<div class="ws-loading">Đang tải yêu cầu mua…</div>';
        try {
            const data = await api('/mrp/requests');
            const rows = (data.rows || []).map((row) => `<tr>
                <td><span class="cell-main">${esc(row.ma)}</span><span class="cell-sub">${esc(row.mrp_ma ? 'Từ ' + row.mrp_ma : row.nguon || '')}</span></td>
                <td>${esc(row.nguoi_yeu_cau_ten || '—')}</td>
                <td class="num">${formatNumber(row.so_dong)}</td>
                <td class="num">${formatNumber(row.tong_so_luong, 2)}</td>
                <td>${formatDate(row.ngay_can)}</td>
                <td>${badge(row.muc_do_uu_tien === 'GAP' ? 'GAP' : 'BINH_THUONG', null)}</td>
                <td>${badge(row.trang_thai, 'purchase')}</td>
                <td class="cell-actions"><button class="btn-link" type="button" data-mrp="request-detail" data-id="${row.id}">Xem & xử lý</button></td>
            </tr>`);
            panel.innerHTML = `<div class="ws-section-head"><h3>Yêu cầu mua</h3>${refreshBtn('mrp')}</div>
                ${table([{ label: 'Yêu cầu' }, { label: 'Người yêu cầu' }, { label: 'Số dòng', num: true }, { label: 'Tổng SL', num: true }, { label: 'Ngày cần' }, { label: 'Ưu tiên' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có yêu cầu mua nào.' })}`;
        } catch (error) {
            panel.innerHTML = `<div class="ws-empty"><h3>Không tải được yêu cầu mua</h3><p>${esc(error.message)}</p></div>`;
        }
    }

    async function openMrpRequest(id) {
        try {
            const { data } = await api('/mrp/requests/' + id);
            const header = data.header;
            const rows = data.lines.map((line) => `<tr>
                <td><span class="cell-main">${esc(line.vat_tu_ma || '—')}</span><span class="cell-sub">${esc(line.vat_tu_ten || '')}</span></td>
                <td>${esc(line.quy_cach_ma || '—')}</td>
                <td class="num">${formatNumber(line.so_luong_can, 2)}</td>
                <td class="num">${formatNumber(line.so_luong_da_dat, 2)}</td>
                <td class="num">${formatMoney(line.don_gia_du_kien)}</td>
                <td>${formatDate(line.ngay_can)}</td>
                <td>${formatDate(line.ngay_dat_de_xuat)}</td>
                <td>${badge(line.trang_thai, 'purchase')}</td>
            </tr>`);
            const canApprove = ['NHAP', 'CHO_DUYET'].includes(header.trang_thai);
            const canOrder = header.trang_thai === 'DA_DUYET';
            openModal({
                title: 'Yêu cầu mua ' + header.ma,
                eyebrow: 'Mua hàng · Yêu cầu mua',
                wide: true,
                body: `<div class="ws-meta-row">
                        <span class="meta-chip">Trạng thái <b>${esc(labelOf('purchase', header.trang_thai))}</b></span>
                        <span class="meta-chip">Người yêu cầu <b>${esc(header.nguoi_yeu_cau_ten || '—')}</b></span>
                        <span class="meta-chip">Ngày cần <b>${formatDate(header.ngay_can)}</b></span>
                        <span class="meta-chip">Ưu tiên <b>${esc(header.muc_do_uu_tien === 'GAP' ? 'Gấp' : 'Bình thường')}</b></span>
                    </div>
                    ${header.ly_do ? `<p class="ws-note">${esc(header.ly_do)}</p>` : ''}
                    ${table([{ label: 'Vật tư' }, { label: 'Quy cách' }, { label: 'Cần', num: true }, { label: 'Đã đặt', num: true }, { label: 'Đơn giá dự kiến', num: true }, { label: 'Ngày cần' }, { label: 'Hạn đặt' }, { label: 'Trạng thái' }], rows, { empty: 'Yêu cầu chưa có dòng.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>
                    ${canApprove ? `<button class="btn btn-danger" type="button" data-reject>Từ chối</button><button class="btn btn-primary" type="button" data-approve>Duyệt yêu cầu</button>` : ''}
                    ${canOrder ? `<button class="btn btn-primary" type="button" data-order>${icon('receipt')} Tạo đơn mua</button>` : ''}`,
            });
            const wrap = modalState.wrap;
            $('[data-approve]', wrap)?.addEventListener('click', () => {
                closeModal();
                approveMrpRequest(id);
            });
            $('[data-reject]', wrap)?.addEventListener('click', () => {
                closeModal();
                rejectMrpRequest(id);
            });
            $('[data-order]', wrap)?.addEventListener('click', () => {
                closeModal();
                createMrpOrders(id);
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function approveMrpRequest(id) {
        const ok = await confirmAction({ title: 'Duyệt yêu cầu mua?', text: 'Sau khi duyệt mới có thể tạo đơn mua từ yêu cầu này.', okText: 'Duyệt' });
        if (!ok) return;
        try {
            const res = await api(`/mrp/requests/${id}/approve`, { method: 'POST', body: {} });
            toast(res.data?.message || 'Đã duyệt yêu cầu mua.');
            loadMrpPanel();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function rejectMrpRequest(id) {
        reasonModal({
            title: 'Từ chối yêu cầu mua',
            label: 'Lý do từ chối',
            submitText: 'Từ chối yêu cầu',
            onSubmit: async (payload) => {
                const res = await api(`/mrp/requests/${id}/reject`, { method: 'POST', body: payload });
                toast(res.data?.message || 'Đã từ chối yêu cầu mua.');
                loadMrpPanel();
            },
        });
    }

    async function createMrpOrders(id) {
        const ok = await confirmAction({
            title: 'Tạo đơn mua từ yêu cầu?',
            text: 'Đơn mua sẽ được gom theo nhà cung cấp và tạo ở trạng thái nháp để duyệt trước khi nhận hàng.',
            okText: 'Tạo đơn mua',
        });
        if (!ok) return;
        try {
            const res = await api(`/mrp/requests/${id}/orders`, { method: 'POST', body: {} });
            toast(res.data?.message || 'Đã tạo đơn mua.');
            switchMrpTab('orders');
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadMrpOrders() {
        const panel = $('#mrp-panel');
        panel.innerHTML = '<div class="ws-loading">Đang tải đơn mua…</div>';
        try {
            const data = await api('/mrp/orders');
            const rows = (data.rows || []).map((row) => `<tr>
                <td><span class="cell-main">${esc(row.ma)}</span><span class="cell-sub">${esc(row.ngay_dat ? 'Đặt ' + formatDate(row.ngay_dat) : '')}</span></td>
                <td>${esc(row.nha_cung_cap_ten || row.nha_cung_cap_ma || '—')}</td>
                <td class="num">${formatNumber(row.so_dong)}</td>
                <td class="num cell-money">${formatMoney(row.tong_tien)}</td>
                <td>${formatDate(row.ngay_giao_du_kien)}</td>
                <td>${badge(row.trang_thai, 'purchase')}</td>
                <td class="cell-actions"><button class="btn-link" type="button" data-mrp="order-detail" data-id="${row.id}">Xem & nhận</button></td>
            </tr>`);
            panel.innerHTML = `<div class="ws-section-head"><h3>Đơn mua</h3>${refreshBtn('mrp')}</div>
                ${table([{ label: 'Đơn mua' }, { label: 'Nhà cung cấp' }, { label: 'Số dòng', num: true }, { label: 'Tổng tiền', num: true }, { label: 'Hẹn giao' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có đơn mua nào.' })}`;
        } catch (error) {
            panel.innerHTML = `<div class="ws-empty"><h3>Không tải được đơn mua</h3><p>${esc(error.message)}</p></div>`;
        }
    }

    async function openMrpOrder(id) {
        try {
            const { data } = await api('/mrp/orders/' + id);
            const header = data.header;
            const rows = data.lines.map((line) => {
                const remaining = Number(line.so_luong_dat) - Number(line.so_luong_nhan);
                const canReceive = remaining > 0.0001 && ['DA_DAT', 'MOT_PHAN'].includes(header.trang_thai);
                return `<tr>
                    <td><span class="cell-main">${esc(line.vat_tu_ma || '—')}</span><span class="cell-sub">${esc(line.vat_tu_ten || '')}</span></td>
                    <td>${esc(line.quy_cach_ma || '—')}</td>
                    <td class="num">${formatNumber(line.so_luong_dat, 2)}</td>
                    <td class="num">${formatNumber(line.so_luong_nhan, 2)}</td>
                    <td class="num cell-strong">${formatNumber(remaining, 2)}</td>
                    <td class="num">${formatMoney(line.don_gia)}</td>
                    <td>${formatDate(line.ngay_giao_du_kien)}</td>
                    <td>${badge(line.trang_thai, 'purchase')}</td>
                    <td class="cell-actions">${canReceive ? `<button class="btn-link" type="button" data-mrp="order-receive" data-id="${line.id}">Nhận hàng</button>` : ''}</td>
                </tr>`;
            });
            openModal({
                title: 'Đơn mua ' + header.ma,
                eyebrow: 'Mua hàng · Đơn mua',
                wide: true,
                body: `<div class="ws-meta-row">
                        <span class="meta-chip">Nhà cung cấp <b>${esc(header.nha_cung_cap_ten || '—')}</b></span>
                        <span class="meta-chip">Trạng thái <b>${esc(labelOf('purchase', header.trang_thai))}</b></span>
                        <span class="meta-chip">Ngày đặt <b>${formatDate(header.ngay_dat)}</b></span>
                        <span class="meta-chip">Hẹn giao <b>${formatDate(header.ngay_giao_du_kien)}</b></span>
                        <span class="meta-chip">Tổng tiền <b>${formatMoney(header.tong_tien)}</b></span>
                    </div>
                    ${table([{ label: 'Vật tư' }, { label: 'Quy cách' }, { label: 'Đặt', num: true }, { label: 'Đã nhận', num: true }, { label: 'Còn lại', num: true }, { label: 'Đơn giá', num: true }, { label: 'Hẹn giao' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Đơn mua chưa có dòng.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>${header.trang_thai === 'NHAP' ? '<button class="btn btn-primary" type="button" data-approve>Duyệt đơn mua</button>' : ''}`,
            });
            const wrap = modalState.wrap;
            wrap.querySelector('[data-approve]')?.addEventListener('click', () => {
                closeModal();
                approveMrpOrder(id);
            });
            $$('[data-mrp="order-receive"]', wrap).forEach((button) => {
                button.addEventListener('click', () => {
                    const lineId = Number(button.dataset.id);
                    closeModal();
                    openMrpReceive(lineId);
                });
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function approveMrpOrder(id) {
        const ok = await confirmAction({ title: 'Duyệt đơn mua?', text: 'Đơn mua đã duyệt sẽ có thể nhận hàng vào kho theo lô.', okText: 'Duyệt đơn' });
        if (!ok) return;
        try {
            const res = await api(`/mrp/orders/${id}/approve`, { method: 'POST', body: {} });
            toast(res.data?.message || 'Đã duyệt đơn mua.');
            loadMrpPanel();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function openMrpReceive(lineId) {
        formModal({
            title: 'Nhận hàng vào kho',
            eyebrow: 'Mua hàng · Nhận theo lô',
            submitText: 'Xác nhận nhận hàng',
            intro: 'Mỗi lần nhận tạo một lô mới và ghi giao dịch kho tương ứng với dòng đơn mua.',
            fields: [
                { name: 'so_luong', label: 'Số lượng nhận', type: 'number', required: true, min: 0.001, step: '0.001' },
                { name: 'vi_tri', label: 'Vị trí lưu kho', type: 'text', placeholder: 'Kệ B2 · Giá 1' },
                { name: 'ngay_nhap', label: 'Ngày nhập', type: 'date', value: new Date().toISOString().slice(0, 10) },
                { name: 'dai_mm', label: 'Dài (mm)', type: 'number', step: 'any' },
                { name: 'rong_mm', label: 'Rộng (mm)', type: 'number', step: 'any' },
                { name: 'day_mm', label: 'Dày (mm)', type: 'number', step: 'any' },
                { name: 'so_tam', label: 'Số tấm', type: 'number', step: '1' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/mrp/orders/lines/${lineId}/receive`, { method: 'POST', body: payload });
                toast(res.data?.message || 'Đã nhận hàng vào kho.');
                whState.lookups = null;
                loadMrpPanel();
            },
        });
    }



    /* ---------------------------------------------------------------------
       Module 4 · Lịch xưởng & công suất
       --------------------------------------------------------------------- */
    const planState = {
        tab: 'board', board: null, schedule: [], worklogs: [],
        lookups: null,
        sched: { from: '', to: '', group: '' },
        log: { from: '', to: '', group: '', q: '' },
    };

    const todayStr = () => {
        const d = new Date();
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    };
    const monthStr = () => todayStr().slice(0, 7);
    const addDays = (value, days) => {
        const d = new Date(value + 'T00:00:00');
        d.setDate(d.getDate() + days);
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    };
    const startOfWeek = (value = todayStr()) => {
        const d = new Date(value + 'T00:00:00');
        const shift = (d.getDay() + 6) % 7;
        return addDays(value, -shift);
    };
    const statTile = (label, value, hint = '') => `<div class="ws-stat"><span class="ws-stat-label">${esc(label)}</span><b>${value}</b>${hint ? `<small>${esc(hint)}</small>` : ''}</div>`;
    const optionRows = (set) => LABELS[set] || {};

    function initPlanning() {
        planState.sched.from = startOfWeek();
        planState.sched.to = addDays(planState.sched.from, 6);
        planState.log.from = startOfWeek();
        planState.log.to = addDays(planState.log.from, 6);

        $('#planning-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            planState.tab = tab.dataset.tab;
            $$('#planning-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadPlanningPanel();
        });

        $('#planning-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-plan]');
            if (!action) return;
            const name = action.dataset.plan;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadPlanningPanel();
            if (name === 'bulk-capacity') openBulkCapacity();
            if (name === 'plan-lenh') openPlanLenh();
            if (name === 'cell') openCapacityCell(action.dataset.date, action.dataset.group);
            if (name === 'add-schedule') openScheduleForm();
            if (name === 'edit-schedule') openScheduleForm(id);
            if (name === 'delete-schedule') deleteSchedule(id);
            if (name === 'add-worklog') openWorklogForm();
            if (name === 'edit-worklog') openWorklogForm(id);
            if (name === 'delete-worklog') deleteWorklog(id);
            if (name === 'apply-sched-filter') {
                planState.sched.from = $('#plan-sched-from')?.value || planState.sched.from;
                planState.sched.to = $('#plan-sched-to')?.value || planState.sched.to;
                planState.sched.group = $('#plan-sched-group')?.value || '';
                loadPlanningSchedule();
            }
            if (name === 'apply-log-filter') {
                planState.log.from = $('#plan-log-from')?.value || planState.log.from;
                planState.log.to = $('#plan-log-to')?.value || planState.log.to;
                planState.log.group = $('#plan-log-group')?.value || '';
                planState.log.q = $('#plan-log-q')?.value.trim() || '';
                loadPlanningWorklogs();
            }
        });

        loadPlanningLookups().finally(() => loadPlanningPanel());
    }

    async function loadPlanningLookups() {
        try {
            const data = await api('/ke-hoach/lookups');
            planState.lookups = data.data || { employees: [], work_orders: [] };
        } catch (error) {
            planState.lookups = { employees: [], work_orders: [] };
        }
    }

    function loadPlanningPanel() {
        if (planState.tab === 'schedule') return loadPlanningSchedule();
        if (planState.tab === 'worklogs') return loadPlanningWorklogs();
        return loadPlanningBoard();
    }

    function planningToolbar(extra = '') {
        return `<div class="ws-toolbar">
            <div class="ws-toolbar-group">${extra}</div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('plan')}
                <button class="btn btn-sm btn-outline" type="button" data-plan="bulk-capacity">${icon('clock')} Tạo quỹ giờ</button>
                <button class="btn btn-sm btn-outline" type="button" data-plan="plan-lenh">${icon('arrows')} Xếp lịch cho lệnh</button>
            </div>
        </div>`;
    }

    async function loadPlanningBoard() {
        const panel = $('#planning-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải bảng công suất…</div>';
        try {
            const query = new URLSearchParams();
            if (planState.board?.from) query.set('from', planState.board.from);
            if (planState.board?.to) query.set('to', planState.board.to);
            if (planState.board?.group) query.set('nhom_tho', planState.board.group);
            const data = await api('/ke-hoach/board?' + query.toString());
            planState.board = data.data;
            renderPlanningBoard();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderPlanningBoard() {
        const board = planState.board;
        const panel = $('#planning-panel');
        if (!board || !panel) return;
        const groups = board.groups;
        let cap = 0, load = 0, over = 0, actual = 0;
        board.days.forEach((day) => groups.forEach((g) => {
            const c = day.groups[g];
            cap += c.quy_gio; load += c.da_xep; actual += c.thuc_te;
            if (c.qua_tai) over++;
        }));
        const rate = cap > 0 ? Math.round(load / cap * 1000) / 10 : 0;

        const head = `<tr><th>Ngày</th>${groups.map((g) => `<th>${esc(labelOf('group', g))}</th>`).join('')}</tr>`;
        const rows = board.days.map((day) => {
            const isOver = groups.some((g) => day.groups[g].qua_tai);
            return `<tr class="${isOver ? 'is-over-row' : ''}">
                <td class="cell-date"><b>${formatDate(day.ngay)}</b><small>${esc(day.thu)}</small></td>
                ${groups.map((g) => {
                    const c = day.groups[g];
                    return `<td class="cap-td"><button type="button" class="cap-cell${c.qua_tai ? ' is-over' : ''}" data-plan="cell" data-date="${day.ngay}" data-group="${g}">
                        <span class="cap-load"><b>${formatNumber(c.da_xep, 1)}</b> / ${formatNumber(c.quy_gio, 1)}h</span>
                        <span class="cap-bar"><i style="width:${Math.min(100, c.tai)}%"></i></span>
                        <span class="cap-meta">${c.tai}% tải · ${c.entries.length} việc${c.thuc_te ? ' · ' + formatNumber(c.thuc_te, 1) + 'h thực tế' : ''}</span>
                    </button></td>`;
                }).join('')}
            </tr>`;
        }).join('');

        panel.innerHTML = `${planningToolbar(`
            <label class="inline-field">Từ <input type="date" id="plan-board-from" value="${board.from}"></label>
            <label class="inline-field">Đến <input type="date" id="plan-board-to" value="${board.to}"></label>
            <label class="inline-field">Nhóm <select id="plan-board-group"><option value="">Tất cả nhóm</option>${Object.entries(optionRows('group')).map(([v, l]) => `<option value="${v}" ${v === board.group ? 'selected' : ''}>${l}</option>`).join('')}</select></label>
            <button class="btn btn-sm btn-primary" type="button" data-plan="apply-board">Áp dụng</button>`)}
            <div class="ws-stat-strip">
                ${statTile('Quỹ giờ kỳ', formatNumber(cap, 1) + ' h')}
                ${statTile('Đã xếp lịch', formatNumber(load, 1) + ' h', 'Tải ' + rate + '%')}
                ${statTile('Giờ thực tế', formatNumber(actual, 1) + ' h')}
                ${statTile('Ngày quá tải', String(over), over ? 'Cần cân đối lại' : 'Trong ngưỡng')}
            </div>
            <div class="ws-table-wrap"><table class="ws-table cap-table"><thead>${head}</thead><tbody>${rows || emptyRow(groups.length + 1)}</tbody></table></div>`;

        $('#plan-board-group')?.addEventListener('change', () => { /* handled by apply button */ });
        $('[data-plan="apply-board"]', panel)?.addEventListener('click', () => {
            planState.board = {
                ...board,
                from: $('#plan-board-from').value,
                to: $('#plan-board-to').value,
                group: $('#plan-board-group').value,
            };
            loadPlanningBoard();
        });
    }

    function openCapacityCell(date, group) {
        const day = planState.board?.days.find((d) => d.ngay === date);
        const cell = day?.groups[group];
        if (!cell) return;
        const rows = cell.entries.map((e) => `<tr>
            <td><b>${esc(e.lenh_ma || '—')}</b><small class="cell-sub">${esc(e.lenh_muc_dich || '')}</small></td>
            <td>${esc(e.nhan_vien_ten || 'Chưa gán')}</td>
            <td class="num">${formatNumber(e.gio_bo_tri, 2)} h</td>
            <td>${badge(e.trang_thai, 'schedule')}</td>
            <td class="cell-muted">${esc(e.ghi_chu || '')}</td>
            <td class="num"><button class="icon-btn" type="button" data-edit-id="${e.id}" title="Sửa">${icon('edit')}</button></td>
        </tr>`).join('');
        openModal({
            title: `${labelOf('group', group)} · ${formatDate(date)}`,
            eyebrow: 'Chi tiết công suất',
            wide: true,
            body: `<div class="ws-stat-strip">
                    ${statTile('Quỹ', formatNumber(cell.quy_gio, 1) + ' h')}
                    ${statTile('Đã xếp', formatNumber(cell.da_xep, 1) + ' h', cell.tai + '% tải')}
                    ${statTile('Còn lại', formatNumber(cell.con_lai, 1) + ' h')}
                    ${statTile('Thực tế', formatNumber(cell.thuc_te, 1) + ' h')}
                </div>
                ${table([{ label: 'Lệnh' }, { label: 'Nhân viên' }, { label: 'Giờ', num: true }, { label: 'Trạng thái' }, { label: 'Ghi chú' }, { label: '' }], rows, { empty: 'Chưa xếp việc cho nhóm này.' })}`,
            footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button><button class="btn btn-primary" type="button" data-add>${icon('plus')} Xếp thêm</button>`,
        });
        const wrap = modalState.wrap;
        wrap.querySelector('[data-add]').addEventListener('click', () => { closeModal(); openScheduleForm(null, date, group); });
        $$('[data-edit-id]', wrap).forEach((btn) => btn.addEventListener('click', () => { closeModal(); openScheduleForm(Number(btn.dataset.editId)); }));
    }

    function openBulkCapacity() {
        const employees = planState.lookups?.employees || [];
        formModal({
            title: 'Tạo quỹ giờ làm việc',
            eyebrow: 'Lịch xưởng · Quỹ giờ',
            submitText: 'Tạo quỹ giờ',
            intro: 'Sinh quỹ giờ cho từng thợ đang hoạt động theo ngày làm việc (T2–T7). Dòng đã có sẽ được cập nhật số giờ.',
            fields: [
                { name: 'from', label: 'Từ ngày', type: 'date', required: true, value: startOfWeek() },
                { name: 'to', label: 'Đến ngày', type: 'date', required: true, value: addDays(startOfWeek(), 13) },
                { name: 'gio_kha_dung', label: 'Giờ khả dụng / ngày', type: 'number', required: true, step: '0.5', value: 8 },
                { name: 'nhom', label: 'Nhóm thợ', type: 'select', options: { '': 'Tất cả nhóm', ...optionRows('group') } },
            ],
            onSubmit: async (payload) => {
                const ids = employees.filter((e) => !payload.nhom || e.nhom_tho === payload.nhom).map((e) => e.id);
                if (!ids.length) throw new Error('Không có nhân viên phù hợp nhóm đã chọn.');
                const res = await api('/ke-hoach/capacity/bulk', { method: 'POST', body: { from: payload.from, to: payload.to, gio_kha_dung: payload.gio_kha_dung, nhan_vien_ids: ids } });
                toast(res.message || 'Đã tạo quỹ giờ.');
                loadPlanningBoard();
            },
        });
    }

    function openPlanLenh() {
        const workOrders = planState.lookups?.work_orders || [];
        if (!workOrders.length) { toast('Chưa có lệnh sản xuất để xếp lịch. Tạo lệnh ở phân hệ Đơn hàng.', 'error'); return; }
        formModal({
            title: 'Xếp lịch tự động cho lệnh',
            eyebrow: 'Lịch xưởng · Chính → Phụ → Sơn',
            submitText: 'Xếp lịch',
            intro: 'Hệ thống xếp lần lượt nhóm Chính, Phụ rồi Sơn, chừa ngày chờ khô và chỉ dùng quỹ giờ còn trống.',
            fields: [{ name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', required: true, options: Object.fromEntries(workOrders.map((w) => [w.id, `${w.ma} · ${w.muc_dich}`])) }],
            onSubmit: async (payload) => {
                const res = await api(`/ke-hoach/lenh/${payload.lenh_id}/plan`, { method: 'POST', body: {} });
                const result = res.data || {};
                toast(result.ngay_du_kien ? `Đã xếp lịch, dự kiến xong ${formatDate(result.ngay_du_kien)}.` : (res.message || 'Đã xếp lịch.'));
                if (result.warning) toast(result.warning, 'error');
                loadPlanningBoard();
            },
        });
    }

    async function loadPlanningSchedule() {
        const panel = $('#planning-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải lịch sản xuất…</div>';
        try {
            const query = new URLSearchParams({ from: planState.sched.from, to: planState.sched.to });
            if (planState.sched.group) query.set('nhom_tho', planState.sched.group);
            const data = await api('/ke-hoach/schedule?' + query.toString());
            planState.schedule = data.data?.rows || [];
            planState.sched.from = data.data?.from || planState.sched.from;
            planState.sched.to = data.data?.to || planState.sched.to;
            renderPlanningSchedule();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderPlanningSchedule() {
        const panel = $('#planning-panel');
        const rows = planState.schedule.map((r) => `<tr>
            <td class="cell-date"><b>${formatDate(r.ngay)}</b></td>
            <td><b>${esc(r.lenh_ma || '—')}</b><small class="cell-sub">${esc(r.lenh_muc_dich || '')}</small></td>
            <td>${badge(r.nhom_tho, 'group')}</td>
            <td>${esc(r.nhan_vien_ten || '—')}</td>
            <td class="num">${formatNumber(r.gio_bo_tri, 2)} h</td>
            <td>${badge(r.trang_thai, 'schedule')}</td>
            <td class="cell-muted">${esc(r.ghi_chu || '')}</td>
            <td class="num"><button class="icon-btn" type="button" data-plan="edit-schedule" data-id="${r.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn danger" type="button" data-plan="delete-schedule" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');
        const total = planState.schedule.reduce((sum, r) => sum + Number(r.gio_bo_tri || 0), 0);
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <label class="inline-field">Từ <input type="date" id="plan-sched-from" value="${planState.sched.from}"></label>
                <label class="inline-field">Đến <input type="date" id="plan-sched-to" value="${planState.sched.to}"></label>
                <label class="inline-field">Nhóm <select id="plan-sched-group"><option value="">Tất cả</option>${Object.entries(optionRows('group')).map(([v, l]) => `<option value="${v}" ${v === planState.sched.group ? 'selected' : ''}>${l}</option>`).join('')}</select></label>
                <button class="btn btn-sm btn-primary" type="button" data-plan="apply-sched-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('plan')}<span class="ws-note">Tổng ${formatNumber(total, 1)} giờ</span><button class="btn btn-sm btn-outline" type="button" data-plan="add-schedule">${icon('plus')} Xếp lịch</button></div>
        </div>
        ${table([{ label: 'Ngày' }, { label: 'Lệnh' }, { label: 'Nhóm' }, { label: 'Nhân viên' }, { label: 'Giờ', num: true }, { label: 'Trạng thái' }, { label: 'Ghi chú' }, { label: '' }], rows, { empty: 'Chưa có dòng lịch trong khoảng ngày này.' })}`;
    }

    function openScheduleForm(id = null, date = null, group = null) {
        const row = id ? planState.schedule.find((r) => Number(r.id) === Number(id)) : null;
        const workOrders = planState.lookups?.work_orders || [];
        const employees = planState.lookups?.employees || [];
        formModal({
            title: row ? 'Sửa dòng lịch' : 'Xếp lịch sản xuất',
            eyebrow: 'Lịch xưởng',
            submitText: row ? 'Lưu thay đổi' : 'Thêm vào lịch',
            intro: 'Giờ xếp cho một thợ trong ngày không được vượt giờ chuẩn của thợ đó. Hệ thống cảnh báo khi nhóm vượt quỹ giờ.',
            fields: [
                { name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', required: true, value: row?.lenh_id || '', options: Object.fromEntries(workOrders.map((w) => [w.id, `${w.ma} · ${w.muc_dich}`])) },
                { name: 'nhom_tho', label: 'Nhóm thợ', type: 'select', required: true, value: row?.nhom_tho || group || 'CHINH', options: optionRows('group') },
                { name: 'ngay', label: 'Ngày', type: 'date', required: true, value: row?.ngay || date || todayStr() },
                { name: 'gio_bo_tri', label: 'Giờ bố trí', type: 'number', required: true, step: '0.25', value: row?.gio_bo_tri || 8 },
                { name: 'nhan_vien_id', label: 'Nhân viên (tùy chọn)', type: 'select', value: row?.nhan_vien_id || '', options: { '': 'Chưa gán', ...Object.fromEntries(employees.map((e) => [e.id, `${e.ma} · ${e.ten} (${labelOf('group', e.nhom_tho)})`])) } },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', value: row?.trang_thai || 'DU_KIEN', options: optionRows('schedule') },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/ke-hoach/schedule/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/ke-hoach/schedule', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu dòng lịch.');
                if (res.data?.warning) toast(res.data.warning, 'error');
                await loadPlanningLookups();
                loadPlanningSchedule();
            },
        });
    }

    async function deleteSchedule(id) {
        const ok = await confirmAction({ title: 'Xóa dòng lịch?', text: 'Dòng lịch này sẽ được gỡ khỏi bảng công suất.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/ke-hoach/schedule/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa dòng lịch.');
            loadPlanningSchedule();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadPlanningWorklogs() {
        const panel = $('#planning-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải nhật ký công…</div>';
        try {
            const query = new URLSearchParams({ from: planState.log.from, to: planState.log.to });
            if (planState.log.group) query.set('nhom_tho', planState.log.group);
            if (planState.log.q) query.set('q', planState.log.q);
            const data = await api('/ke-hoach/worklogs?' + query.toString());
            planState.worklogs = data.data?.rows || [];
            planState.logTotal = data.data?.total || 0;
            planState.log.from = data.data?.from || planState.log.from;
            planState.log.to = data.data?.to || planState.log.to;
            renderPlanningWorklogs();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderPlanningWorklogs() {
        const panel = $('#planning-panel');
        const rows = planState.worklogs.map((r) => `<tr>
            <td class="cell-date"><b>${formatDate(r.ngay)}</b></td>
            <td><b>${esc(r.lenh_ma || '—')}</b><small class="cell-sub">${esc(r.lenh_muc_dich || '')}</small></td>
            <td>${esc(r.nhan_vien_ten || '—')}</td>
            <td>${badge(r.nhom_tho, 'group')}</td>
            <td>${esc(labelOf('labor', r.loai_cong))}</td>
            <td>${esc(r.cong_doan || '—')}</td>
            <td class="num"><b>${formatNumber(r.gio, 2)}</b> h</td>
            <td class="cell-muted">${esc(r.ghi_chu || '')}</td>
            <td class="num"><button class="icon-btn" type="button" data-plan="edit-worklog" data-id="${r.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn danger" type="button" data-plan="delete-worklog" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <label class="inline-field">Từ <input type="date" id="plan-log-from" value="${planState.log.from}"></label>
                <label class="inline-field">Đến <input type="date" id="plan-log-to" value="${planState.log.to}"></label>
                <label class="inline-field">Nhóm <select id="plan-log-group"><option value="">Tất cả</option>${Object.entries(optionRows('group')).map(([v, l]) => `<option value="${v}" ${v === planState.log.group ? 'selected' : ''}>${l}</option>`).join('')}</select></label>
                <input class="ws-search" id="plan-log-q" type="search" placeholder="Tìm lệnh, thợ, công đoạn…" value="${esc(planState.log.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-plan="apply-log-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('plan')}<span class="ws-note">Tổng ${formatNumber(planState.logTotal, 1)} giờ</span><button class="btn btn-sm btn-outline" type="button" data-plan="add-worklog">${icon('plus')} Ghi công</button></div>
        </div>
        ${table([{ label: 'Ngày' }, { label: 'Lệnh' }, { label: 'Nhân viên' }, { label: 'Nhóm' }, { label: 'Loại công' }, { label: 'Công đoạn' }, { label: 'Giờ', num: true }, { label: 'Ghi chú' }, { label: '' }], rows, { empty: 'Chưa có nhật ký công trong khoảng ngày này.' })}`;
    }

    function openWorklogForm(id = null) {
        const row = id ? planState.worklogs.find((r) => Number(r.id) === Number(id)) : null;
        const workOrders = planState.lookups?.work_orders || [];
        const employees = planState.lookups?.employees || [];
        formModal({
            title: row ? 'Sửa nhật ký công' : 'Ghi nhật ký công',
            eyebrow: 'Lịch xưởng · Giờ thực tế',
            submitText: row ? 'Lưu thay đổi' : 'Ghi công',
            fields: [
                { name: 'nhan_vien_id', label: 'Nhân viên', type: 'select', required: true, value: row?.nhan_vien_id || '', options: Object.fromEntries(employees.map((e) => [e.id, `${e.ma} · ${e.ten}`])) },
                { name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', value: row?.lenh_id || '', options: { '': 'Không gắn lệnh', ...Object.fromEntries(workOrders.map((w) => [w.id, `${w.ma} · ${w.muc_dich}`])) } },
                { name: 'nhom_tho', label: 'Nhóm thợ', type: 'select', required: true, value: row?.nhom_tho || 'CHINH', options: optionRows('group') },
                { name: 'ngay', label: 'Ngày', type: 'date', required: true, value: row?.ngay || todayStr() },
                { name: 'loai_cong', label: 'Loại công', type: 'select', value: row?.loai_cong || 'TRUC_TIEP', options: optionRows('labor') },
                { name: 'cong_doan', label: 'Công đoạn', type: 'text', value: row?.cong_doan || '', placeholder: 'Chà nhám, lắp ráp…' },
                { name: 'gio', label: 'Số giờ', type: 'number', required: true, step: '0.25', value: row?.gio || 8 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/ke-hoach/worklogs/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/ke-hoach/worklogs', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu nhật ký công.');
                loadPlanningWorklogs();
            },
        });
    }

    async function deleteWorklog(id) {
        const ok = await confirmAction({ title: 'Xóa nhật ký công?', text: 'Dòng giờ thực tế này sẽ bị gỡ khỏi báo cáo năng suất.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/ke-hoach/worklogs/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa nhật ký công.');
            loadPlanningWorklogs();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    /* ---------------------------------------------------------------------
       Module 5 · Nhân sự & chấm công
       --------------------------------------------------------------------- */
    const hrState = {
        tab: 'employees', month: monthStr(), group: '', q: '',
        employees: [], attendance: null, payroll: null, day: null, dayDate: todayStr(),
    };

    function initHr() {
        $('#hr-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            hrState.tab = tab.dataset.tab;
            $$('#hr-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadHrPanel();
        });

        $('#hr-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-hr]');
            if (!action) return;
            const name = action.dataset.hr;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadHrPanel();
            if (name === 'add-employee') openEmployeeForm();
            if (name === 'edit-employee') openEmployeeForm(hrState.employees.find((e) => Number(e.id) === id));
            if (name === 'employee-detail') openEmployeeDetail(id);
            if (name === 'add-skill') openSkillForm(id);
            if (name === 'generate-attendance') generateAttendance();
            if (name === 'save-day') saveAttendanceDay();
            if (name === 'fill-present') fillDayPresent();
            if (name === 'print-payroll') window.print();
            if (name === 'apply-emp-filter') {
                hrState.month = $('#hr-month')?.value || hrState.month;
                hrState.group = $('#hr-group')?.value || '';
                hrState.q = $('#hr-search')?.value.trim() || '';
                loadHrEmployees();
            }
            if (name === 'apply-att-filter') {
                hrState.month = $('#hr-att-month')?.value || hrState.month;
                hrState.group = $('#hr-att-group')?.value || '';
                loadHrAttendance();
            }
            if (name === 'load-day') {
                hrState.dayDate = $('#hr-day-date')?.value || hrState.dayDate;
                hrState.group = $('#hr-day-group')?.value || '';
                loadHrDay();
            }
            if (name === 'apply-pay-filter') {
                hrState.month = $('#hr-pay-month')?.value || hrState.month;
                hrState.group = $('#hr-pay-group')?.value || '';
                loadHrPayroll();
            }
        });

        loadHrPanel();
    }

    function loadHrPanel() {
        if (hrState.tab === 'attendance') return loadHrAttendance();
        if (hrState.tab === 'day') return loadHrDay();
        if (hrState.tab === 'payroll') return loadHrPayroll();
        return loadHrEmployees();
    }

    function hrGroupFilter(id, value) {
        return `<label class="inline-field">Nhóm <select id="${id}"><option value="">Tất cả</option>${Object.entries(optionRows('group')).map(([v, l]) => `<option value="${v}" ${v === value ? 'selected' : ''}>${l}</option>`).join('')}</select></label>`;
    }

    async function loadHrEmployees() {
        const panel = $('#hr-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải đội thợ…</div>';
        try {
            const query = new URLSearchParams({ month: hrState.month });
            if (hrState.group) query.set('nhom_tho', hrState.group);
            if (hrState.q) query.set('q', hrState.q);
            const data = await api('/nhan-su/employees?' + query.toString());
            hrState.employees = data.data?.rows || [];
            hrState.month = data.data?.month || hrState.month;
            renderHrEmployees();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderHrEmployees() {
        const panel = $('#hr-panel');
        const rows = hrState.employees.map((e) => `<tr>
            <td><b>${esc(e.ma)}</b></td>
            <td><b>${esc(e.ten)}</b><small class="cell-sub">${esc(e.chuc_vu || '')}</small></td>
            <td>${badge(e.nhom_tho, 'group')}</td>
            <td>${esc(e.dien_thoai || '—')}</td>
            <td class="num">${formatMoney(e.don_gia_gio)}</td>
            <td class="num">${formatNumber(e.gio_chuan_ngay, 1)} h</td>
            <td class="num">${formatNumber(e.gio_thang, 1)} h</td>
            <td class="num">${formatNumber(e.ngay_cong)} ngày</td>
            <td class="num">${formatNumber(e.so_ky_nang)}</td>
            <td>${badge(e.trang_thai, 'active')}</td>
            <td class="num"><button class="icon-btn" type="button" data-hr="employee-detail" data-id="${e.id}" title="Chi tiết">${icon('eye')}</button><button class="icon-btn" type="button" data-hr="edit-employee" data-id="${e.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn" type="button" data-hr="add-skill" data-id="${e.id}" title="Thêm kỹ năng">${icon('plus')}</button></td>
        </tr>`).join('');
        const active = hrState.employees.filter((e) => e.trang_thai === 'HOAT_DONG').length;
        const hours = hrState.employees.reduce((sum, e) => sum + Number(e.gio_thang || 0), 0);
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <label class="inline-field">Tháng <input type="month" id="hr-month" value="${hrState.month}"></label>
                ${hrGroupFilter('hr-group', hrState.group)}
                <input class="ws-search" id="hr-search" type="search" placeholder="Tìm mã, tên, chức vụ…" value="${esc(hrState.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-hr="apply-emp-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('hr')}<span class="ws-note">${active} thợ hoạt động · ${formatNumber(hours, 1)} giờ</span><button class="btn btn-sm btn-outline" type="button" data-hr="add-employee">${icon('plus')} Thêm nhân viên</button></div>
        </div>
        ${table([{ label: 'Mã' }, { label: 'Họ tên' }, { label: 'Nhóm' }, { label: 'Điện thoại' }, { label: 'Đơn giá giờ', num: true }, { label: 'Giờ chuẩn', num: true }, { label: 'Giờ tháng', num: true }, { label: 'Ngày công', num: true }, { label: 'Kỹ năng', num: true }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có nhân viên phù hợp.' })}`;
    }

    function employeeFields(row = {}) {
        return [
            { name: 'ma', label: 'Mã nhân viên', type: 'text', required: true, value: row.ma || ('NV' + String(Date.now()).slice(-4)) },
            { name: 'ten', label: 'Họ tên', type: 'text', required: true, value: row.ten || '' },
            { name: 'nhom_tho', label: 'Nhóm thợ', type: 'select', required: true, value: row.nhom_tho || 'CHINH', options: optionRows('group') },
            { name: 'chuc_vu', label: 'Chức vụ', type: 'text', value: row.chuc_vu || '' },
            { name: 'dien_thoai', label: 'Điện thoại', type: 'text', value: row.dien_thoai || '' },
            { name: 'email', label: 'Email', type: 'text', value: row.email || '' },
            { name: 'ngay_vao_lam', label: 'Ngày vào làm', type: 'date', value: row.ngay_vao_lam ? String(row.ngay_vao_lam).slice(0, 10) : '' },
            { name: 'don_gia_gio', label: 'Đơn giá giờ (đ)', type: 'number', required: true, step: 'any', value: row.don_gia_gio ?? 0 },
            { name: 'gio_chuan_ngay', label: 'Giờ chuẩn / ngày', type: 'number', required: true, step: '0.5', value: row.gio_chuan_ngay ?? 8 },
            { name: 'trang_thai', label: 'Trạng thái', type: 'select', required: true, value: row.trang_thai || 'HOAT_DONG', options: optionRows('active') },
            { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row.ghi_chu || '' },
        ];
    }

    function openEmployeeForm(row = null) {
        formModal({
            title: row ? 'Sửa hồ sơ thợ' : 'Thêm nhân viên',
            eyebrow: 'Nhân sự · Hồ sơ thợ',
            submitText: row ? 'Lưu thay đổi' : 'Tạo nhân viên',
            fields: employeeFields(row || {}),
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/resources/nhan-vien/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/resources/nhan-vien', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu nhân viên.');
                loadHrEmployees();
            },
        });
    }

    async function openEmployeeDetail(id) {
        try {
            const data = await api(`/nhan-su/employees/${id}`);
            const detail = data.data || {};
            const emp = detail.employee || {};
            const skillRows = (detail.skills || []).map((s) => `<tr>
                <td>${badge(s.nhom_tho, 'group')}</td>
                <td>${badge(s.muc_thanh_thao, 'skill')}</td>
                <td>${formatDate(s.ngay_danh_gia)}</td>
                <td class="cell-muted">${esc(s.ghi_chu || '')}</td>
            </tr>`).join('');
            const attRows = (detail.attendance || []).map((a) => `<tr>
                <td>${formatDate(a.ngay)}</td>
                <td>${badge(a.trang_thai, 'attendance')}</td>
                <td class="num">${formatNumber(a.gio_thuc_te, 2)} h</td>
                <td class="cell-muted">${esc(a.ghi_chu || '')}</td>
            </tr>`).join('');
            openModal({
                title: emp.ten || 'Hồ sơ thợ',
                eyebrow: 'Nhân sự · Chi tiết',
                wide: true,
                body: `<div class="ws-stat-strip">
                        ${statTile('Mã', esc(emp.ma || '—'))}
                        ${statTile('Nhóm', esc(labelOf('group', emp.nhom_tho)))}
                        ${statTile('Đơn giá giờ', formatMoney(emp.don_gia_gio))}
                        ${statTile('Giờ tháng', formatNumber(detail.gio_thang, 1) + ' h', formatMoney(detail.luong_thang))}
                    </div>
                    <div class="ws-detail-grid">
                        <section><div class="ws-section-head"><h3>Kỹ năng chéo</h3><button class="btn btn-sm btn-outline" type="button" data-emp-skill="${id}">${icon('plus')} Thêm</button></div>
                            ${table([{ label: 'Nhóm' }, { label: 'Mức' }, { label: 'Đánh giá' }, { label: 'Ghi chú' }], skillRows, { empty: 'Chưa ghi nhận kỹ năng.' })}</section>
                        <section><div class="ws-section-head"><h3>Chấm công gần đây</h3></div>
                            ${table([{ label: 'Ngày' }, { label: 'Trạng thái' }, { label: 'Giờ', num: true }, { label: 'Ghi chú' }], attRows, { empty: 'Chưa có dữ liệu chấm công.' })}</section>
                    </div>`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>`,
            });
            const wrap = modalState.wrap;
            wrap.querySelector('[data-emp-skill]')?.addEventListener('click', () => { closeModal(); openSkillForm(id); });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openSkillForm(employeeId) {
        formModal({
            title: 'Thêm kỹ năng chéo',
            eyebrow: 'Nhân sự · Kỹ năng',
            submitText: 'Ghi nhận',
            fields: [
                { name: 'nhom_tho', label: 'Nhóm công việc', type: 'select', required: true, value: 'CHINH', options: optionRows('group') },
                { name: 'muc_thanh_thao', label: 'Mức thành thạo', type: 'select', required: true, value: 'TRUNG_BINH', options: optionRows('skill') },
                { name: 'ngay_danh_gia', label: 'Ngày đánh giá', type: 'date', value: todayStr() },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api('/resources/nhan-vien-ky-nang', { method: 'POST', body: { ...payload, nhan_vien_id: employeeId } });
                toast(res.message || 'Đã ghi nhận kỹ năng.');
                loadHrEmployees();
            },
        });
    }

    async function loadHrAttendance() {
        const panel = $('#hr-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải bảng chấm công…</div>';
        try {
            const query = new URLSearchParams({ month: hrState.month });
            if (hrState.group) query.set('nhom_tho', hrState.group);
            const data = await api('/nhan-su/attendance?' + query.toString());
            hrState.attendance = data.data;
            hrState.month = data.data?.month || hrState.month;
            renderHrAttendance();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderHrAttendance() {
        const panel = $('#hr-panel');
        const att = hrState.attendance;
        if (!att) return;
        const days = att.days || [];
        const head = `<tr><th class="sticky-col">Thợ</th>${days.map((d) => `<th class="att-day${d.weekend ? ' is-weekend' : ''}">${d.day}<small>${d.weekday === 7 ? 'CN' : 'T' + (d.weekday + 1)}</small></th>`).join('')}<th class="num">Công</th><th class="num">Giờ</th></tr>`;
        const rows = (att.employees || []).map((e) => {
            const cells = days.map((d) => {
                const cell = e.cells?.[d.date];
                if (!cell) return `<td class="att-cell${d.weekend ? ' is-weekend' : ''}"><span class="att-empty">·</span></td>`;
                if (cell.trang_thai !== 'DU_MAT') {
                    const mark = cell.trang_thai === 'VANG_CO_PHEP' ? 'P' : 'V';
                    return `<td class="att-cell${d.weekend ? ' is-weekend' : ''}"><span class="att-absent" title="${esc(labelOf('attendance', cell.trang_thai))}">${mark}</span></td>`;
                }
                return `<td class="att-cell${d.weekend ? ' is-weekend' : ''}"><span class="att-present">${formatNumber(cell.gio_thuc_te, 1)}</span></td>`;
            }).join('');
            return `<tr>
                <td class="sticky-col"><b>${esc(e.ten)}</b><small class="cell-sub">${esc(e.ma)} · ${esc(labelOf('group', e.nhom_tho))}</small></td>
                ${cells}
                <td class="num"><b>${formatNumber(e.ngay_cong)}</b><small class="cell-sub">/${formatNumber(e.so_ngay_chuan)}</small></td>
                <td class="num">${formatNumber(e.gio_thuc_te, 1)}<small class="cell-sub">/${formatNumber(e.gio_chuan, 1)}</small></td>
            </tr>`;
        }).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <label class="inline-field">Tháng <input type="month" id="hr-att-month" value="${hrState.month}"></label>
                ${hrGroupFilter('hr-att-group', hrState.group)}
                <button class="btn btn-sm btn-primary" type="button" data-hr="apply-att-filter">Xem</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('hr')}<span class="ws-note">P: vắng có phép · V: vắng không phép</span><button class="btn btn-sm btn-outline" type="button" data-hr="generate-attendance">${icon('clock')} Sinh từ lịch làm</button></div>
        </div>
        <div class="ws-table-wrap att-wrap"><table class="ws-table att-table"><thead>${head}</thead><tbody>${rows || emptyRow(days.length + 3)}</tbody></table></div>`;
    }

    async function generateAttendance() {
        const ok = await confirmAction({ title: 'Sinh chấm công tháng?', text: `Tạo các dòng đủ mặt cho tháng ${hrState.month} từ lịch làm, bỏ qua ngày đã chấm.`, okText: 'Sinh dữ liệu' });
        if (!ok) return;
        try {
            const res = await api('/nhan-su/attendance/generate', { method: 'POST', body: { month: hrState.month, nhom_tho: hrState.group || null } });
            toast(res.message || 'Đã sinh chấm công.');
            loadHrAttendance();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadHrDay() {
        const panel = $('#hr-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải chấm công ngày…</div>';
        try {
            const query = new URLSearchParams({ date: hrState.dayDate });
            if (hrState.group) query.set('nhom_tho', hrState.group);
            const data = await api('/nhan-su/attendance/day?' + query.toString());
            hrState.day = data.data;
            hrState.dayDate = data.data?.date || hrState.dayDate;
            renderHrDay();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderHrDay() {
        const panel = $('#hr-panel');
        const day = hrState.day;
        if (!day) return;
        const rows = (day.rows || []).map((r) => `<tr data-day-row data-employee="${r.nhan_vien_id}">
            <td><b>${esc(r.ten)}</b><small class="cell-sub">${esc(r.ma)} · ${esc(labelOf('group', r.nhom_tho))}</small></td>
            <td class="num">${formatNumber(r.gio_kha_dung ?? r.gio_chuan_ngay, 1)} h</td>
            <td><select data-day-status>${Object.entries(optionRows('attendance')).map(([v, l]) => `<option value="${v}" ${v === r.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select></td>
            <td><input type="number" min="0" max="16" step="0.25" data-day-hours value="${Number(r.gio_thuc_te || 0)}"></td>
            <td><input type="text" data-day-note value="${esc(r.ghi_chu || '')}" placeholder="Ghi chú…"></td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <label class="inline-field">Ngày <input type="date" id="hr-day-date" value="${day.date}"></label>
                ${hrGroupFilter('hr-day-group', hrState.group)}
                <button class="btn btn-sm btn-primary" type="button" data-hr="load-day">Tải ngày</button>
                <button class="btn btn-sm btn-outline" type="button" data-hr="fill-present">Điền đủ mặt</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('hr')}<button class="btn btn-sm btn-primary" type="button" data-hr="save-day">${icon('check')} Lưu chấm công</button></div>
        </div>
        ${table([{ label: 'Thợ' }, { label: 'Quỹ giờ', num: true }, { label: 'Trạng thái' }, { label: 'Giờ thực tế', num: true }, { label: 'Ghi chú' }], rows, { empty: 'Chưa có thợ đang hoạt động.' })}`;
    }

    function fillDayPresent() {
        $$('[data-day-row]').forEach((row) => {
            const status = $('[data-day-status]', row);
            const hours = $('[data-day-hours]', row);
            if (status) status.value = 'DU_MAT';
            if (hours && Number(hours.value) <= 0) hours.value = 8;
        });
    }

    async function saveAttendanceDay() {
        const rows = $$('[data-day-row]').map((row) => ({
            nhan_vien_id: Number(row.dataset.employee),
            ngay: hrState.day?.date || hrState.dayDate,
            trang_thai: $('[data-day-status]', row)?.value || 'DU_MAT',
            gio_thuc_te: Number($('[data-day-hours]', row)?.value || 0),
            ghi_chu: $('[data-day-note]', row)?.value || null,
        }));
        if (!rows.length) { toast('Không có dòng chấm công để lưu.', 'error'); return; }
        try {
            const res = await api('/nhan-su/attendance', { method: 'POST', body: { rows } });
            toast(res.message || 'Đã lưu chấm công.');
            loadHrDay();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadHrPayroll() {
        const panel = $('#hr-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tính bảng lương…</div>';
        try {
            const query = new URLSearchParams({ month: hrState.month });
            if (hrState.group) query.set('nhom_tho', hrState.group);
            const data = await api('/nhan-su/payroll?' + query.toString());
            hrState.payroll = data.data;
            hrState.month = data.data?.month || hrState.month;
            renderHrPayroll();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderHrPayroll() {
        const panel = $('#hr-panel');
        const payroll = hrState.payroll;
        if (!payroll) return;
        const rows = (payroll.rows || []).map((r) => `<tr>
            <td><b>${esc(r.ma)}</b></td>
            <td><b>${esc(r.ten)}</b></td>
            <td>${badge(r.nhom_tho, 'group')}</td>
            <td class="num">${formatNumber(r.ngay_cong)}</td>
            <td class="num">${formatNumber(r.ngay_vang)}</td>
            <td class="num">${formatNumber(r.gio_thuc_te, 2)} h</td>
            <td class="num">${formatMoney(r.don_gia_gio)}</td>
            <td class="num"><b>${formatMoney(r.luong)}</b></td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <label class="inline-field">Tháng <input type="month" id="hr-pay-month" value="${hrState.month}"></label>
                ${hrGroupFilter('hr-pay-group', hrState.group)}
                <button class="btn btn-sm btn-primary" type="button" data-hr="apply-pay-filter">Tính lương</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('hr')}<span class="ws-note">Tổng quỹ lương <b>${formatMoney(payroll.tong_luong)}</b></span><button class="btn btn-sm btn-outline" type="button" data-hr="print-payroll">${icon('download')} In bảng lương</button></div>
        </div>
        ${table([{ label: 'Mã' }, { label: 'Họ tên' }, { label: 'Nhóm' }, { label: 'Ngày công', num: true }, { label: 'Ngày vắng', num: true }, { label: 'Giờ thực tế', num: true }, { label: 'Đơn giá giờ', num: true }, { label: 'Thành tiền', num: true }], rows, { empty: 'Chưa có dữ liệu lương.' })}`;
    }

    /* ---------------------------------------------------------------------
       Module 6 · Đơn hàng & lệnh sản xuất
       --------------------------------------------------------------------- */
    const ordState = {
        tab: 'requests', lookups: null,
        requests: [], orders: [], work: [], customers: [],
        reqFilter: { q: '', trang_thai: '', loai_viec: '' },
        ordFilter: { q: '', trang_thai: '' },
        workFilter: { q: '', trang_thai: '' },
        flow: {
            rows: [], stats: null, kpi: null, lookups: null, currentId: null,
            filter: { q: '', giai_doan: '', muc_do_phuc_tap: '' },
        },
    };

    function initOrders() {
        $('#orders-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            ordState.tab = tab.dataset.tab;
            $$('#orders-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadOrdPanel();
        });

        $('#orders-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-ord]');
            if (!action) return;
            const name = action.dataset.ord;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadOrdPanel();
            if (name === 'add-request') openRequestForm();
            if (name === 'req-detail') openRequestDetail(id);
            if (name === 'req-confirm') confirmRequest(id);
            if (name === 'req-convert') openConvertRequest(id);
            if (name === 'req-add-line') openRequestLineForm(id);
            if (name === 'req-price') openPriceForm(id);
            if (name === 'price-approve') approvePrice(id);
            if (name === 'ord-detail') openOrderDetail(id);
            if (name === 'ord-add-line') openOrderLineForm(id);
            if (name === 'ord-status') openOrderStatus(id);
            if (name === 'ord-convert') openConvertOrder(id);
            if (name === 'work-detail') openWorkDetail(id);
            if (name === 'work-generate') generateRequirements(id);
            if (name === 'work-status') openWorkStatus(id);
            if (name === 'work-plan') planWork(id);
            if (name === 'alloc-update') openAllocationForm(id);
            if (name === 'add-customer') openCustomerForm();
            if (name === 'edit-customer') openCustomerForm(ordState.customers.find((c) => Number(c.id) === id));
            if (name === 'delete-customer') deleteCustomer(id);
            if (name === 'apply-req-filter') {
                ordState.reqFilter = { q: $('#ord-req-q')?.value.trim() || '', trang_thai: $('#ord-req-status')?.value || '', loai_viec: $('#ord-req-type')?.value || '' };
                loadOrdRequests();
            }
            if (name === 'apply-ord-filter') {
                ordState.ordFilter = { q: $('#ord-ord-q')?.value.trim() || '', trang_thai: $('#ord-ord-status')?.value || '' };
                loadOrdOrders();
            }
            if (name === 'apply-work-filter') {
                ordState.workFilter = { q: $('#ord-work-q')?.value.trim() || '', trang_thai: $('#ord-work-status')?.value || '' };
                loadOrdWork();
            }
            if (name === 'flow-detail') openOrderFlow(id);
            if (name === 'flow-stage') {
                const stage = action.dataset.stage || '';
                ordState.flow.filter.giai_doan = ordState.flow.filter.giai_doan === stage ? '' : stage;
                loadOrdFlow();
            }
            if (name === 'flow-filter') {
                ordState.flow.filter = {
                    q: $('#ord-flow-q')?.value.trim() || '',
                    giai_doan: $('#ord-flow-stage')?.value || '',
                    muc_do_phuc_tap: $('#ord-flow-complexity')?.value || '',
                };
                loadOrdFlow();
            }
        });

        loadOrdLookups().finally(() => loadOrdPanel());
    }

    async function loadOrdLookups() {
        try {
            const data = await api('/don-hang/lookups');
            ordState.lookups = data.data || { customers: [], employees: [], products: [], versions: [], requests: [], orders: [], work_orders: [] };
        } catch (error) {
            ordState.lookups = { customers: [], employees: [], products: [], versions: [], requests: [], orders: [], work_orders: [] };
        }
    }

    function loadOrdPanel() {
        if (ordState.tab === 'orders') return loadOrdOrders();
        if (ordState.tab === 'work') return loadOrdWork();
        if (ordState.tab === 'customers') return loadOrdCustomers();
        if (ordState.tab === 'flow') return loadOrdFlow();
        return loadOrdRequests();
    }

    async function loadOrdRequests() {
        const panel = $('#orders-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải yêu cầu…</div>';
        try {
            const query = new URLSearchParams();
            if (ordState.reqFilter.q) query.set('q', ordState.reqFilter.q);
            if (ordState.reqFilter.trang_thai) query.set('trang_thai', ordState.reqFilter.trang_thai);
            if (ordState.reqFilter.loai_viec) query.set('loai_viec', ordState.reqFilter.loai_viec);
            const data = await api('/don-hang/requests?' + query.toString());
            ordState.requests = data.data?.rows || [];
            renderOrdRequests();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderOrdRequests() {
        const panel = $('#orders-panel');
        const rows = ordState.requests.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ly_do || '')}</small></td>
            <td><b>${esc(r.khach_hang_ten || '—')}</b><small class="cell-sub">${esc(r.khach_hang_ma || '')}</small></td>
            <td>${esc(labelOf('request_type', r.loai_viec))}</td>
            <td>${formatDate(r.ngay_can)}</td>
            <td>${formatDate(r.han_phan_hoi)}</td>
            <td>${badge(r.trang_thai, 'request')}</td>
            <td>${badge(r.uu_tien, 'priority')}</td>
            <td class="num">${formatNumber(r.so_dong)} · ${formatNumber(r.tong_so_luong, 1)}</td>
            <td class="num">${formatMoney(r.tong_du_kien)}</td>
            <td class="cell-muted">${esc(r.don_hang_ma || '')}</td>
            <td class="num"><button class="icon-btn" type="button" data-ord="req-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button></td>
        </tr>`).join('');
        const open = ordState.requests.filter((r) => ['NHAP', 'DU_THONG_TIN', 'CHO_BO_SUNG'].includes(r.trang_thai)).length;
        const needConfirm = ordState.requests.filter((r) => r.trang_thai === 'DA_XAC_NHAN').length;
        const value = ordState.requests.reduce((sum, r) => sum + Number(r.tong_du_kien || 0), 0);
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="ord-req-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('request')).map(([v, l]) => `<option value="${v}" ${v === ordState.reqFilter.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="ord-req-type"><option value="">Mọi loại việc</option>${Object.entries(optionRows('request_type')).map(([v, l]) => `<option value="${v}" ${v === ordState.reqFilter.loai_viec ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <input class="ws-search" id="ord-req-q" type="search" placeholder="Tìm mã, khách hàng…" value="${esc(ordState.reqFilter.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-ord="apply-req-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('ord')}<button class="btn btn-sm btn-outline" type="button" data-ord="add-request">${icon('plus')} Tạo yêu cầu</button></div>
        </div>
        <div class="ws-stat-strip">
            ${statTile('Yêu cầu mở', String(open), 'Cần hoàn thiện thông tin')}
            ${statTile('Chờ chuyển đơn', String(needConfirm), 'Đã xác nhận')}
            ${statTile('Giá trị dự kiến', formatMoney(value))}
        </div>
        ${table([{ label: 'Mã' }, { label: 'Khách hàng' }, { label: 'Loại việc' }, { label: 'Ngày cần' }, { label: 'Hạn phản hồi' }, { label: 'Trạng thái' }, { label: 'Ưu tiên' }, { label: 'Dòng / SL', num: true }, { label: 'Dự kiến', num: true }, { label: 'Đơn hàng' }, { label: '' }], rows, { empty: 'Chưa có yêu cầu phù hợp.' })}`;
    }

    function customerOptions() {
        return Object.fromEntries((ordState.lookups?.customers || []).map((c) => [c.id, `${c.ma} · ${c.ten}`]));
    }

    function employeeOptions() {
        return Object.fromEntries((ordState.lookups?.employees || []).map((e) => [e.id, `${e.ma} · ${e.ten}`]));
    }

    function versionOptions(productId = null) {
        const versions = (ordState.lookups?.versions || []).filter((v) => !productId || Number(v.san_pham_id) === Number(productId));
        return Object.fromEntries(versions.map((v) => [v.id, `${v.ma} (${v.phien_ban_so}) · ${v.bien_the_ten || v.ten}`]));
    }

    function openRequestForm() {
        if (!(ordState.lookups?.customers || []).length) { toast('Chưa có khách hàng. Thêm khách hàng trước.', 'error'); return; }
        formModal({
            title: 'Tạo yêu cầu khách hàng',
            eyebrow: 'Kinh doanh · Yêu cầu',
            submitText: 'Tạo yêu cầu',
            intro: 'Tạo phần đầu yêu cầu, sau đó thêm dòng sản phẩm và xác nhận để chuyển thành đơn hàng.',
            fields: [
                { name: 'ma', label: 'Mã yêu cầu', type: 'text', required: true, value: 'YC' + String(Date.now()).slice(-6) },
                { name: 'khach_hang_id', label: 'Khách hàng', type: 'select', required: true, options: customerOptions() },
                { name: 'loai_viec', label: 'Loại việc', type: 'select', required: true, value: 'SAN_XUAT_MOI', options: optionRows('request_type') },
                { name: 'nguoi_phu_trach_id', label: 'Người phụ trách', type: 'select', options: { '': 'Chưa gán', ...employeeOptions() } },
                { name: 'ngay_yeu_cau', label: 'Ngày yêu cầu', type: 'date', required: true, value: todayStr() },
                { name: 'han_phan_hoi', label: 'Hạn phản hồi', type: 'date', value: addDays(todayStr(), 2) },
                { name: 'ngay_can', label: 'Ngày cần', type: 'date', value: addDays(todayStr(), 21) },
                { name: 'uu_tien', label: 'Ưu tiên', type: 'select', value: 'BINH_THUONG', options: optionRows('priority') },
                { name: 'ly_do', label: 'Lý do / nhu cầu', type: 'text', placeholder: 'Phòng khách gỗ sồi…' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api('/resources/yeu-cau', { method: 'POST', body: payload });
                toast(res.message || 'Đã tạo yêu cầu.');
                await loadOrdLookups();
                loadOrdRequests();
                if (res.data?.id) window.setTimeout(() => openRequestDetail(res.data.id), 400);
            },
        });
    }

    async function openRequestDetail(id) {
        try {
            const data = await api(`/don-hang/requests/${id}`);
            const d = data.data;
            const req = d.request;
            const lines = (d.lines || []).map((l) => `<tr>
                <td><b>${esc(l.san_pham_ten || l.san_pham_ma || '—')}</b><small class="cell-sub">${esc(l.bien_the_ten || '')}</small></td>
                <td>${esc(l.phien_ban_ma || '—')}</td>
                <td>${esc(l.mau_sac || '—')} / ${esc(l.kich_thuoc || '—')}</td>
                <td class="num">${formatNumber(l.so_luong, 2)}</td>
                <td class="num">${formatMoney(l.don_gia_du_kien)}</td>
                <td class="num">${formatMoney(Number(l.so_luong) * Number(l.don_gia_du_kien))}</td>
                <td>${badge(l.trang_thai, 'line')}</td>
            </tr>`).join('');
            const prices = (d.prices || []).map((p) => `<tr>
                <td>${esc(p.phien_ban_gia)}</td>
                <td class="num">${formatMoney(p.gia_de_xuat)}</td>
                <td class="num">${formatMoney(p.gia_duyet)}</td>
                <td>${badge(p.trang_thai, 'price')}</td>
                <td class="cell-muted">${esc(p.ly_do || '')}</td>
                <td class="num">${p.trang_thai === 'DA_DUYET' ? '' : `<button class="btn btn-sm btn-outline" type="button" data-ord="price-approve" data-id="${p.id}">Duyệt</button>`}</td>
            </tr>`).join('');
            const canConfirm = !['DA_XAC_NHAN', 'DONG', 'TU_CHOI'].includes(req.trang_thai);
            const canConvert = req.trang_thai === 'DA_XAC_NHAN' && !d.order;
            const footer = `<button class="btn btn-ghost" type="button" data-close>Đóng</button>
                ${canConfirm ? `<button class="btn btn-outline" type="button" data-confirm>${icon('check')} Xác nhận</button>` : ''}
                ${canConvert ? `<button class="btn btn-primary" type="button" data-convert>${icon('arrows')} Chuyển thành đơn</button>` : ''}`;

            openModal({
                title: req.ma || 'Yêu cầu',
                eyebrow: 'Kinh doanh · Chi tiết yêu cầu',
                wide: true,
                body: `<div class="ws-meta-grid">
                        <span class="meta-chip">Khách hàng <b>${esc(req.khach_hang_ten || '—')}</b></span>
                        <span class="meta-chip">Loại <b>${esc(labelOf('request_type', req.loai_viec))}</b></span>
                        <span class="meta-chip">Ngày cần <b>${formatDate(req.ngay_can)}</b></span>
                        <span class="meta-chip">Hạn phản hồi <b>${formatDate(req.han_phan_hoi)}</b></span>
                        <span class="meta-chip">Ưu tiên <b>${esc(labelOf('priority', req.uu_tien))}</b></span>
                        <span class="meta-chip">Trạng thái <b>${esc(labelOf('request', req.trang_thai))}</b></span>
                        <span class="meta-chip">Tổng dự kiến <b>${formatMoney(d.tong_du_kien)}</b></span>
                    </div>
                    <div class="ws-section-head"><h3>Dòng sản phẩm</h3><button class="btn btn-sm btn-outline" type="button" data-add-line>${icon('plus')} Thêm dòng</button></div>
                    ${table([{ label: 'Sản phẩm' }, { label: 'Phiên bản' }, { label: 'Màu / cỡ' }, { label: 'SL', num: true }, { label: 'Đơn giá', num: true }, { label: 'Thành tiền', num: true }, { label: 'Trạng thái' }], lines, { empty: 'Yêu cầu chưa có dòng sản phẩm.' })}
                    <div class="ws-section-head"><h3>Lịch sử giá</h3><button class="btn btn-sm btn-outline" type="button" data-add-price>${icon('plus')} Đề xuất giá</button></div>
                    ${table([{ label: 'Phiên bản' }, { label: 'Đề xuất', num: true }, { label: 'Duyệt', num: true }, { label: 'Trạng thái' }, { label: 'Lý do' }, { label: '' }], prices, { empty: 'Chưa có đề xuất giá.' })}`,
                footer,
            });
            const wrap = modalState.wrap;
            $('[data-add-line]', wrap)?.addEventListener('click', () => { closeModal(); openRequestLineForm(id); });
            $('[data-add-price]', wrap)?.addEventListener('click', () => { closeModal(); openPriceForm(id); });
            $('[data-confirm]', wrap)?.addEventListener('click', () => { closeModal(); confirmRequest(id); });
            $('[data-convert]', wrap)?.addEventListener('click', () => { closeModal(); openConvertRequest(id); });
            $$('[data-ord="price-approve"]', wrap).forEach((btn) => btn.addEventListener('click', () => { closeModal(); approvePrice(Number(btn.dataset.id), id); }));
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openRequestLineForm(requestId) {
        const products = ordState.lookups?.products || [];
        formModal({
            title: 'Thêm dòng yêu cầu',
            eyebrow: 'Yêu cầu · Dòng sản phẩm',
            submitText: 'Thêm dòng',
            fields: [
                { name: 'san_pham_id', label: 'Sản phẩm', type: 'select', required: true, options: Object.fromEntries(products.map((p) => [p.id, `${p.ma} · ${p.ten}`])) },
                { name: 'phien_ban_id', label: 'Phiên bản đã duyệt', type: 'select', options: versionOptions() },
                { name: 'so_luong', label: 'Số lượng', type: 'number', required: true, step: '0.001', value: 1 },
                { name: 'don_gia_du_kien', label: 'Đơn giá dự kiến (đ)', type: 'number', step: 'any', value: 0 },
                { name: 'mau_sac', label: 'Màu sắc', type: 'text' },
                { name: 'kich_thuoc', label: 'Kích thước', type: 'text' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const version = (ordState.lookups?.versions || []).find((v) => Number(v.id) === Number(payload.phien_ban_id));
                const body = { ...payload, yeu_cau_id: requestId, trang_thai: 'CHO' };
                if (version?.san_pham_id) body.san_pham_id = version.san_pham_id;
                if (!body.san_pham_id) throw new Error('Cần chọn sản phẩm.');
                const res = await api('/resources/yeu-cau-dong', { method: 'POST', body });
                toast(res.message || 'Đã thêm dòng yêu cầu.');
                openRequestDetail(requestId);
            },
        });
    }

    function openPriceForm(requestId) {
        formModal({
            title: 'Đề xuất giá',
            eyebrow: 'Kinh doanh · Lịch sử giá',
            submitText: 'Ghi nhận đề xuất',
            fields: [
                { name: 'gia_de_xuat', label: 'Giá đề xuất (đ)', type: 'number', required: true, step: 'any' },
                { name: 'ben_de_xuat', label: 'Bên đề xuất', type: 'text', placeholder: 'Sale / Xưởng / Kế toán' },
                { name: 'ly_do', label: 'Lý do / căn cứ', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api('/don-hang/prices', { method: 'POST', body: { ...payload, doi_tuong: 'YEU_CAU', doi_tuong_id: requestId } });
                toast(res.message || 'Đã ghi nhận đề xuất giá.');
                openRequestDetail(requestId);
            },
        });
    }

    async function approvePrice(priceId, requestId = null) {
        const ok = await confirmAction({ title: 'Duyệt giá này?', text: 'Giá duyệt sẽ cập nhật vào dòng yêu cầu và dùng khi chuyển thành đơn hàng.', okText: 'Duyệt giá' });
        if (!ok) return;
        try {
            const res = await api(`/don-hang/prices/${priceId}/approve`, { method: 'POST', body: {} });
            toast(res.message || 'Đã duyệt giá.');
            if (requestId) openRequestDetail(requestId); else loadOrdRequests();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function confirmRequest(id) {
        const ok = await confirmAction({ title: 'Xác nhận yêu cầu?', text: 'Yêu cầu đủ thông tin sẽ được khóa để chuyển thành đơn hàng.', okText: 'Xác nhận' });
        if (!ok) return;
        try {
            const res = await api(`/don-hang/requests/${id}/confirm`, { method: 'POST', body: {} });
            toast(res.message || 'Đã xác nhận yêu cầu.');
            loadOrdRequests();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openConvertRequest(id) {
        formModal({
            title: 'Chuyển yêu cầu thành đơn hàng',
            eyebrow: 'Kinh doanh · Chốt đơn',
            submitText: 'Tạo đơn hàng',
            intro: 'Đơn hàng sẽ sao chép các dòng yêu cầu, áp giá đã duyệt (nếu có) và tính tổng tiền.',
            fields: [
                { name: 'ngay_hen_giao', label: 'Ngày hẹn giao', type: 'date', required: true, value: addDays(todayStr(), 21) },
                { name: 'tien_coc', label: 'Tiền cọc (đ)', type: 'number', step: 'any', value: 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/requests/${id}/convert`, { method: 'POST', body: payload });
                toast(res.message || 'Đã tạo đơn hàng.');
                await loadOrdLookups();
                ordState.tab = 'orders';
                $$('#orders-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el.dataset.tab === 'orders'));
                loadOrdOrders();
            },
        });
    }

    async function loadOrdOrders() {
        const panel = $('#orders-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải đơn hàng…</div>';
        try {
            const query = new URLSearchParams();
            if (ordState.ordFilter.q) query.set('q', ordState.ordFilter.q);
            if (ordState.ordFilter.trang_thai) query.set('trang_thai', ordState.ordFilter.trang_thai);
            const data = await api('/don-hang/orders?' + query.toString());
            ordState.orders = data.data?.rows || [];
            renderOrdOrders();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderOrdOrders() {
        const panel = $('#orders-panel');
        const rows = ordState.orders.map((o) => `<tr>
            <td><b>${esc(o.ma)}</b><small class="cell-sub">${esc(o.yeu_cau_ma || '')}</small></td>
            <td><b>${esc(o.khach_hang_ten || '—')}</b></td>
            <td>${formatDate(o.ngay_dat)}</td>
            <td>${formatDate(o.ngay_hen_giao)}</td>
            <td class="num">${formatMoney(o.tong_tien)}</td>
            <td>${badge(o.trang_thai, 'order')}</td>
            <td class="num">${formatNumber(o.so_dong)} · ${formatNumber(o.tong_so_luong, 1)}</td>
            <td class="num">${formatNumber(o.da_phan_bo, 1)}</td>
            <td class="num">${formatNumber(o.so_lenh)}</td>
            <td class="num"><button class="icon-btn" type="button" data-ord="ord-detail" data-id="${o.id}" title="Chi tiết">${icon('eye')}</button></td>
        </tr>`).join('');
        const value = ordState.orders.reduce((sum, o) => sum + Number(o.tong_tien || 0), 0);
        const late = ordState.orders.filter((o) => !['DA_GIAO', 'HUY'].includes(o.trang_thai) && o.ngay_hen_giao && String(o.ngay_hen_giao).slice(0, 10) < todayStr()).length;
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="ord-ord-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('order')).map(([v, l]) => `<option value="${v}" ${v === ordState.ordFilter.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <input class="ws-search" id="ord-ord-q" type="search" placeholder="Tìm mã đơn, khách hàng…" value="${esc(ordState.ordFilter.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-ord="apply-ord-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('ord')}<span class="ws-note">${late ? late + ' đơn trễ hẹn' : 'Không có đơn trễ'}</span></div>
        </div>
        <div class="ws-stat-strip">
            ${statTile('Đơn hàng', String(ordState.orders.length))}
            ${statTile('Tổng giá trị', formatMoney(value))}
            ${statTile('Đơn trễ hẹn', String(late), late ? 'Cần ưu tiên xưởng' : 'Đúng tiến độ')}
        </div>
        ${table([{ label: 'Mã' }, { label: 'Khách hàng' }, { label: 'Ngày đặt' }, { label: 'Hẹn giao' }, { label: 'Tổng tiền', num: true }, { label: 'Trạng thái' }, { label: 'Dòng / SL', num: true }, { label: 'Đã phân bổ', num: true }, { label: 'Lệnh', num: true }, { label: '' }], rows, { empty: 'Chưa có đơn hàng phù hợp.' })}`;
    }

    async function openOrderDetail(id) {
        try {
            const data = await api(`/don-hang/orders/${id}`);
            const d = data.data;
            const order = d.order;
            const lines = (d.lines || []).map((l) => `<tr>
                <td><b>${esc(l.san_pham_ten || l.san_pham_ma || '—')}</b><small class="cell-sub">${esc(l.phien_ban_ma || '')}</small></td>
                <td class="num">${formatNumber(l.so_luong, 2)}</td>
                <td class="num">${formatMoney(l.don_gia)}</td>
                <td class="num">${formatMoney(l.thanh_tien)}</td>
                <td class="num">${formatNumber(l.da_phan_bo, 1)}</td>
                <td class="num">${formatNumber(l.da_nhan, 1)}</td>
                <td>${badge(l.trang_thai, 'line')}</td>
            </tr>`).join('');
            const workOrders = (d.work_orders || []).map((w) => `<tr><td><b>${esc(w.ma)}</b></td><td>${esc(w.muc_dich)}</td><td>${badge(w.trang_thai, 'work')}</td><td>${formatDate(w.ngay_bat_dau)}</td><td>${formatDate(w.ngay_cam_ket)}</td><td class="num"><button class="btn btn-sm btn-outline" type="button" data-ord="work-detail" data-id="${w.id}">Mở</button></td></tr>`).join('');
            const canConvert = !['NHAP', 'HUY'].includes(order.trang_thai) && Number(d.con_lai) > 0.0001;
            openModal({
                title: order.ma || 'Đơn hàng',
                eyebrow: 'Kinh doanh · Chi tiết đơn',
                wide: true,
                body: `<div class="ws-meta-grid">
                        <span class="meta-chip">Khách hàng <b>${esc(order.khach_hang_ten || '—')}</b></span>
                        <span class="meta-chip">Ngày đặt <b>${formatDate(order.ngay_dat)}</b></span>
                        <span class="meta-chip">Hẹn giao <b>${formatDate(order.ngay_hen_giao)}</b></span>
                        <span class="meta-chip">Trạng thái <b>${esc(labelOf('order', order.trang_thai))}</b></span>
                        <span class="meta-chip">Tổng tiền <b>${formatMoney(order.tong_tien)}</b></span>
                        <span class="meta-chip">Cọc <b>${formatMoney(order.tien_coc)}</b></span>
                        <span class="meta-chip">Còn chưa phân bổ <b>${formatNumber(d.con_lai, 2)}</b></span>
                    </div>
                    <div class="ws-section-head"><h3>Dòng sản phẩm</h3><button class="btn btn-sm btn-outline" type="button" data-order-add-line>${icon('plus')} Thêm dòng</button></div>
                    ${table([{ label: 'Sản phẩm' }, { label: 'SL', num: true }, { label: 'Đơn giá', num: true }, { label: 'Thành tiền', num: true }, { label: 'Phân bổ', num: true }, { label: 'Đã nhận', num: true }, { label: 'Trạng thái' }], lines, { empty: 'Đơn hàng chưa có dòng sản phẩm.' })}
                    <div class="ws-section-head"><h3>Lệnh sản xuất</h3></div>
                    ${table([{ label: 'Mã' }, { label: 'Mục đích' }, { label: 'Trạng thái' }, { label: 'Bắt đầu' }, { label: 'Cam kết' }, { label: '' }], workOrders, { empty: 'Chưa tạo lệnh sản xuất.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>
                    <button class="btn btn-outline" type="button" data-status>Đổi trạng thái</button>
                    ${canConvert ? `<button class="btn btn-primary" type="button" data-convert>${icon('arrows')} Tạo lệnh sản xuất</button>` : ''}`,
            });
            const wrap = modalState.wrap;
            $('[data-order-add-line]', wrap)?.addEventListener('click', () => { closeModal(); openOrderLineForm(id); });
            $('[data-status]', wrap)?.addEventListener('click', () => { closeModal(); openOrderStatus(id); });
            $('[data-convert]', wrap)?.addEventListener('click', () => { closeModal(); openConvertOrder(id); });
            $$('[data-ord="work-detail"]', wrap).forEach((btn) => btn.addEventListener('click', () => { closeModal(); openWorkDetail(Number(btn.dataset.id)); }));
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openOrderLineForm(orderId) {
        const products = ordState.lookups?.products || [];
        formModal({
            title: 'Thêm dòng đơn hàng',
            eyebrow: 'Đơn hàng · Sản phẩm',
            submitText: 'Thêm dòng',
            intro: 'Thành tiền và tổng đơn được tính lại tự động sau khi thêm dòng.',
            fields: [
                { name: 'san_pham_id', label: 'Sản phẩm', type: 'select', required: true, options: Object.fromEntries(products.map((p) => [p.id, `${p.ma} · ${p.ten}`])) },
                { name: 'phien_ban_id', label: 'Phiên bản đã duyệt', type: 'select', options: versionOptions() },
                { name: 'so_luong', label: 'Số lượng', type: 'number', required: true, step: '0.001', value: 1 },
                { name: 'don_gia', label: 'Đơn giá (đ)', type: 'number', required: true, step: 'any', value: 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const version = (ordState.lookups?.versions || []).find((v) => Number(v.id) === Number(payload.phien_ban_id));
                const body = { ...payload, don_hang_id: orderId, trang_thai: 'CHOT' };
                if (version?.san_pham_id) body.san_pham_id = version.san_pham_id;
                await api('/resources/don-hang-san-pham', { method: 'POST', body });
                toast('Đã thêm dòng đơn hàng.');
                openOrderDetail(orderId);
            },
        });
    }

    function openOrderStatus(id) {
        formModal({
            title: 'Cập nhật trạng thái đơn',
            eyebrow: 'Đơn hàng',
            submitText: 'Cập nhật',
            fields: [{ name: 'trang_thai', label: 'Trạng thái', type: 'select', required: true, options: optionRows('order') }],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/orders/${id}/status`, { method: 'POST', body: payload });
                toast(res.message || 'Đã cập nhật trạng thái.');
                loadOrdOrders();
            },
        });
    }

    function openConvertOrder(id) {
        formModal({
            title: 'Tạo lệnh sản xuất',
            eyebrow: 'Đơn hàng → Xưởng',
            submitText: 'Tạo lệnh & tính nhu cầu',
            intro: 'Hệ thống tạo lệnh, phân bổ sản lượng còn lại và bung nhu cầu vật tư/giờ công từ BOM đã duyệt.',
            fields: [
                { name: 'muc_dich', label: 'Mục đích lệnh', type: 'text', placeholder: 'Sản xuất đơn hàng…' },
                { name: 'nguoi_quan_ly_id', label: 'Người quản lý', type: 'select', options: employeeOptions() },
                { name: 'ngay_bat_dau', label: 'Ngày bắt đầu', type: 'date', required: true, value: todayStr() },
                { name: 'ngay_cam_ket', label: 'Ngày cam kết', type: 'date', value: addDays(todayStr(), 21) },
                { name: 'uu_tien', label: 'Ưu tiên', type: 'select', value: 'BINH_THUONG', options: optionRows('priority') },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/orders/${id}/convert`, { method: 'POST', body: payload });
                toast(res.message || 'Đã tạo lệnh sản xuất.');
                if (res.data?.requirements?.warning) toast(res.data.requirements.warning, 'error');
                await loadOrdLookups();
                ordState.tab = 'work';
                $$('#orders-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el.dataset.tab === 'work'));
                loadOrdWork();
                if (res.data?.lenh_id) window.setTimeout(() => openWorkDetail(res.data.lenh_id), 500);
            },
        });
    }

    async function loadOrdWork() {
        const panel = $('#orders-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải lệnh sản xuất…</div>';
        try {
            const query = new URLSearchParams();
            if (ordState.workFilter.q) query.set('q', ordState.workFilter.q);
            if (ordState.workFilter.trang_thai) query.set('trang_thai', ordState.workFilter.trang_thai);
            const data = await api('/don-hang/work-orders?' + query.toString());
            ordState.work = data.data?.rows || [];
            renderOrdWork();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderOrdWork() {
        const panel = $('#orders-panel');
        const rows = ordState.work.map((w) => `<tr>
            <td><b>${esc(w.ma)}</b><small class="cell-sub">${esc(w.don_hang_ma || '')}</small></td>
            <td><b>${esc(w.muc_dich)}</b><small class="cell-sub">${esc(w.nguoi_quan_ly_ten || '')}</small></td>
            <td>${formatDate(w.ngay_bat_dau)}</td>
            <td>${formatDate(w.ngay_cam_ket)}</td>
            <td>${badge(w.trang_thai, 'work')}</td>
            <td class="num">${formatNumber(w.so_luong_phan_bo, 1)}</td>
            <td class="num">${formatNumber(w.so_luong_da_nhan, 1)}<small class="cell-sub">${formatNumber(w.tien_do, 1)}%</small></td>
            <td class="num">${formatNumber(w.gio_dinh_muc, 1)} / ${formatNumber(w.gio_thuc_te, 1)}</td>
            <td class="num">${formatNumber(w.so_vat_tu)}</td>
            <td class="num"><button class="icon-btn" type="button" data-ord="work-detail" data-id="${w.id}" title="Chi tiết">${icon('eye')}</button></td>
        </tr>`).join('');
        const open = ordState.work.filter((w) => !['DONG', 'HUY'].includes(w.trang_thai)).length;
        const hours = ordState.work.reduce((sum, w) => sum + Number(w.gio_dinh_muc || 0), 0);
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="ord-work-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('work')).map(([v, l]) => `<option value="${v}" ${v === ordState.workFilter.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <input class="ws-search" id="ord-work-q" type="search" placeholder="Tìm mã lệnh, mục đích…" value="${esc(ordState.workFilter.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-ord="apply-work-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('ord')}<span class="ws-note">${open} lệnh mở · ${formatNumber(hours, 1)} giờ định mức</span></div>
        </div>
        ${table([{ label: 'Mã' }, { label: 'Mục đích' }, { label: 'Bắt đầu' }, { label: 'Cam kết' }, { label: 'Trạng thái' }, { label: 'Phân bổ', num: true }, { label: 'Đã nhận', num: true }, { label: 'Giờ ĐM / TT', num: true }, { label: 'Vật tư', num: true }, { label: '' }], rows, { empty: 'Chưa có lệnh sản xuất phù hợp.' })}`;
    }

    async function openWorkDetail(id) {
        try {
            const data = await api(`/don-hang/work-orders/${id}`);
            const d = data.data;
            const w = d.work_order;
            const alloc = (d.allocations || []).map((a) => `<tr>
                <td><b>${esc(a.san_pham_ten || a.san_pham_ma || '—')}</b><small class="cell-sub">${esc(a.bien_the_ten || '')}</small></td>
                <td class="num">${formatNumber(a.so_luong_phan_bo, 2)}</td>
                <td class="num">${formatNumber(a.so_luong_da_nhan, 2)}</td>
                <td class="num">${formatNumber(a.so_luong_huy, 2)}</td>
                <td class="num">${formatNumber(Math.max(0, a.so_luong_phan_bo - a.so_luong_da_nhan - a.so_luong_huy), 2)}</td>
                <td class="num"><button class="btn btn-sm btn-outline" type="button" data-ord="alloc-update" data-id="${a.id}">Cập nhật</button></td>
            </tr>`).join('');
            const mats = (d.materials || []).map((m) => `<tr>
                <td><b>${esc(m.vat_tu_ten || m.vat_tu_ma || '—')}</b><small class="cell-sub">${esc(m.vat_tu_loai || '')}</small></td>
                <td>${esc(m.quy_cach_ten || m.quy_cach_ma || '—')}</td>
                <td class="num">${formatNumber(m.so_luong_can, 3)}</td>
                <td class="num">${formatNumber(m.so_luong_da_cap, 3)}</td>
                <td class="num">${formatNumber(m.so_luong_hoan, 3)}</td>
                <td class="num">${formatMoney(m.don_gia)}</td>
            </tr>`).join('');
            const labors = (d.labors || []).map((l) => `<tr>
                <td>${badge(l.nhom_tho, 'group')}</td>
                <td>${esc(l.cong_doan)}</td>
                <td class="num">${formatNumber(l.gio_dinh_muc, 2)}</td>
                <td class="num">${formatNumber(l.gio_thuc_te, 2)}</td>
                <td class="num">${formatMoney(l.don_gia_gio)}</td>
                <td>${badge(l.trang_thai, 'task')}</td>
            </tr>`).join('');
            const schedule = (d.schedule || []).map((s) => `<tr><td>${formatDate(s.ngay)}</td><td>${badge(s.nhom_tho, 'group')}</td><td>${esc(s.nhan_vien_ten || '—')}</td><td class="num">${formatNumber(s.gio_bo_tri, 2)} h</td><td>${badge(s.trang_thai, 'schedule')}</td></tr>`).join('');
            const logs = (d.worklogs || []).map((l) => `<tr><td>${formatDate(l.ngay)}</td><td>${esc(l.nhan_vien_ten || '—')}</td><td>${esc(labelOf('labor', l.loai_cong))}</td><td class="num">${formatNumber(l.gio, 2)} h</td></tr>`).join('');
            openModal({
                title: w.ma || 'Lệnh sản xuất',
                eyebrow: 'Xưởng · Chi tiết lệnh',
                wide: true,
                body: `<div class="ws-meta-grid">
                        <span class="meta-chip">Đơn hàng <b>${esc(w.don_hang_ma || '—')}</b></span>
                        <span class="meta-chip">Quản lý <b>${esc(w.nguoi_quan_ly_ten || '—')}</b></span>
                        <span class="meta-chip">Bắt đầu <b>${formatDate(w.ngay_bat_dau)}</b></span>
                        <span class="meta-chip">Cam kết <b>${formatDate(w.ngay_cam_ket)}</b></span>
                        <span class="meta-chip">Trạng thái <b>${esc(labelOf('work', w.trang_thai))}</b></span>
                        <span class="meta-chip">Phân bổ <b>${formatNumber(d.so_luong_phan_bo, 1)}</b> · Đã nhận <b>${formatNumber(d.so_luong_da_nhan, 1)}</b></span>
                        <span class="meta-chip">Giờ ĐM <b>${formatNumber(d.gio_dinh_muc, 1)}</b> · TT <b>${formatNumber(d.gio_thuc_te, 1)}</b></span>
                        <span class="meta-chip">Chi phí <b>${formatMoney(d.tien_vat_tu + d.tien_cong)}</b></span>
                    </div>
                    <div class="ws-section-head"><h3>Phân bổ nhu cầu</h3></div>
                    ${table([{ label: 'Sản phẩm' }, { label: 'Phân bổ', num: true }, { label: 'Đã nhận', num: true }, { label: 'Đã hủy', num: true }, { label: 'Còn lại', num: true }, { label: '' }], alloc, { empty: 'Lệnh chưa phân bổ sản lượng.' })}
                    <div class="ws-section-head"><h3>Nhu cầu vật tư</h3></div>
                    ${table([{ label: 'Vật tư' }, { label: 'Quy cách' }, { label: 'Cần', num: true }, { label: 'Đã cấp', num: true }, { label: 'Hoàn', num: true }, { label: 'Đơn giá', num: true }], mats, { empty: 'Chưa tính nhu cầu vật tư.' })}
                    <div class="ws-section-head"><h3>Nhu cầu công</h3></div>
                    ${table([{ label: 'Nhóm' }, { label: 'Công đoạn' }, { label: 'Giờ ĐM', num: true }, { label: 'Giờ TT', num: true }, { label: 'Đơn giá', num: true }, { label: 'Trạng thái' }], labors, { empty: 'Chưa tính nhu cầu công.' })}
                    <div class="ws-detail-grid">
                        <section><div class="ws-section-head"><h3>Lịch xưởng</h3></div>${table([{ label: 'Ngày' }, { label: 'Nhóm' }, { label: 'Thợ' }, { label: 'Giờ', num: true }, { label: 'Trạng thái' }], schedule, { empty: 'Chưa xếp lịch.' })}</section>
                        <section><div class="ws-section-head"><h3>Nhật ký công</h3></div>${table([{ label: 'Ngày' }, { label: 'Thợ' }, { label: 'Loại' }, { label: 'Giờ', num: true }], logs, { empty: 'Chưa ghi nhận giờ thực tế.' })}</section>
                    </div>`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>
                    <button class="btn btn-outline" type="button" data-req>${icon('clock')} Tính lại nhu cầu</button>
                    <button class="btn btn-outline" type="button" data-plan>${icon('arrows')} Xếp lịch</button>
                    <button class="btn btn-primary" type="button" data-status>Đổi trạng thái</button>`,
            });
            const wrap = modalState.wrap;
            $('[data-req]', wrap)?.addEventListener('click', () => { closeModal(); generateRequirements(id); });
            $('[data-plan]', wrap)?.addEventListener('click', () => { closeModal(); planWork(id); });
            $('[data-status]', wrap)?.addEventListener('click', () => { closeModal(); openWorkStatus(id); });
            $$('[data-ord="alloc-update"]', wrap).forEach((btn) => btn.addEventListener('click', () => { closeModal(); openAllocationForm(Number(btn.dataset.id), id); }));
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function generateRequirements(id) {
        const ok = await confirmAction({ title: 'Tính lại nhu cầu?', text: 'Hệ thống bung lại vật tư và giờ công từ BOM đã duyệt. Không thực hiện khi lệnh đã cấp vật tư.', okText: 'Tính lại' });
        if (!ok) return;
        try {
            const res = await api(`/don-hang/work-orders/${id}/requirements`, { method: 'POST', body: {} });
            toast(`${res.message || 'Đã tính nhu cầu.'} ${res.data?.vat_tu || 0} vật tư · ${res.data?.cong_doan || 0} công đoạn.`);
            if (res.data?.warning) toast(res.data.warning, 'error');
            loadOrdWork();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function planWork(id) {
        try {
            const res = await api(`/ke-hoach/lenh/${id}/plan`, { method: 'POST', body: {} });
            toast(res.data?.ngay_du_kien ? `Đã xếp lịch, dự kiến xong ${formatDate(res.data.ngay_du_kien)}.` : (res.message || 'Đã xếp lịch.'));
            if (res.data?.warning) toast(res.data.warning, 'error');
            loadOrdWork();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openWorkStatus(id) {
        formModal({
            title: 'Cập nhật trạng thái lệnh',
            eyebrow: 'Lệnh sản xuất',
            submitText: 'Cập nhật',
            fields: [{ name: 'trang_thai', label: 'Trạng thái', type: 'select', required: true, options: optionRows('work') }],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/work-orders/${id}/status`, { method: 'POST', body: payload });
                toast(res.message || 'Đã cập nhật trạng thái lệnh.');
                loadOrdWork();
            },
        });
    }

    function openAllocationForm(allocationId, workId = null) {
        formModal({
            title: 'Cập nhật phân bổ nhu cầu',
            eyebrow: 'Lệnh sản xuất · Nhận hàng',
            submitText: 'Lưu phân bổ',
            intro: 'Tổng số lượng đã nhận và đã hủy không được vượt số lượng phân bổ.',
            fields: [
                { name: 'so_luong_da_nhan', label: 'Số lượng đã nhận', type: 'number', required: true, step: '0.001', value: 0 },
                { name: 'so_luong_huy', label: 'Số lượng hủy', type: 'number', step: '0.001', value: 0 },
            ],
            onSubmit: async (payload) => {
                const res = await api('/don-hang/allocations/update', { method: 'POST', body: { ...payload, id: allocationId } });
                toast(res.message || 'Đã cập nhật phân bổ.');
                if (workId) openWorkDetail(workId); else loadOrdWork();
            },
        });
    }

    async function loadOrdCustomers() {
        const panel = $('#orders-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải khách hàng…</div>';
        try {
            const data = await api('/resources/khach-hang?per_page=200');
            ordState.customers = data.rows || [];
            renderOrdCustomers();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderOrdCustomers() {
        const panel = $('#orders-panel');
        const rows = ordState.customers.map((c) => `<tr>
            <td><b>${esc(c.ma)}</b></td>
            <td><b>${esc(c.ten)}</b><small class="cell-sub">${esc(c.nguoi_lien_he || '')}</small></td>
            <td>${esc(labelOf('customer_type', c.loai))}</td>
            <td>${esc(c.dien_thoai || '—')}</td>
            <td>${esc(c.email || '—')}</td>
            <td>${esc(c.dia_chi || '—')}</td>
            <td>${badge(c.trang_thai, 'active')}</td>
            <td class="num"><button class="icon-btn" type="button" data-ord="edit-customer" data-id="${c.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn danger" type="button" data-ord="delete-customer" data-id="${c.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group"><span class="ws-note">${ordState.customers.length} khách hàng</span></div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-ord="add-customer">${icon('plus')} Thêm khách hàng</button></div>
        </div>
        ${table([{ label: 'Mã' }, { label: 'Tên' }, { label: 'Loại' }, { label: 'Điện thoại' }, { label: 'Email' }, { label: 'Địa chỉ' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có khách hàng.' })}`;
    }

    function openCustomerForm(row = null) {
        formModal({
            title: row ? 'Sửa khách hàng' : 'Thêm khách hàng',
            eyebrow: 'Kinh doanh · Khách hàng',
            submitText: row ? 'Lưu thay đổi' : 'Tạo khách hàng',
            fields: [
                { name: 'ma', label: 'Mã khách hàng', type: 'text', required: true, value: row?.ma || ('KH' + String(Date.now()).slice(-5)) },
                { name: 'ten', label: 'Tên khách hàng', type: 'text', required: true, value: row?.ten || '' },
                { name: 'loai', label: 'Loại', type: 'select', required: true, value: row?.loai || 'CA_NHAN', options: optionRows('customer_type') },
                { name: 'dien_thoai', label: 'Điện thoại', type: 'text', value: row?.dien_thoai || '' },
                { name: 'email', label: 'Email', type: 'text', value: row?.email || '' },
                { name: 'nguoi_lien_he', label: 'Người liên hệ', type: 'text', value: row?.nguoi_lien_he || '' },
                { name: 'dia_chi', label: 'Địa chỉ', type: 'text', full: true, value: row?.dia_chi || '' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', required: true, value: row?.trang_thai || 'HOAT_DONG', options: optionRows('active') },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/resources/khach-hang/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/resources/khach-hang', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu khách hàng.');
                await loadOrdLookups();
                loadOrdCustomers();
            },
        });
    }

    async function deleteCustomer(id) {
        const ok = await confirmAction({ title: 'Xóa khách hàng?', text: 'Hồ sơ khách hàng sẽ được chuyển vào trạng thái đã xóa.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/resources/khach-hang/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa khách hàng.');
            await loadOrdLookups();
            loadOrdCustomers();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    /* ---------------------------------------------------------------------
       Module 6b · Quy trình quản trị đơn hàng 9 bước (TO-BE V3.3)
       --------------------------------------------------------------------- */
    const flowStages = () => ordState.flow.lookups?.stages || {};
    const flowGateConfig = (code) => ordState.flow.lookups?.gates?.[code] || {};
    const flowGroupConfig = (code) => ordState.flow.lookups?.handover_groups?.[code] || {};
    const flowStageLabel = (stage) => flowStages()[String(stage)]?.ten || `Bước ${stage}`;
    const flowComplexityOptions = () => ({ DON_GIAN: 'Đơn giản', TIEU_CHUAN: 'Tiêu chuẩn', PHUC_TAP: 'Phức tạp' });
    const flowSupplierOptions = () => Object.fromEntries((ordState.flow.lookups?.suppliers || []).map((s) => [s.id, `${s.ma} · ${s.ten}`]));
    const flowEmployeeOptions = () => Object.fromEntries((ordState.flow.lookups?.employees || []).map((e) => [e.id, `${e.ma} · ${e.ten}`]));
    const flowGroupOptions = () => Object.fromEntries(Object.entries(ordState.flow.lookups?.handover_groups || {}).map(([key, group]) => [key, `${key} · ${group.ten}`]));
    const flowCauseOptions = () => ({
        TU_VAN_SAI: 'Tư vấn / xác nhận sai yêu cầu',
        LOI_SAN_XUAT: 'Lỗi sản xuất',
        LOI_HANG_MUA: 'Lỗi hàng mua',
        HU_HONG_VAN_CHUYEN: 'Hư hỏng khi vận chuyển',
        LOI_LAP_DAT: 'Lỗi kỹ thuật lắp đặt',
        SU_DUNG_SAI: 'Sử dụng sai hướng dẫn',
    });
    const flowGateName = (code) => flowGateConfig(code).ten || code;
    const flowProgressBar = (value, label = '') => `<div class="flow-progress" title="${Number(value).toFixed(1)}%"><span style="width:${Math.max(0, Math.min(100, Number(value) || 0))}%"></span></div>${label ? `<small class="cell-sub">${esc(label)}</small>` : ''}`;

    async function loadFlowLookups() {
        const data = await api('/don-hang/quy-trinh/lookups');
        ordState.flow.lookups = data.data || { suppliers: [], employees: [], stock: [], stages: {}, gates: {}, handover_groups: {} };
    }

    async function loadOrdFlow() {
        const panel = $('#orders-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải quy trình 9 bước…</div>';
        try {
            if (!ordState.flow.lookups) await loadFlowLookups();
            const query = new URLSearchParams();
            if (ordState.flow.filter.q) query.set('q', ordState.flow.filter.q);
            if (ordState.flow.filter.muc_do_phuc_tap) query.set('muc_do_phuc_tap', ordState.flow.filter.muc_do_phuc_tap);
            const [board, kpi] = await Promise.all([
                api('/don-hang/quy-trinh?' + query.toString()),
                api('/don-hang/quy-trinh/kpi'),
            ]);
            ordState.flow.rows = board.data?.board?.rows || [];
            ordState.flow.stats = board.data?.stats || null;
            ordState.flow.kpi = kpi.data || null;
            renderOrdFlow();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderOrdFlow() {
        const panel = $('#orders-panel');
        if (!panel) return;
        const all = ordState.flow.rows;
        const stageFilter = String(ordState.flow.filter.giai_doan || '');
        const rows = stageFilter ? all.filter((r) => String(r.giai_doan) === stageFilter) : all;
        const counts = {};
        all.forEach((r) => { counts[r.giai_doan] = (counts[r.giai_doan] || 0) + 1; });
        const stats = ordState.flow.stats || {};
        const stages = Array.from({ length: 9 }, (_, index) => index + 1);
        const stepper = stages.map((stage) => {
            const meta = flowStages()[String(stage)] || {};
            const active = stageFilter === String(stage);
            return `<button type="button" class="flow-step ${active ? 'is-current' : ''}" data-ord="flow-stage" data-stage="${stage}" title="${esc(meta.mo_ta || '')}">
                <span class="flow-step-num">BƯỚC ${stage} · ${esc(meta.bo_phan || '')}</span>
                <span class="flow-step-name">${esc(meta.ten || flowStageLabel(stage))}</span>
                <span class="flow-step-count">${counts[stage] || 0} đơn${active ? ' · đang lọc' : ''}</span>
            </button>`;
        }).join('');
        const tableRows = rows.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.yeu_cau_ma || '')}</small></td>
            <td><b>${esc(r.khach_hang_ten || '—')}</b><small class="cell-sub">${esc(r.nguoi_phu_trach_ten || '')}</small></td>
            <td><span class="flow-stage-pill">B${r.giai_doan}</span> ${esc(flowStageLabel(r.giai_doan))}</td>
            <td>${badge(r.muc_do_phuc_tap, 'complexity')}</td>
            <td style="min-width:130px">${flowProgressBar(r.tien_do, `${r.cong_dat}/${r.cong_bat_buoc} cổng bắt buộc`)}</td>
            <td>${r.cong_ke_tiep ? `<b class="flow-gate-code">${esc(r.cong_ke_tiep)}</b><small class="cell-sub">${esc(r.ten_cong_ke_tiep || flowGateName(r.cong_ke_tiep))}</small>` : '<span class="badge tone-green">Đã đủ cổng</span>'}</td>
            <td>${formatDate(r.ngay_hen_giao)}${r.qua_han ? '<small class="cell-sub" style="color:var(--danger)">Quá hạn</small>' : ''}</td>
            <td class="num">${formatMoney(r.tong_tien)}<small class="cell-sub">Đã thu ${formatMoney(r.da_thanh_toan)}</small></td>
            <td>${badge(r.trang_thai, 'order')}${r.ban_giao_cho ? `<small class="cell-sub">${r.ban_giao_cho} bàn giao chờ</small>` : ''}</td>
            <td class="num"><button class="icon-btn" type="button" data-ord="flow-detail" data-id="${r.id}" title="Mở quy trình">${icon('eye')}</button></td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="ord-flow-stage"><option value="">Mọi giai đoạn</option>${stages.map((stage) => `<option value="${stage}" ${stageFilter === String(stage) ? 'selected' : ''}>B${stage} · ${esc(flowStageLabel(stage))}</option>`).join('')}</select>
                <select id="ord-flow-complexity"><option value="">Mọi kịch bản</option>${Object.entries(flowComplexityOptions()).map(([v, l]) => `<option value="${v}" ${ordState.flow.filter.muc_do_phuc_tap === v ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <input class="ws-search" id="ord-flow-q" type="search" placeholder="Tìm mã đơn, khách hàng…" value="${esc(ordState.flow.filter.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-ord="flow-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('ord')}<span class="ws-note">TO-BE V3.3 · 8 cổng · 5 nhóm bàn giao</span></div>
        </div>
        <div class="ws-stat-strip">
            ${statTile('Đơn đang mở', String(stats.don_mo ?? 0), 'Chưa giao / chưa hủy')}
            ${statTile('Đơn trễ hẹn', String(stats.don_tre ?? 0), stats.don_tre ? 'Cần ưu tiên xử lý' : 'Đúng tiến độ')}
            ${statTile('Cổng bắt buộc chờ', String(stats.cong_cho ?? 0), 'Trên toàn bộ đơn mở')}
            ${statTile('Chờ xác nhận', String((stats.ban_giao_cho ?? 0) + (stats.thanh_toan_cho ?? 0)), `${stats.ban_giao_cho ?? 0} bàn giao · ${stats.thanh_toan_cho ?? 0} thanh toán`)}
        </div>
        <div class="flow-stepper">${stepper}</div>
        ${table([
            { label: 'Đơn hàng' }, { label: 'Khách hàng' }, { label: 'Giai đoạn' }, { label: 'Kịch bản' },
            { label: 'Tiến độ cổng' }, { label: 'Cổng kế tiếp' }, { label: 'Hẹn giao' },
            { label: 'Giá trị', num: true }, { label: 'Trạng thái' }, { label: '' },
        ], tableRows, { empty: 'Chưa có đơn hàng phù hợp quy trình.' })}
        ${renderFlowKpi()}`;
    }

    function renderFlowKpi() {
        const kpi = ordState.flow.kpi;
        if (!kpi) return '';
        const rows = (kpi.rows || []).map((r) => `<tr>
            <td><b class="flow-gate-code">${esc(r.ma)}</b></td>
            <td><b>${esc(r.ten)}</b><small class="cell-sub">${esc(r.nguon)} · ${esc(r.trach_nhiem)}</small></td>
            <td>${esc(r.nhom)}</td>
            <td class="num">${r.gia_tri === null ? '<span class="cell-muted">—</span>' : `${formatNumber(r.gia_tri, 1)} ${esc(r.don_vi)}`}</td>
            <td class="num">${formatNumber(r.muc_tieu, 1)} ${esc(r.don_vi)}</td>
            <td>${badge(r.trang_thai, 'kpi_eval')}</td>
        </tr>`).join('');
        const summary = kpi.tong_quan || {};
        return `<section class="flow-kpi">
            <div class="ws-section-head">
                <div><h3>KPI quản trị đơn hàng</h3><span class="ws-note">10 chỉ số theo TO-BE · ${summary.so_don || 0} đơn trong phạm vi</span></div>
                <span class="ws-note">${summary.tot || 0} tốt · ${summary.can_cai_thien || 0} cần cải thiện · ${summary.chua_du_du_lieu || 0} thiếu dữ liệu</span>
            </div>
            ${table([{ label: 'Mã' }, { label: 'Chỉ số' }, { label: 'Nhóm' }, { label: 'Giá trị', num: true }, { label: 'Mục tiêu', num: true }, { label: 'Đánh giá' }], rows, { empty: 'Chưa đủ dữ liệu KPI.' })}
        </section>`;
    }

    async function openOrderFlow(id) {
        try {
            const data = await api(`/don-hang/quy-trinh/${id}`);
            ordState.flow.currentId = id;
            renderFlowDetail(data.data);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function renderFlowDetail(d) {
        const order = d.order;
        const totals = d.totals || {};
        const stage = Number(order.giai_doan);
        const stageSteps = Array.from({ length: 9 }, (_, index) => index + 1).map((step) => {
            const meta = flowStages()[String(step)] || {};
            const cls = step < stage ? 'is-done' : step === stage ? 'is-current' : '';
            return `<div class="flow-step ${cls}">
                <span class="flow-step-num">BƯỚC ${step}</span>
                <span class="flow-step-name">${esc(meta.ten || flowStageLabel(step))}</span>
                <span class="flow-step-count">${esc(meta.bo_phan || '')}</span>
            </div>`;
        }).join('');
        const gates = (d.gates || []).map((gate) => {
            const met = ['DA_DAT', 'MIEN_TRU'].includes(gate.trang_thai);
            return `<article class="flow-gate ${met ? 'is-done' : ''}">
                <div class="flow-gate-head">
                    <span class="flow-gate-code">${esc(gate.ma_cg)}</span>
                    ${badge(gate.trang_thai, 'gate_status')}
                    <span class="badge tone-${gate.bat_buoc ? 'amber' : 'gray'}">${gate.bat_buoc ? 'Bắt buộc' : 'Tùy chọn'}</span>
                </div>
                <b>${esc(gate.ten)}</b>
                <p class="flow-gate-cond">${esc(gate.dieu_kien)}</p>
                <div class="flow-gate-meta">Đầu mối: ${esc(gate.vai_tro)}${gate.xac_nhan_luc ? ` · ${formatDateTime(gate.xac_nhan_luc)}` : ''}</div>
                ${flowGateDataText(gate) ? `<div class="flow-gate-note">${esc(flowGateDataText(gate))}</div>` : ''}
                ${met ? '' : `<div class="flow-gate-actions"><button class="btn btn-sm btn-outline" type="button" data-flow-gate="${esc(gate.ma_cg)}">${icon('check')} Xác nhận đạt</button></div>`}
            </article>`;
        }).join('');
        const lines = (d.lines || []).map((line) => `<tr>
            <td><b>${esc(line.san_pham_ten || line.san_pham_ma || '—')}</b><small class="cell-sub">${esc(line.phien_ban_ma || '')} · tồn khả dụng ${formatNumber(line.ton_kha_dung, 1)}</small></td>
            <td class="num">${formatNumber(line.so_luong, 2)}<small class="cell-sub">còn ${formatNumber(line.so_luong_con_lai, 2)}</small></td>
            <td>${line.phuong_an_cung_ung ? badge(line.phuong_an_cung_ung, 'supply_method') : '<span class="cell-muted">Chưa chọn</span>'}</td>
            <td>${esc(line.nha_cung_cap_ten || '—')}</td>
            <td>${formatDate(line.ngay_cam_ket)}</td>
            <td class="num">${formatNumber(line.so_luong_giu, 1)}</td>
            <td class="num">${formatNumber(line.so_luong_da_giao, 1)}</td>
            <td>${badge(line.trang_thai_cung_ung, 'supply_status')}</td>
            <td class="num"><div class="flow-line-actions">
                <button class="btn btn-sm btn-outline" type="button" data-flow-decision="${line.id}">${icon('tag')} Phương án</button>
                <button class="btn btn-sm btn-outline" type="button" data-flow-reserve="${line.id}" ${Number(line.so_luong_con_lai) <= 0 ? 'disabled' : ''}>${icon('box')} Giữ hàng</button>
            </div></td>
        </tr>`).join('');
        const holds = (d.holds || []).map((h) => `<tr>
            <td><b>${esc(h.ma)}</b></td>
            <td><b>${esc(h.san_pham_ten || h.san_pham_ma || '—')}</b></td>
            <td>${esc(h.ma_vi_tri || 'Kho')}</td>
            <td class="num">${formatNumber(h.so_luong_giu, 2)}</td>
            <td class="num">${formatNumber(h.so_luong_da_xuat, 2)}</td>
            <td>${badge(h.trang_thai, 'hold_status')}</td>
            <td>${formatDate(h.ngay_giu)}</td>
            <td>${formatDate(h.ngay_het_han)}</td>
            <td class="num">${h.trang_thai === 'DANG_GIU' ? `<button class="btn btn-sm btn-ghost" type="button" data-flow-release="${h.id}">Nhả giữ</button>` : ''}</td>
        </tr>`).join('');
        const handovers = (d.handovers || []).map((h) => `<tr>
            <td><b>${esc(h.ma)}</b><small class="cell-sub">${esc(h.tieu_de)}</small></td>
            <td><b>${esc(h.nhom_th)}</b></td>
            <td>${badge(h.trang_thai, 'handover_status')}</td>
            <td>${formatDateTime(h.thoi_diem_ban_giao)}<small class="cell-sub">${esc(h.nguoi_ban_giao_ten || '')}</small></td>
            <td>${formatDateTime(h.thoi_diem_tiep_nhan)}<small class="cell-sub">${esc(h.nguoi_tiep_nhan_ten || '')}</small></td>
            <td>${formatDateTime(h.thoi_han_phan_hoi)}</td>
            <td class="cell-muted">${esc(h.phan_hoi || '')}</td>
            <td class="num">${['CHO_TIEP_NHAN', 'YEU_CAU_BO_SUNG'].includes(h.trang_thai) ? `<button class="btn btn-sm btn-outline" type="button" data-flow-respond="${h.id}">Phản hồi</button>` : ''}</td>
        </tr>`).join('');
        const payments = (d.payments || []).map((p) => `<tr>
            <td><b>${esc(p.ma)}</b></td>
            <td>${esc(labelOf('payment_type', p.loai))}</td>
            <td class="num">${formatMoney(p.so_tien)}</td>
            <td>${esc(labelOf('payment_method', p.phuong_thuc))}</td>
            <td>${badge(p.trang_thai, 'payment_record_status')}</td>
            <td>${esc(p.nguoi_ghi_nhan_ten || '')}</td>
            <td class="num">${p.trang_thai === 'CHO_XAC_NHAN' ? `<div class="flow-line-actions"><button class="btn btn-sm btn-outline" type="button" data-flow-payment-ok="${p.id}">Xác nhận</button><button class="btn btn-sm btn-ghost" type="button" data-flow-payment-no="${p.id}">Từ chối</button></div>` : ''}</td>
        </tr>`).join('');
        const deliveries = (d.deliveries || []).map((g) => `<tr>
            <td><b>${esc(g.ma)}</b><small class="cell-sub">Đợt ${g.dot}</small></td>
            <td>${formatDate(g.ngay_giao)}</td>
            <td>${esc(labelOf('delivery_method', g.hinh_thuc))}</td>
            <td class="num">${formatNumber(g.so_luong, 2)}</td>
            <td>${esc(g.nguoi_nhan || '—')}</td>
            <td>${badge(g.ket_qua_nghiem_thu, 'acceptance_status')}</td>
            <td class="num">${g.ket_qua_nghiem_thu !== 'DAT' ? `<button class="btn btn-sm btn-outline" type="button" data-flow-accept="${g.id}">Nghiệm thu</button>` : ''}</td>
        </tr>`).join('');
        const afterSales = (d.after_sales || []).map((h) => `<tr>
            <td><b>${esc(h.ma)}</b></td>
            <td>${esc(labelOf('after_sales_type', h.loai))}</td>
            <td><b>${esc(h.tieu_de)}</b><small class="cell-sub">${esc(h.san_pham_ma || '')}</small></td>
            <td>${formatDate(h.ngay_tiep_nhan)}</td>
            <td>${formatDate(h.han_xu_ly)}</td>
            <td>${badge(h.trang_thai, 'after_sales_state')}</td>
        </tr>`).join('');
        const footer = `<button class="btn btn-ghost" type="button" data-close>Đóng</button>
            <button class="btn btn-outline" type="button" data-flow-complexity>${icon('layers')} Kịch bản</button>
            <button class="btn btn-primary" type="button" data-flow-stage>${icon('arrows')} Chuyển giai đoạn</button>`;

        openModal({
            title: `${order.ma} · ${flowStageLabel(stage)}`,
            eyebrow: 'Quy trình đơn hàng · TO-BE V3.3',
            wide: true,
            body: `<div class="ws-meta-grid">
                    <span class="meta-chip">Khách hàng <b>${esc(order.khach_hang_ten || '—')}</b></span>
                    <span class="meta-chip">Giai đoạn <b>B${stage}/9</b></span>
                    <span class="meta-chip">Kịch bản <b>${esc(labelOf('complexity', order.muc_do_phuc_tap))}</b></span>
                    <span class="meta-chip">Hẹn giao <b>${formatDate(order.ngay_hen_giao)}</b></span>
                    <span class="meta-chip">Tổng tiền <b>${formatMoney(order.tong_tien)}</b></span>
                    <span class="meta-chip">Đã thu <b>${formatMoney(totals.da_thanh_toan)}</b></span>
                    <span class="meta-chip">Cọc yêu cầu <b>${formatMoney(totals.tien_coc_yeu_cau)}</b></span>
                    <span class="meta-chip">Công nợ <b>${formatMoney(totals.cong_no)}</b></span>
                </div>
                <div class="flow-stage-row">
                    ${flowProgressBar(d.progress, `${d.progress}% cổng bắt buộc đã đạt`)}
                    <span class="ws-note">Đã giao ${formatNumber(totals.da_giao, 1)} / ${formatNumber(totals.tong_so_luong, 1)} · Giữ ${formatNumber(totals.da_giu, 1)} · Nghiệm thu ${formatNumber(totals.da_nghiem_thu, 1)}</span>
                </div>
                <div class="ws-section-head"><h3>9 bước quy trình</h3><span class="ws-note">${d.next_gate ? `Cổng kế tiếp: ${esc(d.next_gate.ma_cg)} · ${esc(d.next_gate.ten)}` : 'Đã đạt toàn bộ cổng bắt buộc'}</span></div>
                <div class="flow-stepper is-detail">${stageSteps}</div>
                <div class="ws-section-head"><h3>8 cổng kiểm soát</h3><span class="ws-note">CG01–CG08 · xác nhận theo điều kiện thực tế</span></div>
                <div class="flow-gate-grid">${gates}</div>
                <div class="ws-section-head"><h3>Dòng đơn &amp; phương án cung ứng</h3><span class="ws-note">Make / Buy / Hybrid theo 6 tiêu chí</span></div>
                ${table([{ label: 'Sản phẩm' }, { label: 'SL', num: true }, { label: 'Phương án' }, { label: 'NCC' }, { label: 'Cam kết' }, { label: 'Đã giữ', num: true }, { label: 'Đã giao', num: true }, { label: 'Cung ứng' }, { label: '' }], lines, { empty: 'Đơn hàng chưa có dòng sản phẩm.' })}
                <div class="ws-section-head"><h3>Giữ hàng thành phẩm</h3><span class="ws-note">Tồn khả dụng được giữ theo dòng đơn và lô</span></div>
                ${table([{ label: 'Mã' }, { label: 'Sản phẩm' }, { label: 'Vị trí' }, { label: 'Đã giữ', num: true }, { label: 'Đã xuất', num: true }, { label: 'Trạng thái' }, { label: 'Ngày giữ' }, { label: 'Hết hạn' }, { label: '' }], holds, { empty: 'Chưa giữ hàng thành phẩm.' })}
                <div class="ws-section-head"><h3>Bàn giao Sales – Supply</h3><button class="btn btn-sm btn-outline" type="button" data-flow-handover>${icon('plus')} Tạo bàn giao</button></div>
                ${table([{ label: 'Mã' }, { label: 'Nhóm' }, { label: 'Trạng thái' }, { label: 'Bàn giao' }, { label: 'Tiếp nhận' }, { label: 'Hạn phản hồi' }, { label: 'Phản hồi' }, { label: '' }], handovers, { empty: 'Chưa có bàn giao.' })}
                <div class="ws-section-head"><h3>Thanh toán</h3><button class="btn btn-sm btn-outline" type="button" data-flow-payment>${icon('receipt')} Ghi nhận thanh toán</button></div>
                ${table([{ label: 'Mã' }, { label: 'Loại' }, { label: 'Số tiền', num: true }, { label: 'Phương thức' }, { label: 'Trạng thái' }, { label: 'Người ghi nhận' }, { label: '' }], payments, { empty: 'Chưa có giao dịch thanh toán.' })}
                <div class="ws-section-head"><h3>Giao hàng &amp; nghiệm thu</h3><button class="btn btn-sm btn-outline" type="button" data-flow-delivery>${icon('box')} Ghi nhận giao hàng</button></div>
                ${table([{ label: 'Phiếu' }, { label: 'Ngày giao' }, { label: 'Hình thức' }, { label: 'SL', num: true }, { label: 'Người nhận' }, { label: 'Nghiệm thu' }, { label: '' }], deliveries, { empty: 'Chưa có đợt giao hàng.' })}
                <div class="ws-section-head"><h3>Đổi trả &amp; bảo hành</h3><button class="btn btn-sm btn-outline" type="button" data-flow-aftersales>${icon('wrench')} Ghi nhận sau bán</button></div>
                ${table([{ label: 'Mã' }, { label: 'Loại' }, { label: 'Phản ánh' }, { label: 'Tiếp nhận' }, { label: 'Hạn xử lý' }, { label: 'Trạng thái' }], afterSales, { empty: 'Chưa có hồ sơ sau bán.' })}`,
            footer,
        });
        const wrap = modalState.wrap;
        $('[data-flow-complexity]', wrap)?.addEventListener('click', () => openFlowComplexity(d));
        $('[data-flow-stage]', wrap)?.addEventListener('click', () => openFlowStage(d));
        $('[data-flow-handover]', wrap)?.addEventListener('click', () => openFlowHandover(d));
        $('[data-flow-payment]', wrap)?.addEventListener('click', () => openFlowPayment(d));
        $('[data-flow-delivery]', wrap)?.addEventListener('click', () => openFlowDelivery(d));
        $('[data-flow-aftersales]', wrap)?.addEventListener('click', () => openFlowAfterSales(d));
        $$('[data-flow-gate]', wrap).forEach((btn) => btn.addEventListener('click', () => openFlowGate(d, btn.dataset.flowGate)));
        $$('[data-flow-decision]', wrap).forEach((btn) => btn.addEventListener('click', () => openFlowDecision(d, Number(btn.dataset.flowDecision))));
        $$('[data-flow-reserve]', wrap).forEach((btn) => btn.addEventListener('click', () => openFlowReserve(d, Number(btn.dataset.flowReserve))));
        $$('[data-flow-respond]', wrap).forEach((btn) => btn.addEventListener('click', () => openFlowHandoverResponse(d, Number(btn.dataset.flowRespond))));
        $$('[data-flow-payment-ok]', wrap).forEach((btn) => btn.addEventListener('click', () => confirmFlowPayment(Number(btn.dataset.flowPaymentOk), true)));
        $$('[data-flow-payment-no]', wrap).forEach((btn) => btn.addEventListener('click', () => confirmFlowPayment(Number(btn.dataset.flowPaymentNo), false)));
        $$('[data-flow-accept]', wrap).forEach((btn) => btn.addEventListener('click', () => openFlowAcceptance(d, Number(btn.dataset.flowAccept))));
        $$('[data-flow-release]', wrap).forEach((btn) => btn.addEventListener('click', () => releaseFlowHold(Number(btn.dataset.flowRelease))));
    }

    function flowGateDataText(gate) {
        const data = gate.du_lieu || {};
        if (gate.ma_cg === 'CG02') {
            const ability = data.kha_nang_dap_ung === 'CO' ? 'Có thể đáp ứng' : data.kha_nang_dap_ung === 'MOT_PHAN' ? 'Đáp ứng một phần' : '';
            return [ability, data.ghi_chu || gate.ghi_chu].filter(Boolean).join(' · ');
        }
        if (gate.ma_cg === 'CG06' && data.xac_nhan) {
            return [data.ghi_chu || gate.ghi_chu, 'Đã xác nhận không còn phát sinh ảnh hưởng cam kết.'].filter(Boolean).join(' · ');
        }
        return [gate.ghi_chu, data.ghi_chu].filter(Boolean).join(' · ');
    }

    async function flowRefreshDetail(orderId) {
        try { await loadOrdFlow(); } catch (error) { /* keep detail usable */ }
        await openOrderFlow(orderId);
    }

    function openFlowGate(d, code) {
        const gate = (d.gates || []).find((g) => g.ma_cg === code);
        if (!gate) return;
        const fields = [];
        if (code === 'CG02') {
            fields.push({ name: 'kha_nang_dap_ung', label: 'Khả năng đáp ứng', type: 'select', required: true, value: gate.du_lieu?.kha_nang_dap_ung || 'CO', options: { CO: 'Có thể đáp ứng', MOT_PHAN: 'Đáp ứng một phần' } });
        }
        if (code === 'CG06') {
            fields.push({ name: 'xac_nhan', label: 'Đơn không còn phát sinh ảnh hưởng cam kết', type: 'checkbox', value: gate.du_lieu?.xac_nhan || 0 });
        }
        fields.push({ name: 'ghi_chu', label: 'Ghi chú xác nhận', type: 'textarea', full: true, value: gate.du_lieu?.ghi_chu || gate.ghi_chu || '' });
        formModal({
            title: `Xác nhận ${code}`,
            eyebrow: 'Cổng kiểm soát · TO-BE V3.3',
            intro: `${gate.ten}. Điều kiện: ${gate.dieu_kien}`,
            submitText: 'Xác nhận đạt',
            fields,
            onSubmit: async (payload) => {
                const data = {};
                if (code === 'CG02') data.kha_nang_dap_ung = payload.kha_nang_dap_ung;
                if (code === 'CG06') data.xac_nhan = Number(payload.xac_nhan) ? 1 : 0;
                if (payload.ghi_chu) data.ghi_chu = payload.ghi_chu;
                const res = await api(`/don-hang/quy-trinh/${d.order.id}/cong`, {
                    method: 'POST',
                    body: { ma_cg: code, trang_thai: 'DA_DAT', du_lieu: data, ghi_chu: payload.ghi_chu || null },
                });
                toast(res.message || `Đã xác nhận ${code}.`);
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    function openFlowComplexity(d) {
        formModal({
            title: 'Kịch bản vận hành đơn hàng',
            eyebrow: 'Quy trình · Mức độ phức tạp',
            intro: 'Kịch bản quyết định các cổng bắt buộc. Đơn giản bỏ qua CG04–CG06; phức tạp yêu cầu đủ 8 cổng.',
            submitText: 'Cập nhật kịch bản',
            fields: [
                { name: 'muc_do_phuc_tap', label: 'Kịch bản', type: 'select', required: true, value: d.order.muc_do_phuc_tap, options: flowComplexityOptions() },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/quy-trinh/${d.order.id}/muc-do-phuc-tap`, { method: 'POST', body: payload });
                toast(res.message || 'Đã cập nhật kịch bản.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    function openFlowStage(d) {
        formModal({
            title: 'Chuyển giai đoạn đơn hàng',
            eyebrow: 'Quy trình · 9 bước',
            intro: 'Tiến lên chỉ khi các cổng bắt buộc của giai đoạn trước đã đạt. Lùi giai đoạn bắt buộc ghi lý do.',
            submitText: 'Chuyển giai đoạn',
            fields: [
                { name: 'giai_doan', label: 'Giai đoạn đích', type: 'select', required: true, value: d.order.giai_doan, options: Object.fromEntries(Object.entries(flowStages()).map(([key, meta]) => [key, `B${key} · ${meta.ten}`])) },
                { name: 'ly_do', label: 'Lý do (khi lùi bước)', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/quy-trinh/${d.order.id}/giai-doan`, { method: 'POST', body: payload });
                toast(res.message || 'Đã chuyển giai đoạn.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    function openFlowDecision(d, lineId) {
        const line = (d.lines || []).find((item) => Number(item.id) === Number(lineId));
        if (!line) return;
        const decision = line.quyet_dinh || {};
        const criteria = [
            ['gia_von', 'Giá vốn'], ['thoi_gian', 'Thời gian'], ['nang_luc', 'Năng lực'],
            ['chat_luong', 'Chất lượng'], ['von_luu_dong', 'Vốn lưu động'], ['rui_ro', 'Rủi ro'],
        ];
        const fields = [
            { name: 'phuong_an', label: 'Phương án cung ứng', type: 'select', required: true, value: line.phuong_an_cung_ung || 'MAKE', options: { MAKE: 'Tự sản xuất (Make)', BUY: 'Thu mua (Buy)', HYBRID: 'Kết hợp Make + Buy' } },
            { name: 'nha_cung_cap_id', label: 'Nhà cung cấp (nếu Buy)', type: 'select', value: line.nha_cung_cap_id || '', options: { '': '— Không chọn —', ...flowSupplierOptions() } },
            { name: 'chi_phi_ke_hoach', label: 'Chi phí kế hoạch (đ)', type: 'number', value: line.chi_phi_ke_hoach || 0 },
            { name: 'ngay_cam_ket', label: 'Ngày cam kết hoàn thành', type: 'date', value: line.ngay_cam_ket || d.order.ngay_hen_giao || '' },
        ];
        criteria.forEach(([key, label]) => {
            fields.push({ name: `diem_${key}_make`, label: `${label} · Make (0–10)`, type: 'number', min: 0, value: decision[`diem_${key}_make`] ?? 0 });
            fields.push({ name: `diem_${key}_buy`, label: `${label} · Buy (0–10)`, type: 'number', min: 0, value: decision[`diem_${key}_buy`] ?? 0 });
        });
        fields.push({ name: 'ly_do', label: 'Lý do / căn cứ quyết định', type: 'textarea', full: true, value: decision.ly_do || '' });
        formModal({
            title: `Phương án cung ứng · Dòng #${line.id}`,
            eyebrow: 'Make / Buy / Hybrid · 6 tiêu chí',
            intro: 'Chấm điểm 0–10 cho từng tiêu chí của Make và Buy. Hệ thống lưu điểm trung bình cùng quyết định đã duyệt.',
            submitText: 'Lưu quyết định',
            wide: true,
            fields,
            onSubmit: async (payload) => {
                const diem = {};
                criteria.forEach(([key]) => {
                    diem[`${key}_make`] = Number(payload[`diem_${key}_make`] || 0);
                    diem[`${key}_buy`] = Number(payload[`diem_${key}_buy`] || 0);
                });
                const body = {
                    phuong_an: payload.phuong_an,
                    nha_cung_cap_id: payload.nha_cung_cap_id || null,
                    chi_phi_ke_hoach: payload.chi_phi_ke_hoach || 0,
                    ngay_cam_ket: payload.ngay_cam_ket || null,
                    ly_do: payload.ly_do,
                    diem,
                };
                const res = await api(`/don-hang/quy-trinh/${d.order.id}/dong/${line.id}/cung-ung`, { method: 'POST', body });
                toast(res.message || 'Đã lưu phương án cung ứng.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    function openFlowReserve(d, lineId) {
        const line = (d.lines || []).find((item) => Number(item.id) === Number(lineId));
        if (!line) return;
        const stock = (ordState.flow.lookups?.stock || [])
            .filter((row) => Number(row.san_pham_id) === Number(line.san_pham_id) && Number(row.kha_dung) > 0);
        if (!stock.length) {
            toast('Chưa có tồn thành phẩm khả dụng cho sản phẩm này.', 'error');
            return;
        }
        const defaultQty = Math.min(Number(line.so_luong_con_lai) || 0, Number(line.ton_kha_dung) || 0);
        const stockOptions = Object.fromEntries(stock.map((row) => [row.id, `${row.ma_vi_tri || 'Kho'} · ${row.phien_ban_ma || 'Không phiên bản'} · còn ${formatNumber(row.kha_dung, 2)}`]));
        formModal({
            title: `Giữ hàng · Dòng #${line.id}`,
            eyebrow: 'Tồn thành phẩm · Giữ hàng',
            intro: `Còn cần ${formatNumber(line.so_luong_con_lai, 2)} · Tồn khả dụng ${formatNumber(line.ton_kha_dung, 2)}. Hệ thống tự phân bổ theo lô nếu không chọn vị trí.`,
            submitText: 'Giữ hàng',
            fields: [
                { name: 'so_luong', label: 'Số lượng giữ', type: 'number', required: true, step: '0.001', value: defaultQty > 0 ? defaultQty : '' },
                { name: 'ton_thanh_pham_id', label: 'Vị trí / lô tồn', type: 'select', options: { '': '— Tự phân bổ —', ...stockOptions } },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/quy-trinh/${d.order.id}/dong/${line.id}/giu-hang`, { method: 'POST', body: payload });
                toast(res.message || 'Đã giữ hàng.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    function openFlowHandover(d) {
        formModal({
            title: `Tạo bàn giao · ${d.order.ma}`,
            eyebrow: 'Sales – Supply · TH1–TH5',
            intro: 'Bàn giao TH2 có checklist bắt buộc. Thời hạn phản hồi mặc định 4 giờ làm việc.',
            submitText: 'Tạo bàn giao',
            wide: true,
            fields: [
                { name: 'nhom_th', label: 'Nhóm bàn giao', type: 'select', required: true, value: 'TH2', options: flowGroupOptions() },
                { name: 'nguoi_tiep_nhan_id', label: 'Người tiếp nhận', type: 'select', options: { '': '— Chưa gán —', ...flowEmployeeOptions() } },
                { name: 'hinh_anh', label: 'Hình ảnh / bản vẽ (TH2)', type: 'text', placeholder: 'Đường dẫn hoặc tên tệp' },
                { name: 'yeu_cau_dac_biet', label: 'Yêu cầu đặc biệt', type: 'text', value: 'Không' },
                { name: 'khong_co_hinh_anh', label: 'Chưa có ảnh – Sales sẽ bổ sung', type: 'checkbox', value: 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const body = {
                    nhom_th: payload.nhom_th,
                    nguoi_tiep_nhan_id: payload.nguoi_tiep_nhan_id || null,
                    yeu_cau_dac_biet: payload.yeu_cau_dac_biet,
                    khong_co_hinh_anh: Number(payload.khong_co_hinh_anh) ? 1 : 0,
                    noi_dung: { hinh_anh: payload.hinh_anh || '' },
                    ghi_chu: payload.ghi_chu,
                };
                const res = await api(`/don-hang/quy-trinh/${d.order.id}/ban-giao`, { method: 'POST', body });
                toast(res.message || 'Đã tạo bàn giao.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    function openFlowHandoverResponse(d, handoverId) {
        const handover = (d.handovers || []).find((h) => Number(h.id) === Number(handoverId));
        if (!handover) return;
        formModal({
            title: `Phản hồi bàn giao ${handover.ma}`,
            eyebrow: `Sales – Supply · ${handover.nhom_th}`,
            intro: handover.tieu_de || '',
            submitText: 'Ghi nhận phản hồi',
            fields: [
                { name: 'hanh_dong', label: 'Kết quả xử lý', type: 'select', required: true, value: 'tiep_nhan', options: { tiep_nhan: 'Tiếp nhận hồ sơ', bo_sung: 'Yêu cầu bổ sung', tu_choi: 'Từ chối', dong: 'Đóng bàn giao' } },
                { name: 'phan_hoi', label: 'Nội dung phản hồi', type: 'textarea', full: true, required: true },
                { name: 'ghi_chu', label: 'Ghi chú nội bộ', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/quy-trinh/ban-giao/${handover.id}/phan-hoi`, { method: 'POST', body: payload });
                toast(res.message || 'Đã phản hồi bàn giao.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    function openFlowPayment(d) {
        const totals = d.totals || {};
        const depositLeft = Math.max(0, Number(totals.tien_coc_yeu_cau || 0) - Number(totals.coc_da_xac_nhan || 0));
        const debt = Math.max(0, Number(totals.cong_no || 0));
        const type = depositLeft > 0 ? 'COC' : 'THANH_TOAN';
        formModal({
            title: `Ghi nhận thanh toán · ${d.order.ma}`,
            eyebrow: 'Kế toán · Thanh toán',
            intro: `Cọc còn thiếu ${formatMoney(depositLeft)} · Công nợ ${formatMoney(debt)}. Khoản ghi nhận sẽ chờ Kế toán xác nhận.`,
            submitText: 'Ghi nhận',
            fields: [
                { name: 'loai', label: 'Loại giao dịch', type: 'select', required: true, value: type, options: { COC: 'Tiền cọc', THANH_TOAN: 'Thanh toán', TAT_TOAN: 'Tất toán', HOAN: 'Hoàn tiền' } },
                { name: 'so_tien', label: 'Số tiền (đ)', type: 'number', required: true, value: depositLeft > 0 ? depositLeft : debt },
                { name: 'phuong_thuc', label: 'Phương thức', type: 'select', required: true, value: 'CHUYEN_KHOAN', options: { TIEN_MAT: 'Tiền mặt', CHUYEN_KHOAN: 'Chuyển khoản', THE: 'Thẻ', KHAC: 'Khác' } },
                { name: 'thoi_diem', label: 'Ngày ghi nhận', type: 'date', value: todayStr() },
                { name: 'minh_chung', label: 'Chứng từ / mã giao dịch', type: 'text' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
                { name: 'xac_nhan_ngay', label: 'Kế toán xác nhận ngay', type: 'checkbox', value: 0 },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/quy-trinh/${d.order.id}/thanh-toan`, { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi nhận thanh toán.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    async function confirmFlowPayment(paymentId, approve) {
        const ok = await confirmAction({
            title: approve ? 'Xác nhận khoản thanh toán?' : 'Từ chối khoản thanh toán?',
            text: approve ? 'Khoản đã nhận sẽ được cộng vào số đã thanh toán của đơn hàng.' : 'Khoản ghi nhận sẽ không được tính vào công nợ đã thu.',
            okText: approve ? 'Xác nhận' : 'Từ chối',
            danger: !approve,
        });
        if (!ok) return;
        try {
            const res = await api(`/don-hang/quy-trinh/thanh-toan/${paymentId}/xac-nhan`, { method: 'POST', body: { dong_y: approve } });
            toast(res.message || 'Đã xử lý thanh toán.');
            if (ordState.flow.currentId) await flowRefreshDetail(ordState.flow.currentId);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function releaseFlowHold(holdId) {
        const ok = await confirmAction({ title: 'Nhả giữ hàng?', text: 'Số lượng giữ sẽ trả lại tồn khả dụng của sản phẩm.', okText: 'Nhả giữ' });
        if (!ok) return;
        try {
            const res = await api(`/don-hang/quy-trinh/giu-hang/${holdId}/nha`, { method: 'POST', body: {} });
            toast(res.message || 'Đã nhả giữ hàng.');
            if (ordState.flow.currentId) await flowRefreshDetail(ordState.flow.currentId);
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openFlowDelivery(d) {
        const openLines = (d.lines || []).filter((line) => Number(line.so_luong_con_lai) > 0);
        if (!openLines.length) {
            toast('Các dòng đơn đã giao đủ số lượng.', 'error');
            return;
        }
        const fields = [
            { name: 'ngay_giao', label: 'Ngày giao', type: 'date', required: true, value: todayStr() },
            { name: 'hinh_thuc', label: 'Hình thức giao', type: 'select', required: true, value: 'XE_CONG_TY', options: { KHACH_TU_NHAN: 'Khách tự nhận', SALES_GIAO: 'Sales trực tiếp giao', XE_CONG_TY: 'Xe công ty giao / lắp đặt', THUE_NGOAI: 'Thuê vận tải', NCC_GIAO_THANG: 'NCC giao thẳng' } },
            { name: 'nguoi_nhan', label: 'Người nhận', type: 'text' },
            { name: 'minh_chung', label: 'Biên bản / chứng từ', type: 'text' },
            { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
        ];
        openLines.forEach((line) => {
            fields.push({
                name: `line_${line.id}`,
                label: `${line.san_pham_ma || line.san_pham_ten || 'Dòng #' + line.id} · còn ${formatNumber(line.so_luong_con_lai, 2)}`,
                type: 'number',
                min: 0,
                value: 0,
            });
        });
        formModal({
            title: `Giao hàng · ${d.order.ma}`,
            eyebrow: 'Giao hàng · Nhiều đợt',
            intro: 'Nhập số lượng cho từng dòng cần giao trong đợt này. Hệ thống trừ giữ hàng thành phẩm theo FIFO.',
            submitText: 'Ghi nhận giao hàng',
            wide: true,
            fields,
            onSubmit: async (payload) => {
                const items = openLines
                    .map((line) => ({ don_hang_san_pham_id: line.id, so_luong: Number(payload[`line_${line.id}`] || 0) }))
                    .filter((item) => item.so_luong > 0);
                if (!items.length) throw new Error('Cần nhập số lượng giao cho ít nhất một dòng.');
                const res = await api(`/don-hang/quy-trinh/${d.order.id}/giao-hang`, {
                    method: 'POST',
                    body: { ngay_giao: payload.ngay_giao, hinh_thuc: payload.hinh_thuc, nguoi_nhan: payload.nguoi_nhan, minh_chung: payload.minh_chung, ghi_chu: payload.ghi_chu, items },
                });
                toast(res.message || 'Đã ghi nhận giao hàng.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    function openFlowAcceptance(d, deliveryId) {
        const delivery = (d.deliveries || []).find((g) => Number(g.id) === Number(deliveryId));
        if (!delivery) return;
        formModal({
            title: `Nghiệm thu ${delivery.ma}`,
            eyebrow: `Giao hàng · Đợt ${delivery.dot}`,
            intro: `Ngày giao ${formatDate(delivery.ngay_giao)} · ${formatNumber(delivery.so_luong, 2)} sản phẩm.`,
            submitText: 'Ghi nhận nghiệm thu',
            fields: [
                { name: 'ket_qua', label: 'Kết quả nghiệm thu', type: 'select', required: true, value: 'DAT', options: { DAT: 'Đạt', KHONG_DAT: 'Không đạt' } },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/quy-trinh/giao-hang/${delivery.id}/nghiem-thu`, { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi nhận nghiệm thu.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    function openFlowAfterSales(d) {
        const productOptions = Object.fromEntries((d.lines || [])
            .filter((line) => line.san_pham_id)
            .map((line) => [line.san_pham_id, `${line.san_pham_ma || ''} · ${line.san_pham_ten || ''}`]));
        formModal({
            title: `Ghi nhận sau bán · ${d.order.ma}`,
            eyebrow: 'Đổi trả & bảo hành · Phân loại nguyên nhân',
            intro: 'Hồ sơ được gắn đơn hàng, khách hàng và đầu mối xử lý theo nguyên nhân.',
            submitText: 'Tạo hồ sơ',
            wide: true,
            fields: [
                { name: 'loai', label: 'Loại hồ sơ', type: 'select', required: true, value: 'BAO_HANH', options: { BAO_HANH: 'Bảo hành', DOI_TRA: 'Đổi trả' } },
                { name: 'nhom_nguyen_nhan', label: 'Nhóm nguyên nhân', type: 'select', required: true, value: 'LOI_SAN_XUAT', options: flowCauseOptions() },
                { name: 'san_pham_id', label: 'Sản phẩm', type: 'select', options: { '': '— Không gắn sản phẩm —', ...productOptions } },
                { name: 'muc_do', label: 'Mức độ', type: 'select', value: 'TRUNG_BINH', options: { THAP: 'Thấp', TRUNG_BINH: 'Trung bình', CAO: 'Cao' } },
                { name: 'tieu_de', label: 'Tiêu đề phản ánh', type: 'text', required: true },
                { name: 'ngay_tiep_nhan', label: 'Ngày tiếp nhận', type: 'date', value: todayStr() },
                { name: 'han_xu_ly', label: 'Hạn xử lý', type: 'date', value: addDays(todayStr(), 7) },
                { name: 'chi_phi_uoc_tinh', label: 'Chi phí ước tính (đ)', type: 'number', value: 0 },
                { name: 'mo_ta', label: 'Mô tả phản ánh', type: 'textarea', full: true },
                { name: 'hien_trang', label: 'Hiện trạng', type: 'textarea', full: true },
                { name: 'bang_chung', label: 'Bằng chứng', type: 'text' },
                { name: 'ket_luan', label: 'Kết luận / hướng xử lý', type: 'textarea', full: true },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'text' },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/don-hang/quy-trinh/${d.order.id}/sau-ban`, { method: 'POST', body: payload });
                toast(res.message || 'Đã tạo hồ sơ sau bán.');
                await flowRefreshDetail(d.order.id);
            },
        });
    }

    /* ---------------------------------------------------------------------
       Module 7 · Chất lượng & nghiệm thu
       --------------------------------------------------------------------- */
    const qcState = {
        tab: 'inspections', lookups: null, stats: null,
        inspections: [], deliveries: [], incidents: [],
        insFilter: { q: '', ket_qua: '', lenh_id: '', date_from: '', date_to: '' },
        delFilter: { q: '', trang_thai: '', lenh_id: '', date_from: '', date_to: '' },
        incFilter: { q: '', loai: '', trang_thai: '', lenh_id: '' },
    };

    const qcWorkOptions = () => Object.fromEntries((qcState.lookups?.work_orders || []).map((w) => [w.id, `${w.ma} · ${w.muc_dich}`]));
    const qcUserOptions = () => Object.fromEntries((qcState.lookups?.users || []).map((u) => [u.id, `${u.ho_ten} (${u.ten_dang_nhap})`]));
    const qcCustomerOptions = () => Object.fromEntries((qcState.lookups?.customers || []).map((c) => [c.id, `${c.ma} · ${c.ten}`]));

    function initQuality() {
        $('#quality-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            qcState.tab = tab.dataset.tab;
            $$('#quality-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadQualityPanel();
        });

        $('#quality-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-qc]');
            if (!action) return;
            const name = action.dataset.qc;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadQualityPanel();
            if (name === 'add-inspection') openInspectionForm();
            if (name === 'edit-inspection') openInspectionForm(id);
            if (name === 'inspection-detail') openInspectionDetail(id);
            if (name === 'add-defect') openDefectForm(id);
            if (name === 'add-delivery') openDeliveryForm();
            if (name === 'delivery-detail') openDeliveryDetail(id);
            if (name === 'add-incident') openIncidentForm();
            if (name === 'edit-incident') openIncidentForm(id);
            if (name === 'incident-detail') openIncidentDetail(id);
            if (name === 'close-incident') closeIncident(id);
            if (name === 'apply-ins-filter') {
                qcState.insFilter = {
                    q: $('#qc-ins-q')?.value.trim() || '',
                    ket_qua: $('#qc-ins-status')?.value || '',
                    lenh_id: $('#qc-ins-lenh')?.value || '',
                    date_from: $('#qc-ins-from')?.value || '',
                    date_to: $('#qc-ins-to')?.value || '',
                };
                loadQcInspections();
            }
            if (name === 'apply-del-filter') {
                qcState.delFilter = {
                    q: $('#qc-del-q')?.value.trim() || '',
                    trang_thai: $('#qc-del-status')?.value || '',
                    lenh_id: $('#qc-del-lenh')?.value || '',
                    date_from: $('#qc-del-from')?.value || '',
                    date_to: $('#qc-del-to')?.value || '',
                };
                loadQcDeliveries();
            }
            if (name === 'apply-inc-filter') {
                qcState.incFilter = {
                    q: $('#qc-inc-q')?.value.trim() || '',
                    loai: $('#qc-inc-loai')?.value || '',
                    trang_thai: $('#qc-inc-status')?.value || '',
                    lenh_id: $('#qc-inc-lenh')?.value || '',
                };
                loadQcIncidents();
            }
        });

        loadQualityLookups().finally(() => loadQualityPanel());
    }

    async function loadQualityLookups() {
        try {
            const data = await api('/chat-luong/lookups');
            qcState.lookups = data.data || { work_orders: [], users: [], customers: [], inspections: [] };
        } catch (error) {
            qcState.lookups = { work_orders: [], users: [], customers: [], inspections: [] };
        }
    }

    function loadQualityPanel() {
        if (qcState.tab === 'deliveries') return loadQcDeliveries();
        if (qcState.tab === 'incidents') return loadQcIncidents();
        return loadQcInspections();
    }

    function qualityStatsStrip() {
        const s = qcState.stats || {};
        return `<div class="ws-stat-strip">
            ${statTile('Phiếu kiểm', String(s.kiem_tra ?? 0), `${s.trong_thang ?? 0} phiếu trong tháng`)}
            ${statTile('Tỷ lệ đạt', `${formatNumber(s.ty_le_dat, 1)}%`, `${formatNumber(s.tong_dat, 1)} / ${formatNumber(s.tong_kiem, 1)}`)}
            ${statTile('Lỗi đang mở', String(s.loi_mo ?? 0), formatMoney(s.chi_phi_loi))}
            ${statTile('Chờ nghiệm thu', String(s.cho_nghiem_thu ?? 0), formatMoney(s.gia_tri_ban_giao))}
        </div>`;
    }

    async function loadQcInspections() {
        const panel = $('#quality-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải phiếu kiểm tra…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(qcState.insFilter).forEach(([key, value]) => { if (value) query.set(key, value); });
            const data = await api('/chat-luong/inspections?' + query.toString());
            qcState.inspections = data.data?.rows || [];
            try { qcState.stats = (await api('/chat-luong/stats')).data; } catch (error) { /* optional */ }
            renderQcInspections();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderQcInspections() {
        const panel = $('#quality-panel');
        const f = qcState.insFilter;
        const rows = qcState.inspections.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.tieu_chi || '')}</small></td>
            <td><b>${esc(r.lenh_ma || '—')}</b><small class="cell-sub">${esc(r.lenh_muc_dich || '')}</small></td>
            <td class="num">${formatNumber(r.so_luong_kiem, 2)}</td>
            <td class="num">${formatNumber(r.so_luong_dat, 2)}</td>
            <td class="num">${formatNumber(r.so_luong_loi, 2)}</td>
            <td>${badge(r.ket_qua, 'quality')}</td>
            <td>${formatDate(r.ngay_kiem)}</td>
            <td>${esc(r.nguoi_kiem_ten || '—')}</td>
            <td class="num">${formatNumber(r.so_loi_dong)} · ${formatMoney(r.chi_phi_loi)}</td>
            <td class="num">
                <button class="icon-btn" type="button" data-qc="inspection-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>
                <button class="icon-btn" type="button" data-qc="edit-inspection" data-id="${r.id}" title="Sửa">${icon('edit')}</button>
                <button class="icon-btn" type="button" data-qc="add-defect" data-id="${r.id}" title="Ghi lỗi">${icon('alert')}</button>
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="qc-ins-status"><option value="">Mọi kết quả</option>${Object.entries(optionRows('quality')).map(([v, l]) => `<option value="${v}" ${v === f.ket_qua ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="qc-ins-lenh"><option value="">Mọi lệnh</option>${Object.entries(qcWorkOptions()).map(([v, l]) => `<option value="${v}" ${String(v) === String(f.lenh_id) ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <label class="inline-field">Từ <input type="date" id="qc-ins-from" value="${esc(f.date_from)}"></label>
                <label class="inline-field">Đến <input type="date" id="qc-ins-to" value="${esc(f.date_to)}"></label>
                <input class="ws-search" id="qc-ins-q" type="search" placeholder="Tìm mã phiếu, tiêu chí, lệnh…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-qc="apply-ins-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('qc')}<button class="btn btn-sm btn-outline" type="button" data-qc="add-inspection">${icon('plus')} Tạo phiếu kiểm</button></div>
        </div>
        ${qualityStatsStrip()}
        ${table([{ label: 'Phiếu' }, { label: 'Lệnh' }, { label: 'SL kiểm', num: true }, { label: 'Đạt', num: true }, { label: 'Lỗi', num: true }, { label: 'Kết quả' }, { label: 'Ngày kiểm' }, { label: 'Người kiểm' }, { label: 'Lỗi / chi phí', num: true }, { label: '' }], rows, { empty: 'Chưa có phiếu kiểm tra phù hợp.' })}`;
    }

    function openInspectionForm(id = null) {
        const row = id ? qcState.inspections.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? `Sửa phiếu ${row.ma}` : 'Tạo phiếu kiểm tra',
            eyebrow: 'Chất lượng · Kiểm tra',
            submitText: row ? 'Lưu thay đổi' : 'Tạo phiếu',
            intro: 'Số lượng đạt được tính tự động từ số lượng kiểm trừ tổng lỗi đã ghi nhận. Phiếu có lỗi sẽ tự chuyển “Không đạt”.',
            fields: [
                { name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', required: true, value: row?.lenh_id || '', options: qcWorkOptions() },
                { name: 'so_luong_kiem', label: 'Số lượng kiểm', type: 'number', required: true, step: '0.001', value: row?.so_luong_kiem || '' },
                { name: 'so_luong_loi', label: 'Số lượng lỗi', type: 'number', step: '0.001', value: row?.so_luong_loi || 0, help: 'Nếu đã ghi dòng lỗi, hệ thống dùng tổng dòng lỗi.' },
                { name: 'ngay_kiem', label: 'Ngày kiểm', type: 'date', required: true, value: row?.ngay_kiem || todayStr() },
                { name: 'nguoi_kiem_id', label: 'Người kiểm', type: 'select', value: row?.nguoi_kiem_id || '', options: qcUserOptions() },
                { name: 'ket_qua', label: 'Kết quả', type: 'select', value: row?.ket_qua || 'DAT', options: { DAT: 'Đạt', KHONG_DAT: 'Không đạt', CHO_KIEM: 'Chờ kiểm' } },
                { name: 'tieu_chi', label: 'Tiêu chí kiểm', type: 'text', value: row?.tieu_chi || '', placeholder: 'Kích thước, bề mặt, mối ghép…' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/chat-luong/inspections/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/chat-luong/inspections', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu phiếu kiểm tra.');
                loadQcInspections();
            },
        });
    }

    async function openInspectionDetail(id) {
        try {
            const data = (await api(`/chat-luong/inspections/${id}`)).data;
            const ins = data.inspection;
            const rows = data.defects.map((d) => `<tr>
                <td><b>${esc(d.ma_loi || '—')}</b></td>
                <td>${esc(d.mo_ta)}<small class="cell-sub">${esc(d.nguyen_nhan || '')}</small></td>
                <td class="num">${formatNumber(d.so_luong, 2)}</td>
                <td>${esc(d.phuong_an || '—')}</td>
                <td class="num">${formatMoney(d.chi_phi)}</td>
                <td>${badge(d.trang_thai, 'defect')}</td>
                <td class="num"><button class="icon-btn danger" type="button" data-deldefect="${d.id}" title="Xóa">${icon('trash')}</button></td>
            </tr>`).join('');
            openModal({
                title: `Phiếu ${ins.ma}`,
                eyebrow: 'Chi tiết kiểm tra chất lượng',
                wide: true,
                body: `<div class="ws-stat-strip">
                        ${statTile('SL kiểm', formatNumber(ins.so_luong_kiem, 2))}
                        ${statTile('Đạt', formatNumber(ins.so_luong_dat, 2), `${data.tong_loi_dong} dòng lỗi`)}
                        ${statTile('Lỗi', formatNumber(ins.so_luong_loi, 2))}
                        ${statTile('Chi phí lỗi', formatMoney(data.chi_phi_loi), ins.ket_qua === 'DAT' ? 'Đạt' : 'Không đạt')}
                    </div>
                    <dl class="ws-facts">
                        <div><dt>Lệnh</dt><dd>${esc(ins.lenh_ma || '—')} · ${esc(ins.lenh_muc_dich || '')}</dd></div>
                        <div><dt>Ngày kiểm</dt><dd>${formatDate(ins.ngay_kiem)}</dd></div>
                        <div><dt>Người kiểm</dt><dd>${esc(ins.nguoi_kiem_ten || '—')}</dd></div>
                        <div><dt>Tiêu chí</dt><dd>${esc(ins.tieu_chi || '—')}</dd></div>
                        <div><dt>Ghi chú</dt><dd>${esc(ins.ghi_chu || '—')}</dd></div>
                    </dl>
                    ${table([{ label: 'Mã lỗi' }, { label: 'Mô tả' }, { label: 'SL', num: true }, { label: 'Phương án' }, { label: 'Chi phí', num: true }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa ghi nhận lỗi cho phiếu này.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button><button class="btn btn-outline" type="button" data-adddefect>${icon('plus')} Ghi lỗi</button>`,
            });
            const wrap = modalState.wrap;
            $$('[data-deldefect]', wrap).forEach((btn) => btn.addEventListener('click', async () => {
                const ok = await confirmAction({ title: 'Xóa dòng lỗi?', text: 'Số lượng đạt của phiếu sẽ được tính lại.', okText: 'Xóa', danger: true });
                if (!ok) return;
                try {
                    await api(`/chat-luong/defects/${btn.dataset.deldefect}`, { method: 'DELETE' });
                    toast('Đã xóa dòng lỗi.');
                    closeModal();
                    await loadQcInspections();
                    openInspectionDetail(id);
                } catch (error) { toast(error.message, 'error'); }
            }));
            $('[data-adddefect]', wrap).addEventListener('click', () => { closeModal(); openDefectForm(id); });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openDefectForm(inspectionId) {
        const ins = qcState.inspections.find((r) => Number(r.id) === Number(inspectionId));
        formModal({
            title: 'Ghi nhận lỗi chất lượng',
            eyebrow: `Phiếu ${ins?.ma || ''}`,
            submitText: 'Ghi lỗi',
            intro: 'Tổng số lượng lỗi của phiếu không được vượt số lượng kiểm. Chi phí lỗi được cộng vào thống kê chất lượng.',
            fields: [
                { name: 'ma_loi', label: 'Mã lỗi', type: 'text', placeholder: 'Tự sinh nếu bỏ trống' },
                { name: 'so_luong', label: 'Số lượng lỗi', type: 'number', required: true, step: '0.001' },
                { name: 'mo_ta', label: 'Mô tả lỗi', type: 'text', required: true, full: true },
                { name: 'nguyen_nhan', label: 'Nguyên nhân', type: 'text', full: true },
                { name: 'phuong_an', label: 'Phương án xử lý', type: 'text', full: true },
                { name: 'chi_phi', label: 'Chi phí lỗi', type: 'number', step: '1', value: 0 },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', value: 'MO', options: optionRows('defect') },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/chat-luong/inspections/${inspectionId}/defects`, { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi lỗi.');
                await loadQcInspections();
                openInspectionDetail(inspectionId);
            },
        });
    }

    async function loadQcDeliveries() {
        const panel = $('#quality-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải phiếu bàn giao…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(qcState.delFilter).forEach(([key, value]) => { if (value) query.set(key, value); });
            const data = await api('/chat-luong/deliveries?' + query.toString());
            qcState.deliveries = data.data?.rows || [];
            if (!qcState.stats) { try { qcState.stats = (await api('/chat-luong/stats')).data; } catch (error) { /* optional */ } }
            renderQcDeliveries();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderQcDeliveries() {
        const panel = $('#quality-panel');
        const f = qcState.delFilter;
        const rows = qcState.deliveries.map((r) => {
            const conLai = Number(r.so_luong || 0) - Number(r.da_nghiem_thu || 0);
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.kiem_tra_ma || '')}</small></td>
                <td><b>${esc(r.lenh_ma || '—')}</b><small class="cell-sub">${esc(r.lenh_muc_dich || '')}</small></td>
                <td class="num">${formatNumber(r.so_luong, 2)}</td>
                <td class="num">${formatNumber(r.da_nghiem_thu, 2)}</td>
                <td class="num">${formatNumber(conLai, 2)}</td>
                <td class="num">${formatMoney(r.gia_noi_bo)}</td>
                <td class="num">${formatMoney(r.gia_tri_nghiem_thu)}</td>
                <td>${formatDate(r.ngay_ban_giao)}</td>
                <td>${badge(r.trang_thai, 'delivery')}</td>
                <td class="num"><button class="icon-btn" type="button" data-qc="delivery-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button></td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="qc-del-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('delivery')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="qc-del-lenh"><option value="">Mọi lệnh</option>${Object.entries(qcWorkOptions()).map(([v, l]) => `<option value="${v}" ${String(v) === String(f.lenh_id) ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <label class="inline-field">Từ <input type="date" id="qc-del-from" value="${esc(f.date_from)}"></label>
                <label class="inline-field">Đến <input type="date" id="qc-del-to" value="${esc(f.date_to)}"></label>
                <input class="ws-search" id="qc-del-q" type="search" placeholder="Tìm mã phiếu, lệnh, ghi chú…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-qc="apply-del-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('qc')}<button class="btn btn-sm btn-outline" type="button" data-qc="add-delivery">${icon('plus')} Tạo bàn giao</button></div>
        </div>
        ${qualityStatsStrip()}
        ${table([{ label: 'Phiếu' }, { label: 'Lệnh' }, { label: 'SL bàn giao', num: true }, { label: 'Đã nghiệm thu', num: true }, { label: 'Còn lại', num: true }, { label: 'Giá nội bộ', num: true }, { label: 'Giá trị', num: true }, { label: 'Ngày' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có phiếu bàn giao phù hợp.' })}`;
    }

    function openDeliveryForm() {
        formModal({
            title: 'Tạo phiếu bàn giao',
            eyebrow: 'Chất lượng · Bàn giao',
            submitText: 'Tạo phiếu',
            intro: 'Số lượng bàn giao không được vượt sản lượng còn lại của lệnh. Phiếu tạo xong ở trạng thái Chờ nghiệm thu.',
            fields: [
                { name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', required: true, options: qcWorkOptions() },
                { name: 'kiem_tra_id', label: 'Phiếu kiểm tra', type: 'select', options: { '': 'Không gắn phiếu', ...Object.fromEntries((qcState.lookups?.inspections || []).map((i) => [i.id, `${i.ma} · ${i.lenh_ma || ''} (${labelOf('quality', i.ket_qua)})`])) } },
                { name: 'so_luong', label: 'Số lượng bàn giao', type: 'number', required: true, step: '0.001' },
                { name: 'ngay_ban_giao', label: 'Ngày bàn giao', type: 'date', required: true, value: todayStr() },
                { name: 'nguoi_nhan_id', label: 'Người nhận', type: 'select', options: qcUserOptions() },
                { name: 'gia_noi_bo', label: 'Giá nội bộ / đơn vị', type: 'number', step: '1', value: 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api('/chat-luong/deliveries', { method: 'POST', body: payload });
                toast(res.message || 'Đã tạo phiếu bàn giao.');
                await loadQualityLookups();
                loadQcDeliveries();
            },
        });
    }

    async function openDeliveryDetail(id) {
        try {
            const data = (await api(`/chat-luong/deliveries/${id}`)).data;
            const d = data.delivery;
            const allocRows = data.allocations.map((a) => `<tr>
                <td>${esc(a.san_pham_ma || '—')}<small class="cell-sub">${esc(a.san_pham_ten || '')}</small></td>
                <td class="num">${formatNumber(a.so_luong, 3)}</td>
                <td class="num">${formatMoney(a.gia_ap_dung)}</td>
                <td class="num">${formatMoney(a.thanh_tien)}</td>
                <td class="num">${formatNumber(a.so_luong_phan_bo, 2)} / ${formatNumber(a.so_luong_da_nhan, 2)}</td>
            </tr>`).join('');
            const openRows = data.open_lines.map((l) => `<tr>
                <td>${esc(l.san_pham_ma || '—')}<small class="cell-sub">${esc(l.san_pham_ten || '')}</small></td>
                <td class="num">${formatNumber(l.so_luong_phan_bo, 2)}</td>
                <td class="num">${formatNumber(l.so_luong_da_nhan, 2)}</td>
                <td class="num">${formatNumber(l.so_luong_huy, 2)}</td>
                <td class="num">${formatNumber(l.con_lai, 2)}</td>
            </tr>`).join('');
            openModal({
                title: `Phiếu bàn giao ${d.ma}`,
                eyebrow: 'Chi tiết nghiệm thu',
                wide: true,
                body: `<div class="ws-stat-strip">
                        ${statTile('SL bàn giao', formatNumber(d.so_luong, 2))}
                        ${statTile('Đã nghiệm thu', formatNumber(data.da_nghiem_thu, 2), `${data.allocations.length} dòng`)}
                        ${statTile('Còn lại', formatNumber(data.con_lai, 2))}
                        ${statTile('Giá trị', formatMoney(data.gia_tri), formatMoney(d.gia_noi_bo) + '/đv')}
                    </div>
                    <dl class="ws-facts">
                        <div><dt>Lệnh</dt><dd>${esc(d.lenh_ma || '—')} · ${esc(d.lenh_muc_dich || '')}</dd></div>
                        <div><dt>Phiếu kiểm</dt><dd>${esc(d.kiem_tra_ma || '—')}</dd></div>
                        <div><dt>Ngày bàn giao</dt><dd>${formatDate(d.ngay_ban_giao)}</dd></div>
                        <div><dt>Người nhận</dt><dd>${esc(d.nguoi_nhan_ten || '—')}</dd></div>
                        <div><dt>Trạng thái</dt><dd>${badge(d.trang_thai, 'delivery')}</dd></div>
                        <div><dt>Ghi chú</dt><dd>${esc(d.ghi_chu || '—')}</dd></div>
                    </dl>
                    <h4 class="ws-subtitle">Dòng nhu cầu còn lại của lệnh</h4>
                    ${table([{ label: 'Sản phẩm' }, { label: 'Phân bổ', num: true }, { label: 'Đã nhận', num: true }, { label: 'Hủy', num: true }, { label: 'Còn', num: true }], openRows, { empty: 'Lệnh không còn dòng nhu cầu mở.' })}
                    <h4 class="ws-subtitle">Phân bổ nghiệm thu đã ghi</h4>
                    ${table([{ label: 'Sản phẩm' }, { label: 'SL', num: true }, { label: 'Giá áp dụng', num: true }, { label: 'Thành tiền', num: true }, { label: 'Phân bổ / đã nhận', num: true }], allocRows, { empty: 'Chưa nghiệm thu sản lượng nào.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>${d.trang_thai === 'CHO_NGHIEM_THU' ? `<button class="btn btn-primary" type="button" data-accept>${icon('check')} Nghiệm thu</button>` : ''}`,
            });
            const wrap = modalState.wrap;
            $('[data-accept]', wrap)?.addEventListener('click', () => { closeModal(); openAcceptDelivery(d); });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openAcceptDelivery(delivery) {
        formModal({
            title: `Nghiệm thu ${delivery.ma}`,
            eyebrow: 'Chất lượng · Nghiệm thu',
            submitText: 'Xác nhận',
            intro: `Hệ thống phân bổ ${formatNumber(delivery.so_luong, 2)} sản phẩm vào các dòng nhu cầu còn lại của lệnh và cập nhật số lượng đã nhận.`,
            fields: [
                { name: 'ket_qua', label: 'Kết quả', type: 'select', required: true, value: 'DA_NHAN', options: { DA_NHAN: 'Đồng ý nghiệm thu', TU_CHOI: 'Từ chối' } },
                { name: 'gia_ap_dung', label: 'Giá áp dụng', type: 'number', step: '1', value: delivery.gia_noi_bo || 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: delivery.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/chat-luong/deliveries/${delivery.id}/accept`, { method: 'POST', body: payload });
                toast(res.message || 'Đã nghiệm thu.');
                loadQcDeliveries();
            },
        });
    }

    async function loadQcIncidents() {
        const panel = $('#quality-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải phát sinh…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(qcState.incFilter).forEach(([key, value]) => { if (value) query.set(key, value); });
            const data = await api('/chat-luong/incidents?' + query.toString());
            qcState.incidents = data.data?.rows || [];
            if (!qcState.stats) { try { qcState.stats = (await api('/chat-luong/stats')).data; } catch (error) { /* optional */ } }
            renderQcIncidents();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderQcIncidents() {
        const panel = $('#quality-panel');
        const f = qcState.incFilter;
        const rows = qcState.incidents.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.mo_ta || '')}</small></td>
            <td>${badge(r.loai, 'incident')}</td>
            <td><b>${esc(r.lenh_ma || '—')}</b><small class="cell-sub">${esc(r.khach_hang_ten || r.lenh_muc_dich || '')}</small></td>
            <td class="num">${formatMoney(r.chi_phi)}</td>
            <td class="num">${formatNumber(r.ty_le_trach_nhiem, 1)}% · ${formatMoney(r.tien_trach_nhiem)}</td>
            <td>${badge(r.trang_thai, 'record')}</td>
            <td>${formatDate(r.ngay_mo)}</td>
            <td class="num">
                <button class="icon-btn" type="button" data-qc="incident-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>
                ${r.trang_thai !== 'DONG' ? `<button class="icon-btn" type="button" data-qc="edit-incident" data-id="${r.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn" type="button" data-qc="close-incident" data-id="${r.id}" title="Đóng phát sinh">${icon('check')}</button>` : ''}
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="qc-inc-loai"><option value="">Mọi loại</option>${Object.entries(optionRows('incident')).map(([v, l]) => `<option value="${v}" ${v === f.loai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="qc-inc-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('record')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="qc-inc-lenh"><option value="">Mọi lệnh</option>${Object.entries(qcWorkOptions()).map(([v, l]) => `<option value="${v}" ${String(v) === String(f.lenh_id) ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <input class="ws-search" id="qc-inc-q" type="search" placeholder="Tìm mã, mô tả, nguyên nhân…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-qc="apply-inc-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('qc')}<button class="btn btn-sm btn-outline" type="button" data-qc="add-incident">${icon('plus')} Ghi phát sinh</button></div>
        </div>
        ${qualityStatsStrip()}
        ${table([{ label: 'Phát sinh' }, { label: 'Loại' }, { label: 'Lệnh / khách' }, { label: 'Chi phí', num: true }, { label: 'Trách nhiệm', num: true }, { label: 'Trạng thái' }, { label: 'Ngày mở' }, { label: '' }], rows, { empty: 'Chưa có phát sinh phù hợp.' })}`;
    }

    function openIncidentForm(id = null) {
        const row = id ? qcState.incidents.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? `Sửa phát sinh ${row.ma}` : 'Ghi nhận phát sinh',
            eyebrow: 'Chất lượng · Phát sinh',
            submitText: row ? 'Lưu thay đổi' : 'Ghi phát sinh',
            intro: 'Phát sinh đã đóng là bất biến. Muốn đóng phát sinh, tổng tỷ lệ trách nhiệm phải đạt 100% và tổng tiền khớp chi phí phát sinh.',
            fields: [
                { name: 'loai', label: 'Loại phát sinh', type: 'select', required: true, value: row?.loai || 'LAM_LAI', options: optionRows('incident') },
                { name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', value: row?.lenh_id || '', options: { '': 'Không gắn lệnh', ...qcWorkOptions() } },
                { name: 'khach_hang_id', label: 'Khách hàng', type: 'select', value: row?.khach_hang_id || '', options: { '': 'Không gắn khách', ...qcCustomerOptions() } },
                { name: 'mo_ta', label: 'Mô tả', type: 'textarea', required: true, full: true, value: row?.mo_ta || '' },
                { name: 'nguyen_nhan', label: 'Nguyên nhân', type: 'text', full: true, value: row?.nguyen_nhan || '' },
                { name: 'chi_phi', label: 'Chi phí phát sinh', type: 'number', step: '1', value: row?.chi_phi || 0 },
                { name: 'ngay_mo', label: 'Ngày mở', type: 'date', required: true, value: row?.ngay_mo || todayStr() },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/chat-luong/incidents/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/chat-luong/incidents', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu phát sinh.');
                loadQcIncidents();
            },
        });
    }

    async function openIncidentDetail(id) {
        try {
            const data = (await api(`/chat-luong/incidents/${id}`)).data;
            const p = data.incident;
            const rows = data.responsibilities.map((r) => `<tr>
                <td>${badge(r.ben_chiu, 'responsibility')}</td>
                <td class="num">${formatNumber(r.ty_le, 2)}%</td>
                <td class="num">${formatMoney(r.so_tien)}</td>
                <td class="cell-muted">${esc(r.can_cu || '')}</td>
                <td>${badge(r.trang_thai, 'share')}</td>
                <td class="num">${p.trang_thai === 'DONG' ? '' : `<button class="icon-btn danger" type="button" data-delresp="${r.id}" title="Xóa">${icon('trash')}</button>`}</td>
            </tr>`).join('');
            openModal({
                title: `Phát sinh ${p.ma}`,
                eyebrow: 'Chi tiết phát sinh & trách nhiệm',
                wide: true,
                body: `<div class="ws-stat-strip">
                        ${statTile('Chi phí', formatMoney(p.chi_phi), labelOf('incident', p.loai))}
                        ${statTile('Tỷ lệ đã phân bổ', `${formatNumber(data.tong_ty_le, 1)}%`, data.tong_ty_le === 100 ? 'Đủ 100%' : 'Chưa đủ 100%')}
                        ${statTile('Tiền trách nhiệm', formatMoney(data.tong_tien))}
                        ${statTile('Trạng thái', badge(p.trang_thai, 'record'), p.ngay_dong ? 'Đóng ' + formatDate(p.ngay_dong) : '')}
                    </div>
                    <dl class="ws-facts">
                        <div><dt>Lệnh</dt><dd>${esc(p.lenh_ma || '—')} · ${esc(p.lenh_muc_dich || '')}</dd></div>
                        <div><dt>Khách hàng</dt><dd>${esc(p.khach_hang_ten || '—')}</dd></div>
                        <div><dt>Mô tả</dt><dd>${esc(p.mo_ta || '—')}</dd></div>
                        <div><dt>Nguyên nhân</dt><dd>${esc(p.nguyen_nhan || '—')}</dd></div>
                        <div><dt>Ngày mở</dt><dd>${formatDate(p.ngay_mo)}</dd></div>
                        <div><dt>Chi phí đã ghi</dt><dd>${data.chi_phi ? `${esc(data.chi_phi.ma)} · ${formatMoney(data.chi_phi.so_tien)}` : '—'}</dd></div>
                    </dl>
                    ${table([{ label: 'Bên chịu' }, { label: 'Tỷ lệ', num: true }, { label: 'Số tiền', num: true }, { label: 'Căn cứ' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa phân bổ trách nhiệm.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>${p.trang_thai === 'DONG' ? '' : `<button class="btn btn-outline" type="button" data-addresp>${icon('plus')} Thêm trách nhiệm</button><button class="btn btn-primary" type="button" data-closeincident>${icon('check')} Đóng phát sinh</button>`}`,
            });
            const wrap = modalState.wrap;
            $('[data-addresp]', wrap)?.addEventListener('click', () => { closeModal(); openResponsibilityForm(id); });
            $('[data-closeincident]', wrap)?.addEventListener('click', () => { closeModal(); closeIncident(id); });
            $$('[data-delresp]', wrap).forEach((btn) => btn.addEventListener('click', async () => {
                const ok = await confirmAction({ title: 'Xóa trách nhiệm?', text: 'Dòng trách nhiệm sẽ được gỡ khỏi phát sinh.', okText: 'Xóa', danger: true });
                if (!ok) return;
                try {
                    await api(`/chat-luong/responsibilities/${btn.dataset.delresp}`, { method: 'DELETE' });
                    toast('Đã xóa dòng trách nhiệm.');
                    closeModal();
                    await loadQcIncidents();
                    openIncidentDetail(id);
                } catch (error) { toast(error.message, 'error'); }
            }));
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openResponsibilityForm(incidentId) {
        const incident = qcState.incidents.find((r) => Number(r.id) === Number(incidentId));
        const chiPhi = Number(incident?.chi_phi || 0);
        formModal({
            title: 'Phân bổ trách nhiệm chi phí',
            eyebrow: `Phát sinh ${incident?.ma || ''}`,
            submitText: 'Ghi trách nhiệm',
            intro: chiPhi > 0 ? `Tổng tỷ lệ không vượt 100% và tổng tiền không vượt ${formatMoney(chiPhi)}. Bỏ trống số tiền để tự tính theo tỷ lệ.` : 'Phát sinh chưa có chi phí; chỉ cần ghi tỷ lệ trách nhiệm.',
            fields: [
                { name: 'ben_chiu', label: 'Bên chịu trách nhiệm', type: 'select', required: true, value: 'XUONG', options: optionRows('responsibility') },
                { name: 'ty_le', label: 'Tỷ lệ (%)', type: 'number', required: true, step: '0.01', value: 100 },
                { name: 'so_tien', label: 'Số tiền', type: 'number', step: '1', value: chiPhi > 0 ? chiPhi : 0 },
                { name: 'can_cu', label: 'Căn cứ', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                if ((payload.so_tien === null || payload.so_tien === '') && chiPhi > 0) payload.so_tien = Math.round(chiPhi * Number(payload.ty_le || 0) / 100);
                const res = await api(`/chat-luong/incidents/${incidentId}/responsibilities`, { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi trách nhiệm.');
                await loadQcIncidents();
                openIncidentDetail(incidentId);
            },
        });
    }

    async function closeIncident(id) {
        const ok = await confirmAction({
            title: 'Đóng phát sinh?',
            text: 'Chỉ đóng được khi tổng tỷ lệ trách nhiệm đạt 100% và tổng tiền khớp chi phí. Hệ thống sẽ tự ghi nhận khoản chi phí phát sinh.',
            okText: 'Đóng phát sinh',
        });
        if (!ok) return;
        try {
            const res = await api(`/chat-luong/incidents/${id}/close`, { method: 'POST', body: {} });
            toast(res.message || 'Đã đóng phát sinh.');
            await loadQcIncidents();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    /* ---------------------------------------------------------------------
       Module 8 · Tài chính & chi phí
       --------------------------------------------------------------------- */
    const finState = {
        tab: 'costs', lookups: null, stats: null,
        costs: [], periods: [], kpi: [],
        costFilter: { q: '', trang_thai: '', ky: '', doi_tuong: '' },
    };

    const finWorkOptions = () => Object.fromEntries((finState.lookups?.work_orders || []).map((w) => [w.id, `${w.ma} · ${w.muc_dich}`]));

    function initFinance() {
        $('#finance-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            finState.tab = tab.dataset.tab;
            $$('#finance-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadFinancePanel();
        });

        $('#finance-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-fin]');
            if (!action) return;
            const name = action.dataset.fin;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadFinancePanel();
            if (name === 'add-cost') openCostForm();
            if (name === 'edit-cost') openCostForm(id);
            if (name === 'cost-detail') openCostDetail(id);
            if (name === 'submit-cost') submitCost(id);
            if (name === 'approve-cost') approveCost(id);
            if (name === 'reject-cost') rejectCost(id);
            if (name === 'allocate-cost') openAllocateCost(id);
            if (name === 'delete-cost') deleteCost(id);
            if (name === 'apply-cost-filter') {
                finState.costFilter = {
                    q: $('#fin-cost-q')?.value.trim() || '',
                    trang_thai: $('#fin-cost-status')?.value || '',
                    ky: $('#fin-cost-ky')?.value || '',
                    doi_tuong: $('#fin-cost-object')?.value || '',
                };
                loadFinCosts();
            }
            if (name === 'add-period') openPeriodForm();
            if (name === 'close-period') closePeriod(id);
            if (name === 'reopen-period') reopenPeriod(id);
            if (name === 'add-kpi') openKpiForm();
            if (name === 'edit-kpi') openKpiForm(finState.kpi.find((k) => Number(k.id) === id));
            if (name === 'delete-kpi') deleteKpi(id);
        });

        loadFinLookups().finally(() => loadFinancePanel());
    }

    async function loadFinLookups() {
        try {
            const data = await api('/tai-chinh/lookups');
            finState.lookups = data.data || { work_orders: [], periods: [], users: [], costs: [] };
        } catch (error) {
            finState.lookups = { work_orders: [], periods: [], users: [], costs: [] };
        }
    }

    function loadFinancePanel() {
        if (finState.tab === 'periods') return loadFinPeriods();
        if (finState.tab === 'kpi') return loadFinKpi();
        return loadFinCosts();
    }

    function financeStatsStrip() {
        const s = finState.stats || {};
        return `<div class="ws-stat-strip">
            ${statTile('Chi phí tháng', formatMoney(s.chi_phi_thang), `${s.chi_phi_thang ? '' : 'Chưa phát sinh'}`)}
            ${statTile('Đã duyệt', formatMoney(s.chi_phi_da_duyet), `${s.chi_phi_cho_duyet ?? 0} khoản chờ duyệt`)}
            ${statTile('Đã phân bổ', formatMoney(s.da_phan_bo), `${s.so_lenh_phan_bo ?? 0} lệnh`)}
            ${statTile('KPI cảnh báo', String(s.kpi_canh_bao ?? 0), (s.kpi_alerts || []).slice(0, 2).map((k) => k.ten).join(', ') || 'Trong ngưỡng')}
        </div>`;
    }

    async function loadFinCosts() {
        const panel = $('#finance-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải chi phí…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(finState.costFilter).forEach(([key, value]) => { if (value) query.set(key, value); });
            const data = await api('/tai-chinh/costs?' + query.toString());
            finState.costs = data.data?.rows || [];
            try { finState.stats = (await api('/tai-chinh/stats')).data; } catch (error) { /* optional */ }
            renderFinCosts();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderFinCosts() {
        const panel = $('#finance-panel');
        const f = finState.costFilter;
        const rows = finState.costs.map((r) => {
            const approved = r.trang_thai === 'DA_DUYET';
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.nguon_chung_tu || '')}</small></td>
                <td>${esc(r.loai_chi_phi)}</td>
                <td>${r.doi_tuong === 'LENH' ? `<b>${esc(r.lenh_ma || '#' + (r.doi_tuong_id || ''))}</b>` : esc(labelOf('cost_object', r.doi_tuong))}</td>
                <td class="num">${formatMoney(r.so_tien)}</td>
                <td class="num">${formatMoney(r.da_phan_bo)}</td>
                <td class="num">${formatMoney(r.con_lai)}</td>
                <td>${esc(r.ky || '—')}</td>
                <td>${badge(r.trang_thai, 'record')}</td>
                <td>${formatDate(r.ngay_ghi_nhan)}</td>
                <td class="num">
                    <button class="icon-btn" type="button" data-fin="cost-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>
                    ${approved ? `<button class="icon-btn" type="button" data-fin="allocate-cost" data-id="${r.id}" title="Phân bổ">${icon('arrows')}</button>` : `
                        <button class="icon-btn" type="button" data-fin="edit-cost" data-id="${r.id}" title="Sửa">${icon('edit')}</button>
                        <button class="icon-btn" type="button" data-fin="submit-cost" data-id="${r.id}" title="Trình duyệt">${icon('clock')}</button>
                        <button class="icon-btn" type="button" data-fin="approve-cost" data-id="${r.id}" title="Duyệt">${icon('check')}</button>
                        <button class="icon-btn danger" type="button" data-fin="reject-cost" data-id="${r.id}" title="Từ chối">${icon('close')}</button>
                        <button class="icon-btn danger" type="button" data-fin="delete-cost" data-id="${r.id}" title="Xóa">${icon('trash')}</button>`}
                </td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="fin-cost-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('record')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="fin-cost-object"><option value="">Mọi đối tượng</option>${Object.entries(optionRows('cost_object')).map(([v, l]) => `<option value="${v}" ${v === f.doi_tuong ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <label class="inline-field">Kỳ <input type="month" id="fin-cost-ky" value="${esc(f.ky)}"></label>
                <input class="ws-search" id="fin-cost-q" type="search" placeholder="Tìm mã, loại, chứng từ…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-fin="apply-cost-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('fin')}<button class="btn btn-sm btn-outline" type="button" data-fin="add-cost">${icon('plus')} Ghi chi phí</button></div>
        </div>
        ${financeStatsStrip()}
        ${table([{ label: 'Mã' }, { label: 'Loại chi phí' }, { label: 'Đối tượng' }, { label: 'Số tiền', num: true }, { label: 'Đã phân bổ', num: true }, { label: 'Còn lại', num: true }, { label: 'Kỳ' }, { label: 'Trạng thái' }, { label: 'Ngày ghi' }, { label: '' }], rows, { empty: 'Chưa có khoản chi phí phù hợp.' })}`;
    }

    function openCostForm(id = null) {
        const row = id ? finState.costs.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? `Sửa khoản ${row.ma}` : 'Ghi nhận khoản chi phí',
            eyebrow: 'Tài chính · Chi phí',
            submitText: row ? 'Lưu thay đổi' : 'Ghi chi phí',
            intro: 'Chi phí thuộc kỳ đã chốt không thể tạo hoặc sửa. Khoản đã duyệt là bất biến và mới được phân bổ về lệnh.',
            fields: [
                { name: 'loai_chi_phi', label: 'Loại chi phí', type: 'text', required: true, value: row?.loai_chi_phi || '', placeholder: 'Vật tư, nhân công, vận chuyển…' },
                { name: 'doi_tuong', label: 'Đối tượng', type: 'select', value: row?.doi_tuong || 'LENH', options: optionRows('cost_object') },
                { name: 'doi_tuong_id', label: 'Lệnh sản xuất (khi đối tượng = Lệnh)', type: 'select', value: row?.doi_tuong_id || '', options: { '': 'Không chọn', ...finWorkOptions() } },
                { name: 'so_tien', label: 'Số tiền', type: 'number', required: true, step: '1', value: row?.so_tien || '' },
                { name: 'ky', label: 'Kỳ kế toán', type: 'month', required: true, value: row?.ky || monthStr() },
                { name: 'ngay_ghi_nhan', label: 'Ngày ghi nhận', type: 'date', required: true, value: row?.ngay_ghi_nhan || todayStr() },
                { name: 'nguon_chung_tu', label: 'Nguồn chứng từ', type: 'text', value: row?.nguon_chung_tu || '', placeholder: 'Số hóa đơn, phiếu chi…' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                if (payload.doi_tuong !== 'LENH') payload.doi_tuong_id = null;
                const res = row
                    ? await api(`/tai-chinh/costs/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/tai-chinh/costs', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu khoản chi phí.');
                await loadFinLookups();
                loadFinCosts();
            },
        });
    }

    async function openCostDetail(id) {
        try {
            const data = (await api(`/tai-chinh/costs/${id}`)).data;
            const c = data.cost;
            const rows = data.allocations.map((a) => `<tr>
                <td><b>${esc(a.lenh_ma || '—')}</b><small class="cell-sub">${esc(a.lenh_muc_dich || '')}</small></td>
                <td>${esc(a.khoan_chi_phi || '—')}</td>
                <td class="num">${formatNumber(a.ty_le, 2)}%</td>
                <td class="num">${formatMoney(a.so_tien)}</td>
                <td>${esc(a.tieu_thuc || '—')}</td>
                <td class="cell-muted">${esc(a.dien_giai || '')}</td>
            </tr>`).join('');
            openModal({
                title: `Khoản chi phí ${c.ma}`,
                eyebrow: 'Chi tiết & phân bổ',
                wide: true,
                body: `<div class="ws-stat-strip">
                        ${statTile('Số tiền', formatMoney(c.so_tien), esc(c.loai_chi_phi))}
                        ${statTile('Đã phân bổ', formatMoney(data.da_phan_bo), `${formatNumber(data.ty_le_phan_bo, 1)}%`)}
                        ${statTile('Còn lại', formatMoney(data.con_lai))}
                        ${statTile('Trạng thái', badge(c.trang_thai, 'record'), data.period_locked ? 'Kỳ đã chốt' : 'Kỳ đang mở')}
                    </div>
                    <dl class="ws-facts">
                        <div><dt>Đối tượng</dt><dd>${esc(labelOf('cost_object', c.doi_tuong))}</dd></div>
                        <div><dt>Kỳ</dt><dd>${esc(c.ky || '—')}</dd></div>
                        <div><dt>Ngày ghi nhận</dt><dd>${formatDate(c.ngay_ghi_nhan)}</dd></div>
                        <div><dt>Người duyệt</dt><dd>${esc(c.nguoi_duyet_ten || '—')}</dd></div>
                        <div><dt>Nguồn chứng từ</dt><dd>${esc(c.nguon_chung_tu || '—')}</dd></div>
                        <div><dt>Ghi chú</dt><dd>${esc(c.ghi_chu || '—')}</dd></div>
                    </dl>
                    ${table([{ label: 'Lệnh' }, { label: 'Khoản' }, { label: 'Tỷ lệ', num: true }, { label: 'Số tiền', num: true }, { label: 'Tiêu thức' }, { label: 'Diễn giải' }], rows, { empty: 'Khoản chi phí chưa được phân bổ.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>${c.trang_thai !== 'DA_DUYET' ? `<button class="btn btn-outline" type="button" data-editcost>${icon('edit')} Sửa</button>` : ''}${c.trang_thai === 'DA_DUYET' ? `<button class="btn btn-primary" type="button" data-alloc>${icon('arrows')} Phân bổ</button>` : `<button class="btn btn-primary" type="button" data-approve>${icon('check')} Duyệt</button>`}`,
            });
            const wrap = modalState.wrap;
            $('[data-editcost]', wrap)?.addEventListener('click', () => { closeModal(); openCostForm(id); });
            $('[data-alloc]', wrap)?.addEventListener('click', () => { closeModal(); openAllocateCost(id); });
            $('[data-approve]', wrap)?.addEventListener('click', () => { closeModal(); approveCost(id); });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function submitCost(id) {
        try {
            const res = await api(`/tai-chinh/costs/${id}/submit`, { method: 'POST', body: {} });
            toast(res.message || 'Đã trình duyệt.');
            loadFinCosts();
        } catch (error) { toast(error.message, 'error'); }
    }

    async function approveCost(id) {
        const ok = await confirmAction({ title: 'Duyệt khoản chi phí?', text: 'Sau khi duyệt, khoản chi phí trở thành bất biến và có thể phân bổ về lệnh.', okText: 'Duyệt' });
        if (!ok) return;
        try {
            const res = await api(`/tai-chinh/costs/${id}/approve`, { method: 'POST', body: {} });
            toast(res.message || 'Đã duyệt chi phí.');
            loadFinCosts();
        } catch (error) { toast(error.message, 'error'); }
    }

    function rejectCost(id) {
        reasonModal({
            title: 'Từ chối khoản chi phí',
            label: 'Lý do từ chối',
            submitText: 'Từ chối',
            onSubmit: async (payload) => {
                const res = await api(`/tai-chinh/costs/${id}/reject`, { method: 'POST', body: payload });
                toast(res.message || 'Đã từ chối chi phí.');
                loadFinCosts();
            },
        });
    }

    async function deleteCost(id) {
        const ok = await confirmAction({ title: 'Xóa khoản chi phí?', text: 'Chỉ xóa được khoản chưa duyệt, chưa phân bổ và thuộc kỳ đang mở.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/tai-chinh/costs/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa khoản chi phí.');
            loadFinCosts();
        } catch (error) { toast(error.message, 'error'); }
    }

    async function openAllocateCost(id) {
        const cost = finState.costs.find((c) => Number(c.id) === Number(id));
        if (!cost) return;
        const remaining = Number(cost.con_lai || 0);
        const workOptions = finWorkOptions();
        const rowHtml = () => `<div class="alloc-row" data-alloc-row>
            <select data-alloc-lenh><option value="">— Chọn lệnh —</option>${Object.entries(workOptions).map(([v, l]) => `<option value="${v}">${esc(l)}</option>`).join('')}</select>
            <input type="number" data-alloc-amount min="0" step="1000" placeholder="Số tiền">
            <button class="icon-btn danger" type="button" data-alloc-remove title="Bỏ dòng">${icon('close')}</button>
        </div>`;
        openModal({
            title: `Phân bổ ${cost.ma}`,
            eyebrow: 'Tài chính · Phân bổ chi phí',
            wide: true,
            body: `<p class="ws-form-intro">Còn lại có thể phân bổ: <b>${formatMoney(remaining)}</b>. Tổng phân bổ không vượt số tiền còn lại và tổng tỷ lệ không vượt 100%.</p>
                <div class="form-alert" id="alloc-alert" hidden></div>
                <div id="alloc-rows">${rowHtml()}</div>
                <button class="btn btn-sm btn-outline" type="button" id="alloc-add">${icon('plus')} Thêm dòng lệnh</button>`,
            footer: `<button class="btn btn-ghost" type="button" data-close>Hủy</button><button class="btn btn-primary" type="button" data-save-alloc>Lưu phân bổ</button>`,
        });
        const wrap = modalState.wrap;
        const rows = $('#alloc-rows', wrap);
        $('#alloc-add', wrap).addEventListener('click', () => rows.insertAdjacentHTML('beforeend', rowHtml()));
        rows.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-alloc-remove]');
            if (btn) btn.closest('[data-alloc-row]').remove();
        });
        $('[data-save-alloc]', wrap).addEventListener('click', async () => {
            const payloadRows = $$('[data-alloc-row]', wrap).map((row) => ({
                lenh_id: $('[data-alloc-lenh]', row).value,
                so_tien: $('[data-alloc-amount]', row).value,
            })).filter((row) => row.lenh_id && Number(row.so_tien) > 0);
            const alert = $('#alloc-alert', wrap);
            alert.hidden = true;
            if (!payloadRows.length) { alert.hidden = false; alert.textContent = 'Cần ít nhất một dòng có lệnh và số tiền.'; return; }
            const sum = payloadRows.reduce((acc, row) => acc + Number(row.so_tien), 0);
            if (sum > remaining + 0.01) { alert.hidden = false; alert.textContent = `Tổng phân bổ ${formatMoney(sum)} vượt số còn lại ${formatMoney(remaining)}.`; return; }
            try {
                const res = await api(`/tai-chinh/costs/${id}/allocations`, { method: 'POST', body: { rows: payloadRows } });
                toast(res.message || 'Đã phân bổ chi phí.');
                closeModal();
                await loadFinLookups();
                loadFinCosts();
            } catch (error) {
                alert.hidden = false;
                alert.textContent = error.message;
            }
        });
    }

    async function loadFinPeriods() {
        const panel = $('#finance-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải kỳ kế toán…</div>';
        try {
            const data = await api('/tai-chinh/periods');
            finState.periods = data.data?.rows || [];
            renderFinPeriods();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderFinPeriods() {
        const panel = $('#finance-panel');
        const rows = finState.periods.map((p) => `<tr>
            <td><b>${esc(p.ma)}</b></td>
            <td>${esc(labelOf('period_type', p.loai_ky))}</td>
            <td>${formatDate(p.ngay_bat_dau)}</td>
            <td>${formatDate(p.ngay_ket_thuc)}</td>
            <td>${badge(p.trang_thai, 'period')}</td>
            <td class="num">${p.trang_thai === 'DA_CHOT' ? `<button class="btn btn-sm btn-ghost" type="button" data-fin="reopen-period" data-id="${p.id}">Mở lại</button>` : `<button class="btn btn-sm btn-outline" type="button" data-fin="close-period" data-id="${p.id}">Chốt kỳ</button>`}</td>
        </tr>`).join('');
        const open = finState.periods.filter((p) => p.trang_thai === 'MO').length;
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group"><span class="ws-note">${finState.periods.length} kỳ · ${open} đang mở</span></div>
            <div class="ws-toolbar-actions">${refreshBtn('fin')}<button class="btn btn-sm btn-outline" type="button" data-fin="add-period">${icon('plus')} Tạo kỳ</button></div>
        </div>
        ${financeStatsStrip()}
        ${table([{ label: 'Kỳ' }, { label: 'Loại' }, { label: 'Bắt đầu' }, { label: 'Kết thúc' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có kỳ kế toán.' })}`;
    }

    function openPeriodForm() {
        formModal({
            title: 'Tạo kỳ kế toán',
            eyebrow: 'Tài chính · Kỳ kế toán',
            submitText: 'Tạo kỳ',
            fields: [
                { name: 'ma', label: 'Mã kỳ', type: 'text', required: true, value: monthStr(), placeholder: 'YYYY-MM' },
                { name: 'loai_ky', label: 'Loại kỳ', type: 'select', required: true, value: 'THANG', options: optionRows('period_type') },
                { name: 'ngay_bat_dau', label: 'Bắt đầu', type: 'date', required: true, value: `${monthStr()}-01` },
                { name: 'ngay_ket_thuc', label: 'Kết thúc', type: 'date', required: true, value: `${monthStr()}-28` },
            ],
            onSubmit: async (payload) => {
                const res = await api('/resources/ky-ke-toan', { method: 'POST', body: { ...payload, trang_thai: 'MO' } });
                toast(res.message || 'Đã tạo kỳ kế toán.');
                await loadFinLookups();
                loadFinPeriods();
            },
        });
    }

    async function closePeriod(id) {
        const ok = await confirmAction({ title: 'Chốt kỳ kế toán?', text: 'Chỉ chốt được khi mọi chi phí trong kỳ đã duyệt. Sau khi chốt, chi phí thuộc kỳ bị khóa.', okText: 'Chốt kỳ' });
        if (!ok) return;
        try {
            const res = await api(`/tai-chinh/periods/${id}/close`, { method: 'POST', body: {} });
            toast(res.message || 'Đã chốt kỳ.');
            await loadFinLookups();
            loadFinPeriods();
        } catch (error) { toast(error.message, 'error'); }
    }

    async function reopenPeriod(id) {
        const ok = await confirmAction({ title: 'Mở lại kỳ?', text: 'Chỉ mở lại được khi các kỳ sau chưa chốt.', okText: 'Mở lại' });
        if (!ok) return;
        try {
            const res = await api(`/tai-chinh/periods/${id}/reopen`, { method: 'POST', body: {} });
            toast(res.message || 'Đã mở lại kỳ.');
            await loadFinLookups();
            loadFinPeriods();
        } catch (error) { toast(error.message, 'error'); }
    }

    async function loadFinKpi() {
        const panel = $('#finance-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải chỉ số KPI…</div>';
        try {
            const data = await api('/tai-chinh/kpi');
            finState.kpi = data.data?.rows || [];
            renderFinKpi();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderFinKpi() {
        const panel = $('#finance-panel');
        const rows = finState.kpi.map((k) => `<tr>
            <td><b>${esc(k.ma)}</b></td>
            <td>${esc(k.ten)}<small class="cell-sub">${esc(k.cong_thuc || '')}</small></td>
            <td>${esc(k.pham_vi || '—')}</td>
            <td>${esc(k.don_vi || '—')}</td>
            <td class="num"><b>${k.gia_tri === null || k.gia_tri === undefined ? '—' : formatNumber(k.gia_tri, 2)}</b></td>
            <td>${esc(k.huong === 'CAO_XAU' ? 'Cao là xấu' : 'Cao là tốt')}</td>
            <td class="num">${formatNumber(k.nguong_canh_bao, 2)}</td>
            <td>${k.canh_bao ? '<span class="badge tone-red">Cảnh báo</span>' : '<span class="cell-muted">Trong ngưỡng</span>'}</td>
            <td class="num"><button class="icon-btn" type="button" data-fin="edit-kpi" data-id="${k.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn danger" type="button" data-fin="delete-kpi" data-id="${k.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group"><span class="ws-note">${finState.kpi.length} chỉ số · ${finState.kpi.filter((k) => k.canh_bao).length} cảnh báo</span></div>
            <div class="ws-toolbar-actions">${refreshBtn('fin')}<button class="btn btn-sm btn-outline" type="button" data-fin="add-kpi">${icon('plus')} Thêm chỉ số</button></div>
        </div>
        ${financeStatsStrip()}
        ${table([{ label: 'Mã' }, { label: 'Tên chỉ số' }, { label: 'Phạm vi' }, { label: 'Đơn vị' }, { label: 'Giá trị', num: true }, { label: 'Hướng' }, { label: 'Ngưỡng', num: true }, { label: 'Cảnh báo' }, { label: '' }], rows, { empty: 'Chưa có chỉ số KPI.' })}`;
    }

    function openKpiForm(row = null) {
        formModal({
            title: row ? `Sửa chỉ số ${row.ma}` : 'Thêm chỉ số KPI',
            eyebrow: 'Tài chính · Bộ chỉ số',
            submitText: row ? 'Lưu thay đổi' : 'Thêm chỉ số',
            intro: 'Các mã được tính tự động: TY_LE_DAT, TY_LE_LOI, CHI_PHI_THANG, GIA_TRI_BAN_GIAO, TIEN_DO_LENH, NANG_SUAT_GIO, CHI_PHI_LENH.',
            fields: [
                { name: 'ma', label: 'Mã chỉ số', type: 'text', required: true, value: row?.ma || '' },
                { name: 'ten', label: 'Tên chỉ số', type: 'text', required: true, value: row?.ten || '' },
                { name: 'cong_thuc', label: 'Công thức', type: 'text', value: row?.cong_thuc || '' },
                { name: 'pham_vi', label: 'Phạm vi', type: 'text', value: row?.pham_vi || '' },
                { name: 'don_vi', label: 'Đơn vị', type: 'text', value: row?.don_vi || '' },
                { name: 'nguong_canh_bao', label: 'Ngưỡng cảnh báo', type: 'number', step: '0.01', value: row?.nguong_canh_bao ?? '' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', value: row?.trang_thai || 'HOAT_DONG', options: { HOAT_DONG: 'Hoạt động', TAM_DUNG: 'Tạm dừng' } },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/resources/kpi/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/resources/kpi', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu chỉ số.');
                loadFinKpi();
            },
        });
    }

    async function deleteKpi(id) {
        const ok = await confirmAction({ title: 'Xóa chỉ số KPI?', text: 'Chỉ số sẽ được chuyển vào trạng thái đã xóa.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/resources/kpi/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa chỉ số.');
            loadFinKpi();
        } catch (error) { toast(error.message, 'error'); }
    }

    /* ---------------------------------------------------------------------
       Module 9 · Quản trị hệ thống
       --------------------------------------------------------------------- */
    const admState = {
        tab: 'accounts', stats: null,
        accounts: [], roles: [], permissions: null, tokens: [],
        logs: [], logFilters: null, configs: [],
        accFilter: { q: '', vai_tro_chinh: '', trang_thai: '' },
        tokenFilter: { q: '', trang_thai: '' },
        logFilter: { q: '', su_kien: '', doi_tuong: '', date_from: '', date_to: '' },
        cfgFilter: { q: '' },
    };

    const admRoleOptions = () => Object.fromEntries((admState.roles || []).map((r) => [r.id, `${r.ma} · ${r.ten}`]));
    const admAccountOptions = () => Object.fromEntries((admState.accounts || []).map((a) => [a.id, `${a.ho_ten} (${a.ten_dang_nhap})`]));

    function initAdmin() {
        $('#admin-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            admState.tab = tab.dataset.tab;
            $$('#admin-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadAdminPanel();
        });

        $('#admin-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-adm]');
            if (!action) return;
            const name = action.dataset.adm;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadAdminPanel();
            if (name === 'add-account') openAccountForm();
            if (name === 'edit-account') openAccountForm(admState.accounts.find((a) => Number(a.id) === id));
            if (name === 'account-detail') openAccountDetail(id);
            if (name === 'toggle-account') toggleAccount(id);
            if (name === 'reset-password') resetPassword(id);
            if (name === 'delete-account') deleteAccount(id);
            if (name === 'apply-acc-filter') {
                admState.accFilter = {
                    q: $('#adm-acc-q')?.value.trim() || '',
                    vai_tro_chinh: $('#adm-acc-role')?.value || '',
                    trang_thai: $('#adm-acc-status')?.value || '',
                };
                loadAdmAccounts();
            }
            if (name === 'add-role') openRoleForm();
            if (name === 'edit-role') openRoleForm(admState.roles.find((r) => Number(r.id) === id));
            if (name === 'role-permissions') openRolePermissions(id);
            if (name === 'delete-role') deleteRole(id);
            if (name === 'add-permission') openPermissionForm();
            if (name === 'edit-permission') openPermissionForm(admState.permissions?.rows.find((p) => Number(p.id) === id));
            if (name === 'delete-permission') deletePermission(id);
            if (name === 'issue-token') openIssueTokenForm();
            if (name === 'revoke-token') revokeToken(id);
            if (name === 'apply-token-filter') {
                admState.tokenFilter = { q: $('#adm-token-q')?.value.trim() || '', trang_thai: $('#adm-token-status')?.value || '' };
                loadAdmTokens();
            }
            if (name === 'apply-log-filter') {
                admState.logFilter = {
                    q: $('#adm-log-q')?.value.trim() || '',
                    su_kien: $('#adm-log-event')?.value || '',
                    doi_tuong: $('#adm-log-object')?.value || '',
                    date_from: $('#adm-log-from')?.value || '',
                    date_to: $('#adm-log-to')?.value || '',
                };
                loadAdmLogs();
            }
            if (name === 'add-config') openConfigForm();
            if (name === 'edit-config') openConfigForm(admState.configs.find((c) => Number(c.id) === id));
            if (name === 'delete-config') deleteConfig(id);
            if (name === 'apply-cfg-filter') {
                admState.cfgFilter = { q: $('#adm-cfg-q')?.value.trim() || '' };
                renderAdmConfigs();
            }
        });

        loadAdminPanel();
    }

    function loadAdminPanel() {
        if (admState.tab === 'roles') return loadAdmRoles();
        if (admState.tab === 'tokens') return loadAdmTokens();
        if (admState.tab === 'logs') return loadAdmLogs();
        if (admState.tab === 'configs') return loadAdmConfigs();
        return loadAdmAccounts();
    }

    function adminStatsStrip() {
        const s = admState.stats || {};
        return `<div class="ws-stat-strip">
            ${statTile('Tài khoản', String(s.tai_khoan ?? 0), `${s.tai_khoan_hoat_dong ?? 0} hoạt động · ${s.tai_khoan_khoa ?? 0} khóa`)}
            ${statTile('Vai trò / quyền', `${s.vai_tro ?? 0} / ${s.quyen ?? 0}`, `${s.gan_quyen ?? 0} gán quyền`)}
            ${statTile('Token hoạt động', String(s.token_hoat_dong ?? 0), `${s.token_thu_hoi ?? 0} đã thu hồi`)}
            ${statTile('Nhật ký hôm nay', String(s.nhat_ky_hom_nay ?? 0), `Tổng ${s.nhat_ky_tong ?? 0} bản ghi`)}
        </div>`;
    }

    async function ensureAdmRoles() {
        if (admState.roles?.length) return;
        try {
            const data = await api('/quan-tri/roles');
            admState.roles = data.data?.rows || [];
        } catch (error) { admState.roles = []; }
    }

    async function ensureAdmAccounts() {
        if (admState.accounts?.length) return;
        try {
            const data = await api('/quan-tri/accounts');
            admState.accounts = data.data?.rows || [];
        } catch (error) { admState.accounts = []; }
    }

    async function loadAdmAccounts() {
        const panel = $('#admin-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải tài khoản…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(admState.accFilter).forEach(([key, value]) => { if (value) query.set(key, value); });
            const data = await api('/quan-tri/accounts?' + query.toString());
            admState.accounts = data.data?.rows || [];
            try { admState.stats = (await api('/quan-tri/stats')).data.stats; } catch (error) { /* optional */ }
            renderAdmAccounts();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderAdmAccounts() {
        const panel = $('#admin-panel');
        const f = admState.accFilter;
        const rows = admState.accounts.map((a) => `<tr>
            <td><b>${esc(a.ten_dang_nhap)}</b><small class="cell-sub">${esc(a.so_dien_thoai || '')}</small></td>
            <td><b>${esc(a.ho_ten)}</b><small class="cell-sub">${esc(a.email || '')}</small></td>
            <td>${esc(a.vai_tro_ten || labelOf('role_assign', a.vai_tro_chinh))}</td>
            <td>${badge(a.trang_thai, 'active')}</td>
            <td class="num">${formatNumber(a.so_token)}</td>
            <td class="num">${formatNumber(a.so_vai_tro_them)}</td>
            <td>${formatDateTime(a.lan_dang_nhap_cuoi)}</td>
            <td class="num">
                <button class="icon-btn" type="button" data-adm="account-detail" data-id="${a.id}" title="Chi tiết">${icon('eye')}</button>
                <button class="icon-btn" type="button" data-adm="edit-account" data-id="${a.id}" title="Sửa">${icon('edit')}</button>
                <button class="icon-btn" type="button" data-adm="reset-password" data-id="${a.id}" title="Đặt lại mật khẩu">${icon('clock')}</button>
                <button class="icon-btn ${a.trang_thai === 'HOAT_DONG' ? 'danger' : ''}" type="button" data-adm="toggle-account" data-id="${a.id}" title="${a.trang_thai === 'HOAT_DONG' ? 'Khóa tài khoản' : 'Mở khóa'}">${icon(a.trang_thai === 'HOAT_DONG' ? 'close' : 'check')}</button>
                <button class="icon-btn danger" type="button" data-adm="delete-account" data-id="${a.id}" title="Xóa">${icon('trash')}</button>
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="adm-acc-role"><option value="">Mọi vai trò</option>${Object.entries(optionRows('role_assign')).map(([v, l]) => `<option value="${v}" ${v === f.vai_tro_chinh ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="adm-acc-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('active')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <input class="ws-search" id="adm-acc-q" type="search" placeholder="Tìm tên đăng nhập, họ tên, email…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-adm="apply-acc-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('adm')}<button class="btn btn-sm btn-outline" type="button" data-adm="add-account">${icon('plus')} Thêm tài khoản</button></div>
        </div>
        ${adminStatsStrip()}
        ${table([{ label: 'Đăng nhập' }, { label: 'Họ tên' }, { label: 'Vai trò chính' }, { label: 'Trạng thái' }, { label: 'Token', num: true }, { label: 'Vai trò thêm', num: true }, { label: 'Đăng nhập cuối' }, { label: '' }], rows, { empty: 'Chưa có tài khoản phù hợp.' })}`;
    }

    function openAccountForm(row = null) {
        formModal({
            title: row ? `Sửa tài khoản ${row.ten_dang_nhap}` : 'Tạo tài khoản',
            eyebrow: 'Quản trị · Tài khoản',
            submitText: row ? 'Lưu thay đổi' : 'Tạo tài khoản',
            intro: row ? 'Đổi mật khẩu hoặc khóa tài khoản sẽ thu hồi toàn bộ token hiện có.' : 'Mật khẩu tối thiểu 8 ký tự, có cả chữ và số. Tài khoản mới đăng nhập được ngay và sẽ được yêu cầu đổi mật khẩu.',
            fields: [
                { name: 'ten_dang_nhap', label: 'Tên đăng nhập', type: 'text', required: true, value: row?.ten_dang_nhap || '' },
                { name: 'ho_ten', label: 'Họ tên', type: 'text', required: true, value: row?.ho_ten || '' },
                { name: 'email', label: 'Email', type: 'email', value: row?.email || '' },
                { name: 'so_dien_thoai', label: 'Điện thoại', type: 'text', value: row?.so_dien_thoai || '' },
                { name: 'vai_tro_chinh', label: 'Vai trò chính', type: 'select', required: true, value: row?.vai_tro_chinh || 'SALE', options: optionRows('role_assign') },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', required: true, value: row?.trang_thai || 'HOAT_DONG', options: optionRows('active') },
                { name: 'mat_khau', label: row ? 'Mật khẩu mới' : 'Mật khẩu', type: 'password', required: !row, help: row ? 'Bỏ trống nếu không đổi mật khẩu.' : 'Tối thiểu 8 ký tự, gồm chữ và số.' },
            ],
            onSubmit: async (payload) => {
                if (!payload.mat_khau) delete payload.mat_khau;
                const res = row
                    ? await api(`/quan-tri/accounts/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/quan-tri/accounts', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu tài khoản.');
                loadAdmAccounts();
            },
        });
    }

    async function openAccountDetail(id) {
        try {
            await ensureAdmRoles();
            const data = (await api(`/quan-tri/accounts/${id}`)).data;
            const a = data.account;
            const roleRows = data.roles.map((r) => `<tr>
                <td><b>${esc(r.ma)}</b> · ${esc(r.ten)}</td>
                <td>${r.la_he_thong ? '<span class="cell-muted">Hệ thống</span>' : `<button class="icon-btn danger" type="button" data-delrole="${r.id}" title="Gỡ">${icon('trash')}</button>`}</td>
            </tr>`).join('');
            const assignedIds = data.roles.map((r) => Number(r.vai_tro_id));
            const availableRoles = (admState.roles || []).filter((r) => !assignedIds.includes(Number(r.id)));
            const tokenRows = data.tokens.map((t) => `<tr>
                <td>${esc(t.ten_thiet_bi || '—')}</td>
                <td>${formatDateTime(t.het_han)}</td>
                <td>${formatDateTime(t.lan_su_dung_cuoi)}</td>
                <td>${t.thu_hoi ? '<span class="badge tone-gray">Đã thu hồi</span>' : '<span class="badge tone-green">Hoạt động</span>'}</td>
            </tr>`).join('');
            const logRows = data.logs.map((l) => `<tr>
                <td>${formatDateTime(l.thoi_diem)}</td>
                <td>${esc(l.su_kien)}</td>
                <td>${esc(l.doi_tuong || '—')}${l.doi_tuong_id ? ' #' + l.doi_tuong_id : ''}</td>
                <td>${esc(l.ip || '—')}</td>
            </tr>`).join('');
            openModal({
                title: a.ho_ten,
                eyebrow: `Tài khoản ${a.ten_dang_nhap}`,
                wide: true,
                body: `<dl class="ws-facts">
                        <div><dt>Vai trò chính</dt><dd>${esc(labelOf('role_assign', a.vai_tro_chinh))}</dd></div>
                        <div><dt>Trạng thái</dt><dd>${badge(a.trang_thai, 'active')}</dd></div>
                        <div><dt>Email</dt><dd>${esc(a.email || '—')}</dd></div>
                        <div><dt>Điện thoại</dt><dd>${esc(a.so_dien_thoai || '—')}</dd></div>
                        <div><dt>Đăng nhập cuối</dt><dd>${formatDateTime(a.lan_dang_nhap_cuoi)}</dd></div>
                        <div><dt>Ngày tạo</dt><dd>${formatDateTime(a.created_date)}</dd></div>
                    </dl>
                    <h4 class="ws-subtitle">Vai trò bổ sung</h4>
                    ${table([{ label: 'Vai trò' }, { label: '' }], roleRows, { empty: 'Chưa gán vai trò bổ sung.' })}
                    ${availableRoles.length ? `<div class="ws-inline-add"><select id="adm-addrole-select"><option value="">— Chọn vai trò —</option>${availableRoles.map((r) => `<option value="${r.id}">${esc(r.ma)} · ${esc(r.ten)}</option>`).join('')}</select><button class="btn btn-sm btn-outline" type="button" data-addrole>${icon('plus')} Gán vai trò</button></div>` : ''}
                    <h4 class="ws-subtitle">Token API</h4>
                    ${table([{ label: 'Thiết bị' }, { label: 'Hết hạn' }, { label: 'Dùng cuối' }, { label: 'Trạng thái' }], tokenRows, { empty: 'Tài khoản chưa có token.' })}
                    <div class="ws-inline-add"><button class="btn btn-sm btn-danger" type="button" data-revoketokens>Thu hồi toàn bộ token</button></div>
                    <h4 class="ws-subtitle">Nhật ký gần đây</h4>
                    ${table([{ label: 'Thời điểm' }, { label: 'Sự kiện' }, { label: 'Đối tượng' }, { label: 'IP' }], logRows, { empty: 'Chưa có thao tác nào.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button><button class="btn btn-outline" type="button" data-editacc>${icon('edit')} Sửa tài khoản</button>`,
            });
            const wrap = modalState.wrap;
            $('[data-editacc]', wrap).addEventListener('click', () => { closeModal(); openAccountForm(a); });
            $$('[data-delrole]', wrap).forEach((btn) => btn.addEventListener('click', async () => {
                const ok = await confirmAction({ title: 'Gỡ vai trò?', text: 'Tài khoản sẽ mất các quyền đi kèm vai trò này.', okText: 'Gỡ', danger: true });
                if (!ok) return;
                try {
                    await api(`/quan-tri/assignments/${btn.dataset.delrole}`, { method: 'DELETE' });
                    toast('Đã gỡ vai trò.');
                    closeModal();
                    openAccountDetail(id);
                } catch (error) { toast(error.message, 'error'); }
            }));
            $('[data-addrole]', wrap)?.addEventListener('click', () => {
                const roleId = $('#adm-addrole-select', wrap).value;
                if (!roleId) { toast('Chọn vai trò cần gán.', 'error'); return; }
                api(`/quan-tri/accounts/${id}/roles`, { method: 'POST', body: { vai_tro_id: roleId } })
                    .then((res) => { toast(res.message || 'Đã gán vai trò.'); closeModal(); openAccountDetail(id); })
                    .catch((error) => toast(error.message, 'error'));
            });
            $('[data-revoketokens]', wrap)?.addEventListener('click', async () => {
                const ok = await confirmAction({ title: 'Thu hồi toàn bộ token?', text: 'Mọi phiên API của tài khoản sẽ bị đăng xuất.', okText: 'Thu hồi', danger: true });
                if (!ok) return;
                try {
                    const res = await api(`/quan-tri/accounts/${id}/tokens/revoke`, { method: 'POST', body: {} });
                    toast(res.message || 'Đã thu hồi token.');
                    closeModal();
                    openAccountDetail(id);
                } catch (error) { toast(error.message, 'error'); }
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function toggleAccount(id) {
        const ok = await confirmAction({ title: 'Đổi trạng thái tài khoản?', text: 'Khóa tài khoản sẽ thu hồi toàn bộ token đang hoạt động.', okText: 'Xác nhận' });
        if (!ok) return;
        try {
            const res = await api(`/quan-tri/accounts/${id}/toggle`, { method: 'POST', body: {} });
            toast(res.message || 'Đã đổi trạng thái.');
            loadAdmAccounts();
        } catch (error) { toast(error.message, 'error'); }
    }

    async function resetPassword(id) {
        const ok = await confirmAction({ title: 'Đặt lại mật khẩu?', text: 'Hệ thống tạo mật khẩu tạm mới và thu hồi mọi token của tài khoản.', okText: 'Đặt lại' });
        if (!ok) return;
        try {
            const res = await api(`/quan-tri/accounts/${id}/reset-password`, { method: 'POST', body: {} });
            const password = res.data?.mat_khau_tam || '';
            openModal({
                title: 'Mật khẩu tạm',
                eyebrow: 'Chỉ hiển thị một lần',
                body: `<p class="ws-form-intro">Gửi mật khẩu này cho người dùng và yêu cầu đổi ngay sau khi đăng nhập.</p><div class="token-box">${esc(password)}</div>`,
                footer: `<button class="btn btn-primary" type="button" data-close>Đã ghi nhận</button>`,
            });
            loadAdmAccounts();
        } catch (error) { toast(error.message, 'error'); }
    }

    async function deleteAccount(id) {
        const ok = await confirmAction({ title: 'Xóa tài khoản?', text: 'Tài khoản sẽ bị xóa mềm, khóa đăng nhập và thu hồi toàn bộ token.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/quan-tri/accounts/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa tài khoản.');
            loadAdmAccounts();
        } catch (error) { toast(error.message, 'error'); }
    }

    async function loadAdmRoles() {
        const panel = $('#admin-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải vai trò & quyền…</div>';
        try {
            const [rolesData, permsData] = await Promise.all([api('/quan-tri/roles'), api('/quan-tri/permissions')]);
            admState.roles = rolesData.data?.rows || [];
            admState.permissions = permsData.data || { rows: [], groups: {} };
            try { admState.stats = (await api('/quan-tri/stats')).data.stats; } catch (error) { /* optional */ }
            renderAdmRoles();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderAdmRoles() {
        const panel = $('#admin-panel');
        const roleRows = admState.roles.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b></td>
            <td>${esc(r.ten)}<small class="cell-sub">${esc(r.mo_ta || '')}</small></td>
            <td>${r.la_he_thong ? '<span class="badge tone-green">Hệ thống</span>' : '<span class="cell-muted">Tùy chỉnh</span>'}</td>
            <td class="num">${formatNumber(r.so_quyen)}</td>
            <td class="num">${formatNumber(r.so_tai_khoan)}</td>
            <td>${badge(r.trang_thai, 'active')}</td>
            <td class="num">
                <button class="icon-btn" type="button" data-adm="role-permissions" data-id="${r.id}" title="Gán quyền">${icon('check')}</button>
                <button class="icon-btn" type="button" data-adm="edit-role" data-id="${r.id}" title="Sửa">${icon('edit')}</button>
                ${r.la_he_thong ? '' : `<button class="icon-btn danger" type="button" data-adm="delete-role" data-id="${r.id}" title="Xóa">${icon('trash')}</button>`}
            </td>
        </tr>`).join('');
        const permRows = (admState.permissions?.rows || []).map((p) => `<tr>
            <td><b>${esc(p.ma)}</b></td>
            <td>${esc(p.ten)}</td>
            <td>${esc(p.nhom || '—')}</td>
            <td class="num">${formatNumber(p.so_vai_tro)}</td>
            <td class="cell-muted">${esc(p.mo_ta || '')}</td>
            <td class="num"><button class="icon-btn" type="button" data-adm="edit-permission" data-id="${p.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn danger" type="button" data-adm="delete-permission" data-id="${p.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group"><span class="ws-note">${admState.roles.length} vai trò · ${(admState.permissions?.rows || []).length} quyền</span></div>
            <div class="ws-toolbar-actions">${refreshBtn('adm')}<button class="btn btn-sm btn-outline" type="button" data-adm="add-role">${icon('plus')} Thêm vai trò</button></div>
        </div>
        ${adminStatsStrip()}
        ${table([{ label: 'Mã' }, { label: 'Vai trò' }, { label: 'Loại' }, { label: 'Quyền', num: true }, { label: 'Tài khoản', num: true }, { label: 'Trạng thái' }, { label: '' }], roleRows, { empty: 'Chưa có vai trò.' })}
        <div class="ws-section-head"><h4 class="ws-subtitle">Danh mục quyền</h4><button class="btn btn-sm btn-outline" type="button" data-adm="add-permission">${icon('plus')} Thêm quyền</button></div>
        ${table([{ label: 'Mã' }, { label: 'Tên quyền' }, { label: 'Nhóm' }, { label: 'Số vai trò', num: true }, { label: 'Mô tả' }, { label: '' }], permRows, { empty: 'Chưa có quyền.' })}`;
    }

    function openRoleForm(row = null) {
        formModal({
            title: row ? `Sửa vai trò ${row.ma}` : 'Tạo vai trò',
            eyebrow: 'Quản trị · Vai trò',
            submitText: row ? 'Lưu thay đổi' : 'Tạo vai trò',
            intro: row?.la_he_thong ? 'Đây là vai trò hệ thống: không thể đổi mã hoặc xóa.' : 'Mã vai trò chỉ gồm chữ in hoa, số và gạch dưới. Vai trò đang được dùng không thể xóa.',
            fields: [
                { name: 'ma', label: 'Mã vai trò', type: 'text', required: true, value: row?.ma || '' },
                { name: 'ten', label: 'Tên vai trò', type: 'text', required: true, value: row?.ten || '' },
                { name: 'mo_ta', label: 'Mô tả', type: 'textarea', full: true, value: row?.mo_ta || '' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', required: true, value: row?.trang_thai || 'HOAT_DONG', options: { HOAT_DONG: 'Hoạt động', TAM_DUNG: 'Tạm dừng' } },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/quan-tri/roles/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/quan-tri/roles', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu vai trò.');
                loadAdmRoles();
            },
        });
    }

    async function openRolePermissions(id) {
        try {
            const data = (await api(`/quan-tri/roles/${id}`)).data;
            const role = data.role;
            const isAdminRole = role.ma === 'ADMIN';
            const all = [...data.permissions, ...data.available];
            const assignedIds = data.permissions.map((p) => Number(p.id));
            const groups = {};
            all.forEach((p) => {
                const key = p.nhom || 'Khác';
                groups[key] = groups[key] || [];
                groups[key].push(p);
            });
            const body = isAdminRole
                ? `<p class="ws-form-intro">Vai trò ADMIN luôn có toàn quyền và không thể chỉnh sửa ma trận quyền.</p>`
                : `<p class="ws-form-intro">Chọn các quyền cho vai trò <b>${esc(role.ma)}</b>. Lưu sẽ thay thế toàn bộ quyền hiện tại.</p>
                    <div class="form-alert" hidden></div>
                    <div class="perm-grid">${Object.entries(groups).map(([group, items]) => `<div class="perm-group"><h5>${esc(group)}</h5>${items.map((p) => `<label class="perm-item"><input type="checkbox" value="${p.id}" ${assignedIds.includes(Number(p.id)) ? 'checked' : ''} ${isAdminRole ? 'disabled' : ''}><span><b>${esc(p.ma)}</b><small>${esc(p.ten)}</small></span></label>`).join('')}</div>`).join('')}</div>`;
            openModal({
                title: `Ma trận quyền · ${role.ten}`,
                eyebrow: 'Quản trị · Phân quyền',
                wide: true,
                body,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>${isAdminRole ? '' : `<button class="btn btn-primary" type="button" data-save-perm>Lưu quyền</button>`}`,
            });
            const wrap = modalState.wrap;
            $('[data-save-perm]', wrap)?.addEventListener('click', async () => {
                const ids = $$('.perm-item input:checked', wrap).map((input) => Number(input.value));
                const alert = $('.form-alert', wrap);
                try {
                    const res = await api(`/quan-tri/roles/${id}/permissions`, { method: 'POST', body: { permission_ids: ids } });
                    toast(res.message || 'Đã cập nhật quyền.');
                    closeModal();
                    loadAdmRoles();
                } catch (error) {
                    if (alert) { alert.hidden = false; alert.textContent = error.message; }
                    else toast(error.message, 'error');
                }
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function deleteRole(id) {
        const ok = await confirmAction({ title: 'Xóa vai trò?', text: 'Chỉ xóa được vai trò tùy chỉnh và chưa được tài khoản nào sử dụng.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/quan-tri/roles/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa vai trò.');
            loadAdmRoles();
        } catch (error) { toast(error.message, 'error'); }
    }

    function openPermissionForm(row = null) {
        formModal({
            title: row ? `Sửa quyền ${row.ma}` : 'Thêm quyền',
            eyebrow: 'Quản trị · Quyền',
            submitText: row ? 'Lưu thay đổi' : 'Thêm quyền',
            fields: [
                { name: 'ma', label: 'Mã quyền', type: 'text', required: true, value: row?.ma || '', placeholder: 'VD: SAN_XUAT.DUYET' },
                { name: 'ten', label: 'Tên quyền', type: 'text', required: true, value: row?.ten || '' },
                { name: 'nhom', label: 'Nhóm', type: 'text', value: row?.nhom || '', placeholder: 'VD: Sản xuất' },
                { name: 'mo_ta', label: 'Mô tả', type: 'textarea', full: true, value: row?.mo_ta || '' },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/quan-tri/permissions/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/quan-tri/permissions', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu quyền.');
                loadAdmRoles();
            },
        });
    }

    async function deletePermission(id) {
        const ok = await confirmAction({ title: 'Xóa quyền?', text: 'Quyền sẽ bị gỡ khỏi mọi vai trò đang sử dụng.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/quan-tri/permissions/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa quyền.');
            loadAdmRoles();
        } catch (error) { toast(error.message, 'error'); }
    }

    async function loadAdmTokens() {
        const panel = $('#admin-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải token API…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(admState.tokenFilter).forEach(([key, value]) => { if (value) query.set(key, value); });
            const data = await api('/quan-tri/tokens?' + query.toString());
            admState.tokens = data.data?.rows || [];
            await ensureAdmAccounts();
            try { admState.stats = (await api('/quan-tri/stats')).data.stats; } catch (error) { /* optional */ }
            renderAdmTokens();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderAdmTokens() {
        const panel = $('#admin-panel');
        const f = admState.tokenFilter;
        const rows = admState.tokens.map((t) => {
            const active = Number(t.thu_hoi) !== 1 && !Number(t.het_han_roi);
            return `<tr>
                <td><b>${esc(t.ho_ten)}</b><small class="cell-sub">${esc(t.ten_dang_nhap)}</small></td>
                <td>${esc(t.ten_thiet_bi || '—')}</td>
                <td>${formatDateTime(t.het_han)}</td>
                <td>${formatDateTime(t.lan_su_dung_cuoi)}</td>
                <td>${active ? '<span class="badge tone-green">Hoạt động</span>' : Number(t.thu_hoi) === 1 ? '<span class="badge tone-gray">Đã thu hồi</span>' : '<span class="badge tone-amber">Hết hạn</span>'}</td>
                <td>${formatDateTime(t.created_date)}</td>
                <td class="num">${active ? `<button class="icon-btn danger" type="button" data-adm="revoke-token" data-id="${t.id}" title="Thu hồi">${icon('close')}</button>` : ''}</td>
            </tr>`;
        }).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="adm-token-status"><option value="">Mọi token</option><option value="HOAT_DONG" ${f.trang_thai === 'HOAT_DONG' ? 'selected' : ''}>Hoạt động</option><option value="THU_HOI" ${f.trang_thai === 'THU_HOI' ? 'selected' : ''}>Đã thu hồi</option></select>
                <input class="ws-search" id="adm-token-q" type="search" placeholder="Tìm người dùng, thiết bị…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-adm="apply-token-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('adm')}<button class="btn btn-sm btn-outline" type="button" data-adm="issue-token">${icon('plus')} Cấp token</button></div>
        </div>
        ${adminStatsStrip()}
        ${table([{ label: 'Tài khoản' }, { label: 'Thiết bị' }, { label: 'Hết hạn' }, { label: 'Dùng cuối' }, { label: 'Trạng thái' }, { label: 'Ngày tạo' }, { label: '' }], rows, { empty: 'Chưa có token phù hợp.' })}`;
    }

    async function ensureAdmRolesForRolePick() {
        await ensureAdmRoles();
    }

    async function openIssueTokenForm() {
        await ensureAdmAccounts();
        if (!admState.accounts.length) { toast('Chưa có tài khoản để cấp token.', 'error'); return; }
        formModal({
            title: 'Cấp token API',
            eyebrow: 'Quản trị · Token',
            submitText: 'Cấp token',
            intro: 'Token chỉ hiển thị một lần sau khi cấp. Dùng cho tích hợp hoặc thiết bị ngoài trình duyệt.',
            fields: [
                { name: 'tai_khoan_id', label: 'Tài khoản', type: 'select', required: true, options: admAccountOptions() },
                { name: 'ten_thiet_bi', label: 'Tên thiết bị', type: 'text', value: 'Quản trị cấp' },
                { name: 'gio_hieu_luc', label: 'Hiệu lực (giờ)', type: 'number', required: true, step: '1', value: 24 },
            ],
            onSubmit: async (payload) => {
                const res = await api('/quan-tri/tokens', { method: 'POST', body: payload });
                const token = res.data?.token || '';
                const expires = res.data?.expires_at || '';
                openModal({
                    title: 'Token API mới',
                    eyebrow: 'Chỉ hiển thị một lần',
                    body: `<p class="ws-form-intro">Sao chép token ngay. Hết hạn: ${esc(formatDateTime(expires))}.</p><div class="token-box">${esc(token)}</div>`,
                    footer: `<button class="btn btn-primary" type="button" data-close>Đã ghi nhận</button>`,
                });
                loadAdmTokens();
            },
        });
    }

    async function revokeToken(id) {
        const ok = await confirmAction({ title: 'Thu hồi token?', text: 'Thiết bị dùng token này sẽ mất quyền truy cập ngay lập tức.', okText: 'Thu hồi', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/quan-tri/tokens/${id}/revoke`, { method: 'POST', body: {} });
            toast(res.message || 'Đã thu hồi token.');
            loadAdmTokens();
        } catch (error) { toast(error.message, 'error'); }
    }

    async function loadAdmLogs() {
        const panel = $('#admin-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải nhật ký…</div>';
        try {
            if (!admState.logFilters) {
                try { admState.logFilters = (await api('/quan-tri/logs/filters')).data; } catch (error) { admState.logFilters = { events: [], objects: [], users: [] }; }
            }
            const query = new URLSearchParams();
            Object.entries(admState.logFilter).forEach(([key, value]) => { if (value) query.set(key, value); });
            const data = await api('/quan-tri/logs?' + query.toString());
            admState.logs = data.data?.rows || [];
            renderAdmLogs();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderAdmLogs() {
        const panel = $('#admin-panel');
        const f = admState.logFilter;
        const filters = admState.logFilters || { events: [], objects: [], users: [] };
        const rows = admState.logs.map((l) => `<tr>
            <td>${formatDateTime(l.thoi_diem)}</td>
            <td><b>${esc(l.ten_dang_nhap || '—')}</b></td>
            <td>${esc(l.su_kien)}</td>
            <td>${esc(l.doi_tuong || '—')}${l.doi_tuong_id ? ' #' + l.doi_tuong_id : ''}</td>
            <td>${esc(l.ip || '—')}</td>
            <td class="cell-muted">${esc((l.du_lieu || '').slice(0, 120))}</td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="adm-log-event"><option value="">Mọi sự kiện</option>${(filters.events || []).map((e) => `<option value="${esc(e)}" ${e === f.su_kien ? 'selected' : ''}>${esc(e)}</option>`).join('')}</select>
                <select id="adm-log-object"><option value="">Mọi đối tượng</option>${(filters.objects || []).map((o) => `<option value="${esc(o)}" ${o === f.doi_tuong ? 'selected' : ''}>${esc(o)}</option>`).join('')}</select>
                <label class="inline-field">Từ <input type="date" id="adm-log-from" value="${esc(f.date_from)}"></label>
                <label class="inline-field">Đến <input type="date" id="adm-log-to" value="${esc(f.date_to)}"></label>
                <input class="ws-search" id="adm-log-q" type="search" placeholder="Tìm người dùng, sự kiện, dữ liệu…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-adm="apply-log-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('adm')}<span class="ws-note">${admState.logs.length} bản ghi gần nhất</span></div>
        </div>
        ${adminStatsStrip()}
        ${table([{ label: 'Thời điểm' }, { label: 'Người dùng' }, { label: 'Sự kiện' }, { label: 'Đối tượng' }, { label: 'IP' }, { label: 'Dữ liệu' }], rows, { empty: 'Chưa có nhật ký phù hợp.' })}`;
    }

    async function loadAdmConfigs() {
        const panel = $('#admin-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải cấu hình…</div>';
        try {
            const data = await api('/quan-tri/configs');
            admState.configs = data.data?.rows || [];
            try { admState.stats = (await api('/quan-tri/stats')).data.stats; } catch (error) { /* optional */ }
            renderAdmConfigs();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderAdmConfigs() {
        const panel = $('#admin-panel');
        const q = (admState.cfgFilter.q || '').toLowerCase();
        const rows = admState.configs
            .filter((c) => !q || [c.khoa, c.gia_tri, c.mo_ta].some((v) => String(v || '').toLowerCase().includes(q)))
            .map((c) => `<tr>
                <td><b>${esc(c.khoa)}</b></td>
                <td class="cell-muted">${esc(c.gia_tri || '—')}</td>
                <td>${esc(c.mo_ta || '—')}</td>
                <td>${formatDateTime(c.updated_date)}</td>
                <td class="num"><button class="icon-btn" type="button" data-adm="edit-config" data-id="${c.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn danger" type="button" data-adm="delete-config" data-id="${c.id}" title="Xóa">${icon('trash')}</button></td>
            </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="adm-cfg-q" type="search" placeholder="Tìm khóa, giá trị, mô tả…" value="${esc(admState.cfgFilter.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-adm="apply-cfg-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('adm')}<button class="btn btn-sm btn-outline" type="button" data-adm="add-config">${icon('plus')} Thêm cấu hình</button></div>
        </div>
        ${adminStatsStrip()}
        ${table([{ label: 'Khóa' }, { label: 'Giá trị' }, { label: 'Mô tả' }, { label: 'Cập nhật' }, { label: '' }], rows, { empty: 'Chưa có cấu hình phù hợp.' })}`;
    }

    function openConfigForm(row = null) {
        formModal({
            title: row ? `Sửa cấu hình ${row.khoa}` : 'Thêm cấu hình',
            eyebrow: 'Quản trị · Cấu hình',
            submitText: row ? 'Lưu thay đổi' : 'Thêm cấu hình',
            fields: [
                { name: 'khoa', label: 'Khóa', type: 'text', required: true, value: row?.khoa || '', placeholder: 'VD: mrp.so_ngay_an_toan' },
                { name: 'gia_tri', label: 'Giá trị', type: 'textarea', full: true, value: row?.gia_tri || '' },
                { name: 'mo_ta', label: 'Mô tả', type: 'textarea', full: true, value: row?.mo_ta || '' },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/quan-tri/configs/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/quan-tri/configs', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu cấu hình.');
                loadAdmConfigs();
            },
        });
    }

    async function deleteConfig(id) {
        const ok = await confirmAction({ title: 'Xóa cấu hình?', text: 'Tham số này sẽ không còn được hệ thống đọc.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/quan-tri/configs/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa cấu hình.');
            loadAdmConfigs();
        } catch (error) { toast(error.message, 'error'); }
    }

    /* ---------------------------------------------------------------------
       Module 10 · Định giá & báo giá nội bộ
       --------------------------------------------------------------------- */
    const prState = {
        tab: 'quotes', lookups: null, stats: null, quotes: [],
        filter: { q: '', trang_thai: '', khach_hang_id: '', date_from: '', date_to: '' },
    };

    const prCustomerOptions = () => Object.fromEntries((prState.lookups?.customers || []).map((c) => [c.id, `${c.ma} · ${c.ten}`]));
    const prProductOptions = () => Object.fromEntries((prState.lookups?.products || []).map((p) => [p.id, `${p.ma} · ${p.ten}`]));
    const prVersionOptions = () => Object.fromEntries((prState.lookups?.versions || []).map((v) => [v.id, `${v.ma} · ${v.san_pham_ten || v.ten} (${labelOf('version', v.trang_thai)})`]));
    const prUserOptions = () => Object.fromEntries((prState.lookups?.users || []).map((u) => [u.id, `${u.ho_ten} · ${u.ten_dang_nhap}`]));

    function initPricing() {
        $('#pricing-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            prState.tab = tab.dataset.tab;
            $$('#pricing-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadPricingPanel();
        });

        $('#pricing-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-pr]');
            if (!action) return;
            const name = action.dataset.pr;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadPricingPanel();
            if (name === 'add-quote') openQuoteForm();
            if (name === 'edit-quote') openQuoteForm(id);
            if (name === 'quote-detail') openQuoteDetail(id);
            if (name === 'delete-quote') deleteQuote(id);
            if (name === 'apply-filter') {
                prState.filter = {
                    q: $('#pr-q')?.value.trim() || '',
                    trang_thai: $('#pr-status')?.value || '',
                    khach_hang_id: $('#pr-customer')?.value || '',
                    date_from: $('#pr-from')?.value || '',
                    date_to: $('#pr-to')?.value || '',
                };
                loadPricingQuotes();
            }
        });

        loadPricingLookups().finally(() => loadPricingPanel());
    }

    async function loadPricingLookups() {
        try {
            const data = await api('/dinh-gia/lookups');
            prState.lookups = data.data || { customers: [], products: [], versions: [], users: [], quotes: [] };
        } catch (error) {
            prState.lookups = { customers: [], products: [], versions: [], users: [], quotes: [] };
        }
    }

    function loadPricingPanel() {
        return loadPricingQuotes();
    }

    function pricingStatsStrip() {
        const s = prState.stats || {};
        return `<div class="ws-stat-strip">
            ${statTile('Báo giá', String(s.tong ?? 0), `${s.trong_thang ?? 0} hồ sơ trong tháng`)}
            ${statTile('Chờ duyệt', String(s.cho_duyet ?? 0), formatMoney(s.gia_tri_cho_duyet))}
            ${statTile('Giá trị đã duyệt', formatMoney(s.gia_tri_da_duyet), `${s.da_duyet ?? 0} báo giá`)}
            ${statTile('Biên lợi nhuận TB', `${formatNumber(s.bien_loi_nhuan_tb, 1)}%`, `${s.sap_den_han ?? 0} hồ sơ sắp đến hạn`)}
        </div>`;
    }

    async function loadPricingQuotes() {
        const panel = $('#pricing-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải báo giá…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(prState.filter).forEach(([key, value]) => { if (value) query.set(key, value); });
            if (prState.tab === 'pending') query.set('pending', '1');
            const data = await api('/dinh-gia/quotes?' + query.toString());
            prState.quotes = data.data?.rows || [];
            try { prState.stats = (await api('/dinh-gia/stats')).data; } catch (error) { /* optional */ }
            renderPricing();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderPricing() {
        const panel = $('#pricing-panel');
        const f = prState.filter;
        const rows = prState.quotes.map((r) => {
            const editable = ['NHAP', 'TINH_DU_TOAN', 'TRA_SUA'].includes(r.trang_thai);
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.pham_vi || '')}</small></td>
                <td>${esc(r.khach_hang_ten || '—')}<small class="cell-sub">${esc(r.san_pham_ten || r.san_pham_ma || '')}</small></td>
                <td>${r.phien_ban_so ? 'v' + esc(r.phien_ban_so) : '—'}<small class="cell-sub">${esc(r.phien_ban_ma || '')}</small></td>
                <td class="num">${formatNumber(r.so_luong, 2)}</td>
                <td class="num">${formatMoney(r.gia_von_du_kien)}</td>
                <td class="num">${formatMoney(r.gia_thong_nhat)}</td>
                <td class="num">${formatMoney(r.gia_chot)}</td>
                <td class="num">${formatNumber(r.bien_loi_nhuan_pct, 1)}%</td>
                <td>${badge(r.trang_thai, 'quote_state')}</td>
                <td>${formatDate(r.ngay_can)}</td>
                <td class="num">
                    <button class="icon-btn" type="button" data-pr="quote-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>
                    ${editable ? `<button class="icon-btn" type="button" data-pr="edit-quote" data-id="${r.id}" title="Sửa">${icon('edit')}</button>` : ''}
                    ${r.trang_thai === 'CHO_DUYET' ? `<button class="icon-btn" type="button" data-pr="quote-detail" data-id="${r.id}" title="Duyệt">${icon('check')}</button>` : ''}
                    ${r.trang_thai === 'DA_DUYET' ? `<button class="icon-btn" type="button" data-pr="quote-detail" data-id="${r.id}" title="Tạo phiên bản mới">${icon('arrows')}</button>` : ''}
                    ${['NHAP', 'TU_CHOI'].includes(r.trang_thai) ? `<button class="icon-btn danger" type="button" data-pr="delete-quote" data-id="${r.id}" title="Xóa">${icon('trash')}</button>` : ''}
                </td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="pr-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('quote_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="pr-customer"><option value="">Mọi khách hàng</option>${Object.entries(prCustomerOptions()).map(([v, l]) => `<option value="${v}" ${String(v) === String(f.khach_hang_id) ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <label class="inline-field">Từ <input type="date" id="pr-from" value="${esc(f.date_from)}"></label>
                <label class="inline-field">Đến <input type="date" id="pr-to" value="${esc(f.date_to)}"></label>
                <input class="ws-search" id="pr-q" type="search" placeholder="Tìm mã, khách hàng, phạm vi…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-pr="apply-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('pr')}<button class="btn btn-sm btn-outline" type="button" data-pr="add-quote">${icon('plus')} Tạo báo giá</button></div>
        </div>
        ${prState.tab === 'pending' ? '<p class="ws-note">Chỉ hiển thị hồ sơ đang chờ duyệt hoặc bị trả sửa.</p>' : ''}
        ${pricingStatsStrip()}
        ${table([{ label: 'Mã' }, { label: 'Khách hàng' }, { label: 'Phiên bản' }, { label: 'SL', num: true }, { label: 'Giá vốn', num: true }, { label: 'Giá thống nhất', num: true }, { label: 'Giá chốt', num: true }, { label: 'Biên LN', num: true }, { label: 'Trạng thái' }, { label: 'Ngày cần' }, { label: '' }], rows, { empty: 'Chưa có báo giá phù hợp.' })}`;
    }

    function openQuoteForm(id = null) {
        const row = id ? prState.quotes.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? `Sửa báo giá ${row.ma}` : 'Tạo báo giá nội bộ',
            eyebrow: 'Định giá · Báo giá',
            submitText: row ? 'Lưu thay đổi' : 'Tạo báo giá',
            intro: 'Giá hiệu lực phải gắn sản phẩm/phạm vi, số lượng, phiên bản kỹ thuật và đơn vị tiền. Sau khi duyệt, mọi thay đổi phải tạo phiên bản mới.',
            wide: true,
            fields: [
                { name: 'khach_hang_id', label: 'Khách hàng', type: 'select', value: row?.khach_hang_id || '', options: { '': 'Không gắn khách', ...prCustomerOptions() } },
                { name: 'san_pham_id', label: 'Sản phẩm', type: 'select', value: row?.san_pham_id || '', options: { '': 'Chọn sau theo phiên bản', ...prProductOptions() } },
                { name: 'phien_ban_id', label: 'Phiên bản kỹ thuật', type: 'select', value: row?.phien_ban_id || '', options: { '': 'Chưa gắn phiên bản', ...prVersionOptions() } },
                { name: 'so_luong', label: 'Số lượng', type: 'number', required: true, step: '0.001', value: row?.so_luong || '' },
                { name: 'don_vi_tien', label: 'Đơn vị tiền', type: 'select', required: true, value: row?.don_vi_tien || 'VND', options: { VND: 'VND', USD: 'USD' } },
                { name: 'ngay_can', label: 'Ngày cần', type: 'date', value: row?.ngay_can || '' },
                { name: 'pham_vi', label: 'Phạm vi công việc', type: 'text', full: true, value: row?.pham_vi || '', placeholder: 'VD: 01 bộ tủ áo 4 cánh, gỗ sồi, sơn mờ…' },
                { name: 'nguoi_phu_trach_id', label: 'Người phụ trách', type: 'select', value: row?.nguoi_phu_trach_id || '', options: { '': 'Tự gán theo tài khoản', ...prUserOptions() } },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/dinh-gia/quotes/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/dinh-gia/quotes', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu báo giá.');
                loadPricingQuotes();
            },
        });
    }

    async function openQuoteDetail(id) {
        try {
            const data = (await api(`/dinh-gia/quotes/${id}`)).data;
            const q = data.quote;
            const lineRows = data.lines.map((l) => `<tr>
                <td>${esc(labelOf('cost_line_type', l.loai_chi_phi))}</td>
                <td>${esc(l.mo_ta || '—')}<small class="cell-sub">${esc(l.nguon_du_lieu || '')}</small></td>
                <td class="num">${formatNumber(l.dinh_muc, 3)}</td>
                <td class="num">${formatNumber(l.so_luong, 3)}</td>
                <td class="num">${formatMoney(l.don_gia)}</td>
                <td class="num">${formatMoney(l.thanh_tien)}</td>
                <td>${Number(l.la_tam_tinh) ? '<span class="badge tone-amber">Tạm tính</span>' : '<span class="badge tone-green">Chính thức</span>'}</td>
                <td class="num">${data.editable ? `<button class="icon-btn danger" type="button" data-del-line="${l.id}" title="Xóa">${icon('trash')}</button>` : ''}</td>
            </tr>`).join('');
            const offerRows = data.offers.map((o) => `<tr>
                <td class="num">${formatNumber(o.vong)}</td>
                <td>${badge(o.ben_de_xuat, 'offer_side')}</td>
                <td class="num">${formatMoney(o.gia)}</td>
                <td>${esc(o.dieu_kien || '—')}</td>
                <td>${esc(o.ly_do || '—')}</td>
                <td>${esc(o.nguoi_de_xuat_ten || '—')}</td>
                <td>${formatDateTime(o.thoi_diem)}</td>
            </tr>`).join('');
            const approvalRows = data.approvals.map((a) => `<tr>
                <td>${badge(a.quyet_dinh, 'approval_decision')}</td>
                <td class="num">${formatMoney(a.gia_duyet)}</td>
                <td>${esc(a.nguoi_duyet_ten || '—')}</td>
                <td>${formatDateTime(a.thoi_diem)}</td>
                <td class="cell-muted">${esc(a.y_kien || '')}</td>
            </tr>`).join('');

            const footer = ['<button class="btn btn-ghost" type="button" data-close>Đóng</button>'];
            if (data.editable) {
                footer.push(`<button class="btn btn-outline" type="button" data-pr-action="edit">${icon('edit')} Sửa</button>`);
                footer.push(`<button class="btn btn-outline" type="button" data-pr-action="line">${icon('plus')} Thêm dòng</button>`);
                if (data.lines.length) footer.push(`<button class="btn btn-outline" type="button" data-pr-action="calculate">${icon('arrows')} Tính dự toán</button>`);
            }
            if (['TINH_DU_TOAN', 'XUONG_DE_XUAT', 'THUONG_LUONG', 'TRA_SUA'].includes(q.trang_thai)) {
                footer.push(`<button class="btn btn-outline" type="button" data-pr-action="offer">${icon('tag')} Đề xuất giá</button>`);
                if (data.co_xuong && data.co_vp) footer.push(`<button class="btn btn-primary" type="button" data-pr-action="agree">${icon('check')} Thống nhất giá</button>`);
            }
            if (data.can_submit) footer.push(`<button class="btn btn-primary" type="button" data-pr-action="submit">${icon('clipboard')} Trình duyệt</button>`);
            if (data.can_approve) {
                footer.push(`<button class="btn btn-outline" type="button" data-pr-action="return">${icon('clock')} Trả sửa</button>`);
                footer.push(`<button class="btn btn-outline" type="button" data-pr-action="reject">${icon('close')} Từ chối</button>`);
                footer.push(`<button class="btn btn-primary" type="button" data-pr-action="approve">${icon('check')} Duyệt giá</button>`);
            }
            if (q.trang_thai === 'DA_DUYET') footer.push(`<button class="btn btn-primary" type="button" data-pr-action="revise">${icon('arrows')} Tạo phiên bản mới</button>`);
            if (!['DA_DUYET', 'TU_CHOI'].includes(q.trang_thai) && !data.can_approve) footer.push(`<button class="btn btn-ghost" type="button" data-pr-action="reject">${icon('close')} Từ chối</button>`);

            openModal({
                title: `Báo giá ${q.ma}`,
                eyebrow: `Định giá nội bộ · Phiên bản ${q.phien_ban_so || 1}`,
                wide: true,
                body: `<div class="ws-stat-strip">
                        ${statTile('Giá vốn dự kiến', formatMoney(data.tong_chi_phi), `${data.lines.length} dòng dự toán`)}
                        ${statTile('Giá thống nhất', formatMoney(q.gia_thong_nhat), `Biên ${formatNumber(data.bien_loi_nhuan, 1)}%`)}
                        ${statTile('Giá chốt', formatMoney(q.gia_chot), q.gia_chot ? 'Đã khóa snapshot' : 'Chưa duyệt')}
                        ${statTile('Chênh lệch', formatMoney(data.chenh_lech), data.gia_xuong || data.gia_vp ? `Xưởng ${formatMoney(data.gia_xuong)} · VP ${formatMoney(data.gia_vp)}` : 'Chưa có đề xuất')}
                    </div>
                    <dl class="ws-facts">
                        <div><dt>Khách hàng</dt><dd>${esc(q.khach_hang_ten || '—')}</dd></div>
                        <div><dt>Sản phẩm</dt><dd>${esc(q.san_pham_ten || q.pham_vi || '—')}</dd></div>
                        <div><dt>Phiên bản kỹ thuật</dt><dd>${esc(q.phien_ban_ma || '—')} ${q.phien_ban_trang_thai ? badge(q.phien_ban_trang_thai, 'version') : ''}</dd></div>
                        <div><dt>Số lượng / đơn vị tiền</dt><dd>${formatNumber(q.so_luong, 3)} · ${esc(q.don_vi_tien || 'VND')}</dd></div>
                        <div><dt>Phạm vi</dt><dd>${esc(q.pham_vi || '—')}</dd></div>
                        <div><dt>Ngày cần / phụ trách</dt><dd>${formatDate(q.ngay_can)} · ${esc(q.nguoi_phu_trach_ten || '—')}</dd></div>
                        <div><dt>Trạng thái</dt><dd>${badge(q.trang_thai, 'quote_state')}</dd></div>
                        <div><dt>Snapshot</dt><dd>${q.khoa_snapshot ? (data.snapshot_valid ? '<span class="badge tone-green">Hợp lệ</span>' : '<span class="badge tone-red">Sai lệch</span>') : '—'}</dd></div>
                        <div><dt>Lý do trả sửa / từ chối</dt><dd>${esc(q.ly_do_tra_sua || q.ly_do_tu_choi || '—')}</dd></div>
                    </dl>
                    <h4 class="ws-subtitle">Dòng dự toán</h4>
                    ${table([{ label: 'Loại' }, { label: 'Mô tả' }, { label: 'Định mức', num: true }, { label: 'SL', num: true }, { label: 'Đơn giá', num: true }, { label: 'Thành tiền', num: true }, { label: 'Nguồn' }, { label: '' }], lineRows, { empty: 'Chưa có dòng dự toán.' })}
                    <h4 class="ws-subtitle">Đề xuất & thương lượng</h4>
                    ${table([{ label: 'Vòng', num: true }, { label: 'Bên' }, { label: 'Giá', num: true }, { label: 'Điều kiện' }, { label: 'Lý do' }, { label: 'Người đề xuất' }, { label: 'Thời điểm' }], offerRows, { empty: 'Chưa có đề xuất giá.' })}
                    <h4 class="ws-subtitle">Lịch sử phê duyệt</h4>
                    ${table([{ label: 'Quyết định' }, { label: 'Giá duyệt', num: true }, { label: 'Người duyệt' }, { label: 'Thời điểm' }, { label: 'Ý kiến' }], approvalRows, { empty: 'Chưa có quyết định phê duyệt.' })}`,
                footer: footer.join(''),
            });

            const wrap = modalState.wrap;
            $$('[data-pr-action]', wrap).forEach((btn) => btn.addEventListener('click', () => {
                const act = btn.dataset.prAction;
                if (act === 'edit') { closeModal(); openQuoteForm(id); }
                if (act === 'line') openQuoteLineForm(id, q);
                if (act === 'calculate') calculateQuote(id);
                if (act === 'offer') openQuoteOfferForm(id, data);
                if (act === 'agree') openQuoteAgreeForm(id, data);
                if (act === 'submit') submitQuote(id);
                if (act === 'approve') openQuoteApproveForm(data);
                if (act === 'return') returnQuote(id);
                if (act === 'reject') rejectQuote(id);
                if (act === 'revise') reviseQuote(id);
            }));
            $$('[data-del-line]', wrap).forEach((btn) => btn.addEventListener('click', async () => {
                const ok = await confirmAction({ title: 'Xóa dòng dự toán?', text: 'Dòng này sẽ được gỡ khỏi báo giá.', okText: 'Xóa', danger: true });
                if (!ok) return;
                try {
                    await api(`/dinh-gia/lines/${btn.dataset.delLine}`, { method: 'DELETE' });
                    toast('Đã xóa dòng dự toán.');
                    await loadPricingQuotes();
                    openQuoteDetail(id);
                } catch (error) { toast(error.message, 'error'); }
            }));
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openQuoteLineForm(quoteId, quote) {
        formModal({
            title: 'Thêm dòng dự toán',
            eyebrow: `Báo giá ${quote?.ma || ''}`,
            submitText: 'Thêm dòng',
            intro: 'Thành tiền = định mức × số lượng × đơn giá. Dòng tạm tính không được tính vào giá vốn hệ thống nhưng vẫn vào giá vốn dự kiến.',
            fields: [
                { name: 'loai_chi_phi', label: 'Loại chi phí', type: 'select', required: true, value: 'NVL', options: optionRows('cost_line_type') },
                { name: 'mo_ta', label: 'Mô tả', type: 'text', full: true, placeholder: 'VD: Gỗ sồi 18mm, sơn PU…' },
                { name: 'dinh_muc', label: 'Định mức', type: 'number', step: '0.001', value: 1 },
                { name: 'so_luong', label: 'Số lượng', type: 'number', step: '0.001', value: quote?.so_luong || 1 },
                { name: 'don_gia', label: 'Đơn giá', type: 'number', required: true, step: '1' },
                { name: 'nguon_du_lieu', label: 'Nguồn dữ liệu', type: 'text', value: 'BOM / báo giá NCC' },
                { name: 'la_tam_tinh', label: 'Là tạm tính', type: 'checkbox', value: 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/dinh-gia/quotes/${quoteId}/lines`, { method: 'POST', body: payload });
                toast(res.message || 'Đã thêm dòng dự toán.');
                loadPricingQuotes();
                openQuoteDetail(quoteId);
            },
        });
    }

    async function calculateQuote(id) {
        try {
            const res = await api(`/dinh-gia/quotes/${id}/calculate`, { method: 'POST', body: {} });
            toast(res.message || 'Đã tính dự toán.');
            await loadPricingQuotes();
            openQuoteDetail(id);
        } catch (error) { toast(error.message, 'error'); }
    }

    function openQuoteOfferForm(id, detail) {
        formModal({
            title: 'Ghi nhận đề xuất giá',
            eyebrow: `Báo giá ${detail?.quote?.ma || ''}`,
            submitText: 'Ghi đề xuất',
            intro: 'Cần có cả đề xuất của xưởng và văn phòng trước khi thống nhất giá. Giá hệ thống chỉ là tham chiếu, không nhập tay.',
            fields: [
                { name: 'ben_de_xuat', label: 'Bên đề xuất', type: 'select', required: true, value: 'XUONG', options: { XUONG: 'Xưởng', VP: 'Văn phòng' } },
                { name: 'gia', label: 'Giá đề xuất', type: 'number', required: true, step: '1' },
                { name: 'chi_phi_vp', label: 'Chi phí văn phòng (nếu VP đề xuất)', type: 'number', step: '1', value: detail?.quote?.chi_phi_vp || 0 },
                { name: 'dieu_kien', label: 'Điều kiện', type: 'text', full: true, placeholder: 'Thời gian giao, điều kiện thanh toán…' },
                { name: 'ly_do', label: 'Lý do / căn cứ', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/dinh-gia/quotes/${id}/offers`, { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi đề xuất giá.');
                loadPricingQuotes();
                openQuoteDetail(id);
            },
        });
    }

    function openQuoteAgreeForm(id, detail) {
        const q = detail.quote;
        formModal({
            title: `Thống nhất giá ${q.ma}`,
            eyebrow: 'Định giá · Thương lượng',
            submitText: 'Chốt giá thống nhất',
            intro: `Xưởng đề xuất ${formatMoney(detail.gia_xuong)} · Văn phòng đề xuất ${formatMoney(detail.gia_vp)}. Giá thống nhất sẽ được trình Giám đốc duyệt.`,
            fields: [
                { name: 'gia_thong_nhat', label: 'Giá thống nhất', type: 'number', required: true, step: '1', value: detail.gia_vp || detail.gia_xuong || '' },
                { name: 'dieu_kien', label: 'Điều kiện giao', type: 'text', full: true, value: q.pham_vi || '' },
                { name: 'ly_do', label: 'Ghi chú thương lượng', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/dinh-gia/quotes/${id}/agree`, { method: 'POST', body: payload });
                toast(res.message || 'Đã thống nhất giá.');
                loadPricingQuotes();
                openQuoteDetail(id);
            },
        });
    }

    async function submitQuote(id) {
        const ok = await confirmAction({
            title: 'Trình duyệt giá?',
            text: 'Hồ sơ phải đã thống nhất giá, có đề xuất của xưởng và văn phòng, gắn phiên bản kỹ thuật và phạm vi công việc.',
            okText: 'Trình duyệt',
        });
        if (!ok) return;
        try {
            const res = await api(`/dinh-gia/quotes/${id}/submit`, { method: 'POST', body: {} });
            toast(res.message || 'Đã trình duyệt.');
            await loadPricingQuotes();
            openQuoteDetail(id);
        } catch (error) { toast(error.message, 'error'); }
    }

    function openQuoteApproveForm(detail) {
        const q = detail.quote;
        formModal({
            title: `Duyệt giá ${q.ma}`,
            eyebrow: 'Giám đốc · Phê duyệt cuối',
            submitText: 'Duyệt và khóa giá',
            intro: `Giá thống nhất ${formatMoney(q.gia_thong_nhat)} · Giá vốn dự kiến ${formatMoney(detail.tong_chi_phi)}. Nếu giá duyệt thấp hơn giá vốn, bắt buộc ghi lý do ngoại lệ.`,
            fields: [
                { name: 'gia_duyet', label: 'Giá duyệt', type: 'number', required: true, step: '1', value: q.gia_thong_nhat || 0 },
                { name: 'ly_do_ngoai_le', label: 'Lý do ngoại lệ', type: 'textarea', full: true, placeholder: 'Bắt buộc nếu giá duyệt thấp hơn giá vốn.' },
                { name: 'y_kien', label: 'Ý kiến phê duyệt', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/dinh-gia/quotes/${q.id}/approve`, { method: 'POST', body: payload });
                toast(res.message || 'Đã duyệt giá.');
                loadPricingQuotes();
                openQuoteDetail(q.id);
            },
        });
    }

    function returnQuote(id) {
        formModal({
            title: 'Trả sửa báo giá',
            eyebrow: 'Định giá · Trả sửa',
            submitText: 'Trả sửa',
            fields: [{ name: 'ly_do', label: 'Lý do trả sửa', type: 'textarea', required: true, full: true }],
            onSubmit: async (payload) => {
                const res = await api(`/dinh-gia/quotes/${id}/return`, { method: 'POST', body: payload });
                toast(res.message || 'Đã trả sửa.');
                loadPricingQuotes();
                openQuoteDetail(id);
            },
        });
    }

    function rejectQuote(id) {
        formModal({
            title: 'Từ chối báo giá',
            eyebrow: 'Định giá · Từ chối',
            submitText: 'Từ chối',
            fields: [{ name: 'ly_do', label: 'Lý do từ chối', type: 'textarea', required: true, full: true }],
            onSubmit: async (payload) => {
                const res = await api(`/dinh-gia/quotes/${id}/reject`, { method: 'POST', body: payload });
                toast(res.message || 'Đã từ chối.');
                loadPricingQuotes();
                openQuoteDetail(id);
            },
        });
    }

    async function reviseQuote(id) {
        const ok = await confirmAction({
            title: 'Tạo phiên bản giá mới?',
            text: 'Báo giá đã duyệt là bất biến. Hệ thống sẽ sao chép dòng dự toán sang một phiên bản nháp mới để trình duyệt lại.',
            okText: 'Tạo phiên bản',
        });
        if (!ok) return;
        try {
            const res = await api(`/dinh-gia/quotes/${id}/revise`, { method: 'POST', body: {} });
            toast(res.message || 'Đã tạo phiên bản mới.');
            await loadPricingQuotes();
            openQuoteDetail(res.data?.quote?.id);
        } catch (error) { toast(error.message, 'error'); }
    }

    async function deleteQuote(id) {
        const ok = await confirmAction({ title: 'Xóa báo giá nháp?', text: 'Chỉ báo giá nháp hoặc bị từ chối mới được xóa.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const res = await api(`/dinh-gia/quotes/${id}`, { method: 'DELETE' });
            toast(res.message || 'Đã xóa báo giá.');
            loadPricingQuotes();
        } catch (error) { toast(error.message, 'error'); }
    }

    /* ---------------------------------------------------------------------
       Module 11 · Bảo hành, làm lại & phục chế
       --------------------------------------------------------------------- */
    const wrState = {
        tab: 'cases', lookups: null, stats: null, cases: [], reworks: [],
        caseFilter: { q: '', loai: '', trang_thai: '', khach_hang_id: '' },
        reworkFilter: { q: '', trang_thai: '', ket_qua: '' },
    };

    const wrCustomerOptions = () => Object.fromEntries((wrState.lookups?.customers || []).map((c) => [c.id, `${c.ma} · ${c.ten}`]));
    const wrWorkOptions = () => Object.fromEntries((wrState.lookups?.work_orders || []).map((w) => [w.id, `${w.ma} · ${w.muc_dich || ''}`]));
    const wrProductOptions = () => Object.fromEntries((wrState.lookups?.products || []).map((p) => [p.id, `${p.ma} · ${p.ten}`]));
    const wrUserOptions = () => Object.fromEntries((wrState.lookups?.users || []).map((u) => [u.id, `${u.ho_ten} · ${u.ten_dang_nhap}`]));
    const wrCaseOptions = () => Object.fromEntries((wrState.lookups?.cases || []).map((c) => [c.id, `${c.ma} · ${c.tieu_de}`]));

    function initWarranty() {
        $('#warranty-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            wrState.tab = tab.dataset.tab;
            $$('#warranty-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadWarrantyPanel();
        });

        $('#warranty-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-wr]');
            if (!action) return;
            const name = action.dataset.wr;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadWarrantyPanel();
            if (name === 'add-case') openCaseForm();
            if (name === 'edit-case') openCaseForm(id);
            if (name === 'case-detail') openCaseDetail(id);
            if (name === 'apply-case-filter') {
                wrState.caseFilter = {
                    q: $('#wr-q')?.value.trim() || '',
                    loai: $('#wr-type')?.value || '',
                    trang_thai: $('#wr-status')?.value || '',
                    khach_hang_id: $('#wr-customer')?.value || '',
                };
                loadWrCases();
            }
            if (name === 'apply-rework-filter') {
                wrState.reworkFilter = {
                    q: $('#wr-rw-q')?.value.trim() || '',
                    trang_thai: $('#wr-rw-status')?.value || '',
                    ket_qua: $('#wr-rw-result')?.value || '',
                };
                loadWrReworks();
            }
            if (name === 'edit-rework') openReworkUpdateForm(wrState.reworks.find((r) => Number(r.id) === id));
            if (name === 'rework-case') openCaseDetail(action.dataset.caseId ? Number(action.dataset.caseId) : 0);
        });

        loadWarrantyLookups().finally(() => loadWarrantyPanel());
    }

    async function loadWarrantyLookups() {
        try {
            const data = await api('/bao-hanh/lookups');
            wrState.lookups = data.data || { customers: [], work_orders: [], products: [], users: [], cases: [], reworks: [] };
        } catch (error) {
            wrState.lookups = { customers: [], work_orders: [], products: [], users: [], cases: [], reworks: [] };
        }
    }

    function loadWarrantyPanel() {
        if (wrState.tab === 'reworks') return loadWrReworks();
        return loadWrCases();
    }

    function warrantyStatsStrip() {
        const s = wrState.stats || {};
        return `<div class="ws-stat-strip">
            ${statTile('Hồ sơ đang mở', String(s.dang_mo ?? 0), `${s.qua_han ?? 0} quá hạn xử lý`)}
            ${statTile('Chờ duyệt', String(s.cho_duyet ?? 0), `${s.dang_thuc_hien ?? 0} đang thực hiện`)}
            ${statTile('Chi phí thực tế', formatMoney(s.chi_phi_thuc_te), `${formatMoney(s.chi_phi_uoc_tinh)} ước tính`)}
            ${statTile('Lệnh làm lại', String(s.lenh_lam_lai ?? 0), `${s.lenh_dang_lam ?? 0} chưa xong · ${formatMoney(s.chi_phi_lam_lai)}`)}
        </div>`;
    }

    async function loadWrCases() {
        const panel = $('#warranty-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải hồ sơ phát sinh…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(wrState.caseFilter).forEach(([key, value]) => { if (value) query.set(key, value); });
            const data = await api('/bao-hanh/cases?' + query.toString());
            wrState.cases = data.data?.rows || [];
            try { wrState.stats = (await api('/bao-hanh/stats')).data; } catch (error) { /* optional */ }
            renderWrCases();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderWrCases() {
        const panel = $('#warranty-panel');
        const f = wrState.caseFilter;
        const rows = wrState.cases.map((r) => {
            const editable = ['MOI', 'DANG_DANH_GIA'].includes(r.trang_thai);
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.tieu_de || '')}</small></td>
                <td>${badge(r.loai, 'case_type')}</td>
                <td>${esc(r.lenh_ma || '—')}<small class="cell-sub">${esc(r.khach_hang_ten || r.lenh_muc_dich || '')}</small></td>
                <td class="num">${formatNumber(r.so_nguyen_nhan_xac_dinh)} / ${formatNumber(r.so_nguyen_nhan)}</td>
                <td class="num">${formatNumber(r.tong_ty_le, 1)}%<small class="cell-sub">${formatMoney(r.tong_tien_trach_nhiem)}</small></td>
                <td class="num">${formatMoney(r.chi_phi_thuc_te || r.chi_phi_lam_lai)}</td>
                <td>${formatDate(r.ngay_tiep_nhan)}</td>
                <td>${formatDate(r.han_xu_ly)}</td>
                <td>${badge(r.trang_thai, 'case_state')}</td>
                <td class="num">
                    <button class="icon-btn" type="button" data-wr="case-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>
                    ${editable ? `<button class="icon-btn" type="button" data-wr="edit-case" data-id="${r.id}" title="Sửa">${icon('edit')}</button>` : ''}
                    ${['MOI', 'DANG_DANH_GIA', 'CHO_DUYET', 'DA_DUYET', 'DANG_THUC_HIEN', 'CHO_NGHIEM_THU', 'HOAN_THANH'].includes(r.trang_thai) ? `<button class="icon-btn" type="button" data-wr="case-detail" data-id="${r.id}" title="Xử lý">${icon('wrench')}</button>` : ''}
                </td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="wr-type"><option value="">Mọi loại</option>${Object.entries(optionRows('case_type')).map(([v, l]) => `<option value="${v}" ${v === f.loai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="wr-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('case_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="wr-customer"><option value="">Mọi khách hàng</option>${Object.entries(wrCustomerOptions()).map(([v, l]) => `<option value="${v}" ${String(v) === String(f.khach_hang_id) ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <input class="ws-search" id="wr-q" type="search" placeholder="Tìm mã, tiêu đề, khách, lệnh…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-wr="apply-case-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('wr')}<button class="btn btn-sm btn-outline" type="button" data-wr="add-case">${icon('plus')} Tiếp nhận hồ sơ</button></div>
        </div>
        ${warrantyStatsStrip()}
        ${table([{ label: 'Hồ sơ' }, { label: 'Loại' }, { label: 'Lệnh / khách' }, { label: 'Nguyên nhân xác định', num: true }, { label: 'Trách nhiệm', num: true }, { label: 'Chi phí thực tế', num: true }, { label: 'Tiếp nhận' }, { label: 'Hạn xử lý' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có hồ sơ phát sinh phù hợp.' })}`;
    }

    function openCaseForm(id = null) {
        const row = id ? wrState.cases.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? `Sửa hồ sơ ${row.ma}` : 'Tiếp nhận hồ sơ phát sinh',
            eyebrow: 'Bảo hành · Tiếp nhận',
            submitText: row ? 'Lưu thay đổi' : 'Tiếp nhận',
            intro: 'Phục chế có thu phí bắt buộc nhập giá thu. Hồ sơ chưa xác định nguyên nhân vẫn được ghi việc và chi phí thực tế, nhưng chưa phân bổ bên chịu.',
            wide: true,
            fields: [
                { name: 'loai', label: 'Loại phát sinh', type: 'select', required: true, value: row?.loai || 'BAO_HANH', options: optionRows('case_type') },
                { name: 'lenh_id', label: 'Lệnh gốc', type: 'select', value: row?.lenh_id || '', options: { '': 'Không gắn lệnh', ...wrWorkOptions() } },
                { name: 'khach_hang_id', label: 'Khách hàng', type: 'select', value: row?.khach_hang_id || '', options: { '': 'Không gắn khách', ...wrCustomerOptions() } },
                { name: 'san_pham_id', label: 'Sản phẩm', type: 'select', value: row?.san_pham_id || '', options: { '': 'Không gắn sản phẩm', ...wrProductOptions() } },
                { name: 'tieu_de', label: 'Tiêu đề', type: 'text', required: true, full: true, value: row?.tieu_de || '' },
                { name: 'mo_ta', label: 'Mô tả phát sinh', type: 'textarea', full: true, value: row?.mo_ta || '' },
                { name: 'hien_trang', label: 'Hiện trạng', type: 'textarea', full: true, value: row?.hien_trang || '' },
                { name: 'bang_chung', label: 'Bằng chứng / ảnh', type: 'text', full: true, value: row?.bang_chung || '' },
                { name: 'ben_yeu_cau', label: 'Bên yêu cầu', type: 'text', value: row?.ben_yeu_cau || '' },
                { name: 'ngay_tiep_nhan', label: 'Ngày tiếp nhận', type: 'date', required: true, value: row?.ngay_tiep_nhan || todayStr() },
                { name: 'han_xu_ly', label: 'Hạn xử lý', type: 'date', value: row?.han_xu_ly || '' },
                { name: 'chi_phi_uoc_tinh', label: 'Chi phí ước tính', type: 'number', step: '1', value: row?.chi_phi_uoc_tinh || 0 },
                { name: 'is_thu_phi', label: 'Có thu phí', type: 'checkbox', value: row?.is_thu_phi || 0 },
                { name: 'gia_thu', label: 'Giá thu', type: 'number', step: '1', value: row?.gia_thu || 0 },
                { name: 'nguoi_phu_trach_id', label: 'Người phụ trách', type: 'select', value: row?.nguoi_phu_trach_id || '', options: { '': 'Tự gán theo tài khoản', ...wrUserOptions() } },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = row
                    ? await api(`/bao-hanh/cases/${row.id}`, { method: 'PUT', body: payload })
                    : await api('/bao-hanh/cases', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu hồ sơ.');
                loadWarrantyLookups();
                loadWrCases();
            },
        });
    }

    async function openCaseDetail(id) {
        try {
            const data = (await api(`/bao-hanh/cases/${id}`)).data;
            const h = data.case;
            const causeRows = data.causes.map((c) => `<tr>
                <td>${badge(c.nhom_nguyen_nhan, 'cause_group')}</td>
                <td>${esc(c.nguyen_nhan)}<small class="cell-sub">${esc(c.bang_chung || '')}</small></td>
                <td>${badge(c.muc_do, 'severity')}</td>
                <td>${esc(c.ket_luan || '—')}</td>
                <td>${badge(c.trang_thai, 'cause_state')}</td>
                <td>${esc(c.nguoi_danh_gia_ten || '—')}</td>
                <td>${formatDate(c.ngay_danh_gia)}</td>
                <td class="num">${data.editable ? `<button class="icon-btn danger" type="button" data-del-cause="${c.id}" title="Xóa">${icon('trash')}</button>` : ''}</td>
            </tr>`).join('');
            const allocRows = data.allocations.map((a) => `<tr>
                <td>${badge(a.ben_chiu, 'case_party')}</td>
                <td class="num">${formatNumber(a.ty_le, 2)}%</td>
                <td class="num">${formatMoney(a.so_tien)}</td>
                <td>${esc(a.can_cu || '—')}</td>
                <td>${badge(a.trang_thai, 'allocation_state')}</td>
                <td class="num">${data.editable || h.trang_thai === 'CHO_DUYET' ? `<button class="icon-btn danger" type="button" data-del-alloc="${a.id}" title="Xóa">${icon('trash')}</button>` : ''}</td>
            </tr>`).join('');
            const reworkRows = data.reworks.map((r) => `<tr>
                <td><b>${esc(r.ma)}</b></td>
                <td>${esc(r.lenh_goc_ma || '—')}</td>
                <td>${esc(r.nguoi_phu_trach_ten || '—')}</td>
                <td class="num">${formatNumber(r.so_luong, 2)}</td>
                <td>${formatDate(r.ngay_bat_dau)}</td>
                <td>${formatDate(r.ngay_ket_thuc)}</td>
                <td class="num">${formatMoney(r.tong_chi_phi)}</td>
                <td>${badge(r.trang_thai, 'rework_state')}</td>
                <td>${r.ket_qua ? badge(r.ket_qua, 'rework_result') : '—'}</td>
                <td class="num">${['DONG', 'TU_CHOI'].includes(h.trang_thai) ? '' : `<button class="icon-btn" type="button" data-upd-rework="${r.id}" title="Cập nhật">${icon('edit')}</button>`}</td>
            </tr>`).join('');

            const footer = ['<button class="btn btn-ghost" type="button" data-close>Đóng</button>'];
            if (data.editable) {
                footer.push(`<button class="btn btn-outline" type="button" data-wr-action="edit">${icon('edit')} Sửa</button>`);
                footer.push(`<button class="btn btn-outline" type="button" data-wr-action="cause">${icon('plus')} Đánh giá nguyên nhân</button>`);
                if (data.so_nguyen_nhan_xac_dinh > 0) footer.push(`<button class="btn btn-outline" type="button" data-wr-action="alloc">${icon('arrows')} Phân bổ trách nhiệm</button>`);
            }
            if (data.can_submit) footer.push(`<button class="btn btn-primary" type="button" data-wr-action="submit">${icon('clipboard')} Trình duyệt</button>`);
            if (data.can_approve) {
                footer.push(`<button class="btn btn-outline" type="button" data-wr-action="return">${icon('clock')} Trả lại</button>`);
                footer.push(`<button class="btn btn-outline" type="button" data-wr-action="reject">${icon('close')} Từ chối</button>`);
                footer.push(`<button class="btn btn-primary" type="button" data-wr-action="approve">${icon('check')} Duyệt hồ sơ</button>`);
            }
            if (data.can_rework) footer.push(`<button class="btn btn-outline" type="button" data-wr-action="rework">${icon('wrench')} Lệnh làm lại</button>`);
            if (data.can_finish) footer.push(`<button class="btn btn-primary" type="button" data-wr-action="finish">${icon('check')} Nghiệm thu hoàn thành</button>`);
            if (data.can_close) footer.push(`<button class="btn btn-primary" type="button" data-wr-action="close">${icon('check')} Đóng hồ sơ</button>`);
            if (!['DONG', 'TU_CHOI', 'HOAN_THANH'].includes(h.trang_thai) && !data.can_approve) footer.push(`<button class="btn btn-ghost" type="button" data-wr-action="reject">${icon('close')} Từ chối</button>`);

            openModal({
                title: `Hồ sơ ${h.ma}`,
                eyebrow: `Bảo hành & làm lại · ${labelOf('case_type', h.loai)}`,
                wide: true,
                body: `<div class="ws-stat-strip">
                        ${statTile('Chi phí ước tính', formatMoney(h.chi_phi_uoc_tinh), h.han_xu_ly ? 'Hạn ' + formatDate(h.han_xu_ly) : 'Chưa đặt hạn')}
                        ${statTile('Chi phí thực tế', formatMoney(data.chi_phi_thuc_te), `${data.reworks.length} lệnh làm lại`)}
                        ${statTile('Tỷ lệ trách nhiệm', `${formatNumber(data.tong_ty_le, 1)}%`, data.du_100 ? 'Đủ 100%' : (data.so_nguyen_nhan_xac_dinh ? 'Chưa đủ 100%' : 'Chưa xác định nguyên nhân'))}
                        ${statTile('Tiền trách nhiệm', formatMoney(data.tong_tien_trach_nhiem), h.is_thu_phi ? 'Thu phí ' + formatMoney(h.gia_thu) : 'Không thu phí')}
                    </div>
                    <dl class="ws-facts">
                        <div><dt>Tiêu đề</dt><dd>${esc(h.tieu_de || '—')}</dd></div>
                        <div><dt>Lệnh gốc</dt><dd>${esc(h.lenh_ma || '—')} · ${esc(h.lenh_muc_dich || '')}</dd></div>
                        <div><dt>Khách hàng / sản phẩm</dt><dd>${esc(h.khach_hang_ten || '—')} · ${esc(h.san_pham_ten || '—')}</dd></div>
                        <div><dt>Hiện trạng</dt><dd>${esc(h.hien_trang || '—')}</dd></div>
                        <div><dt>Mô tả</dt><dd>${esc(h.mo_ta || '—')}</dd></div>
                        <div><dt>Bên yêu cầu</dt><dd>${esc(h.ben_yeu_cau || '—')}</dd></div>
                        <div><dt>Người phụ trách</dt><dd>${esc(h.nguoi_phu_trach_ten || '—')}</dd></div>
                        <div><dt>Trạng thái</dt><dd>${badge(h.trang_thai, 'case_state')}</dd></div>
                    </dl>
                    <h4 class="ws-subtitle">Đánh giá nguyên nhân</h4>
                    ${table([{ label: 'Nhóm' }, { label: 'Nguyên nhân' }, { label: 'Mức độ' }, { label: 'Kết luận' }, { label: 'Trạng thái' }, { label: 'Người đánh giá' }, { label: 'Ngày' }, { label: '' }], causeRows, { empty: 'Chưa đánh giá nguyên nhân.' })}
                    <h4 class="ws-subtitle">Phân bổ trách nhiệm</h4>
                    ${table([{ label: 'Bên chịu' }, { label: 'Tỷ lệ', num: true }, { label: 'Số tiền', num: true }, { label: 'Căn cứ' }, { label: 'Trạng thái' }, { label: '' }], allocRows, { empty: 'Chưa phân bổ trách nhiệm.' })}
                    <h4 class="ws-subtitle">Lệnh làm lại</h4>
                    ${table([{ label: 'Mã' }, { label: 'Lệnh gốc' }, { label: 'Phụ trách' }, { label: 'SL', num: true }, { label: 'Bắt đầu' }, { label: 'Kết thúc' }, { label: 'Chi phí', num: true }, { label: 'Trạng thái' }, { label: 'Kết quả' }, { label: '' }], reworkRows, { empty: 'Chưa có lệnh làm lại.' })}`,
                footer: footer.join(''),
            });

            const wrap = modalState.wrap;
            $$('[data-wr-action]', wrap).forEach((btn) => btn.addEventListener('click', () => {
                const act = btn.dataset.wrAction;
                if (act === 'edit') { closeModal(); openCaseForm(id); }
                if (act === 'cause') openCauseForm(id);
                if (act === 'alloc') openAllocationForm(id, data);
                if (act === 'submit') submitCase(id);
                if (act === 'approve') openCaseApproveForm(data);
                if (act === 'return') returnCase(id);
                if (act === 'reject') rejectCase(id);
                if (act === 'rework') openReworkForm(id);
                if (act === 'finish') finishCase(id);
                if (act === 'close') closeCase(id);
            }));
            $$('[data-del-cause]', wrap).forEach((btn) => btn.addEventListener('click', async () => {
                const ok = await confirmAction({ title: 'Xóa đánh giá nguyên nhân?', text: 'Dòng đánh giá sẽ được gỡ khỏi hồ sơ.', okText: 'Xóa', danger: true });
                if (!ok) return;
                try {
                    await api(`/bao-hanh/causes/${btn.dataset.delCause}`, { method: 'DELETE' });
                    toast('Đã xóa đánh giá.');
                    await loadWrCases();
                    openCaseDetail(id);
                } catch (error) { toast(error.message, 'error'); }
            }));
            $$('[data-del-alloc]', wrap).forEach((btn) => btn.addEventListener('click', async () => {
                const ok = await confirmAction({ title: 'Xóa phân bổ trách nhiệm?', text: 'Dòng phân bổ sẽ được gỡ khỏi hồ sơ.', okText: 'Xóa', danger: true });
                if (!ok) return;
                try {
                    await api(`/bao-hanh/allocations/${btn.dataset.delAlloc}`, { method: 'DELETE' });
                    toast('Đã xóa phân bổ.');
                    await loadWrCases();
                    openCaseDetail(id);
                } catch (error) { toast(error.message, 'error'); }
            }));
            $$('[data-upd-rework]', wrap).forEach((btn) => btn.addEventListener('click', () => {
                const row = data.reworks.find((r) => Number(r.id) === Number(btn.dataset.updRework));
                if (row) openReworkUpdateForm(row);
            }));
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function openCauseForm(caseId) {
        formModal({
            title: 'Đánh giá nguyên nhân',
            eyebrow: 'Bảo hành · Nguyên nhân',
            submitText: 'Ghi đánh giá',
            intro: 'Chưa xác định nguyên nhân thì giữ trạng thái “Chưa xác định”; chỉ khi đã xác định mới được phân bổ bên chịu trách nhiệm.',
            fields: [
                { name: 'nhom_nguyen_nhan', label: 'Nhóm nguyên nhân', type: 'select', required: true, value: 'TAY_NGHE', options: optionRows('cause_group') },
                { name: 'nguyen_nhan', label: 'Nguyên nhân', type: 'text', required: true, full: true },
                { name: 'muc_do', label: 'Mức độ', type: 'select', required: true, value: 'TRUNG_BINH', options: optionRows('severity') },
                { name: 'trang_thai', label: 'Trạng thái xác định', type: 'select', required: true, value: 'CHUA_XAC_DINH', options: optionRows('cause_state') },
                { name: 'bang_chung', label: 'Bằng chứng', type: 'textarea', full: true },
                { name: 'ket_luan', label: 'Kết luận', type: 'textarea', full: true },
                { name: 'nguoi_danh_gia_id', label: 'Người đánh giá', type: 'select', value: '', options: { '': 'Tự gán theo tài khoản', ...wrUserOptions() } },
                { name: 'ngay_danh_gia', label: 'Ngày đánh giá', type: 'date', required: true, value: todayStr() },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/bao-hanh/cases/${caseId}/causes`, { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi đánh giá.');
                loadWrCases();
                openCaseDetail(caseId);
            },
        });
    }

    function openAllocationForm(caseId, detail) {
        const base = Number(detail?.chi_phi_thuc_te || detail?.case?.chi_phi_uoc_tinh || 0);
        const remain = Math.max(0, 100 - Number(detail?.tong_ty_le || 0));
        formModal({
            title: 'Phân bổ trách nhiệm',
            eyebrow: `Hồ sơ ${detail?.case?.ma || ''}`,
            submitText: 'Ghi trách nhiệm',
            intro: `Chi phí tính theo ${base > 0 ? formatMoney(base) : 'chi phí thực tế sau khi có lệnh làm lại'}. Tổng tỷ lệ phải đúng 100% khi trình duyệt; đây là phân bổ trách nhiệm, không phải ghi nhận khoản phải thu.`,
            fields: [
                { name: 'ben_chiu', label: 'Bên chịu', type: 'select', required: true, value: 'XUONG', options: optionRows('case_party') },
                { name: 'ty_le', label: 'Tỷ lệ (%)', type: 'number', required: true, step: '0.01', value: remain || 100 },
                { name: 'so_tien', label: 'Số tiền', type: 'number', step: '1', value: base > 0 ? Math.round(base * (remain || 100) / 100) : 0 },
                { name: 'can_cu', label: 'Căn cứ', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                if ((payload.so_tien === null || payload.so_tien === '') && base > 0) payload.so_tien = Math.round(base * Number(payload.ty_le || 0) / 100);
                const res = await api(`/bao-hanh/cases/${caseId}/allocations`, { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi trách nhiệm.');
                loadWrCases();
                openCaseDetail(caseId);
            },
        });
    }

    async function submitCase(id) {
        const ok = await confirmAction({
            title: 'Trình duyệt hồ sơ?',
            text: 'Nếu đã xác định nguyên nhân, tổng tỷ lệ trách nhiệm phải đúng 100%. Nếu chưa xác định, hồ sơ được duyệt để ghi việc và chi phí thực tế, chưa kết luận bên chịu.',
            okText: 'Trình duyệt',
        });
        if (!ok) return;
        try {
            const res = await api(`/bao-hanh/cases/${id}/submit`, { method: 'POST', body: {} });
            toast(res.message || 'Đã trình duyệt.');
            await loadWrCases();
            openCaseDetail(id);
        } catch (error) { toast(error.message, 'error'); }
    }

    function openCaseApproveForm(detail) {
        formModal({
            title: `Duyệt hồ sơ ${detail.case.ma}`,
            eyebrow: 'Bảo hành · Phê duyệt',
            submitText: 'Duyệt hồ sơ',
            intro: `Tỷ lệ trách nhiệm hiện tại ${formatNumber(detail.tong_ty_le, 2)}%. Hệ thống chỉ duyệt khi đã xác định nguyên nhân và phân bổ đúng 100%, hoặc chưa kết luận bên chịu.`,
            fields: [
                { name: 'y_kien', label: 'Ý kiến phê duyệt', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/bao-hanh/cases/${detail.case.id}/approve`, { method: 'POST', body: payload });
                toast(res.message || 'Đã duyệt hồ sơ.');
                loadWrCases();
                openCaseDetail(detail.case.id);
            },
        });
    }

    function returnCase(id) {
        formModal({
            title: 'Trả hồ sơ để đánh giá lại',
            eyebrow: 'Bảo hành · Trả lại',
            submitText: 'Trả lại',
            fields: [{ name: 'ly_do', label: 'Lý do trả lại', type: 'textarea', required: true, full: true }],
            onSubmit: async (payload) => {
                const res = await api(`/bao-hanh/cases/${id}/return`, { method: 'POST', body: payload });
                toast(res.message || 'Đã trả hồ sơ.');
                loadWrCases();
                openCaseDetail(id);
            },
        });
    }

    function rejectCase(id) {
        formModal({
            title: 'Từ chối hồ sơ',
            eyebrow: 'Bảo hành · Từ chối',
            submitText: 'Từ chối',
            fields: [{ name: 'ly_do', label: 'Lý do từ chối', type: 'textarea', required: true, full: true }],
            onSubmit: async (payload) => {
                const res = await api(`/bao-hanh/cases/${id}/reject`, { method: 'POST', body: payload });
                toast(res.message || 'Đã từ chối hồ sơ.');
                loadWrCases();
                openCaseDetail(id);
            },
        });
    }

    function openReworkForm(caseId) {
        formModal({
            title: 'Tạo lệnh làm lại',
            eyebrow: 'Bảo hành · Lệnh làm lại',
            submitText: 'Tạo lệnh',
            intro: 'Chi phí làm lại do xưởng gây ra được ghi nhận chi phí thực tế, không tự tạo doanh thu nội bộ. Phục chế có thu phí là nhu cầu mới, đã có giá thu trên hồ sơ.',
            wide: true,
            fields: [
                { name: 'lenh_goc_id', label: 'Lệnh gốc', type: 'select', value: '', options: { '': 'Theo hồ sơ', ...wrWorkOptions() } },
                { name: 'nguoi_phu_trach_id', label: 'Người phụ trách', type: 'select', value: '', options: { '': 'Tự gán theo tài khoản', ...wrUserOptions() } },
                { name: 'so_luong', label: 'Số lượng', type: 'number', required: true, step: '0.001', value: 1 },
                { name: 'ngay_bat_dau', label: 'Ngày bắt đầu', type: 'date', value: todayStr() },
                { name: 'ngay_ket_thuc', label: 'Ngày kết thúc', type: 'date', value: '' },
                { name: 'gio_thuc_te', label: 'Giờ thực tế', type: 'number', step: '0.1', value: 0 },
                { name: 'chi_phi_nvl', label: 'Chi phí NVL', type: 'number', step: '1', value: 0 },
                { name: 'chi_phi_cong', label: 'Chi phí công', type: 'number', step: '1', value: 0 },
                { name: 'chi_phi_khac', label: 'Chi phí khác', type: 'number', step: '1', value: 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/bao-hanh/cases/${caseId}/reworks`, { method: 'POST', body: payload });
                toast(res.message || 'Đã tạo lệnh làm lại.');
                loadWarrantyLookups();
                loadWrCases();
                openCaseDetail(caseId);
            },
        });
    }

    function openReworkUpdateForm(row) {
        if (!row) return;
        formModal({
            title: `Cập nhật lệnh ${row.ma}`,
            eyebrow: 'Bảo hành · Thực hiện làm lại',
            submitText: 'Lưu cập nhật',
            intro: 'Khi tất cả lệnh làm lại hoàn thành, hồ sơ tự chuyển sang chờ nghiệm thu. Lệnh không đạt phải xử lý lại trước khi hoàn thành hồ sơ.',
            fields: [
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', required: true, value: row.trang_thai || 'CHUA_LAM', options: optionRows('rework_state') },
                { name: 'ket_qua', label: 'Kết quả nghiệm thu', type: 'select', value: row.ket_qua || '', options: { '': 'Chưa nghiệm thu', ...optionRows('rework_result') } },
                { name: 'nguoi_phu_trach_id', label: 'Người phụ trách', type: 'select', value: row.nguoi_phu_trach_id || '', options: { '': 'Giữ nguyên', ...wrUserOptions() } },
                { name: 'ngay_bat_dau', label: 'Ngày bắt đầu', type: 'date', value: row.ngay_bat_dau || '' },
                { name: 'ngay_ket_thuc', label: 'Ngày kết thúc', type: 'date', value: row.ngay_ket_thuc || '' },
                { name: 'gio_thuc_te', label: 'Giờ thực tế', type: 'number', step: '0.1', value: row.gio_thuc_te || 0 },
                { name: 'chi_phi_nvl', label: 'Chi phí NVL', type: 'number', step: '1', value: row.chi_phi_nvl || 0 },
                { name: 'chi_phi_cong', label: 'Chi phí công', type: 'number', step: '1', value: row.chi_phi_cong || 0 },
                { name: 'chi_phi_khac', label: 'Chi phí khác', type: 'number', step: '1', value: row.chi_phi_khac || 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = await api(`/bao-hanh/reworks/${row.id}`, { method: 'PUT', body: payload });
                toast(res.message || 'Đã cập nhật lệnh làm lại.');
                loadWrReworks();
                openCaseDetail(row.ho_so_id);
            },
        });
    }

    async function finishCase(id) {
        const ok = await confirmAction({
            title: 'Nghiệm thu hoàn thành?',
            text: 'Tất cả lệnh làm lại phải hoàn thành và đạt. Chi phí thực tế được tổng hợp từ các lệnh; không tự tạo doanh thu nội bộ.',
            okText: 'Hoàn thành',
        });
        if (!ok) return;
        try {
            const res = await api(`/bao-hanh/cases/${id}/finish`, { method: 'POST', body: {} });
            toast(res.message || 'Đã hoàn thành hồ sơ.');
            await loadWrCases();
            openCaseDetail(id);
        } catch (error) { toast(error.message, 'error'); }
    }

    async function closeCase(id) {
        const ok = await confirmAction({
            title: 'Đóng hồ sơ?',
            text: 'Hồ sơ đã hoàn thành sẽ được đóng và lưu lịch sử chất lượng. Khoản thu phí (nếu có) chỉ ghi nhận trên hồ sơ, không tự tạo doanh thu.',
            okText: 'Đóng hồ sơ',
        });
        if (!ok) return;
        try {
            const res = await api(`/bao-hanh/cases/${id}/close`, { method: 'POST', body: {} });
            toast(res.message || 'Đã đóng hồ sơ.');
            await loadWrCases();
            openCaseDetail(id);
        } catch (error) { toast(error.message, 'error'); }
    }

    async function loadWrReworks() {
        const panel = $('#warranty-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải lệnh làm lại…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(wrState.reworkFilter).forEach(([key, value]) => { if (value) query.set(key, value); });
            const data = await api('/bao-hanh/reworks?' + query.toString());
            wrState.reworks = data.data?.rows || [];
            if (!wrState.stats) { try { wrState.stats = (await api('/bao-hanh/stats')).data; } catch (error) { /* optional */ } }
            renderWrReworks();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderWrReworks() {
        const panel = $('#warranty-panel');
        const f = wrState.reworkFilter;
        const rows = wrState.reworks.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b></td>
            <td>${esc(r.ho_so_ma || '—')}<small class="cell-sub">${esc(r.ho_so_tieu_de || '')}</small></td>
            <td>${esc(r.lenh_goc_ma || '—')}</td>
            <td>${esc(r.nguoi_phu_trach_ten || '—')}</td>
            <td class="num">${formatNumber(r.so_luong, 2)}</td>
            <td>${formatDate(r.ngay_bat_dau)}</td>
            <td>${formatDate(r.ngay_ket_thuc)}</td>
            <td class="num">${formatMoney(r.tong_chi_phi)}</td>
            <td>${badge(r.trang_thai, 'rework_state')}</td>
            <td>${r.ket_qua ? badge(r.ket_qua, 'rework_result') : '—'}</td>
            <td class="num">
                <button class="icon-btn" type="button" data-wr="rework-case" data-case-id="${r.ho_so_id}" title="Hồ sơ">${icon('eye')}</button>
                ${r.trang_thai === 'HUY' ? '' : `<button class="icon-btn" type="button" data-wr="edit-rework" data-id="${r.id}" title="Cập nhật">${icon('edit')}</button>`}
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="wr-rw-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('rework_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <select id="wr-rw-result"><option value="">Mọi kết quả</option>${Object.entries(optionRows('rework_result')).map(([v, l]) => `<option value="${v}" ${v === f.ket_qua ? 'selected' : ''}>${l}</option>`).join('')}</select>
                <input class="ws-search" id="wr-rw-q" type="search" placeholder="Tìm mã lệnh, hồ sơ, lệnh gốc…" value="${esc(f.q)}">
                <button class="btn btn-sm btn-primary" type="button" data-wr="apply-rework-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('wr')}</div>
        </div>
        ${warrantyStatsStrip()}
        ${table([{ label: 'Mã' }, { label: 'Hồ sơ' }, { label: 'Lệnh gốc' }, { label: 'Phụ trách' }, { label: 'SL', num: true }, { label: 'Bắt đầu' }, { label: 'Kết thúc' }, { label: 'Chi phí', num: true }, { label: 'Trạng thái' }, { label: 'Kết quả' }, { label: '' }], rows, { empty: 'Chưa có lệnh làm lại phù hợp.' })}`;
    }

    /* ---------------------------------------------------------------------
       Module 12 · Đánh giá hiệu quả & KPI (Nhóm 18)
       --------------------------------------------------------------------- */
    const evState = {
        tab: 'definitions', lookups: null, stats: null,
        defFilter: { q: '', pham_vi: '', nguon_du_lieu: '', nhom_chi_so: '', bat_buoc: '', trang_thai: '' },
        defs: [], canManageDefs: false,
        snapFilter: { q: '', ky: monthStr(), kpi_definition_id: '', doi_tuong: '', trang_thai_du_lieu: '' },
        snaps: [], canManageSnaps: false,
        analysis: null, analysisKy: monthStr(),
        impFilter: { q: '', trang_thai: '', kpi_definition_id: '' },
        imps: [], canManageImps: false,
        noteFilter: { q: '', kpi_definition_id: '', quyen_xem: '' },
        notes: [],
    };

    const evKpiOptions = () => Object.fromEntries((evState.lookups?.definitions || []).map((d) => [d.id, `${d.ma} · ${d.ten}`]));
    const evUserOptions = () => Object.fromEntries((evState.lookups?.users || []).map((u) => [u.id, `${u.ho_ten} (${u.ten_dang_nhap})`]));
    const evDataStateOptions = () => evState.lookups?.data_states || optionRows('kpi_data_state');
    const evValueCell = (value, unit) => (value === null || value === undefined || value === '')
        ? '<span class="cell-muted">Thiếu dữ liệu</span>'
        : `${formatNumber(value, 2)}${unit ? ` <small class="cell-sub">${esc(unit)}</small>` : ''}`;
    const evPeriods = () => (evState.lookups?.periods || [monthStr()]);

    function initEvaluation() {
        $('#evaluation-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            evState.tab = tab.dataset.tab;
            $$('#evaluation-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadEvaluationPanel();
        });

        $('#evaluation-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-ev]');
            if (!action) return;
            const name = action.dataset.ev;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadEvaluationPanel();
            if (name === 'apply-def-filter') {
                evState.defFilter = {
                    q: $('#ev-def-q')?.value.trim() || '',
                    pham_vi: $('#ev-def-scope')?.value || '',
                    nguon_du_lieu: $('#ev-def-source')?.value || '',
                    nhom_chi_so: $('#ev-def-group')?.value || '',
                    bat_buoc: $('#ev-def-required')?.value || '',
                    trang_thai: $('#ev-def-status')?.value || '',
                };
                loadEvDefinitions();
            }
            if (name === 'new-def') openEvDefinitionForm();
            if (name === 'edit-def') openEvDefinitionForm(id);
            if (name === 'def-detail') openEvDefinitionDetail(id);
            if (name === 'delete-def') deleteEvDefinition(id);
            if (name === 'apply-snap-filter') {
                evState.snapFilter = {
                    q: $('#ev-snap-q')?.value.trim() || '',
                    ky: $('#ev-snap-ky')?.value || '',
                    kpi_definition_id: $('#ev-snap-kpi')?.value || '',
                    doi_tuong: $('#ev-snap-scope')?.value || '',
                    trang_thai_du_lieu: $('#ev-snap-state')?.value || '',
                };
                loadEvSnapshots();
            }
            if (name === 'calc-kpi') openEvComputeForm();
            if (name === 'snap-detail') openEvSnapshotDetail(id);
            if (name === 'lock-snap') lockEvSnapshot(id, true);
            if (name === 'unlock-snap') lockEvSnapshot(id, false);
            if (name === 'apply-analysis') {
                evState.analysisKy = $('#ev-ana-ky')?.value || monthStr();
                loadEvAnalysis();
            }
            if (name === 'add-improvement') openEvImprovementForm();
            if (name === 'apply-imp-filter') {
                evState.impFilter = {
                    q: $('#ev-imp-q')?.value.trim() || '',
                    trang_thai: $('#ev-imp-status')?.value || '',
                    kpi_definition_id: $('#ev-imp-kpi')?.value || '',
                };
                loadEvImprovements();
            }
            if (name === 'edit-imp') openEvImprovementUpdate(evState.imps.find((r) => Number(r.id) === id));
            if (name === 'delete-imp') deleteEvImprovement(id);
            if (name === 'add-note') openEvNoteForm();
            if (name === 'apply-note-filter') {
                evState.noteFilter = {
                    q: $('#ev-note-q')?.value.trim() || '',
                    kpi_definition_id: $('#ev-note-kpi')?.value || '',
                    quyen_xem: $('#ev-note-vis')?.value || '',
                };
                loadEvNotes();
            }
            if (name === 'delete-note') deleteEvNote(id);
        });

        loadEvaluationLookups().finally(() => loadEvaluationPanel());
    }

    async function loadEvaluationLookups() {
        try {
            evState.lookups = (await api('/danh-gia/lookups')).data || null;
        } catch (error) {
            evState.lookups = null;
        }
    }

    function loadEvaluationPanel() {
        if (evState.tab === 'snapshots') return loadEvSnapshots();
        if (evState.tab === 'analysis') return loadEvAnalysis();
        if (evState.tab === 'improvements') return loadEvImprovements();
        if (evState.tab === 'notes') return loadEvNotes();
        return loadEvDefinitions();
    }

    async function loadEvStats() {
        try {
            evState.stats = (await api('/danh-gia/stats?ky=' + encodeURIComponent(evState.snapFilter.ky || monthStr()))).data;
        } catch (error) { /* optional */ }
    }

    function evStatsStrip() {
        const s = evState.stats || {};
        return `<div class="ws-stat-strip">
            ${statTile('Định nghĩa KPI', String(s.dinh_nghia ?? 0), `${s.bat_buoc ?? 0} bắt buộc · ${s.nhay_cam ?? 0} nhạy cảm`)}
            ${statTile('Kỳ chỉ số', String(s.ky_chi_so ?? 0), `Kỳ ${s.ky || evState.snapFilter.ky || monthStr()}`)}
            ${statTile('Thực tế / tạm tính', `${s.thuc_te ?? 0} / ${s.tam_tinh ?? 0}`, `${s.du_bao ?? 0} dự báo · ${s.thieu_du_lieu ?? 0} thiếu dữ liệu`)}
            ${statTile('Cần cải thiện', String(s.can_cai_thien ?? 0), `${s.hanh_dong_mo ?? 0} hành động đang mở`)}
        </div>`;
    }

    function evKpiFilterOptions(selected = '') {
        return Object.entries(evKpiOptions()).map(([v, l]) => `<option value="${v}" ${String(v) === String(selected) ? 'selected' : ''}>${esc(l)}</option>`).join('');
    }

    function evSelect(set, selected = '', empty = 'Tất cả') {
        return `<option value="">${esc(empty)}</option>` + Object.entries(optionRows(set)).map(([v, l]) => `<option value="${v}" ${String(v) === String(selected) ? 'selected' : ''}>${esc(l)}</option>`).join('');
    }

    async function loadEvDefinitions() {
        const panel = $('#evaluation-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải định nghĩa KPI…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(evState.defFilter).forEach(([key, value]) => { if (value !== '') query.set(key, value); });
            const data = await api('/danh-gia/definitions?' + query.toString());
            evState.defs = data.data?.rows || [];
            evState.canManageDefs = !!data.data?.can_manage;
            await loadEvStats();
            renderEvDefinitions();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderEvDefinitions() {
        const panel = $('#evaluation-panel');
        if (!panel) return;
        const f = evState.defFilter;
        const rows = evState.defs.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
            <td>${badge(r.pham_vi, 'kpi_scope')}</td>
            <td><span class="cell-sub">${esc(labelOf('kpi_formula', r.cong_thuc))}</span></td>
            <td>${esc(r.don_vi || '—')}</td>
            <td><span class="cell-sub">${esc(labelOf('kpi_source', r.nguon_du_lieu))}</span></td>
            <td>${badge(r.huong, 'kpi_direction')}</td>
            <td class="num">${r.nguong_canh_bao === null ? '—' : formatNumber(r.nguong_canh_bao, 2)}</td>
            <td>${Number(r.bat_buoc) ? '<span class="badge tone-amber">Bắt buộc</span>' : '<span class="cell-muted">—</span>'}</td>
            <td>${badge(r.trang_thai, 'active')}</td>
            <td class="num">${r.ky_moi_nhat ? `<span class="cell-sub">${esc(r.ky_moi_nhat)}</span><br>${formatNumber(r.so_ky)} kỳ` : '<span class="cell-muted">Chưa có kỳ</span>'}</td>
            <td class="num">
                <button class="icon-btn" type="button" data-ev="def-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>
                ${evState.canManageDefs ? `<button class="icon-btn" type="button" data-ev="edit-def" data-id="${r.id}" title="Sửa">${icon('edit')}</button>` : ''}
                ${evState.canManageDefs ? `<button class="icon-btn" type="button" data-ev="delete-def" data-id="${r.id}" title="Xóa/ngừng">${icon('trash')}</button>` : ''}
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="ev-def-q" type="search" placeholder="Tìm mã, tên, công thức…" value="${esc(f.q)}">
                <select id="ev-def-scope">${evSelect('kpi_scope', f.pham_vi, 'Mọi phạm vi')}</select>
                <select id="ev-def-source">${evSelect('kpi_source', f.nguon_du_lieu, 'Mọi nguồn')}</select>
                <select id="ev-def-group">${evSelect('kpi_group', f.nhom_chi_so, 'Mọi nhóm')}</select>
                <select id="ev-def-required"><option value="">Bắt buộc?</option><option value="1" ${f.bat_buoc === '1' ? 'selected' : ''}>Bắt buộc</option><option value="0" ${f.bat_buoc === '0' ? 'selected' : ''}>Không bắt buộc</option></select>
                <select id="ev-def-status">${evSelect('active', f.trang_thai, 'Mọi trạng thái')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-ev="apply-def-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('ev')}
                ${evState.canManageDefs ? `<button class="btn btn-sm btn-outline" type="button" data-ev="new-def">${icon('plus')} Thêm chỉ số</button>` : ''}
            </div>
        </div>
        ${evStatsStrip()}
        <p class="ws-kpi-note">Không xếp hạng, không kết luận sai phạm, không tính thưởng/phạt. Mỗi chỉ số cá nhân phải có dữ liệu thực tế riêng.</p>
        ${table([{ label: 'Chỉ số' }, { label: 'Phạm vi' }, { label: 'Công thức' }, { label: 'Đơn vị' }, { label: 'Nguồn' }, { label: 'Hướng' }, { label: 'Ngưỡng', num: true }, { label: 'Bắt buộc' }, { label: 'Trạng thái' }, { label: 'Kỳ dữ liệu', num: true }, { label: '' }], rows, { empty: 'Chưa có định nghĩa KPI phù hợp.' })}`;
    }

    function openEvDefinitionForm(id = null) {
        const row = id ? evState.defs.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật định nghĩa KPI' : 'Thêm định nghĩa KPI',
            eyebrow: 'Module 12 · Nhóm 18',
            wide: true,
            intro: 'Chỉ số bắt buộc chỉ do Giám đốc/quản trị viên đặt. Ngưỡng cảnh báo dùng để đánh giá, không phải mức thưởng/phạt.',
            fields: [
                { name: 'ma', label: 'Mã chỉ số', required: true, value: row?.ma || '' },
                { name: 'ten', label: 'Tên chỉ số', required: true, value: row?.ten || '' },
                { name: 'cong_thuc', label: 'Công thức', type: 'select', options: optionRows('kpi_formula'), value: row?.cong_thuc || 'NANG_SUAT_GIO', required: true },
                { name: 'pham_vi', label: 'Phạm vi', type: 'select', options: optionRows('kpi_scope'), value: row?.pham_vi || 'XUONG', required: true },
                { name: 'don_vi', label: 'Đơn vị', value: row?.don_vi || '' },
                { name: 'nguon_du_lieu', label: 'Nguồn dữ liệu', type: 'select', options: optionRows('kpi_source'), value: row?.nguon_du_lieu || 'LENH_CONG', required: true },
                { name: 'huong', label: 'Hướng đánh giá', type: 'select', options: optionRows('kpi_direction'), value: row?.huong || 'CAO_TOT' },
                { name: 'nguong_canh_bao', label: 'Ngưỡng cảnh báo', type: 'number', value: row?.nguong_canh_bao ?? '' },
                { name: 'nhom_chi_so', label: 'Nhóm chỉ số', type: 'select', options: optionRows('kpi_group'), value: row?.nhom_chi_so || '' },
                { name: 'quy_tac_mau_so', label: 'Quy tắc mẫu số 0', full: true, value: row?.quy_tac_mau_so || 'Mẫu số bằng 0 thì ghi Thiếu dữ liệu, không chia cho 0.' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: optionRows('active'), value: row?.trang_thai || 'HOAT_DONG' },
                { name: 'bat_buoc', label: 'KPI bắt buộc (chỉ quản trị viên)', type: 'checkbox', value: row?.bat_buoc || 0 },
                { name: 'nhay_cam', label: 'Dữ liệu nhạy cảm', type: 'checkbox', value: row?.nhay_cam || 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: 'Lưu định nghĩa',
            onSubmit: async (payload) => {
                const data = await api(row ? `/danh-gia/definitions/${row.id}` : '/danh-gia/definitions', {
                    method: row ? 'PUT' : 'POST',
                    body: payload,
                });
                toast(data.message || 'Đã lưu định nghĩa KPI.');
                await loadEvaluationLookups();
                await loadEvDefinitions();
            },
        });
    }

    async function openEvDefinitionDetail(id) {
        try {
            const data = (await api('/danh-gia/definitions/' + id)).data;
            const d = data.definition;
            const snapshots = (data.snapshots || []).map((r) => `<tr>
                <td>${esc(r.ky)}</td><td>${esc(r.doi_tuong_ten || '—')}</td>
                <td class="num">${evValueCell(r.gia_tri, d.don_vi)}</td>
                <td>${badge(r.trang_thai_du_lieu, 'kpi_data_state')}</td>
                <td>${badge(r.danh_gia, 'kpi_eval')}</td>
                <td class="num">v${formatNumber(r.phien_ban)}</td>
            </tr>`).join('');
            const improvements = (data.improvements || []).map((r) => `<tr><td>${esc(r.ma)}</td><td>${esc(r.van_de)}</td><td>${badge(r.trang_thai, 'improvement_state')}</td><td>${formatDate(r.han_xu_ly)}</td></tr>`).join('');
            const notes = (data.notes || []).map((r) => `<tr><td>${esc(r.nhan_xet)}</td><td>${esc(r.nguoi_danh_gia_ten || '—')}</td><td>${badge(r.quyen_xem, 'note_visibility')}</td></tr>`).join('');
            const wrap = openModal({
                title: `${d.ma} · ${d.ten}`,
                eyebrow: 'Định nghĩa KPI',
                wide: true,
                body: `<div class="ws-facts">
                    <div><dt>Phạm vi</dt><dd>${esc(labelOf('kpi_scope', d.pham_vi))}</dd></div>
                    <div><dt>Công thức</dt><dd>${esc(labelOf('kpi_formula', d.cong_thuc))}</dd></div>
                    <div><dt>Đơn vị</dt><dd>${esc(d.don_vi || '—')}</dd></div>
                    <div><dt>Nguồn dữ liệu</dt><dd>${esc(labelOf('kpi_source', d.nguon_du_lieu))}</dd></div>
                    <div><dt>Hướng đánh giá</dt><dd>${esc(labelOf('kpi_direction', d.huong))}</dd></div>
                    <div><dt>Ngưỡng cảnh báo</dt><dd>${d.nguong_canh_bao === null ? '—' : formatNumber(d.nguong_canh_bao, 2)}</dd></div>
                    <div><dt>Nhóm chỉ số</dt><dd>${esc(labelOf('kpi_group', d.nhom_chi_so))}</dd></div>
                    <div><dt>Bắt buộc</dt><dd>${Number(d.bat_buoc) ? 'Có' : 'Không'}</dd></div>
                    <div><dt>Nhạy cảm</dt><dd>${Number(d.nhay_cam) ? 'Có' : 'Không'}</dd></div>
                </div>
                <p class="ws-kpi-note">${esc(d.quy_tac_mau_so || 'Mẫu số bằng 0 ghi Thiếu dữ liệu.')}</p>
                <h4 class="ws-subtitle">Kỳ chỉ số gần nhất</h4>
                ${table([{ label: 'Kỳ' }, { label: 'Đối tượng' }, { label: 'Giá trị', num: true }, { label: 'Dữ liệu' }, { label: 'Đánh giá' }, { label: 'Bản', num: true }], snapshots, { empty: 'Chưa có kỳ chỉ số.' })}
                <h4 class="ws-subtitle">Hành động cải tiến</h4>
                ${table([{ label: 'Mã' }, { label: 'Vấn đề' }, { label: 'Trạng thái' }, { label: 'Hạn' }], improvements, { empty: 'Chưa có hành động.' })}
                <h4 class="ws-subtitle">Nhận xét có căn cứ</h4>
                ${table([{ label: 'Nhận xét' }, { label: 'Người đánh giá' }, { label: 'Quyền xem' }], notes, { empty: 'Chưa có nhận xét.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>`,
            });
            if (!wrap) return;
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function deleteEvDefinition(id) {
        const row = evState.defs.find((r) => Number(r.id) === Number(id));
        const ok = await confirmAction({
            title: 'Xóa / ngừng định nghĩa KPI',
            text: `Định nghĩa ${row?.ma || id} sẽ bị xóa nếu chưa có kỳ dữ liệu; nếu đã có dữ liệu, hệ thống chỉ ngừng hoạt động để bảo toàn lịch sử.`,
            okText: 'Xác nhận',
            danger: true,
        });
        if (!ok) return;
        try {
            const data = await api('/danh-gia/definitions/' + id, { method: 'DELETE' });
            toast(data.message || 'Đã xử lý định nghĩa KPI.');
            await loadEvDefinitions();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadEvSnapshots() {
        const panel = $('#evaluation-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải kỳ chỉ số…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(evState.snapFilter).forEach(([key, value]) => { if (value !== '') query.set(key, value); });
            const data = await api('/danh-gia/snapshots?' + query.toString());
            evState.snaps = data.data?.rows || [];
            evState.canManageSnaps = !!data.data?.can_manage;
            await loadEvStats();
            renderEvSnapshots();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderEvSnapshots() {
        const panel = $('#evaluation-panel');
        if (!panel) return;
        const f = evState.snapFilter;
        const rows = evState.snaps.map((r) => `<tr>
            <td><b>${esc(r.kpi_ma)}</b><small class="cell-sub">${esc(r.kpi_ten)}</small></td>
            <td>${esc(r.ky)}</td>
            <td>${badge(r.doi_tuong, 'kpi_scope')}<small class="cell-sub">${esc(r.doi_tuong_ten || '—')}</small></td>
            <td class="num">${evValueCell(r.gia_tri, r.don_vi)}</td>
            <td class="num">${r.mau_so === null ? '—' : formatNumber(r.mau_so, 2)}</td>
            <td>${badge(r.trang_thai_du_lieu, 'kpi_data_state')}</td>
            <td>${badge(r.danh_gia, 'kpi_eval')}</td>
            <td>${formatDate(r.ngay_du_lieu)}</td>
            <td>${Number(r.khoa) ? '<span class="badge tone-red">Đã khóa</span>' : `<span class="cell-muted">v${formatNumber(r.phien_ban)}</span>`}</td>
            <td class="num">
                <button class="icon-btn" type="button" data-ev="snap-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>
                ${evState.canManageSnaps && !Number(r.khoa) && r.trang_thai_du_lieu !== 'THIEU_DU_LIEU' ? `<button class="icon-btn" type="button" data-ev="lock-snap" data-id="${r.id}" title="Khóa kỳ">${icon('check')}</button>` : ''}
                ${evState.canManageSnaps && Number(r.khoa) ? `<button class="icon-btn" type="button" data-ev="unlock-snap" data-id="${r.id}" title="Mở khóa">${icon('clock')}</button>` : ''}
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="ev-snap-q" type="search" placeholder="Tìm chỉ số, đối tượng…" value="${esc(f.q)}">
                <input id="ev-snap-ky" type="month" value="${esc(f.ky)}">
                <select id="ev-snap-kpi"><option value="">Mọi chỉ số</option>${evKpiFilterOptions(f.kpi_definition_id)}</select>
                <select id="ev-snap-scope">${evSelect('kpi_scope', f.doi_tuong, 'Mọi đối tượng')}</select>
                <select id="ev-snap-state">${evSelect('kpi_data_state', f.trang_thai_du_lieu, 'Mọi trạng thái dữ liệu')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-ev="apply-snap-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('ev')}
                ${evState.canManageSnaps ? `<button class="btn btn-sm btn-outline" type="button" data-ev="calc-kpi">${icon('plus')} Tính kỳ chỉ số</button>` : ''}
            </div>
        </div>
        ${evStatsStrip()}
        <p class="ws-kpi-note">Giá trị trống luôn hiển thị "Thiếu dữ liệu", không thay bằng 0. Kỳ đã khóa không thể tính lại nếu chưa mở khóa.</p>
        ${table([{ label: 'Chỉ số' }, { label: 'Kỳ' }, { label: 'Đối tượng' }, { label: 'Giá trị', num: true }, { label: 'Mẫu số', num: true }, { label: 'Dữ liệu' }, { label: 'Đánh giá' }, { label: 'Ngày dữ liệu' }, { label: 'Khóa' }, { label: '' }], rows, { empty: 'Chưa có kỳ chỉ số phù hợp.' })}`;
    }

    function openEvComputeForm() {
        formModal({
            title: 'Tính kỳ chỉ số',
            eyebrow: 'Tính từ dữ liệu nguồn',
            wide: true,
            intro: 'Bỏ trống đối tượng cụ thể để hệ thống tính cho mọi đối tượng phát sinh dữ liệu trong kỳ. Với Lệnh/Nhân viên/Đơn hàng cần nhập ID đối tượng; với Nhóm/Công đoạn nhập đúng tên. Dữ liệu thiếu được ghi "Thiếu dữ liệu", không chia cho 0.',
            submitText: 'Tính kỳ chỉ số',
            fields: [
                { name: 'kpi_definition_id', label: 'Chỉ số', type: 'select', options: evKpiOptions(), required: true },
                { name: 'ky', label: 'Kỳ', type: 'month', value: evState.snapFilter.ky || monthStr(), required: true },
                { name: 'trang_thai_du_lieu', label: 'Trạng thái dữ liệu', type: 'select', options: { THUC_TE: 'Thực tế', TAM_TINH: 'Tạm tính' }, value: 'THUC_TE', required: true },
                { name: 'doi_tuong_id', label: 'ID đối tượng cụ thể', type: 'number', help: 'Dùng cho Lệnh/Nhân viên/Đơn hàng; bỏ trống để tính tất cả.' },
                { name: 'doi_tuong_ten', label: 'Tên nhóm / công đoạn', help: 'Nhập đúng tên nhóm thợ hoặc công đoạn; bỏ trống để tính tất cả.' },
                { name: 'gia_tri', label: 'Giá trị nhập tay', type: 'number', help: 'Chỉ dùng cho công thức Nhập tay có xác nhận.' },
                { name: 'mau_so', label: 'Mẫu số', type: 'number' },
                { name: 'ngay_du_lieu', label: 'Ngày dữ liệu', type: 'date', value: todayStr() },
                { name: 'xac_nhan', label: 'Xác nhận giá trị nhập tay', type: 'checkbox' },
            ],
            onSubmit: async (payload) => {
                const data = await api('/danh-gia/snapshots/compute', { method: 'POST', body: payload });
                toast(data.message || 'Đã tính kỳ chỉ số.');
                if (payload.ky) evState.snapFilter.ky = payload.ky;
                await loadEvSnapshots();
            },
        });
    }

    async function openEvSnapshotDetail(id) {
        try {
            const data = (await api('/danh-gia/snapshots/' + id)).data;
            const s = data.snapshot;
            const source = data.source_rows || { columns: [], rows: [] };
            const sourceRows = (source.rows || []).map((row) => `<tr>${source.columns.map((column, index) => `<td>${esc(Object.values(row)[index] ?? '—')}</td>`).join('')}</tr>`).join('');
            const improvements = (data.improvements || []).map((r) => `<tr><td>${esc(r.ma)}</td><td>${esc(r.van_de)}</td><td>${badge(r.trang_thai, 'improvement_state')}</td><td>${formatDate(r.han_xu_ly)}</td></tr>`).join('');
            const notes = (data.notes || []).map((r) => `<tr><td>${esc(r.nhan_xet)}</td><td>${esc(r.nguoi_danh_gia_ten || '—')}</td><td>${badge(r.quyen_xem, 'note_visibility')}</td></tr>`).join('');
            const wrap = openModal({
                title: `${s.kpi_ma} · ${s.ky}`,
                eyebrow: 'Chi tiết kỳ chỉ số',
                wide: true,
                body: `<div class="ws-facts">
                    <div><dt>Đối tượng</dt><dd>${esc(labelOf('kpi_scope', s.doi_tuong))} · ${esc(s.doi_tuong_ten || '—')}</dd></div>
                    <div><dt>Giá trị</dt><dd>${evValueCell(s.gia_tri, s.don_vi)}</dd></div>
                    <div><dt>Mẫu số</dt><dd>${s.mau_so === null ? '—' : formatNumber(s.mau_so, 2)}</dd></div>
                    <div><dt>Trạng thái dữ liệu</dt><dd>${badge(s.trang_thai_du_lieu, 'kpi_data_state')}</dd></div>
                    <div><dt>Đánh giá</dt><dd>${badge(s.danh_gia, 'kpi_eval')}</dd></div>
                    <div><dt>Ngày dữ liệu</dt><dd>${formatDate(s.ngay_du_lieu)}</dd></div>
                    <div><dt>Phiên bản</dt><dd>v${formatNumber(s.phien_ban)}</dd></div>
                    <div><dt>Khóa</dt><dd>${Number(s.khoa) ? 'Đã khóa' : 'Chưa khóa'}</dd></div>
                    <div><dt>Ghi chú</dt><dd>${esc(s.ghi_chu || '—')}</dd></div>
                </div>
                <p class="ws-kpi-note">${s.trang_thai_du_lieu === 'THIEU_DU_LIEU' ? 'Kỳ này thiếu dữ liệu nguồn; không hiển thị 0 thay thế.' : 'Giá trị được tính từ dữ liệu nguồn bên dưới và có thể khóa để bảo toàn.'}</p>
                <h4 class="ws-subtitle">Dữ liệu nguồn</h4>
                ${source.columns.length ? table(source.columns.map((label) => ({ label })), sourceRows, { empty: 'Không có dòng nguồn.' }) : '<p class="ws-kpi-note">Chưa có bảng nguồn chi tiết cho công thức này.</p>'}
                <h4 class="ws-subtitle">Hành động cải tiến</h4>
                ${table([{ label: 'Mã' }, { label: 'Vấn đề' }, { label: 'Trạng thái' }, { label: 'Hạn' }], improvements, { empty: 'Chưa có hành động.' })}
                <h4 class="ws-subtitle">Nhận xét</h4>
                ${table([{ label: 'Nhận xét' }, { label: 'Người đánh giá' }, { label: 'Quyền xem' }], notes, { empty: 'Chưa có nhận xét.' })}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button>${data.can_manage && !Number(s.khoa) && s.trang_thai_du_lieu !== 'THIEU_DU_LIEU' ? `<button class="btn btn-primary" type="button" data-lock>Khóa kỳ</button>` : ''}${data.can_unlock && Number(s.khoa) ? `<button class="btn btn-outline" type="button" data-unlock>Mở khóa</button>` : ''}`,
            });
            if (!wrap) return;
            $('[data-lock]', wrap)?.addEventListener('click', async () => {
                closeModal(false);
                await lockEvSnapshot(id, true);
            });
            $('[data-unlock]', wrap)?.addEventListener('click', async () => {
                closeModal(false);
                await lockEvSnapshot(id, false);
            });
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function lockEvSnapshot(id, lock) {
        const ok = await confirmAction({
            title: lock ? 'Khóa kỳ chỉ số' : 'Mở khóa kỳ chỉ số',
            text: lock ? 'Kỳ đã khóa sẽ không thể tính lại cho tới khi quản trị viên mở khóa.' : 'Mở khóa để có thể tính lại kỳ này.',
            okText: lock ? 'Khóa kỳ' : 'Mở khóa',
            danger: lock,
        });
        if (!ok) return;
        try {
            const data = await api(`/danh-gia/snapshots/${id}/${lock ? 'lock' : 'unlock'}`, { method: 'POST' });
            toast(data.message || 'Đã cập nhật khóa kỳ.');
            await loadEvSnapshots();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadEvAnalysis() {
        const panel = $('#evaluation-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang phân tích KPI…</div>';
        try {
            evState.analysis = (await api('/danh-gia/analysis?ky=' + encodeURIComponent(evState.analysisKy))).data;
            renderEvAnalysis();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderEvAnalysis() {
        const panel = $('#evaluation-panel');
        if (!panel) return;
        const a = evState.analysis || { summary: [], rows: [] };
        const summaryRows = (a.summary || []).map((r) => `<tr>
            <td><b>${esc(r.kpi_ma)}</b><small class="cell-sub">${esc(r.kpi_ten)}</small></td>
            <td class="num">${formatNumber(r.so_ky)}</td>
            <td class="num">${formatNumber(r.tot)}</td>
            <td class="num">${formatNumber(r.trong_nguong)}</td>
            <td class="num">${formatNumber(r.can_cai_thien)}</td>
            <td class="num">${formatNumber(r.chua_du_du_lieu)}</td>
            <td class="num">${formatNumber(r.so_hanh_dong)} / ${formatNumber(r.so_nhan_xet)}</td>
        </tr>`).join('');
        const detailRows = (a.rows || []).map((r) => `<tr>
            <td><b>${esc(r.kpi_ma)}</b><small class="cell-sub">${esc(r.kpi_ten)}</small></td>
            <td>${badge(r.doi_tuong, 'kpi_scope')}<small class="cell-sub">${esc(r.doi_tuong_ten || '—')}</small></td>
            <td class="num">${evValueCell(r.gia_tri, r.don_vi)}</td>
            <td class="num">${r.nguong_canh_bao === null ? '—' : formatNumber(r.nguong_canh_bao, 2)}</td>
            <td class="num">${r.chenh_lech === null ? '—' : formatNumber(r.chenh_lech, 2)}</td>
            <td>${badge(r.trang_thai_du_lieu, 'kpi_data_state')}</td>
            <td>${badge(r.danh_gia, 'kpi_eval')}</td>
            <td class="num">${formatNumber(r.so_hanh_dong)} / ${formatNumber(r.so_nhan_xet)}</td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <label class="inline-field">Kỳ <input id="ev-ana-ky" type="month" value="${esc(evState.analysisKy)}"></label>
                <button class="btn btn-sm btn-primary" type="button" data-ev="apply-analysis">Phân tích</button>
            </div>
            <div class="ws-toolbar-actions">${refreshBtn('ev')}</div>
        </div>
        ${evStatsStrip()}
        <div class="ws-callout is-info">${esc(a.ghi_chu || 'Kết quả dùng để phân tích nguyên nhân và cải tiến; hệ thống không tự xếp hạng, không kết luận sai phạm và không tính thưởng/phạt.')}</div>
        <div class="ws-analysis-grid">
            <section>
                <h4 class="ws-subtitle">Tổng hợp theo chỉ số</h4>
                ${table([{ label: 'Chỉ số' }, { label: 'Số kỳ', num: true }, { label: 'Tốt', num: true }, { label: 'Trong ngưỡng', num: true }, { label: 'Cần cải thiện', num: true }, { label: 'Chưa đủ dữ liệu', num: true }, { label: 'HĐ / nhận xét', num: true }], summaryRows, { empty: 'Chưa có dữ liệu phân tích trong kỳ.' })}
            </section>
            <section>
                <h4 class="ws-subtitle">Chi tiết theo đối tượng</h4>
                ${table([{ label: 'Chỉ số' }, { label: 'Đối tượng' }, { label: 'Giá trị', num: true }, { label: 'Ngưỡng', num: true }, { label: 'Chênh lệch', num: true }, { label: 'Dữ liệu' }, { label: 'Đánh giá' }, { label: 'HĐ / nhận xét', num: true }], detailRows, { empty: 'Chưa có kỳ chỉ số trong kỳ này.' })}
            </section>
        </div>`;
    }

    async function loadEvImprovements() {
        const panel = $('#evaluation-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải hành động cải tiến…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(evState.impFilter).forEach(([key, value]) => { if (value !== '') query.set(key, value); });
            const data = await api('/danh-gia/improvements?' + query.toString());
            evState.imps = data.data?.rows || [];
            evState.canManageImps = !!data.data?.can_manage;
            await loadEvStats();
            renderEvImprovements();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderEvImprovements() {
        const panel = $('#evaluation-panel');
        if (!panel) return;
        const f = evState.impFilter;
        const rows = evState.imps.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.van_de)}</small></td>
            <td><span class="cell-sub">${esc(r.kpi_ma || '—')}</span></td>
            <td>${esc(r.nguoi_phu_trach_ten || '—')}</td>
            <td>${formatDate(r.han_xu_ly)}</td>
            <td>${badge(r.trang_thai, 'improvement_state')}</td>
            <td class="num"><span class="cell-sub">${esc(r.ket_qua_truoc || '—')}</span>${r.ket_qua_sau ? `<br>${esc(r.ket_qua_sau)}` : ''}</td>
            <td class="num">
                ${evState.canManageImps ? `<button class="icon-btn" type="button" data-ev="edit-imp" data-id="${r.id}" title="Cập nhật">${icon('edit')}</button>` : ''}
                ${evState.canManageImps && r.trang_thai === 'DE_XUAT' ? `<button class="icon-btn" type="button" data-ev="delete-imp" data-id="${r.id}" title="Xóa">${icon('trash')}</button>` : ''}
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="ev-imp-q" type="search" placeholder="Tìm mã, vấn đề, nguyên nhân…" value="${esc(f.q)}">
                <select id="ev-imp-status">${evSelect('improvement_state', f.trang_thai, 'Mọi trạng thái')}</select>
                <select id="ev-imp-kpi"><option value="">Mọi chỉ số</option>${evKpiFilterOptions(f.kpi_definition_id)}</select>
                <button class="btn btn-sm btn-primary" type="button" data-ev="apply-imp-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('ev')}
                ${evState.canManageImps ? `<button class="btn btn-sm btn-outline" type="button" data-ev="add-improvement">${icon('plus')} Tạo hành động</button>` : ''}
            </div>
        </div>
        ${evStatsStrip()}
        <p class="ws-kpi-note">Hành động cải tiến ghi nhận vấn đề, nguyên nhân, phương án và kết quả trước/sau. Không có trường thưởng/phạt hay xếp hạng.</p>
        ${table([{ label: 'Hành động' }, { label: 'Chỉ số' }, { label: 'Phụ trách' }, { label: 'Hạn xử lý' }, { label: 'Trạng thái' }, { label: 'Kết quả trước / sau', num: true }, { label: '' }], rows, { empty: 'Chưa có hành động cải tiến phù hợp.' })}`;
    }

    function openEvImprovementForm() {
        formModal({
            title: 'Tạo hành động cải tiến',
            eyebrow: 'Module 12 · Nhóm 18',
            wide: true,
            intro: 'Cần nêu rõ vấn đề và phương án. Kết quả trước được lấy từ kỳ chỉ số nếu có gắn kèm.',
            fields: [
                { name: 'kpi_definition_id', label: 'Chỉ số', type: 'select', options: evKpiOptions(), required: true },
                { name: 'nguoi_phu_trach_id', label: 'Người phụ trách', type: 'select', options: evUserOptions() },
                { name: 'han_xu_ly', label: 'Hạn xử lý', type: 'date' },
                { name: 'van_de', label: 'Vấn đề', type: 'textarea', full: true, required: true },
                { name: 'nguyen_nhan', label: 'Nguyên nhân', type: 'textarea', full: true },
                { name: 'phuong_an', label: 'Phương án', type: 'textarea', full: true, required: true },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            submitText: 'Tạo hành động',
            onSubmit: async (payload) => {
                const data = await api('/danh-gia/improvements', { method: 'POST', body: payload });
                toast(data.message || 'Đã tạo hành động cải tiến.');
                await loadEvImprovements();
            },
        });
    }

    function openEvImprovementUpdate(row) {
        if (!row) return;
        const stateOptions = {
            DE_XUAT: 'Đề xuất', DANG_LAM: 'Đang thực hiện', CHO_KET_QUA: 'Chờ kết quả',
            HOAN_THANH: 'Hoàn thành', HUY: 'Đã hủy',
        };
        formModal({
            title: `Cập nhật ${row.ma}`,
            eyebrow: 'Hành động cải tiến',
            wide: true,
            fields: [
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: stateOptions, value: row.trang_thai, required: true },
                { name: 'ngay_hoan_thanh', label: 'Ngày hoàn thành', type: 'date', value: row.ngay_hoan_thanh || '' },
                { name: 'ket_qua_sau', label: 'Kết quả sau cải tiến', type: 'textarea', full: true, value: row.ket_qua_sau || '', help: 'Bắt buộc khi chuyển sang Hoàn thành.' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row.ghi_chu || '' },
            ],
            submitText: 'Cập nhật',
            onSubmit: async (payload) => {
                const data = await api('/danh-gia/improvements/' + row.id, { method: 'PUT', body: payload });
                toast(data.message || 'Đã cập nhật hành động.');
                await loadEvImprovements();
            },
        });
    }

    async function deleteEvImprovement(id) {
        const ok = await confirmAction({ title: 'Xóa hành động', text: 'Chỉ hành động còn ở trạng thái Đề xuất mới được xóa.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const data = await api('/danh-gia/improvements/' + id, { method: 'DELETE' });
            toast(data.message || 'Đã xóa hành động.');
            await loadEvImprovements();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadEvNotes() {
        const panel = $('#evaluation-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải nhận xét…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(evState.noteFilter).forEach(([key, value]) => { if (value !== '') query.set(key, value); });
            const data = await api('/danh-gia/notes?' + query.toString());
            evState.notes = data.data?.rows || [];
            await loadEvStats();
            renderEvNotes();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderEvNotes() {
        const panel = $('#evaluation-panel');
        if (!panel) return;
        const f = evState.noteFilter;
        const rows = evState.notes.map((r) => `<tr>
            <td><b>${esc(r.kpi_ma || '—')}</b><small class="cell-sub">${esc(r.kpi_ten || '')}</small></td>
            <td>${esc(r.nhan_xet)}<small class="cell-sub">Căn cứ: ${esc(r.can_cu || '—')}</small></td>
            <td>${esc(r.nguoi_danh_gia_ten || '—')}</td>
            <td>${formatDateTime(r.thoi_diem)}</td>
            <td>${badge(r.quyen_xem, 'note_visibility')}</td>
            <td class="num"><button class="icon-btn" type="button" data-ev="delete-note" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="ev-note-q" type="search" placeholder="Tìm nhận xét, căn cứ…" value="${esc(f.q)}">
                <select id="ev-note-kpi"><option value="">Mọi chỉ số</option>${evKpiFilterOptions(f.kpi_definition_id)}</select>
                <select id="ev-note-vis">${evSelect('note_visibility', f.quyen_xem, 'Mọi quyền xem')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-ev="apply-note-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('ev')}
                <button class="btn btn-sm btn-outline" type="button" data-ev="add-note">${icon('plus')} Ghi nhận xét</button>
            </div>
        </div>
        ${evStatsStrip()}
        <p class="ws-kpi-note">Nhận xét phải có căn cứ, không kết luận suông. Nội dung nhạy cảm chỉ hiển thị theo quyền xem.</p>
        ${table([{ label: 'Chỉ số' }, { label: 'Nhận xét / căn cứ' }, { label: 'Người đánh giá' }, { label: 'Thời điểm' }, { label: 'Quyền xem' }, { label: '' }], rows, { empty: 'Chưa có nhận xét phù hợp.' })}`;
    }

    function openEvNoteForm() {
        formModal({
            title: 'Ghi nhận xét đánh giá',
            eyebrow: 'Module 12 · Nhóm 18',
            wide: true,
            intro: 'Nhận xét phải kèm căn cứ dữ liệu. Hệ thống không có trường tiền thưởng, xếp hạng hoặc quỹ thưởng.',
            fields: [
                { name: 'kpi_definition_id', label: 'Chỉ số', type: 'select', options: evKpiOptions(), required: true },
                { name: 'quyen_xem', label: 'Quyền xem', type: 'select', options: optionRows('note_visibility'), value: 'NOI_BO' },
                { name: 'nhan_xet', label: 'Nhận xét', type: 'textarea', full: true, required: true },
                { name: 'can_cu', label: 'Căn cứ', type: 'textarea', full: true, required: true },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            submitText: 'Ghi nhận xét',
            onSubmit: async (payload) => {
                const data = await api('/danh-gia/notes', { method: 'POST', body: payload });
                toast(data.message || 'Đã ghi nhận xét.');
                await loadEvNotes();
            },
        });
    }

    async function deleteEvNote(id) {
        const ok = await confirmAction({ title: 'Xóa nhận xét', text: 'Nhận xét sẽ bị ẩn khỏi danh sách nhưng vẫn được lưu vết trong nhật ký hệ thống.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const data = await api('/danh-gia/notes/' + id, { method: 'DELETE' });
            toast(data.message || 'Đã xóa nhận xét.');
            await loadEvNotes();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    /* ---------------------------------------------------------------------
       Module 13 · Báo cáo & hỗ trợ quyết định (Nhóm 19)
       --------------------------------------------------------------------- */
    const anState = {
        tab: 'dashboard', lookups: null, stats: null,
        dash: null, dashTemplate: '', dashKy: monthStr(),
        alerts: [], alertFilter: { q: '', trang_thai: 'MO', muc_do: '', ky: '' },
        forecast: null,
        templates: [], canManageTemplates: false,
        widgets: [], canManageWidgets: false, canAddWidget: false,
        widgetFilter: { q: '', dashboard_template_id: '', loai: '', bat_buoc: '', trang_thai: '' },
        reports: [], reportKey: '', reportDetail: null, reportFrom: '', reportTo: '',
    };

    const anTemplateOptions = () => Object.fromEntries((anState.lookups?.templates || []).map((t) => [t.id, `${t.ma} · ${t.ten}`]));
    const anKpiOptions = () => Object.fromEntries((anState.lookups?.definitions || []).map((d) => [d.id, `${d.ma} · ${d.ten}`]));
    const anModuleOptions = () => Object.fromEntries((anState.lookups?.modules || []).map((m) => [m.key, m.title]));

    function initAnalytics() {
        $('#analytics-tabs')?.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            anState.tab = tab.dataset.tab;
            $$('#analytics-tabs [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            loadAnalyticsPanel();
        });

        $('#analytics-panel')?.addEventListener('click', (event) => {
            const action = event.target.closest('[data-an]');
            if (!action) return;
            const name = action.dataset.an;
            const id = Number(action.dataset.id);
            if (name === 'refresh') loadAnalyticsPanel();
            if (name === 'dashboard-load') {
                anState.dashTemplate = $('#an-template')?.value || '';
                anState.dashKy = $('#an-ky')?.value || monthStr();
                loadAnDashboard();
            }
            if (name === 'dashboard-config') openAnConfigForm();
            if (name === 'drilldown') openAnDrilldown(Number(action.dataset.snapshot));
            if (name === 'export') downloadAnCsv(Number(action.dataset.snapshot));
            if (name === 'apply-alert-filter') {
                anState.alertFilter = {
                    q: $('#an-alert-q')?.value.trim() || '',
                    trang_thai: $('#an-alert-status')?.value || '',
                    muc_do: $('#an-alert-level')?.value || '',
                    ky: $('#an-alert-ky')?.value || '',
                };
                loadAnAlerts();
            }
            if (name === 'compute-alerts') computeAnAlerts();
            if (name === 'ack-alert') ackAnAlert(id);
            if (name === 'resolve-alert') resolveAnAlert(id);
            if (name === 'dismiss-alert') dismissAnAlert(id);
            if (name === 'template-new') openAnTemplateForm();
            if (name === 'template-edit') openAnTemplateForm(id);
            if (name === 'template-delete') deleteAnTemplate(id);
            if (name === 'apply-widget-filter') {
                anState.widgetFilter = {
                    q: $('#an-widget-q')?.value.trim() || '',
                    dashboard_template_id: $('#an-widget-template')?.value || '',
                    loai: $('#an-widget-type')?.value || '',
                    bat_buoc: $('#an-widget-required')?.value || '',
                    trang_thai: $('#an-widget-status')?.value || '',
                };
                loadAnWidgets();
            }
            if (name === 'widget-new') openAnWidgetForm();
            if (name === 'widget-edit') openAnWidgetForm(id);
            if (name === 'widget-delete') deleteAnWidget(id);
            if (name === 'report-view') loadAnReport();
        });

        loadAnalyticsLookups().finally(() => loadAnalyticsPanel());
    }

    async function loadAnalyticsLookups() {
        try {
            anState.lookups = (await api('/phan-tich/lookups')).data || null;
        } catch (error) {
            anState.lookups = null;
        }
    }

    function loadAnalyticsPanel() {
        if (anState.tab === 'alerts') return loadAnAlerts();
        if (anState.tab === 'forecast') return loadAnForecast();
        if (anState.tab === 'templates') return loadAnTemplates();
        if (anState.tab === 'widgets') return loadAnWidgets();
        if (anState.tab === 'reports') return loadAnReports();
        return loadAnDashboard();
    }

    async function loadAnStats() {
        try {
            anState.stats = (await api('/phan-tich/stats')).data;
        } catch (error) { /* optional */ }
    }

    function anStatsStrip() {
        const s = anState.stats || {};
        return `<div class="ws-stat-strip">
            ${statTile('Mẫu dashboard', String(s.mau_dashboard ?? 0), `${s.widget ?? 0} widget · ${s.cau_hinh ?? 0} cấu hình`)}
            ${statTile('Cảnh báo mở', String(s.canh_bao_mo ?? 0), `${s.canh_bao_nghiem_trong ?? 0} nghiêm trọng`)}
            ${statTile('Thực tế / dự báo', `${s.thuc_te ?? 0} / ${s.du_bao ?? 0}`, `${s.tam_tinh ?? 0} tạm tính · ${s.thieu_du_lieu ?? 0} thiếu dữ liệu`)}
            ${statTile('Ngày làm mới', s.ngay_lam_moi ? formatDate(s.ngay_lam_moi) : '—', 'Dữ liệu KPI gần nhất')}
        </div>`;
    }

    function anSelect(set, selected = '', empty = 'Tất cả') {
        return `<option value="">${esc(empty)}</option>` + Object.entries(optionRows(set)).map(([v, l]) => `<option value="${v}" ${String(v) === String(selected) ? 'selected' : ''}>${esc(l)}</option>`).join('');
    }

    async function loadAnDashboard() {
        const panel = $('#analytics-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải bảng điều khiển…</div>';
        try {
            const query = new URLSearchParams();
            if (anState.dashTemplate) query.set('dashboard_template_id', anState.dashTemplate);
            if (anState.dashKy) query.set('ky', anState.dashKy);
            anState.dash = (await api('/phan-tich/dashboard?' + query.toString())).data;
            if (anState.dash?.template?.id) anState.dashTemplate = anState.dash.template.id;
            await loadAnStats();
            renderAnDashboard();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function anWidgetCard(w) {
        const size = ['VUA', 'RONG'].includes(w.kich_thuoc) ? ` is-${String(w.kich_thuoc).toLowerCase()}` : '';
        const missing = w.gia_tri === null || w.gia_tri === undefined;
        const value = missing
            ? '<span class="ws-widget-value is-missing">Thiếu dữ liệu</span>'
            : `<span class="ws-widget-value">${formatNumber(w.gia_tri, 2)}${w.don_vi ? ` <small>${esc(w.don_vi)}</small>` : ''}</span>`;
        const series = (w.series || []).length
            ? `<table class="ws-mini-table"><thead><tr><th>Kỳ</th><th class="num">Giá trị</th><th>Dữ liệu</th></tr></thead><tbody>${w.series.map((s) => `<tr><td>${esc(s.ky)}</td><td class="num">${s.gia_tri === null ? '—' : formatNumber(s.gia_tri, 2)}</td><td>${badge(s.trang_thai_du_lieu, 'kpi_data_state')}</td></tr>`).join('')}</tbody></table>`
            : '';
        return `<article class="ws-widget-card${size}">
            <div class="ws-widget-head">
                <div><span class="eyebrow">${esc(w.kpi_ma || labelOf('widget_type', w.loai))}</span><h3>${esc(w.ten)}</h3></div>
                ${w.bat_buoc ? '<span class="badge tone-amber">Bắt buộc</span>' : ''}
            </div>
            ${value}
            <div class="ws-widget-meta">
                ${badge(w.trang_thai_du_lieu, 'kpi_data_state')}
                ${w.ngay_lam_moi ? `<span>Làm mới ${formatDate(w.ngay_lam_moi)}</span>` : ''}
                ${w.canh_bao ? '<span class="badge tone-red">Vượt ngưỡng</span>' : ''}
            </div>
            ${w.thong_diep ? `<p class="ws-widget-note">${esc(w.thong_diep)}</p>` : ''}
            ${series}
            <div class="ws-widget-foot">
                ${w.can_drilldown && w.drilldown_snapshot_id ? `<button class="btn btn-xs btn-outline" type="button" data-an="drilldown" data-snapshot="${w.drilldown_snapshot_id}">${icon('eye')} Chi tiết nguồn</button>` : ''}
                ${w.can_drilldown && w.drilldown_snapshot_id ? `<button class="btn btn-xs btn-ghost" type="button" data-an="export" data-snapshot="${w.drilldown_snapshot_id}">${icon('download')} CSV</button>` : ''}
            </div>
        </article>`;
    }

    function renderAnDashboard() {
        const panel = $('#analytics-panel');
        if (!panel) return;
        const d = anState.dash || {};
        const templateOptions = `<option value="">Theo vai trò / mặc định</option>` + Object.entries(anTemplateOptions()).map(([v, l]) => `<option value="${v}" ${String(v) === String(anState.dashTemplate) ? 'selected' : ''}>${esc(l)}</option>`).join('');
        const toolbar = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="an-template">${templateOptions}</select>
                <input id="an-ky" type="month" value="${esc(anState.dashKy)}">
                <button class="btn btn-sm btn-primary" type="button" data-an="dashboard-load">Xem dashboard</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('an')}
                ${d.can_configure ? `<button class="btn btn-sm btn-outline" type="button" data-an="dashboard-config">Tùy chỉnh</button>` : ''}
            </div>
        </div>`;

        if (!d.template) {
            panel.innerHTML = toolbar + anStatsStrip() + `<div class="ws-callout">${esc(d.thong_diep || 'Chưa có mẫu dashboard cho vai trò này.')}</div>
                <div class="panel-empty">Giám đốc/quản trị viên cần tạo mẫu dashboard, widget và KPI bắt buộc trước khi sử dụng.</div>`;
            return;
        }

        const widgets = (d.widgets || []).map(anWidgetCard).join('');
        const alerts = (d.alerts || []).map((a) => `<tr><td><b>${esc(a.tieu_de)}</b><small class="cell-sub">${esc(a.thong_diep || '')}</small></td><td>${badge(a.muc_do, 'alert_level')}</td><td>${badge(a.trang_thai, 'alert_state')}</td><td>${formatDateTime(a.ngay_tao)}</td></tr>`).join('');
        panel.innerHTML = toolbar + anStatsStrip() + `
            <div class="ws-callout is-info">Mẫu: <b>${esc(d.template.ten)}</b> · Kỳ ${esc(d.ky)} · Ngày làm mới ${d.ngay_lam_moi ? formatDate(d.ngay_lam_moi) : '—'}. KPI bắt buộc không thể ẩn. Giá trị thiếu hiển thị "Thiếu dữ liệu", không phải 0.</div>
            ${widgets ? `<div class="ws-widget-grid">${widgets}</div>` : '<div class="panel-empty">Mẫu dashboard chưa có widget phù hợp quyền của bạn.</div>'}
            <h4 class="ws-subtitle" style="padding:0 14px">Cảnh báo đang mở</h4>
            <div style="padding:0 14px 14px">${table([{ label: 'Cảnh báo' }, { label: 'Mức độ' }, { label: 'Trạng thái' }, { label: 'Ngày tạo' }], alerts, { empty: 'Không có cảnh báo đang mở.' })}</div>`;
    }

    function openAnConfigForm() {
        const d = anState.dash;
        if (!d?.template) return toast('Chưa có mẫu dashboard để tùy chỉnh.', 'error');
        const hidden = new Set((d.config?.an_widget || []).map(String));
        const items = (d.widgets || []).map((w) => {
            if (!w.id) {
                return `<label class="field check-field"><input type="checkbox" checked disabled> <span>${esc(w.ten)} <span class="badge tone-amber">Bắt buộc</span></span></label>`;
            }
            const key = String(w.id);
            const required = !!w.bat_buoc;
            const checked = required || !hidden.has(key);
            return `<label class="field check-field"><input type="checkbox" data-widget="${esc(key)}" ${checked ? 'checked' : ''} ${required ? 'disabled' : ''}> <span>${esc(w.ten)} ${required ? '<span class="badge tone-amber">Bắt buộc</span>' : ''}</span></label>`;
        }).join('');
        const wrap = openModal({
            title: 'Tùy chỉnh dashboard cá nhân',
            eyebrow: 'Module 13 · Nhóm 19',
            wide: true,
            body: `<p class="ws-form-intro">Bố cục và widget ẩn được lưu theo tài khoản. KPI/widget bắt buộc do Giám đốc quy định luôn hiển thị, không thể ẩn.</p><div class="form-grid">${items || '<p class="ws-kpi-note">Chưa có widget.</p>'}</div>`,
            footer: `<button class="btn btn-ghost" type="button" data-close>Hủy</button><button class="btn btn-primary" type="button" data-save>Tùy chỉnh</button>`,
        });
        if (!wrap) return;
        $('[data-save]', wrap).addEventListener('click', async () => {
            const visible = [];
            const hide = [];
            $$('[data-widget]', wrap).forEach((cb) => {
                const key = cb.dataset.widget;
                if (cb.disabled || cb.checked) visible.push(key);
                else hide.push(key);
            });
            try {
                const data = await api('/phan-tich/dashboard/config', {
                    method: 'POST',
                    body: {
                        dashboard_template_id: d.template.id,
                        bo_cuc: visible,
                        an_widget: hide,
                        bo_loc: d.config?.bo_loc || {},
                    },
                });
                closeModal(false);
                toast(data.message || 'Đã lưu tùy chỉnh dashboard.');
                await loadAnDashboard();
            } catch (error) {
                toast(error.message, 'error');
            }
        });
    }

    async function openAnDrilldown(snapshotId) {
        try {
            const data = (await api('/phan-tich/drilldown/' + snapshotId)).data;
            const columns = data.columns || [];
            const rows = (data.rows || []).map((row) => `<tr>${columns.map((column, index) => {
                const value = Object.values(row)[index];
                if (value === null || value === undefined || value === '') return '<td>—</td>';
                return `<td>${esc(value)}</td>`;
            }).join('')}</tr>`).join('');
            const wrap = openModal({
                title: `${data.snapshot.kpi_ma} · ${data.snapshot.ky}`,
                eyebrow: 'Drill-down dữ liệu nguồn',
                wide: true,
                body: `<div class="ws-facts">
                    <div><dt>Nguồn</dt><dd>${esc(data.nguon)}</dd></div>
                    <div><dt>Phạm vi</dt><dd>${esc(labelOf('kpi_scope', data.pham_vi))}</dd></div>
                    <div><dt>Trạng thái dữ liệu</dt><dd>${badge(data.trang_thai_du_lieu, 'kpi_data_state')}</dd></div>
                    <div><dt>Ngày làm mới</dt><dd>${formatDate(data.ngay_lam_moi)}</dd></div>
                    <div><dt>Số dòng</dt><dd>${formatNumber(data.total)}</dd></div>
                    <div><dt>Quyền xuất</dt><dd>${data.can_export ? 'Được phép' : 'Không'}</dd></div>
                </div>
                ${columns.length ? table(columns.map((label) => ({ label })), rows, { empty: 'Không có dòng nguồn.' }) : '<p class="ws-kpi-note">Chưa có bảng nguồn chi tiết.</p>'}`,
                footer: `<button class="btn btn-ghost" type="button" data-close>Đóng</button><button class="btn btn-outline" type="button" data-export>${icon('download')} Xuất CSV</button>`,
            });
            if (!wrap) return;
            $('[data-export]', wrap)?.addEventListener('click', () => downloadAnCsv(snapshotId));
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function downloadAnCsv(snapshotId) {
        try {
            const headers = { Accept: 'text/csv' };
            if (TOKEN) headers.Authorization = `Bearer ${TOKEN}`;
            const response = await fetch(`${API_BASE}/phan-tich/export/${snapshotId}`, { headers });
            if (!response.ok) throw new Error('Không thể xuất dữ liệu hoặc bạn không có quyền.');
            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const anchor = document.createElement('a');
            anchor.href = url;
            anchor.download = `chi-tiet-kpi-${snapshotId}.csv`;
            document.body.appendChild(anchor);
            anchor.click();
            anchor.remove();
            URL.revokeObjectURL(url);
            toast('Đã xuất dữ liệu CSV.');
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadAnAlerts() {
        const panel = $('#analytics-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải cảnh báo…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(anState.alertFilter).forEach(([key, value]) => { if (value !== '') query.set(key, value); });
            const data = (await api('/phan-tich/alerts?' + query.toString())).data;
            anState.alerts = data?.rows || [];
            anState.canResolveAlerts = !!data?.can_resolve;
            await loadAnStats();
            renderAnAlerts();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderAnAlerts() {
        const panel = $('#analytics-panel');
        if (!panel) return;
        const f = anState.alertFilter;
        const rows = anState.alerts.map((a) => `<tr>
            <td><b>${esc(a.ma)}</b><small class="cell-sub">${esc(a.tieu_de)}<br>${esc(a.thong_diep || '')}</small></td>
            <td><span class="cell-sub">${esc(a.kpi_ma || '—')}</span></td>
            <td>${badge(a.muc_do, 'alert_level')}</td>
            <td>${badge(a.trang_thai, 'alert_state')}</td>
            <td>${formatDateTime(a.ngay_tao)}</td>
            <td class="num">
                ${a.trang_thai === 'MO' ? `<button class="icon-btn" type="button" data-an="ack-alert" data-id="${a.id}" title="Đã xem">${icon('eye')}</button>` : ''}
                ${anState.canResolveAlerts && ['MO', 'DA_XEM'].includes(a.trang_thai) ? `<button class="icon-btn" type="button" data-an="resolve-alert" data-id="${a.id}" title="Xử lý">${icon('check')}</button>` : ''}
                ${anState.canResolveAlerts && ['MO', 'DA_XEM'].includes(a.trang_thai) ? `<button class="icon-btn" type="button" data-an="dismiss-alert" data-id="${a.id}" title="Bỏ qua">${icon('close')}</button>` : ''}
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="an-alert-q" type="search" placeholder="Tìm mã, tiêu đề, thông điệp…" value="${esc(f.q)}">
                <select id="an-alert-status">${anSelect('alert_state', f.trang_thai, 'Mọi trạng thái')}</select>
                <select id="an-alert-level">${anSelect('alert_level', f.muc_do, 'Mọi mức độ')}</select>
                <input id="an-alert-ky" type="month" value="${esc(f.ky)}">
                <button class="btn btn-sm btn-primary" type="button" data-an="apply-alert-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('an')}
                ${anState.canResolveAlerts ? `<button class="btn btn-sm btn-outline" type="button" data-an="compute-alerts">${icon('alert')} Tính cảnh báo</button>` : ''}
            </div>
        </div>
        ${anStatsStrip()}
        <p class="ws-kpi-note">Cảnh báo chỉ tạo từ kỳ chỉ số thực tế/tạm tính có giá trị và ngưỡng. Không dùng dữ liệu thiếu để suy diễn.</p>
        ${table([{ label: 'Cảnh báo' }, { label: 'Chỉ số' }, { label: 'Mức độ' }, { label: 'Trạng thái' }, { label: 'Ngày tạo' }, { label: '' }], rows, { empty: 'Không có cảnh báo phù hợp.' })}`;
    }

    async function computeAnAlerts() {
        const ok = await confirmAction({ title: 'Tính cảnh báo', text: 'Hệ thống so sánh giá trị KPI kỳ hiện tại với ngưỡng và tạo/cập nhật cảnh báo đang mở.', okText: 'Tính' });
        if (!ok) return;
        try {
            const data = await api('/phan-tich/alerts/compute', { method: 'POST' });
            toast(data.message || 'Đã tính cảnh báo.');
            await loadAnAlerts();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function ackAnAlert(id) {
        try {
            const data = await api(`/phan-tich/alerts/${id}/ack`, { method: 'POST' });
            toast(data.message || 'Đã đánh dấu đã xem.');
            await loadAnAlerts();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function resolveAnAlert(id) {
        formModal({
            title: 'Xử lý cảnh báo',
            eyebrow: 'Bắt buộc ghi chú',
            fields: [{ name: 'ghi_chu', label: 'Ghi chú xử lý', type: 'textarea', full: true, required: true }],
            submitText: 'Xác nhận xử lý',
            onSubmit: async (payload) => {
                const data = await api(`/phan-tich/alerts/${id}/resolve`, { method: 'POST', body: payload });
                toast(data.message || 'Đã ghi nhận xử lý.');
                await loadAnAlerts();
            },
        });
    }

    async function dismissAnAlert(id) {
        formModal({
            title: 'Bỏ qua cảnh báo',
            eyebrow: 'Bắt buộc ghi chú',
            fields: [{ name: 'ghi_chu', label: 'Lý do bỏ qua', type: 'textarea', full: true, required: true }],
            submitText: 'Bỏ qua',
            onSubmit: async (payload) => {
                const data = await api(`/phan-tich/alerts/${id}/dismiss`, { method: 'POST', body: payload });
                toast(data.message || 'Đã bỏ qua cảnh báo.');
                await loadAnAlerts();
            },
        });
    }

    async function loadAnForecast() {
        const panel = $('#analytics-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tính dự báo…</div>';
        try {
            anState.forecast = (await api('/phan-tich/forecast')).data;
            await loadAnStats();
            renderAnForecast();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderAnForecast() {
        const panel = $('#analytics-panel');
        if (!panel) return;
        const f = anState.forecast || { co_so_du_lieu: [] };
        const rows = (f.co_so_du_lieu || []).map((m) => `<tr>
            <td>${esc(m.ky)}</td>
            <td class="num">${m.gia_tri === null ? '<span class="cell-muted">Thiếu dữ liệu</span>' : formatMoney(m.gia_tri)}</td>
            <td class="num">${formatNumber(m.so_don)}</td>
            <td>${badge(m.trang_thai_du_lieu, 'kpi_data_state')}</td>
            <td>${formatDate(m.ngay_du_lieu)}</td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group"><span class="eyebrow">Phương pháp: ${esc(f.phuong_phap || '—')}</span></div>
            <div class="ws-toolbar-actions">${refreshBtn('an')}</div>
        </div>
        ${anStatsStrip()}
        <div class="ws-facts" style="margin:14px">
            <div><dt>Giá trị dự báo</dt><dd>${f.du_bao === null ? 'Chưa đủ dữ liệu' : formatMoney(f.du_bao)}</dd></div>
            <div><dt>Trạng thái dữ liệu</dt><dd>${badge(f.trang_thai_du_lieu, 'kpi_data_state')}</dd></div>
            <div><dt>Độ tin cậy</dt><dd>${f.do_tin_cay === null ? '—' : `${formatNumber(f.do_tin_cay)}%`}</dd></div>
            <div><dt>Ngày làm mới</dt><dd>${formatDate(f.ngay_lam_moi)}</dd></div>
            <div><dt>Thiếu dữ liệu</dt><dd>${f.du_lieu_thieu ? 'Có' : 'Không'}</dd></div>
        </div>
        <div class="ws-callout ${f.du_lieu_thieu ? '' : 'is-info'}">${esc(f.thong_diep || '')}</div>
        <h4 class="ws-subtitle" style="padding:0 14px">Cơ sở dữ liệu 6 tháng</h4>
        <div style="padding:0 14px 14px">${table([{ label: 'Kỳ' }, { label: 'Doanh thu', num: true }, { label: 'Số đơn', num: true }, { label: 'Dữ liệu' }, { label: 'Ngày dữ liệu' }], rows, { empty: 'Chưa có dữ liệu đơn hàng.' })}</div>`;
    }

    async function loadAnTemplates() {
        const panel = $('#analytics-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải mẫu dashboard…</div>';
        try {
            const data = (await api('/phan-tich/templates')).data;
            anState.templates = data?.rows || [];
            anState.canManageTemplates = !!data?.can_manage;
            await loadAnStats();
            renderAnTemplates();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderAnTemplates() {
        const panel = $('#analytics-panel');
        if (!panel) return;
        const rows = anState.templates.map((t) => `<tr>
            <td><b>${esc(t.ma)}</b><small class="cell-sub">${esc(t.ten)}</small></td>
            <td>${badge(t.vai_tro === 'ALL' ? 'ALL' : t.vai_tro, 'dashboard_role')}</td>
            <td>${Number(t.la_mac_dinh) ? '<span class="badge tone-green">Mặc định</span>' : '<span class="cell-muted">—</span>'}</td>
            <td class="num">${formatNumber(t.so_widget)}<small class="cell-sub">${formatNumber(t.so_bat_buoc)} bắt buộc</small></td>
            <td class="num">${formatNumber(t.so_cau_hinh)}</td>
            <td>${badge(t.trang_thai, 'active')}</td>
            <td class="num">
                ${anState.canManageTemplates ? `<button class="icon-btn" type="button" data-an="template-edit" data-id="${t.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn" type="button" data-an="template-delete" data-id="${t.id}" title="Xóa/ngừng">${icon('trash')}</button>` : ''}
            </td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group"><span class="eyebrow">Mẫu dashboard theo vai trò, KPI bắt buộc luôn hiển thị</span></div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('an')}
                ${anState.canManageTemplates ? `<button class="btn btn-sm btn-outline" type="button" data-an="template-new">${icon('plus')} Thêm mẫu</button>` : ''}
            </div>
        </div>
        ${anStatsStrip()}
        ${table([{ label: 'Mẫu dashboard' }, { label: 'Vai trò' }, { label: 'Mặc định' }, { label: 'Widget', num: true }, { label: 'Cấu hình', num: true }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có mẫu dashboard.' })}`;
    }

    function openAnTemplateForm(id = null) {
        const row = id ? anState.templates.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật mẫu dashboard' : 'Thêm mẫu dashboard',
            eyebrow: 'Module 13 · Nhóm 19',
            wide: true,
            intro: 'Chỉ Giám đốc/quản trị viên được thiết lập mẫu. Mỗi vai trò có thể có một mẫu mặc định.',
            fields: [
                { name: 'ma', label: 'Mã mẫu', required: true, value: row?.ma || '' },
                { name: 'ten', label: 'Tên mẫu', required: true, value: row?.ten || '' },
                { name: 'vai_tro', label: 'Vai trò', type: 'select', options: optionRows('dashboard_role'), value: row?.vai_tro || 'ALL' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: optionRows('active'), value: row?.trang_thai || 'HOAT_DONG' },
                { name: 'mo_ta', label: 'Mô tả', type: 'textarea', full: true, value: row?.mo_ta || '' },
                { name: 'la_mac_dinh', label: 'Mẫu mặc định cho vai trò', type: 'checkbox', value: row?.la_mac_dinh || 0 },
            ],
            submitText: 'Lưu mẫu',
            onSubmit: async (payload) => {
                const data = await api(row ? `/phan-tich/templates/${row.id}` : '/phan-tich/templates', {
                    method: row ? 'PUT' : 'POST',
                    body: payload,
                });
                toast(data.message || 'Đã lưu mẫu dashboard.');
                await loadAnalyticsLookups();
                await loadAnTemplates();
            },
        });
    }

    async function deleteAnTemplate(id) {
        const ok = await confirmAction({ title: 'Xóa mẫu dashboard', text: 'Mẫu đang được dùng sẽ chuyển sang tạm dừng thay vì xóa.', okText: 'Xác nhận', danger: true });
        if (!ok) return;
        try {
            const data = await api('/phan-tich/templates/' + id, { method: 'DELETE' });
            toast(data.message || 'Đã xử lý mẫu dashboard.');
            await loadAnalyticsLookups();
            await loadAnTemplates();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadAnWidgets() {
        const panel = $('#analytics-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải widget…</div>';
        try {
            const query = new URLSearchParams();
            Object.entries(anState.widgetFilter).forEach(([key, value]) => { if (value !== '') query.set(key, value); });
            const data = (await api('/phan-tich/widgets?' + query.toString())).data;
            anState.widgets = data?.rows || [];
            anState.canManageWidgets = !!data?.can_manage;
            anState.canAddWidget = !!data?.can_add_widget;
            await loadAnStats();
            renderAnWidgets();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderAnWidgets() {
        const panel = $('#analytics-panel');
        if (!panel) return;
        const f = anState.widgetFilter;
        const rows = anState.widgets.map((w) => `<tr>
            <td><b>${esc(w.ma)}</b><small class="cell-sub">${esc(w.ten)}</small></td>
            <td><span class="cell-sub">${esc(w.template_ten || 'Dùng chung')}</span></td>
            <td>${badge(w.loai, 'widget_type')}</td>
            <td><span class="cell-sub">${esc(w.kpi_ma || '—')}</span></td>
            <td>${badge(w.kich_thuoc, 'widget_size')}</td>
            <td>${Number(w.bat_buoc) ? '<span class="badge tone-amber">Bắt buộc</span>' : '<span class="cell-muted">—</span>'}</td>
            <td>${Number(w.nhay_cam) ? '<span class="badge tone-red">Nhạy cảm</span>' : '<span class="cell-muted">—</span>'}</td>
            <td>${esc(w.bang_drilldown || '—')}</td>
            <td>${badge(w.trang_thai, 'active')}</td>
            <td class="num">
                ${anState.canManageWidgets ? `<button class="icon-btn" type="button" data-an="widget-edit" data-id="${w.id}" title="Sửa">${icon('edit')}</button>` : ''}
                ${anState.canManageWidgets ? `<button class="icon-btn" type="button" data-an="widget-delete" data-id="${w.id}" title="Xóa">${icon('trash')}</button>` : ''}
            </td>
        </tr>`).join('');
        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="an-widget-q" type="search" placeholder="Tìm mã, tên widget…" value="${esc(f.q)}">
                <select id="an-widget-template"><option value="">Mọi mẫu</option>${Object.entries(anTemplateOptions()).map(([v, l]) => `<option value="${v}" ${String(v) === String(f.dashboard_template_id) ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <select id="an-widget-type">${anSelect('widget_type', f.loai, 'Mọi loại')}</select>
                <select id="an-widget-required"><option value="">Bắt buộc?</option><option value="1" ${f.bat_buoc === '1' ? 'selected' : ''}>Bắt buộc</option><option value="0" ${f.bat_buoc === '0' ? 'selected' : ''}>Không</option></select>
                <select id="an-widget-status">${anSelect('active', f.trang_thai, 'Mọi trạng thái')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-an="apply-widget-filter">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('an')}
                ${anState.canAddWidget ? `<button class="btn btn-sm btn-outline" type="button" data-an="widget-new">${icon('plus')} Thêm widget</button>` : ''}
            </div>
        </div>
        ${anStatsStrip()}
        <p class="ws-kpi-note">Widget bắt buộc không được xóa hoặc ẩn. Drill-down/excel kiểm quyền module, vai trò và phạm vi ở backend.</p>
        ${table([{ label: 'Widget' }, { label: 'Mẫu' }, { label: 'Loại' }, { label: 'KPI' }, { label: 'Kích thước' }, { label: 'Bắt buộc' }, { label: 'Nhạy cảm' }, { label: 'Drill-down' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có widget phù hợp.' })}`;
    }

    function openAnWidgetForm(id = null) {
        const row = id ? anState.widgets.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật widget' : 'Thêm widget dashboard',
            eyebrow: 'Module 13 · Nhóm 19',
            wide: true,
            intro: 'Widget bắt buộc chỉ do Giám đốc/quản trị viên đặt. Bảng drill-down phải là bảng nguồn được hệ thống hỗ trợ.',
            fields: [
                { name: 'dashboard_template_id', label: 'Mẫu dashboard', type: 'select', options: anTemplateOptions(), value: row?.dashboard_template_id || '' },
                { name: 'ma', label: 'Mã widget', required: true, value: row?.ma || '' },
                { name: 'ten', label: 'Tên widget', required: true, value: row?.ten || '' },
                { name: 'loai', label: 'Loại', type: 'select', options: optionRows('widget_type'), value: row?.loai || 'KPI' },
                { name: 'kpi_definition_id', label: 'Chỉ số KPI', type: 'select', options: anKpiOptions(), value: row?.kpi_definition_id || '' },
                { name: 'kich_thuoc', label: 'Kích thước', type: 'select', options: optionRows('widget_size'), value: row?.kich_thuoc || 'NHO' },
                { name: 'thu_tu', label: 'Thứ tự', type: 'number', value: row?.thu_tu ?? 0 },
                { name: 'bang_drilldown', label: 'Bảng drill-down', type: 'select', options: { lenh: 'Lệnh sản xuất', nhat_ky_cong: 'Nhật ký giờ công', kiem_tra: 'Kiểm tra', chi_phi: 'Chi phí', ban_giao: 'Bàn giao', don_hang: 'Đơn hàng', ho_so_phat_sinh: 'Hồ sơ phát sinh', lenh_nhu_cau: 'Nhu cầu lệnh' }, value: row?.bang_drilldown || '' },
                { name: 'quyen_drilldown', label: 'Phân hệ kiểm quyền', type: 'select', options: anModuleOptions(), value: row?.quyen_drilldown || '' },
                { name: 'vai_tro_drilldown', label: 'Vai trò drill-down', help: 'Danh sách mã vai trò cách nhau dấu phẩy, ví dụ ADMIN,QUAN_LY.' , value: row?.vai_tro_drilldown || '' },
                { name: 'bo_loc', label: 'Bộ lọc mặc định', value: row?.bo_loc || '' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: optionRows('active'), value: row?.trang_thai || 'HOAT_DONG' },
                { name: 'bat_buoc', label: 'Widget bắt buộc (chỉ quản trị viên)', type: 'checkbox', value: row?.bat_buoc || 0 },
                { name: 'nhay_cam', label: 'Dữ liệu nhạy cảm', type: 'checkbox', value: row?.nhay_cam || 0 },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: 'Lưu widget',
            onSubmit: async (payload) => {
                const data = await api(row ? `/phan-tich/widgets/${row.id}` : '/phan-tich/widgets', {
                    method: row ? 'PUT' : 'POST',
                    body: payload,
                });
                toast(data.message || 'Đã lưu widget.');
                await loadAnWidgets();
            },
        });
    }

    async function deleteAnWidget(id) {
        const ok = await confirmAction({ title: 'Xóa widget', text: 'Widget bắt buộc không được xóa. Widget đã xóa sẽ ẩn tham chiếu drill-down.', okText: 'Xóa', danger: true });
        if (!ok) return;
        try {
            const data = await api('/phan-tich/widgets/' + id, { method: 'DELETE' });
            toast(data.message || 'Đã xóa widget.');
            await loadAnWidgets();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    async function loadAnReports() {
        const panel = $('#analytics-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải báo cáo vận hành…</div>';
        try {
            if (!anState.reports.length) {
                const data = await api('/reports');
                anState.reports = data.reports || [];
            }
            if (!anState.reportKey && anState.reports.length) anState.reportKey = anState.reports[0].key;
            await loadAnReport(true);
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    async function loadAnReport(initial = false) {
        const panel = $('#analytics-panel');
        const select = $('#an-report-key');
        if (select) anState.reportKey = select.value;
        const from = $('#an-report-from');
        if (from) anState.reportFrom = from.value;
        const to = $('#an-report-to');
        if (to) anState.reportTo = to.value;
        if (!anState.reportKey) { if (panel) panel.innerHTML = '<div class="panel-empty">Chưa có báo cáo vận hành.</div>'; return; }
        if (panel && initial) panel.innerHTML = '<div class="ws-loading">Đang tải báo cáo…</div>';
        try {
            const query = new URLSearchParams();
            if (anState.reportFrom) query.set('date_from', anState.reportFrom);
            if (anState.reportTo) query.set('date_to', anState.reportTo);
            anState.reportDetail = await api(`/reports/${anState.reportKey}?${query.toString()}`);
            renderAnReport();
        } catch (error) {
            toast(error.message, 'error');
        }
    }

    function renderAnReport() {
        const panel = $('#analytics-panel');
        if (!panel) return;
        const r = anState.reportDetail || { columns: [], rows: [] };
        const options = anState.reports.map((item) => `<option value="${item.key}" ${item.key === anState.reportKey ? 'selected' : ''}>${esc(item.title)}</option>`).join('');
        const head = (r.columns || []).map((c) => `<th class="${['money', 'number', 'percent'].includes(c.type) ? 'num' : ''}">${esc(c.label)}</th>`).join('');
        const body = (r.rows || []).map((row) => `<tr>${(r.columns || []).map((c) => {
            const value = row[c.name];
            let text = value === null || value === undefined || value === '' ? '—' : esc(value);
            if (c.type === 'money') text = formatMoney(value);
            else if (c.type === 'percent') text = value === null || value === undefined || value === '' ? '—' : `${formatNumber(value, 1)}%`;
            else if (c.type === 'number') text = formatNumber(value);
            return `<td class="${['money', 'number', 'percent'].includes(c.type) ? 'num' : ''}">${text}</td>`;
        }).join('')}</tr>`).join('');
        const totals = (r.columns || []).map((c) => {
            if (!['money', 'number'].includes(c.type)) return '<td></td>';
            const value = r.totals?.[c.name] ?? 0;
            return `<td class="num"><b>${c.type === 'money' ? formatMoney(value) : formatNumber(value)}</b></td>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="an-report-key">${options}</select>
                <label class="inline-field">Từ <input id="an-report-from" type="date" value="${esc(anState.reportFrom)}"></label>
                <label class="inline-field">Đến <input id="an-report-to" type="date" value="${esc(anState.reportTo)}"></label>
                <button class="btn btn-sm btn-primary" type="button" data-an="report-view">Xem báo cáo</button>
            </div>
            <div class="ws-toolbar-actions"><span class="eyebrow">Tạo lúc ${formatDateTime(r.generated_at)}</span></div>
        </div>
        <div class="panel-head" style="padding:14px 14px 0"><div><span class="eyebrow">Báo cáo vận hành</span><h3 style="margin:3px 0">${esc(r.title || '—')}</h3><p class="cell-sub">${esc(r.desc || '')}</p></div></div>
        <div style="padding:0 14px 14px">
            <div class="ws-table-wrap"><table class="ws-table"><thead><tr>${head}</tr></thead><tbody>${body || `<tr><td colspan="${(r.columns || []).length || 1}" class="ws-empty-cell">Không có dữ liệu phù hợp.</td></tr>`}</tbody><tfoot><tr>${totals}</tr></tfoot></table></div>
        </div>
        <p class="ws-kpi-note">Báo cáo vận hành lấy dữ liệu trực tiếp; dòng trống biểu thị chưa phát sinh, không phải số 0 đã xác nhận.</p>`;
    }

    /* =====================================================================
       Module 14 — Mô hình kinh doanh nội bộ & cơ cấu chi phí
       ===================================================================== */
    const intState = {
        tab: 'prices', lookups: null, analysis: null,
        quotes: [], costs: [], acceptances: [], refs: [], categories: [], estimates: [], policies: [], scenarios: [],
        quoteFilter: { q: '', trang_thai: '', ben_giao: '' },
        costFilter: { q: '', ky: '', pham_vi: '', loai_chi_phi: '' },
        refFilter: { q: '', ky: '' },
        ky: '',
    };

    function initInternal() {
        intState.ky = monthStr();
        intState.costFilter.ky = intState.ky;
        intState.refFilter.ky = intState.ky;
        bindWsTabs('#internal-tabs', intState, loadInternalPanel);
        $('#internal-panel')?.addEventListener('click', (event) => {
            const el = event.target.closest('[data-int]');
            if (!el) return;
            const name = el.dataset.int;
            const id = Number(el.dataset.id);
            if (name === 'refresh') loadInternalPanel();
            if (name === 'apply-quotes') {
                intState.quoteFilter = {
                    q: $('#int-q')?.value.trim() || '',
                    trang_thai: $('#int-q-status')?.value || '',
                    ben_giao: $('#int-q-side')?.value || '',
                };
                loadIntQuotes();
            }
            if (name === 'new-quote') openIntQuoteForm();
            if (name === 'edit-quote') openIntQuoteForm(id);
            if (name === 'quote-detail') openIntQuoteDetail(id);
            if (name === 'submit-quote') intAction('/noi-bo/quotes/' + id + '/submit', 'Đã trình duyệt giá nội bộ.');
            if (name === 'approve-quote') openIntApprove(id);
            if (name === 'return-quote') reasonModal({ title: 'Trả sửa giá nội bộ', onSubmit: (p) => intAction('/noi-bo/quotes/' + id + '/return', null, p) });
            if (name === 'reject-quote') reasonModal({ title: 'Từ chối giá nội bộ', onSubmit: (p) => intAction('/noi-bo/quotes/' + id + '/reject', null, p) });
            if (name === 'revise-quote') confirmAction({ title: 'Tạo phiên bản giá mới', text: 'Phiên bản cũ vẫn được giữ để đối chiếu.', okText: 'Tạo phiên bản' }).then((ok) => ok && intAction('/noi-bo/quotes/' + id + '/revise', 'Đã tạo phiên bản mới.'));
            if (name === 'delete-quote') confirmAction({ title: 'Xóa giá nội bộ', text: 'Giá nháp/trả sửa sẽ bị chuyển vào trạng thái đã xóa.', danger: true, okText: 'Xóa' }).then((ok) => ok && intAction('/noi-bo/quotes/' + id, 'Đã xóa giá nội bộ.', null, 'DELETE'));
            if (name === 'apply-analysis') {
                intState.ky = $('#int-ana-ky')?.value || monthStr();
                loadIntAnalysis();
            }
            if (name === 'new-cost') openIntCostForm();
            if (name === 'edit-cost') openIntCostForm(id);
            if (name === 'approve-cost') intAction('/noi-bo/costs/' + id + '/approve', 'Đã duyệt chi phí.');
            if (name === 'reject-cost') reasonModal({ title: 'Từ chối chi phí', onSubmit: (p) => intAction('/noi-bo/costs/' + id + '/reject', null, p) });
            if (name === 'delete-cost') confirmAction({ title: 'Xóa chi phí', text: 'Chi phí sẽ bị ẩn khỏi báo cáo.', danger: true, okText: 'Xóa' }).then((ok) => ok && intAction('/noi-bo/costs/' + id, 'Đã xóa chi phí.', null, 'DELETE'));
            if (name === 'apply-costs') {
                intState.costFilter = {
                    q: $('#int-cost-q')?.value.trim() || '',
                    ky: $('#int-cost-ky')?.value || '',
                    pham_vi: $('#int-cost-scope')?.value || '',
                    loai_chi_phi: $('#int-cost-type')?.value || '',
                };
                loadIntCosts();
            }
            if (name === 'add-acceptance') openIntAcceptanceForm();
            if (name === 'apply-refs') {
                intState.refFilter = { q: $('#int-ref-q')?.value.trim() || '', ky: $('#int-ref-ky')?.value || '' };
                loadIntReferences();
            }
            if (name === 'new-ref') openIntRefForm();
            if (name === 'edit-ref') openIntRefForm(id);
            if (name === 'delete-ref') confirmAction({ title: 'Xóa tham chiếu', text: 'Tham chiếu thương mại sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && intAction('/noi-bo/references/' + id, 'Đã xóa tham chiếu.', null, 'DELETE'));
            if (name === 'new-cat') openIntCatForm();
            if (name === 'edit-cat') openIntCatForm(id);
            if (name === 'delete-cat') confirmAction({ title: 'Xóa nhóm chi phí', text: 'Nhóm chi phí sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && intAction('/noi-bo/categories/' + id, 'Đã xóa nhóm chi phí.', null, 'DELETE'));
            if (name === 'new-est') openIntEstForm();
            if (name === 'edit-est') openIntEstForm(id);
            if (name === 'delete-est') confirmAction({ title: 'Xóa dòng dự toán', text: 'Dòng dự toán sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && intAction('/noi-bo/estimates/' + id, 'Đã xóa dòng dự toán.', null, 'DELETE'));
            if (name === 'new-scenario') openIntScenarioForm();
            if (name === 'delete-scenario') confirmAction({ title: 'Xóa kịch bản', text: 'Kịch bản cơ cấu sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && intAction('/noi-bo/scenarios/' + id, 'Đã xóa kịch bản.', null, 'DELETE'));
            if (name === 'new-policy') openIntPolicyForm();
            if (name === 'edit-policy') openIntPolicyForm(id);
            if (name === 'delete-policy') confirmAction({ title: 'Xóa chính sách biên', text: 'Chính sách sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && intAction('/noi-bo/policies/' + id, 'Đã xóa chính sách.', null, 'DELETE'));
        });
        loadInternalLookups().finally(loadInternalPanel);
    }

    function bindWsTabs(rootSelector, state, onChange) {
        const nav = $(rootSelector);
        if (!nav) return;
        nav.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (!tab) return;
            state.tab = tab.dataset.tab;
            $$(rootSelector + ' [data-tab]').forEach((el) => el.classList.toggle('is-active', el === tab));
            onChange();
        });
    }

    function pairMap(rows, labelFn) {
        const out = { '': '— Không chọn —' };
        (rows || []).forEach((r) => { out[r.id] = labelFn(r); });
        return out;
    }

    async function loadInternalLookups() {
        try { intState.lookups = (await api('/noi-bo/lookups')).data || null; } catch (error) { intState.lookups = null; }
    }

    function loadInternalPanel() {
        if (intState.tab === 'analysis') return loadIntAnalysis();
        if (intState.tab === 'costs') return loadIntCosts();
        if (intState.tab === 'references') return loadIntReferences();
        if (intState.tab === 'structure') return loadIntStructure();
        if (intState.tab === 'policies') return loadIntPolicies();
        return loadIntQuotes();
    }

    async function intAction(path, message, body = null, method = 'POST') {
        try {
            const res = await api(path, { method, body });
            toast(message || res.message || 'Đã cập nhật.');
            await loadInternalLookups();
            loadInternalPanel();
            return res;
        } catch (error) {
            toast(error.message, 'error');
            throw error;
        }
    }

    function intSelect(set, selected, empty = 'Tất cả') {
        return `<option value="">${esc(empty)}</option>` + Object.entries(optionRows(set)).map(([v, l]) => `<option value="${v}" ${String(v) === String(selected) ? 'selected' : ''}>${esc(l)}</option>`).join('');
    }

    async function loadIntQuotes() {
        const panel = $('#internal-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải giá giao nội bộ…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(intState.quoteFilter).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [quotes, analysis] = await Promise.all([
                api('/noi-bo/quotes?' + qs.toString()),
                api('/noi-bo/analysis?ky=' + encodeURIComponent(intState.ky)),
            ]);
            intState.quotes = quotes.data?.rows || [];
            intState.analysis = analysis.data || null;
            renderIntQuotes();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function intStatsStrip() {
        const a = intState.analysis || {};
        return `<div class="ws-stat-strip">
            ${statTile('Doanh thu nội bộ', formatMoney(a.doanh_thu_noi_bo || 0), 'Ghi nhận một lần')}
            ${statTile('Chi phí xưởng', formatMoney(a.chi_phi_xuong || 0), 'Đã duyệt trong kỳ')}
            ${statTile('Lợi nhuận xưởng', formatMoney(a.loi_nhuan_xuong || 0), a.ty_suat_xuong === null ? 'Không có doanh thu' : formatNumber(a.ty_suat_xuong, 2) + '%')}
            ${statTile('Lợi nhuận toàn Là Mộc', a.loi_nhuan_toan_lm === null ? 'Chưa đủ dữ liệu' : formatMoney(a.loi_nhuan_toan_lm), a.co_du_lieu_vp ? 'Đã có tham chiếu VP' : 'Thiếu dữ liệu VP')}
        </div>`;
    }

    function renderIntQuotes() {
        const panel = $('#internal-panel');
        if (!panel) return;
        const f = intState.quoteFilter;
        const rows = intState.quotes.map((r) => {
            const acts = [];
            if (['NHAP', 'TRA_SUA', 'TU_CHOI'].includes(r.trang_thai)) {
                acts.push(`<button class="icon-btn" type="button" data-int="edit-quote" data-id="${r.id}" title="Sửa">${icon('edit')}</button>`);
                acts.push(`<button class="btn btn-sm btn-outline" type="button" data-int="submit-quote" data-id="${r.id}">Trình duyệt</button>`);
                acts.push(`<button class="icon-btn" type="button" data-int="delete-quote" data-id="${r.id}" title="Xóa">${icon('trash')}</button>`);
            }
            if (r.trang_thai === 'CHO_DUYET') {
                acts.push(`<button class="btn btn-sm btn-primary" type="button" data-int="approve-quote" data-id="${r.id}">Duyệt</button>`);
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-int="return-quote" data-id="${r.id}">Trả sửa</button>`);
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-int="reject-quote" data-id="${r.id}">Từ chối</button>`);
            }
            if (r.trang_thai === 'DA_DUYET') {
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-int="revise-quote" data-id="${r.id}">Phiên bản mới</button>`);
            }
            acts.push(`<button class="icon-btn" type="button" data-int="quote-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>`);
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.don_hang_ma || r.lenh_ma || 'Không gắn đơn')}</small></td>
                <td>${badge(r.ben_giao, 'internal_party')} → ${badge(r.ben_nhan, 'internal_party')}</td>
                <td class="num">${formatNumber(r.so_luong, 3)}</td>
                <td class="num">${formatMoney(r.gia_de_xuat)}</td>
                <td class="num">${formatMoney(r.gia_duyet)}</td>
                <td class="num">v${formatNumber(r.phien_ban)}</td>
                <td>${badge(r.trang_thai, 'internal_price_state')}</td>
                <td class="num">${formatDate(r.ngay_ap_dung)}</td>
                <td class="num">${acts.join(' ')}</td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="int-q" type="search" placeholder="Tìm mã, phạm vi, đơn/lệnh…" value="${esc(f.q)}">
                <select id="int-q-status">${intSelect('internal_price_state', f.trang_thai, 'Mọi trạng thái')}</select>
                <select id="int-q-side">${intSelect('internal_party', f.ben_giao, 'Mọi bên giao')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-int="apply-quotes">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('int')}
                <button class="btn btn-sm btn-outline" type="button" data-int="new-quote">${icon('plus')} Giá nội bộ</button>
            </div>
        </div>
        ${intStatsStrip()}
        <p class="ws-kpi-note">Giá giao nội bộ chỉ phân chia lợi ích giữa Xưởng và Văn phòng; không cộng trùng doanh thu toàn Là Mộc.</p>
        ${table([{ label: 'Mã / Đơn' }, { label: 'Bên giao → nhận' }, { label: 'SL', num: true }, { label: 'Giá đề xuất', num: true }, { label: 'Giá duyệt', num: true }, { label: 'Bản', num: true }, { label: 'Trạng thái' }, { label: 'Áp dụng', num: true }, { label: '' }], rows, { empty: 'Chưa có giá giao nội bộ phù hợp.' })}`;
    }

    function openIntQuoteForm(id = null) {
        const row = id ? intState.quotes.find((r) => Number(r.id) === Number(id)) : null;
        const lk = intState.lookups || {};
        formModal({
            title: row ? 'Cập nhật giá giao nội bộ' : 'Tạo giá giao nội bộ',
            eyebrow: 'Module 14 · Nhóm 02',
            wide: true,
            intro: 'Giá đã duyệt dùng để ghi nhận doanh thu nội bộ một lần theo lượng nghiệm thu; không thay thế doanh thu thương mại.',
            fields: [
                { name: 'don_hang_id', label: 'Đơn hàng', type: 'select', options: pairMap(lk.orders, (o) => o.ma + ' · ' + (o.khach_hang_ten || '')) , value: row?.don_hang_id || '' },
                { name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', options: pairMap(lk.work_orders, (w) => w.ma + ' · ' + (w.muc_dich || '')), value: row?.lenh_id || '' },
                { name: 'ben_giao', label: 'Bên giao', type: 'select', options: optionRows('internal_party'), value: row?.ben_giao || 'XUONG', required: true },
                { name: 'ben_nhan', label: 'Bên nhận', type: 'select', options: optionRows('internal_party'), value: row?.ben_nhan || 'VP', required: true },
                { name: 'so_luong', label: 'Số lượng', type: 'number', value: row?.so_luong ?? '', required: true },
                { name: 'gia_de_xuat', label: 'Giá đề xuất', type: 'money', value: row?.gia_de_xuat ?? '', required: true },
                { name: 'ngay_ap_dung', label: 'Ngày áp dụng', type: 'date', value: row?.ngay_ap_dung || '' },
                { name: 'pham_vi', label: 'Phạm vi', value: row?.pham_vi || '' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: row ? 'Lưu thay đổi' : 'Tạo giá nháp',
            onSubmit: async (payload) => {
                const res = await api(row ? '/noi-bo/quotes/' + row.id : '/noi-bo/quotes', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu giá nội bộ.');
                await loadInternalLookups();
                loadIntQuotes();
            },
        });
    }

    async function openIntQuoteDetail(id) {
        try {
            const data = (await api('/noi-bo/quotes/' + id)).data;
            const q = data.quote;
            const approvals = (data.approvals || []).map((r) => `<tr><td>${badge(r.quyet_dinh, 'approval_decision')}</td><td>${esc(r.nguoi_duyet_ten || '—')}</td><td class="num">${formatMoney(r.gia_duyet)}</td><td>${esc(r.y_kien || '—')}</td></tr>`).join('');
            const acc = (data.acceptances || []).map((r) => `<tr><td>${esc(r.ma)}</td><td class="num">${formatNumber(r.so_luong, 3)}</td><td class="num">${formatMoney(r.gia_tri)}</td><td>${formatDate(r.ngay_chap_nhan)}</td><td>${badge(r.trang_thai, 'acceptance_state')}</td></tr>`).join('');
            openModal({
                title: q.ma + ' · Giá giao nội bộ',
                eyebrow: 'Module 14 · Chi tiết',
                wide: true,
                body: `<div class="ws-facts">
                    <div><dt>Bên giao / nhận</dt><dd>${esc(labelOf('internal_party', q.ben_giao))} → ${esc(labelOf('internal_party', q.ben_nhan))}</dd></div>
                    <div><dt>Trạng thái</dt><dd>${badge(q.trang_thai, 'internal_price_state')}</dd></div>
                    <div><dt>Số lượng</dt><dd>${formatNumber(q.so_luong, 3)}</dd></div>
                    <div><dt>Giá đề xuất / duyệt</dt><dd>${formatMoney(q.gia_de_xuat)} / ${formatMoney(q.gia_duyet)}</dd></div>
                    <div><dt>Đã nghiệm thu</dt><dd>${formatNumber(data.so_luong_da_nghiem_thu, 3)}</dd></div>
                    <div><dt>Còn lại</dt><dd>${data.so_luong_con_lai === null ? 'Không giới hạn' : formatNumber(data.so_luong_con_lai, 3)}</dd></div>
                    <div><dt>Đơn / lệnh</dt><dd>${esc(q.don_hang_ma || '—')} / ${esc(q.lenh_ma || '—')}</dd></div>
                    <div><dt>Người đề xuất</dt><dd>${esc(q.nguoi_de_xuat_ten || '—')}</dd></div>
                </div>
                <h4 class="ws-subtitle">Lịch sử phê duyệt</h4>
                ${table([{ label: 'Quyết định' }, { label: 'Người duyệt' }, { label: 'Giá duyệt', num: true }, { label: 'Ý kiến' }], approvals, { empty: 'Chưa có phê duyệt.' })}
                <h4 class="ws-subtitle">Nghiệm thu nội bộ</h4>
                ${table([{ label: 'Mã' }, { label: 'SL', num: true }, { label: 'Giá trị', num: true }, { label: 'Ngày' }, { label: 'Trạng thái' }], acc, { empty: 'Chưa có nghiệm thu.' })}`,
            });
        } catch (error) { toast(error.message, 'error'); }
    }

    function openIntApprove(id) {
        const row = intState.quotes.find((r) => Number(r.id) === Number(id));
        formModal({
            title: 'Duyệt giá giao nội bộ',
            eyebrow: 'Bắt buộc khóa snapshot',
            fields: [
                { name: 'gia_duyet', label: 'Giá duyệt', type: 'money', required: true, value: row?.gia_de_xuat || '' },
                { name: 'y_kien', label: 'Ý kiến duyệt', type: 'textarea', full: true },
            ],
            submitText: 'Phê duyệt',
            onSubmit: async (payload) => {
                const res = await api('/noi-bo/quotes/' + id + '/approve', { method: 'POST', body: payload });
                toast(res.message || 'Đã duyệt giá nội bộ.');
                loadIntQuotes();
            },
        });
    }

    async function loadIntAnalysis() {
        const panel = $('#internal-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tính P&L nội bộ…</div>';
        try {
            const a = (await api('/noi-bo/analysis?ky=' + encodeURIComponent(intState.ky))).data;
            intState.analysis = a;
            const periods = (intState.lookups?.periods || []).map((p) => `<option value="${p}" ${p === intState.ky ? 'selected' : ''}>${p}</option>`).join('');
            const structure = (a.co_cau || []).map((r) => `<tr><td>${esc(r.ten)}</td><td class="num">${formatMoney(r.so_tien)}</td><td class="num">${r.ty_trong === null ? 'Không áp dụng' : formatNumber(r.ty_trong, 2) + '%'}</td></tr>`).join('');
            const warnings = (a.canh_bao || []).map((w) => `<li>${esc(w)}</li>`).join('');
            panel.innerHTML = `<div class="ws-toolbar">
                <div class="ws-toolbar-group">
                    <label class="inline-field">Kỳ <select id="int-ana-ky">${periods || `<option value="${intState.ky}">${intState.ky}</option>`}</select></label>
                    <button class="btn btn-sm btn-primary" type="button" data-int="apply-analysis">Tính lại</button>
                </div>
                <div class="ws-toolbar-actions">${refreshBtn('int')}</div>
            </div>
            ${intStatsStrip()}
            <div class="ws-facts">
                <div><dt>Doanh thu thương mại</dt><dd>${formatMoney(a.doanh_thu_thuong_mai || 0)}</dd></div>
                <div><dt>Doanh thu nội bộ (một lần)</dt><dd>${formatMoney(a.doanh_thu_noi_bo || 0)}</dd></div>
                <div><dt>Chi phí Văn phòng</dt><dd>${formatMoney(a.chi_phi_vp || 0)}</dd></div>
                <div><dt>Tổng chi phí</dt><dd>${formatMoney(a.tong_chi_phi || 0)}</dd></div>
                <div><dt>Lợi nhuận Văn phòng</dt><dd>${a.loi_nhuan_vp === null ? 'Chưa đủ dữ liệu' : formatMoney(a.loi_nhuan_vp)}</dd></div>
                <div><dt>Biên toàn Là Mộc</dt><dd>${a.ty_suat_toan_lm === null ? 'Không áp dụng' : formatNumber(a.ty_suat_toan_lm, 2) + '%'}</dd></div>
            </div>
            ${warnings ? `<div class="form-alert is-warning"><ul class="ws-warn-list">${warnings}</ul></div>` : ''}
            <h4 class="ws-subtitle">Cơ cấu chi phí tham chiếu (theo doanh thu thương mại)</h4>
            ${table([{ label: 'Loại chi phí' }, { label: 'Số tiền', num: true }, { label: 'Tỷ trọng', num: true }], structure, { empty: 'Chưa có chi phí đã duyệt trong kỳ.' })}
            <p class="ws-kpi-note">Tỷ trọng chỉ là tham chiếu, không phải ngưỡng cứng. Doanh thu bằng 0 thì tỷ trọng hiển thị "Không áp dụng", không chia cho 0.</p>`;
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    async function loadIntCosts() {
        const panel = $('#internal-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải chi phí nội bộ…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(intState.costFilter).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [costs, acc, quotes] = await Promise.all([
                api('/noi-bo/costs?' + qs.toString()),
                api('/noi-bo/acceptances'),
                api('/noi-bo/quotes'),
            ]);
            intState.costs = costs.data?.rows || [];
            intState.acceptances = acc.data?.rows || [];
            intState.quotes = quotes.data?.rows || [];
            renderIntCosts();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderIntCosts() {
        const panel = $('#internal-panel');
        if (!panel) return;
        const f = intState.costFilter;
        const costRows = intState.costs.map((r) => {
            const acts = [];
            if (r.trang_thai !== 'DA_DUYET') {
                acts.push(`<button class="btn btn-sm btn-primary" type="button" data-int="approve-cost" data-id="${r.id}">Duyệt</button>`);
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-int="reject-cost" data-id="${r.id}">Từ chối</button>`);
                acts.push(`<button class="icon-btn" type="button" data-int="edit-cost" data-id="${r.id}" title="Sửa">${icon('edit')}</button>`);
            }
            acts.push(`<button class="icon-btn" type="button" data-int="delete-cost" data-id="${r.id}" title="Xóa">${icon('trash')}</button>`);
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.nguon_chung_tu || '')}</small></td>
                <td>${badge(r.loai_chi_phi, 'cost_line_type')}</td>
                <td>${badge(r.pham_vi, 'cost_scope')}</td>
                <td class="num">${formatMoney(r.so_tien)}</td>
                <td>${esc(r.ky)}</td>
                <td>${formatDate(r.ngay_ghi_nhan)}</td>
                <td>${badge(r.trang_thai, 'record')}</td>
                <td class="num">${acts.join(' ')}</td>
            </tr>`;
        }).join('');
        const accRows = intState.acceptances.map((r) => `<tr>
            <td>${esc(r.ma)}</td><td>${esc(r.gia_ma || '—')}</td><td>${esc(r.don_hang_ma || '—')}</td>
            <td class="num">${formatNumber(r.so_luong, 3)}</td><td class="num">${formatMoney(r.gia_tri)}</td>
            <td>${formatDate(r.ngay_chap_nhan)}</td><td>${badge(r.trang_thai, 'acceptance_state')}</td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="int-cost-q" type="search" placeholder="Tìm mã, chứng từ…" value="${esc(f.q)}">
                <input class="ws-search" id="int-cost-ky" type="month" value="${esc(f.ky)}">
                <select id="int-cost-scope">${intSelect('cost_scope', f.pham_vi, 'Mọi phạm vi')}</select>
                <select id="int-cost-type">${intSelect('cost_line_type', f.loai_chi_phi, 'Mọi loại')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-int="apply-costs">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                <button class="btn btn-sm btn-outline" type="button" data-int="new-cost">${icon('plus')} Chi phí</button>
                <button class="btn btn-sm btn-outline" type="button" data-int="add-acceptance">${icon('plus')} Nghiệm thu nội bộ</button>
            </div>
        </div>
        <h4 class="ws-subtitle">Chi phí nội bộ</h4>
        ${table([{ label: 'Mã / chứng từ' }, { label: 'Loại' }, { label: 'Phạm vi' }, { label: 'Số tiền', num: true }, { label: 'Kỳ' }, { label: 'Ngày ghi nhận' }, { label: 'Trạng thái' }, { label: '' }], costRows, { empty: 'Chưa có chi phí phù hợp.' })}
        <h4 class="ws-subtitle">Nghiệm thu nội bộ (doanh thu ghi nhận một lần)</h4>
        ${table([{ label: 'Mã' }, { label: 'Giá nội bộ' }, { label: 'Đơn hàng' }, { label: 'SL', num: true }, { label: 'Giá trị', num: true }, { label: 'Ngày' }, { label: 'Trạng thái' }], accRows, { empty: 'Chưa có nghiệm thu.' })}`;
    }

    function openIntCostForm(id = null) {
        const row = id ? intState.costs.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật chi phí nội bộ' : 'Ghi nhận chi phí nội bộ',
            eyebrow: 'Module 14 · Nhóm 03',
            wide: true,
            fields: [
                { name: 'loai_chi_phi', label: 'Loại chi phí', type: 'select', options: optionRows('cost_line_type'), value: row?.loai_chi_phi || 'NVL', required: true },
                { name: 'pham_vi', label: 'Phạm vi', type: 'select', options: optionRows('cost_scope'), value: row?.pham_vi || 'XUONG', required: true },
                { name: 'doi_tuong', label: 'Đối tượng', type: 'select', options: optionRows('cost_object'), value: row?.doi_tuong || 'LENH' },
                { name: 'so_tien', label: 'Số tiền', type: 'money', required: true, value: row?.so_tien ?? '' },
                { name: 'ky', label: 'Kỳ (YYYY-MM)', value: row?.ky || intState.ky, required: true },
                { name: 'ngay_ghi_nhan', label: 'Ngày ghi nhận', type: 'date', value: row?.ngay_ghi_nhan || '' },
                { name: 'nguon_chung_tu', label: 'Nguồn chứng từ', value: row?.nguon_chung_tu || '' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: 'Lưu chi phí',
            onSubmit: async (payload) => {
                const res = await api(row ? '/noi-bo/costs/' + row.id : '/noi-bo/costs', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu chi phí.');
                loadIntCosts();
            },
        });
    }

    function openIntAcceptanceForm() {
        const approved = intState.quotes.filter((q) => q.trang_thai === 'DA_DUYET');
        if (!approved.length) { toast('Chưa có giá nội bộ đã duyệt để nghiệm thu.', 'error'); return; }
        formModal({
            title: 'Ghi nghiệm thu nội bộ',
            eyebrow: 'Doanh thu ghi nhận một lần',
            wide: true,
            intro: 'Chỉ nghiệm thu theo giá đã duyệt; số lượng lũy kế không vượt số lượng của giá.',
            fields: [
                { name: 'noi_bo_gia_id', label: 'Giá nội bộ đã duyệt', type: 'select', options: pairMap(approved, (q) => q.ma + ' · ' + q.ben_giao + '→' + q.ben_nhan), required: true },
                { name: 'so_luong', label: 'Số lượng nghiệm thu', type: 'number', required: true },
                { name: 'ngay_chap_nhan', label: 'Ngày chấp nhận', type: 'date', value: new Date().toISOString().slice(0, 10) },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            submitText: 'Ghi nghiệm thu',
            onSubmit: async (payload) => {
                const res = await api('/noi-bo/acceptances', { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi nghiệm thu.');
                loadIntCosts();
            },
        });
    }

    async function loadIntReferences() {
        const panel = $('#internal-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải tham chiếu thương mại…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(intState.refFilter).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [refs, analysis] = await Promise.all([
                api('/noi-bo/references?' + qs.toString()),
                api('/noi-bo/analysis?ky=' + encodeURIComponent(intState.ky)),
            ]);
            intState.refs = refs.data?.rows || [];
            intState.analysis = analysis.data || null;
            renderIntReferences();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderIntReferences() {
        const panel = $('#internal-panel');
        if (!panel) return;
        const f = intState.refFilter;
        const periods = (intState.lookups?.periods || []).map((p) => `<option value="${p}" ${p === f.ky ? 'selected' : ''}>${p}</option>`).join('');
        const rows = intState.refs.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.don_hang_ma || '—')}</small></td>
            <td class="num">${formatMoney(r.gia_ban)}</td>
            <td class="num">${formatMoney(r.doanh_thu_ghi_nhan)}</td>
            <td class="num">${formatMoney(r.chi_phi_vp)}</td>
            <td>${esc(r.ky)}</td>
            <td>${formatDate(r.ngay_ghi_nhan)}</td>
            <td class="num">
                <button class="icon-btn" type="button" data-int="edit-ref" data-id="${r.id}" title="Sửa">${icon('edit')}</button>
                <button class="icon-btn" type="button" data-int="delete-ref" data-id="${r.id}" title="Xóa">${icon('trash')}</button>
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="int-ref-q" type="search" placeholder="Tìm mã, đơn hàng…" value="${esc(f.q)}">
                <select id="int-ref-ky"><option value="">Mọi kỳ</option>${periods}</select>
                <button class="btn btn-sm btn-primary" type="button" data-int="apply-refs">Lọc</button>
            </div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-int="new-ref">${icon('plus')} Tham chiếu</button></div>
        </div>
        ${intStatsStrip()}
        <p class="ws-kpi-note">Giá báo không mặc định là doanh thu. Doanh thu ghi nhận không vượt giá bán của đơn.</p>
        ${table([{ label: 'Mã / Đơn' }, { label: 'Giá bán', num: true }, { label: 'Doanh thu ghi nhận', num: true }, { label: 'Chi phí VP', num: true }, { label: 'Kỳ' }, { label: 'Ngày' }, { label: '' }], rows, { empty: 'Chưa có tham chiếu thương mại.' })}`;
    }

    function openIntRefForm(id = null) {
        const row = id ? intState.refs.find((r) => Number(r.id) === Number(id)) : null;
        const lk = intState.lookups || {};
        formModal({
            title: row ? 'Cập nhật tham chiếu thương mại' : 'Ghi tham chiếu thương mại',
            eyebrow: 'Module 14 · Nhóm 02',
            wide: true,
            fields: [
                { name: 'don_hang_id', label: 'Đơn hàng', type: 'select', options: pairMap(lk.orders, (o) => o.ma + ' · ' + (o.khach_hang_ten || '')), value: row?.don_hang_id || '' },
                { name: 'gia_ban', label: 'Giá bán', type: 'money', value: row?.gia_ban ?? '' },
                { name: 'doanh_thu_ghi_nhan', label: 'Doanh thu ghi nhận', type: 'money', value: row?.doanh_thu_ghi_nhan ?? '' },
                { name: 'chi_phi_vp', label: 'Chi phí Văn phòng', type: 'money', value: row?.chi_phi_vp ?? '' },
                { name: 'ky', label: 'Kỳ (YYYY-MM)', value: row?.ky || intState.ky, required: true },
                { name: 'ngay_ghi_nhan', label: 'Ngày ghi nhận', type: 'date', value: row?.ngay_ghi_nhan || '' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: 'Lưu tham chiếu',
            onSubmit: async (payload) => {
                const res = await api(row ? '/noi-bo/references/' + row.id : '/noi-bo/references', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu tham chiếu.');
                loadIntReferences();
            },
        });
    }

    async function loadIntStructure() {
        const panel = $('#internal-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải cơ cấu chi phí…</div>';
        try {
            const [cats, ests, scens] = await Promise.all([
                api('/noi-bo/categories'),
                api('/noi-bo/estimates'),
                api('/noi-bo/scenarios'),
            ]);
            intState.categories = cats.data?.rows || [];
            intState.estimates = ests.data?.rows || [];
            intState.scenarios = scens.data?.rows || [];
            renderIntStructure();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderIntStructure() {
        const panel = $('#internal-panel');
        if (!panel) return;
        const catRows = intState.categories.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b></td><td>${esc(r.ten)}</td><td>${badge(r.pham_vi, 'cost_scope')}</td>
            <td>${badge(r.loai, 'cost_category_kind')}</td><td>${esc(r.tai_khoan_quan_tri || '—')}</td>
            <td>${badge(r.trang_thai, 'active')}</td>
            <td class="num"><button class="icon-btn" type="button" data-int="edit-cat" data-id="${r.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn" type="button" data-int="delete-cat" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');
        const estRows = intState.estimates.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
            <td>${badge(r.loai_chi_phi, 'cost_line_type')}</td><td>${badge(r.pham_vi, 'cost_scope')}</td>
            <td class="num">${formatNumber(r.so_luong, 3)}</td><td class="num">${formatMoney(r.don_gia)}</td>
            <td class="num">${formatMoney(r.thanh_tien)}</td><td>${badge(r.do_tin_cay, 'cost_reliability')}</td>
            <td class="num"><button class="icon-btn" type="button" data-int="edit-est" data-id="${r.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn" type="button" data-int="delete-est" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');
        const scRows = intState.scenarios.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
            <td class="num">${formatMoney(r.gia_ban)}</td><td class="num">${formatMoney(r.tong_chi_phi)}</td>
            <td class="num">${formatMoney(r.loi_nhuan)}</td>
            <td class="num">${r.ty_suat === null ? 'Không áp dụng' : formatNumber(r.ty_suat, 2) + '%'}</td>
            <td>${Number(r.co_tam_tinh) ? '<span class="badge tone-amber">Tạm tính</span>' : '<span class="cell-muted">Chắc chắn</span>'}</td>
            <td class="num"><button class="icon-btn" type="button" data-int="delete-scenario" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group"><h4 class="ws-subtitle" style="margin:0">Cơ cấu chi phí &amp; kịch bản</h4></div>
            <div class="ws-toolbar-actions">
                <button class="btn btn-sm btn-outline" type="button" data-int="new-cat">${icon('plus')} Nhóm chi phí</button>
                <button class="btn btn-sm btn-outline" type="button" data-int="new-est">${icon('plus')} Dòng dự toán</button>
                <button class="btn btn-sm btn-outline" type="button" data-int="new-scenario">${icon('plus')} Kịch bản biên</button>
            </div>
        </div>
        <h4 class="ws-subtitle">Nhóm chi phí</h4>
        ${table([{ label: 'Mã' }, { label: 'Tên' }, { label: 'Phạm vi' }, { label: 'Loại' }, { label: 'TK quản trị' }, { label: 'Trạng thái' }, { label: '' }], catRows, { empty: 'Chưa có nhóm chi phí.' })}
        <h4 class="ws-subtitle">Dòng dự toán</h4>
        ${table([{ label: 'Mã / Tên' }, { label: 'Loại' }, { label: 'Phạm vi' }, { label: 'SL', num: true }, { label: 'Đơn giá', num: true }, { label: 'Thành tiền', num: true }, { label: 'Độ tin cậy' }, { label: '' }], estRows, { empty: 'Chưa có dòng dự toán.' })}
        <h4 class="ws-subtitle">Kịch bản cơ cấu</h4>
        ${table([{ label: 'Mã / Tên' }, { label: 'Giá bán', num: true }, { label: 'Tổng chi phí', num: true }, { label: 'Lợi nhuận', num: true }, { label: 'Tỷ suất', num: true }, { label: 'Dữ liệu' }, { label: '' }], scRows, { empty: 'Chưa có kịch bản.' })}
        <p class="ws-kpi-note">Tỷ trọng chi phí chỉ là tham chiếu; lệch chính sách sẽ cảnh báo, không tự động từ chối.</p>`;
    }

    function openIntCatForm(id = null) {
        const row = id ? intState.categories.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật nhóm chi phí' : 'Thêm nhóm chi phí',
            eyebrow: 'Module 14 · Cơ cấu',
            fields: [
                { name: 'ma', label: 'Mã', value: row?.ma || '' },
                { name: 'ten', label: 'Tên nhóm', required: true, value: row?.ten || '' },
                { name: 'pham_vi', label: 'Phạm vi', type: 'select', options: optionRows('cost_scope'), value: row?.pham_vi || 'XUONG' },
                { name: 'loai', label: 'Loại', type: 'select', options: optionRows('cost_category_kind'), value: row?.loai || 'TRUC_TIEP' },
                { name: 'tai_khoan_quan_tri', label: 'Tài khoản quản trị', value: row?.tai_khoan_quan_tri || '' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: optionRows('active'), value: row?.trang_thai || 'HOAT_DONG' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = await api(row ? '/noi-bo/categories/' + row.id : '/noi-bo/categories', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu nhóm chi phí.');
                loadIntStructure();
            },
        });
    }

    function openIntEstForm(id = null) {
        const row = id ? intState.estimates.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật dòng dự toán' : 'Thêm dòng dự toán',
            eyebrow: 'Module 14 · Cơ cấu',
            wide: true,
            fields: [
                { name: 'doi_tuong', label: 'Đối tượng', type: 'select', options: optionRows('cost_object'), value: row?.doi_tuong || 'SAN_PHAM' },
                { name: 'pham_vi', label: 'Phạm vi', type: 'select', options: optionRows('cost_scope'), value: row?.pham_vi || 'XUONG' },
                { name: 'loai_chi_phi', label: 'Loại chi phí', type: 'select', options: optionRows('cost_line_type'), value: row?.loai_chi_phi || 'NVL' },
                { name: 'ten', label: 'Tên khoản dự toán', required: true, value: row?.ten || '' },
                { name: 'so_luong', label: 'Số lượng', type: 'number', value: row?.so_luong ?? 1 },
                { name: 'don_vi', label: 'Đơn vị', value: row?.don_vi || '' },
                { name: 'don_gia', label: 'Đơn giá', type: 'money', value: row?.don_gia ?? 0 },
                { name: 'nguon', label: 'Nguồn', value: row?.nguon || '' },
                { name: 'phien_ban', label: 'Phiên bản', type: 'number', value: row?.phien_ban ?? 1 },
                { name: 'do_tin_cay', label: 'Độ tin cậy', type: 'select', options: optionRows('cost_reliability'), value: row?.do_tin_cay || 'CHAC_CHAN' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = await api(row ? '/noi-bo/estimates/' + row.id : '/noi-bo/estimates', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu dòng dự toán.');
                loadIntStructure();
            },
        });
    }

    function openIntScenarioForm() {
        formModal({
            title: 'Tính kịch bản cơ cấu chi phí',
            eyebrow: 'Module 14 · Nhóm 03',
            wide: true,
            fields: [
                { name: 'ten', label: 'Tên kịch bản' },
                { name: 'gia_ban', label: 'Giá bán', type: 'money', required: true },
                { name: 'chi_phi_nvl', label: 'Chi phí NVL', type: 'money' },
                { name: 'chi_phi_cong', label: 'Chi phí công', type: 'money' },
                { name: 'chi_phi_khac', label: 'Chi phí khác', type: 'money' },
                { name: 'phien_ban_du_lieu', label: 'Phiên bản dữ liệu' },
                { name: 'co_tam_tinh', label: 'Có dữ liệu tạm tính', type: 'checkbox' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            submitText: 'Tính & lưu',
            onSubmit: async (payload) => {
                const res = await api('/noi-bo/scenarios', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu kịch bản.');
                if (res.data?.canh_bao?.length) toast(res.data.canh_bao.join(' '), 'info');
                loadIntStructure();
            },
        });
    }

    async function loadIntPolicies() {
        const panel = $('#internal-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải chính sách biên…</div>';
        try {
            const res = await api('/noi-bo/policies');
            intState.policies = res.data?.rows || [];
            const rows = intState.policies.map((r) => `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
                <td>${esc(r.ky_muc_tieu || '—')}</td>
                <td>${formatDate(r.tu_ngay)} → ${formatDate(r.den_ngay)}</td>
                <td class="num">${formatNumber(r.ty_trong_nvl, 2)}%</td>
                <td class="num">${formatNumber(r.ty_trong_cong, 2)}%</td>
                <td class="num">${formatNumber(r.ty_trong_khac, 2)}%</td>
                <td class="num">${formatNumber(r.ty_trong_lai, 2)}%</td>
                <td class="num">${r.canh_bao_tong ? '<span class="badge tone-amber">Tổng ' + formatNumber(r.tong_ty_trong, 2) + '%</span>' : '<span class="cell-muted">100%</span>'}</td>
                <td>${badge(r.trang_thai, 'active')}</td>
                <td class="num"><button class="icon-btn" type="button" data-int="edit-policy" data-id="${r.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn" type="button" data-int="delete-policy" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
            </tr>`).join('');
            panel.innerHTML = `<div class="ws-toolbar">
                <div class="ws-toolbar-group"><h4 class="ws-subtitle" style="margin:0">Chính sách tỷ trọng tham chiếu</h4></div>
                <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-int="new-policy">${icon('plus')} Chính sách</button></div>
            </div>
            <p class="ws-kpi-note">Tỷ trọng NVL/công/khác/lãi là tham chiếu, không phải giới hạn cứng. Tổng khác 100% chỉ cảnh báo.</p>
            ${table([{ label: 'Mã / Tên' }, { label: 'Kỳ' }, { label: 'Hiệu lực' }, { label: 'NVL', num: true }, { label: 'Công', num: true }, { label: 'Khác', num: true }, { label: 'Lãi', num: true }, { label: 'Tổng', num: true }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có chính sách biên.' })}`;
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function openIntPolicyForm(id = null) {
        const row = id ? intState.policies.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật chính sách biên' : 'Thêm chính sách biên',
            eyebrow: 'Module 14 · Nhóm 03',
            wide: true,
            fields: [
                { name: 'ten', label: 'Tên chính sách', required: true, value: row?.ten || '' },
                { name: 'ky_muc_tieu', label: 'Kỳ mục tiêu', value: row?.ky_muc_tieu || '' },
                { name: 'tu_ngay', label: 'Từ ngày', type: 'date', value: row?.tu_ngay || '' },
                { name: 'den_ngay', label: 'Đến ngày', type: 'date', value: row?.den_ngay || '' },
                { name: 'ty_trong_nvl', label: 'Tỷ trọng NVL (%)', type: 'number', value: row?.ty_trong_nvl ?? 30 },
                { name: 'ty_trong_cong', label: 'Tỷ trọng công (%)', type: 'number', value: row?.ty_trong_cong ?? 30 },
                { name: 'ty_trong_khac', label: 'Tỷ trọng khác (%)', type: 'number', value: row?.ty_trong_khac ?? 25 },
                { name: 'ty_trong_lai', label: 'Tỷ trọng lãi (%)', type: 'number', value: row?.ty_trong_lai ?? 15 },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: optionRows('active'), value: row?.trang_thai || 'HOAT_DONG' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = await api(row ? '/noi-bo/policies/' + row.id : '/noi-bo/policies', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu chính sách.');
                loadIntPolicies();
            },
        });
    }


    /* =====================================================================
       Module 15 — Bù trừ lợi nhuận theo quý
       ===================================================================== */
    const quaState = {
        tab: 'periods', lookups: null, periods: [], results: [], forecasts: [], scenarios: [], analysis: null, periodId: null,
        rf: { q: '', ky_id: '', loai: '' },
        ff: { q: '', ky_id: '', trang_thai: '' },
        sf: { ky_id: '' },
    };

    function activateWsTab(rootSelector, tab) {
        $$(rootSelector + ' [data-tab]').forEach((el) => el.classList.toggle('is-active', el.dataset.tab === tab));
    }

    function initQuarterly() {
        bindWsTabs('#quarterly-tabs', quaState, loadQuarterlyPanel);
        $('#quarterly-panel')?.addEventListener('click', (event) => {
            const el = event.target.closest('[data-qua]');
            if (!el) return;
            const name = el.dataset.qua;
            const id = Number(el.dataset.id);
            if (name === 'refresh') loadQuarterlyPanel();
            if (name === 'new-period') openQuaPeriodForm();
            if (name === 'edit-period') openQuaPeriodForm(id);
            if (name === 'close-period') openQuaClose(id);
            if (name === 'reopen-period') reasonModal({ title: 'Mở lại kỳ đã chốt', onSubmit: (p) => quaAction('/quy/periods/' + id + '/reopen', null, p) });
            if (name === 'select-period') {
                quaState.periodId = id;
                quaState.tab = 'analysis';
                activateWsTab('#quarterly-tabs', 'analysis');
                loadQuaAnalysis();
            }
            if (name === 'apply-analysis') {
                quaState.periodId = Number($('#qua-ana-ky')?.value) || null;
                loadQuaAnalysis();
            }
            if (name === 'new-result') openQuaResultForm();
            if (name === 'edit-result') openQuaResultForm(id);
            if (name === 'delete-result') confirmAction({ title: 'Xóa kết quả', text: 'Kết quả thực hiện sẽ bị ẩn khỏi kỳ.', danger: true, okText: 'Xóa' }).then((ok) => ok && quaAction('/quy/results/' + id, null, null, 'DELETE'));
            if (name === 'apply-results') {
                quaState.rf = { q: $('#qua-res-q')?.value.trim() || '', ky_id: $('#qua-res-ky')?.value || '', loai: $('#qua-res-loai')?.value || '' };
                loadQuaResults();
            }
            if (name === 'new-forecast') openQuaForecastForm();
            if (name === 'edit-forecast') openQuaForecastForm(id);
            if (name === 'carry-forecast') openQuaCarry(id);
            if (name === 'convert-forecast') confirmAction({ title: 'Chuyển dự báo thành thực hiện', text: 'Dự báo gốc sẽ được đánh dấu đã chốt và tạo kết quả thực hiện có chứng từ. Dự báo không bị trộn vào số thực hiện hiện có.', okText: 'Chuyển' }).then((ok) => ok && quaAction('/quy/forecasts/' + id + '/convert', 'Đã chuyển dự báo thành thực hiện.'));
            if (name === 'delete-forecast') confirmAction({ title: 'Xóa dự báo', text: 'Dự báo sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && quaAction('/quy/forecasts/' + id, null, null, 'DELETE'));
            if (name === 'apply-forecasts') {
                quaState.ff = { q: $('#qua-fc-q')?.value.trim() || '', ky_id: $('#qua-fc-ky')?.value || '', trang_thai: $('#qua-fc-status')?.value || '' };
                loadQuaForecasts();
            }
            if (name === 'new-scenario') openQuaScenarioForm();
            if (name === 'delete-scenario') confirmAction({ title: 'Xóa kịch bản', text: 'Kịch bản quý sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && quaAction('/quy/scenarios/' + id, null, null, 'DELETE'));
            if (name === 'apply-scenarios') {
                quaState.sf = { ky_id: $('#qua-sc-ky')?.value || '' };
                loadQuaScenarios();
            }
        });
        loadQuarterlyLookups().finally(loadQuarterlyPanel);
    }

    async function loadQuarterlyLookups() {
        try { quaState.lookups = (await api('/quy/lookups')).data || null; } catch (error) { quaState.lookups = null; }
    }

    function loadQuarterlyPanel() {
        if (quaState.tab === 'analysis') return loadQuaAnalysis();
        if (quaState.tab === 'results') return loadQuaResults();
        if (quaState.tab === 'forecasts') return loadQuaForecasts();
        if (quaState.tab === 'scenarios') return loadQuaScenarios();
        return loadQuaPeriods();
    }

    async function quaAction(path, message, body = null, method = 'POST') {
        try {
            const res = await api(path, { method, body });
            toast(message || res.message || 'Đã cập nhật.');
            await loadQuarterlyLookups();
            loadQuarterlyPanel();
            return res;
        } catch (error) {
            toast(error.message, 'error');
            throw error;
        }
    }

    function quaPeriodOptions(selected = '') {
        return (quaState.lookups?.periods || []).map((p) => `<option value="${p.id}" ${String(p.id) === String(selected) ? 'selected' : ''}>${esc(p.ma)} · ${esc(labelOf('quarter_state', p.trang_thai))}</option>`).join('');
    }

    async function loadQuaPeriods() {
        const panel = $('#quarterly-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải kỳ quý…</div>';
        try {
            const res = await api('/quy/periods');
            quaState.periods = res.data?.rows || [];
            if (!quaState.periodId && quaState.periods.length) quaState.periodId = quaState.periods[0].id;
            renderQuaPeriods();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderQuaPeriods() {
        const panel = $('#quarterly-panel');
        if (!panel) return;
        const rows = quaState.periods.map((r) => {
            const acts = [`<button class="icon-btn" type="button" data-qua="select-period" data-id="${r.id}" title="Kiểm soát">${icon('eye')}</button>`];
            if (r.trang_thai === 'MO') {
                acts.push(`<button class="icon-btn" type="button" data-qua="edit-period" data-id="${r.id}" title="Sửa">${icon('edit')}</button>`);
                acts.push(`<button class="btn btn-sm btn-primary" type="button" data-qua="close-period" data-id="${r.id}">Chốt kỳ</button>`);
            } else {
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-qua="reopen-period" data-id="${r.id}">Mở lại</button>`);
            }
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(labelOf('period_type', r.loai_ky))} · v${formatNumber(r.phien_ban)}</small></td>
                <td>${formatDate(r.ngay_bat_dau)} → ${formatDate(r.ngay_ket_thuc)}</td>
                <td class="num">${formatMoney(r.doanh_thu)}</td>
                <td class="num">${formatMoney(r.chi_phi)}</td>
                <td class="num">${formatMoney(r.loi_nhuan)}</td>
                <td class="num">${r.bien === null ? 'Không áp dụng' : formatNumber(r.bien, 2) + '%'}</td>
                <td class="num">${formatMoney(r.tien_coc)}</td>
                <td>${badge(r.trang_thai, 'quarter_state')}</td>
                <td class="num">${acts.join(' ')}</td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group"><h4 class="ws-subtitle" style="margin:0">Kỳ kiểm soát lợi nhuận</h4></div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('qua')}
                <button class="btn btn-sm btn-outline" type="button" data-qua="new-period">${icon('plus')} Kỳ quý</button>
            </div>
        </div>
        ${table([{ label: 'Kỳ' }, { label: 'Thời gian' }, { label: 'Doanh thu', num: true }, { label: 'Chi phí', num: true }, { label: 'Lợi nhuận', num: true }, { label: 'Biên quý', num: true }, { label: 'Tiền cọc (dòng tiền)', num: true }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có kỳ quý. Tạo kỳ để bắt đầu kiểm soát.' })}
        <p class="ws-kpi-note">Biên quý tính gia quyền trên tổng lợi nhuận / tổng doanh thu, không lấy trung bình cộng các tháng. Tiền cọc chỉ là dòng tiền.</p>`;
    }

    function openQuaPeriodForm(id = null) {
        const row = id ? quaState.periods.find((r) => Number(r.id) === Number(id)) : null;
        const now = new Date();
        formModal({
            title: row ? 'Cập nhật kỳ quý' : 'Tạo kỳ quý',
            eyebrow: 'Module 15 · Nhóm 04',
            fields: [
                { name: 'loai_ky', label: 'Loại kỳ', type: 'select', options: optionRows('period_type'), value: row?.loai_ky || 'QUY', required: true },
                { name: 'nam', label: 'Năm', type: 'number', value: row?.nam ?? now.getFullYear(), required: true },
                { name: 'quy', label: 'Quý', type: 'number', value: row?.quy ?? (Math.floor(now.getMonth() / 3) + 1), required: true },
                { name: 'ngay_bat_dau', label: 'Ngày bắt đầu', type: 'date', value: row?.ngay_bat_dau || '' },
                { name: 'ngay_ket_thuc', label: 'Ngày kết thúc', type: 'date', value: row?.ngay_ket_thuc || '' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = await api(row ? '/quy/periods/' + row.id : '/quy/periods', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu kỳ quý.');
                await loadQuarterlyLookups();
                loadQuaPeriods();
            },
        });
    }

    function openQuaClose(id) {
        formModal({
            title: 'Chốt kỳ quý',
            eyebrow: 'Khóa snapshot kết quả',
            intro: 'Dự báo chưa xử lý sẽ chặn chốt kỳ. Chỉ xác nhận bỏ qua khi có chủ đích.',
            fields: [
                { name: 'force', label: 'Chốt dù còn dự báo chưa xử lý', type: 'checkbox' },
                { name: 'ghi_chu', label: 'Ghi chú chốt kỳ', type: 'textarea', full: true },
            ],
            submitText: 'Chốt kỳ',
            onSubmit: async (payload) => {
                const res = await api('/quy/periods/' + id + '/close', { method: 'POST', body: payload });
                toast(res.message || 'Đã chốt kỳ.');
                await loadQuarterlyLookups();
                loadQuaPeriods();
            },
        });
    }

    async function loadQuaAnalysis() {
        const panel = $('#quarterly-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tính kiểm soát quý…</div>';
        try {
            if (!quaState.periods.length) quaState.periods = (await api('/quy/periods')).data?.rows || [];
            if (!quaState.periodId && quaState.periods.length) quaState.periodId = quaState.periods[0].id;
            if (!quaState.periodId) {
                panel.innerHTML = '<div class="panel-empty">Chưa có kỳ quý. Tạo kỳ quý trước khi theo dõi lợi nhuận.</div>';
                return;
            }
            const a = (await api('/quy/analysis/' + quaState.periodId)).data;
            quaState.analysis = a;
            const monthly = (a.bien_theo_thang || []).map((m) => `<tr><td>${esc(m.thang)}</td><td class="num">${formatMoney(m.doanh_thu)}</td><td class="num">${formatMoney(m.chi_phi)}</td><td class="num">${formatMoney(m.loi_nhuan)}</td><td class="num">${m.bien === null ? 'Không áp dụng' : formatNumber(m.bien, 2) + '%'}</td></tr>`).join('');
            const warnings = (a.canh_bao || []).map((w) => `<li>${esc(w)}</li>`).join('');
            panel.innerHTML = `<div class="ws-toolbar">
                <div class="ws-toolbar-group">
                    <label class="inline-field">Kỳ <select id="qua-ana-ky">${quaPeriodOptions(quaState.periodId)}</select></label>
                    <button class="btn btn-sm btn-primary" type="button" data-qua="apply-analysis">Tính lại</button>
                </div>
                <div class="ws-toolbar-actions">
                    ${a.ky?.trang_thai === 'MO' ? `<button class="btn btn-sm btn-outline" type="button" data-qua="close-period" data-id="${quaState.periodId}">Chốt kỳ</button>` : `<button class="btn btn-sm btn-ghost" type="button" data-qua="reopen-period" data-id="${quaState.periodId}">Mở lại kỳ</button>`}
                </div>
            </div>
            <div class="ws-stat-strip">
                ${statTile('Doanh thu thực hiện', formatMoney(a.doanh_thu_thuc), 'Không gồm tiền cọc')}
                ${statTile('Lợi nhuận thực hiện', formatMoney(a.loi_nhuan_thuc), a.bien_thuc === null ? 'Không áp dụng' : formatNumber(a.bien_thuc, 2) + '% biên')}
                ${statTile('Mục tiêu quý', formatNumber(a.muc_tieu, 2) + '%', a.dat_muc_tieu === null ? 'Chưa đủ dữ liệu' : (a.dat_muc_tieu ? 'Đạt mục tiêu' : 'Chưa đạt'))}
                ${statTile('Dự báo (tách riêng)', formatMoney(a.du_bao_loi_nhuan), formatMoney(a.du_bao_doanh_thu) + ' doanh thu')}
                ${statTile('Tiền cọc (dòng tiền)', formatMoney(a.tien_coc), 'Không phải doanh thu')}
            </div>
            ${warnings ? `<div class="form-alert is-warning"><ul class="ws-warn-list">${warnings}</ul></div>` : ''}
            <h4 class="ws-subtitle">Biên theo tháng (chỉ để xem, không lấy trung bình cộng)</h4>
            ${table([{ label: 'Tháng' }, { label: 'Doanh thu', num: true }, { label: 'Chi phí', num: true }, { label: 'Lợi nhuận', num: true }, { label: 'Biên tháng', num: true }], monthly, { empty: 'Chưa có kết quả thực hiện trong kỳ.' })}
            <p class="ws-kpi-note">Biên quý = tổng lợi nhuận / tổng doanh thu. Dự báo không được trộn vào con số thực hiện; tiền cọc không phải doanh thu.</p>`;
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    async function loadQuaResults() {
        const panel = $('#quarterly-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải kết quả thực hiện…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(quaState.rf).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [res, periods] = await Promise.all([api('/quy/results?' + qs.toString()), api('/quy/periods')]);
            quaState.results = res.data?.rows || [];
            quaState.periods = periods.data?.rows || [];
            renderQuaResults();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderQuaResults() {
        const panel = $('#quarterly-panel');
        if (!panel) return;
        const f = quaState.rf;
        const rows = quaState.results.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.nguon_chung_tu || '')}</small></td>
            <td>${esc(r.ky_ma || '—')}</td>
            <td>${badge(r.loai, 'result_type')}</td>
            <td class="num">${formatMoney(r.doanh_thu)}</td>
            <td class="num">${formatMoney(r.chi_phi)}</td>
            <td class="num">${formatMoney(r.tien_coc)}</td>
            <td>${esc(r.don_hang_ma || r.lenh_ma || '—')}</td>
            <td>${formatDate(r.ngay_ghi_nhan)}</td>
            <td class="num"><button class="icon-btn" type="button" data-qua="edit-result" data-id="${r.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn" type="button" data-qua="delete-result" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="qua-res-q" type="search" placeholder="Tìm mã, chứng từ, đơn/lệnh…" value="${esc(f.q)}">
                <select id="qua-res-ky"><option value="">Mọi kỳ</option>${quaPeriodOptions(f.ky_id)}</select>
                <select id="qua-res-loai"><option value="">Mọi loại</option>${Object.entries(optionRows('result_type')).map(([v, l]) => `<option value="${v}" ${v === f.loai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-qua="apply-results">Lọc</button>
            </div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-qua="new-result">${icon('plus')} Kết quả</button></div>
        </div>
        <p class="ws-kpi-note">Chỉ ghi nhận doanh thu và chi phí thực tế. Tiền cọc là dòng tiền, không tính vào doanh thu.</p>
        ${table([{ label: 'Mã / chứng từ' }, { label: 'Kỳ' }, { label: 'Loại' }, { label: 'Doanh thu', num: true }, { label: 'Chi phí', num: true }, { label: 'Tiền cọc', num: true }, { label: 'Đơn / lệnh' }, { label: 'Ngày' }, { label: '' }], rows, { empty: 'Chưa có kết quả thực hiện.' })}`;
    }

    function openQuaResultForm(id = null) {
        const row = id ? quaState.results.find((r) => Number(r.id) === Number(id)) : null;
        const lk = quaState.lookups || {};
        formModal({
            title: row ? 'Cập nhật kết quả' : 'Ghi nhận kết quả thực hiện',
            eyebrow: 'Module 15 · Nhóm 04',
            wide: true,
            fields: [
                { name: 'ky_id', label: 'Kỳ quý', type: 'select', options: pairMap(quaState.periods, (p) => p.ma), value: row?.ky_id || quaState.periodId || '', required: true },
                { name: 'loai', label: 'Loại', type: 'select', options: optionRows('result_type'), value: row?.loai || 'DOANH_THU', required: true },
                { name: 'doanh_thu', label: 'Doanh thu', type: 'money', value: row?.doanh_thu ?? '' },
                { name: 'chi_phi', label: 'Chi phí', type: 'money', value: row?.chi_phi ?? '' },
                { name: 'tien_coc', label: 'Tiền cọc (dòng tiền)', type: 'money', value: row?.tien_coc ?? '' },
                { name: 'don_hang_id', label: 'Đơn hàng', type: 'select', options: pairMap(lk.orders, (o) => o.ma), value: row?.don_hang_id || '' },
                { name: 'lenh_id', label: 'Lệnh', type: 'select', options: pairMap(lk.work_orders, (w) => w.ma + ' · ' + (w.muc_dich || '')), value: row?.lenh_id || '' },
                { name: 'ngay_ghi_nhan', label: 'Ngày ghi nhận', type: 'date', value: row?.ngay_ghi_nhan || '' },
                { name: 'nguon_chung_tu', label: 'Nguồn chứng từ', value: row?.nguon_chung_tu || '' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = await api(row ? '/quy/results/' + row.id : '/quy/results', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu kết quả.');
                loadQuaResults();
            },
        });
    }

    async function loadQuaForecasts() {
        const panel = $('#quarterly-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải dự báo…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(quaState.ff).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [res, periods] = await Promise.all([api('/quy/forecasts?' + qs.toString()), api('/quy/periods')]);
            quaState.forecasts = res.data?.rows || [];
            quaState.periods = periods.data?.rows || [];
            renderQuaForecasts();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderQuaForecasts() {
        const panel = $('#quarterly-panel');
        if (!panel) return;
        const f = quaState.ff;
        const rows = quaState.forecasts.map((r) => {
            const acts = [];
            if (r.trang_thai === 'DU_KIEN') {
                acts.push(`<button class="icon-btn" type="button" data-qua="edit-forecast" data-id="${r.id}" title="Sửa">${icon('edit')}</button>`);
                acts.push(`<button class="btn btn-sm btn-outline" type="button" data-qua="carry-forecast" data-id="${r.id}">Chuyển kỳ</button>`);
                acts.push(`<button class="btn btn-sm btn-primary" type="button" data-qua="convert-forecast" data-id="${r.id}">Thành thực hiện</button>`);
            }
            acts.push(`<button class="icon-btn" type="button" data-qua="delete-forecast" data-id="${r.id}" title="Xóa">${icon('trash')}</button>`);
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
                <td>${esc(r.ky_ma || '—')}</td>
                <td>${esc(r.don_hang_ma || '—')}</td>
                <td class="num">${formatMoney(r.doanh_thu)}</td>
                <td class="num">${formatMoney(r.chi_phi)}</td>
                <td class="num">${formatMoney(r.loi_nhuan_du_kien)}</td>
                <td>${badge(r.kha_nang, 'forecast_confidence')}</td>
                <td>${badge(r.trang_thai, 'forecast_state')}</td>
                <td class="num">${acts.join(' ')}</td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="qua-fc-q" type="search" placeholder="Tìm dự báo, đơn hàng…" value="${esc(f.q)}">
                <select id="qua-fc-ky"><option value="">Mọi kỳ</option>${quaPeriodOptions(f.ky_id)}</select>
                <select id="qua-fc-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('forecast_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-qua="apply-forecasts">Lọc</button>
            </div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-qua="new-forecast">${icon('plus')} Dự báo</button></div>
        </div>
        <p class="ws-kpi-note">Dự báo tách khỏi thực hiện. Chỉ chuyển thành thực hiện khi có chứng từ và quyết định của người có thẩm quyền.</p>
        ${table([{ label: 'Mã / Tên' }, { label: 'Kỳ' }, { label: 'Đơn' }, { label: 'Doanh thu', num: true }, { label: 'Chi phí', num: true }, { label: 'Lợi nhuận DK', num: true }, { label: 'Khả năng' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có dự báo.' })}`;
    }

    function openQuaForecastForm(id = null) {
        const row = id ? quaState.forecasts.find((r) => Number(r.id) === Number(id)) : null;
        const lk = quaState.lookups || {};
        formModal({
            title: row ? 'Cập nhật dự báo quý' : 'Thêm dự báo quý',
            eyebrow: 'Module 15 · Nhóm 04',
            wide: true,
            fields: [
                { name: 'ky_id', label: 'Kỳ quý', type: 'select', options: pairMap(quaState.periods, (p) => p.ma), value: row?.ky_id || quaState.periodId || '', required: true },
                { name: 'ten', label: 'Tên dự báo', required: true, value: row?.ten || '' },
                { name: 'don_hang_id', label: 'Đơn hàng', type: 'select', options: pairMap(lk.orders, (o) => o.ma), value: row?.don_hang_id || '' },
                { name: 'ngay_du_kien', label: 'Ngày dự kiến', type: 'date', value: row?.ngay_du_kien || '' },
                { name: 'doanh_thu', label: 'Doanh thu dự kiến', type: 'money', value: row?.doanh_thu ?? '' },
                { name: 'chi_phi', label: 'Chi phí dự kiến', type: 'money', value: row?.chi_phi ?? '' },
                { name: 'kha_nang', label: 'Khả năng', type: 'select', options: optionRows('forecast_confidence'), value: row?.kha_nang || 'TRUNG_BINH' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            onSubmit: async (payload) => {
                const res = await api(row ? '/quy/forecasts/' + row.id : '/quy/forecasts', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu dự báo.');
                loadQuaForecasts();
            },
        });
    }

    function openQuaCarry(id) {
        const targets = quaState.periods.filter((p) => p.trang_thai === 'MO');
        formModal({
            title: 'Chuyển dự báo sang kỳ khác',
            eyebrow: 'Giữ lịch sử kỳ cũ',
            fields: [
                { name: 'ky_id', label: 'Kỳ đích', type: 'select', options: pairMap(targets, (p) => p.ma), required: true },
                { name: 'ly_do', label: 'Lý do chuyển kỳ', type: 'textarea', required: true, full: true },
            ],
            submitText: 'Chuyển kỳ',
            onSubmit: async (payload) => {
                const res = await api('/quy/forecasts/' + id + '/carry', { method: 'POST', body: payload });
                toast(res.message || 'Đã chuyển kỳ.');
                loadQuaForecasts();
            },
        });
    }

    async function loadQuaScenarios() {
        const panel = $('#quarterly-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải kịch bản quý…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(quaState.sf).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [res, periods] = await Promise.all([api('/quy/scenarios?' + qs.toString()), api('/quy/periods')]);
            quaState.scenarios = res.data?.rows || [];
            quaState.periods = periods.data?.rows || [];
            renderQuaScenarios();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderQuaScenarios() {
        const panel = $('#quarterly-panel');
        if (!panel) return;
        const rows = quaState.scenarios.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
            <td>${esc(r.ky_ma || '—')}</td>
            <td class="num">${formatNumber(r.muc_tieu_pct, 2)}%</td>
            <td class="num">${formatMoney(r.doanh_thu_du_kien)}</td>
            <td class="num">${formatMoney(r.loi_nhuan_du_kien)}</td>
            <td class="num">${r.ty_suat_du_kien === null ? 'Không áp dụng' : formatNumber(r.ty_suat_du_kien, 2) + '%'}</td>
            <td class="num">${formatMoney(r.thieu_hut)}</td>
            <td class="num"><button class="icon-btn" type="button" data-qua="delete-scenario" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="qua-sc-ky"><option value="">Mọi kỳ</option>${quaPeriodOptions(quaState.sf.ky_id)}</select>
                <button class="btn btn-sm btn-primary" type="button" data-qua="apply-scenarios">Lọc</button>
            </div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-qua="new-scenario">${icon('plus')} Kịch bản</button></div>
        </div>
        <p class="ws-kpi-note">Kịch bản cho biết cần bao nhiêu lợi nhuận/doanh thu để đạt mục tiêu 12–15%. Doanh thu 0 thì không áp dụng tỷ suất.</p>
        ${table([{ label: 'Mã / Tên' }, { label: 'Kỳ' }, { label: 'Mục tiêu', num: true }, { label: 'Doanh thu DK', num: true }, { label: 'Lợi nhuận DK', num: true }, { label: 'Tỷ suất DK', num: true }, { label: 'Thiếu hụt', num: true }, { label: '' }], rows, { empty: 'Chưa có kịch bản quý.' })}`;
    }

    function openQuaScenarioForm() {
        formModal({
            title: 'Tính kịch bản quý',
            eyebrow: 'Module 15 · Nhóm 04',
            wide: true,
            fields: [
                { name: 'ky_id', label: 'Kỳ quý', type: 'select', options: pairMap(quaState.periods, (p) => p.ma), value: quaState.periodId || '', required: true },
                { name: 'ten', label: 'Tên kịch bản' },
                { name: 'muc_tieu_pct', label: 'Mục tiêu biên (%)', type: 'number', value: 13, required: true },
                { name: 'doanh_thu_du_kien', label: 'Doanh thu dự kiến', type: 'money' },
                { name: 'chi_phi_du_kien', label: 'Chi phí dự kiến', type: 'money' },
                { name: 'gia_dinh', label: 'Giả định', type: 'textarea', full: true },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            submitText: 'Tính & lưu',
            onSubmit: async (payload) => {
                const res = await api('/quy/scenarios', { method: 'POST', body: payload });
                toast(res.message || 'Đã lưu kịch bản.');
                if (res.data?.data?.canh_bao?.length) toast(res.data.data.canh_bao.join(' '), 'info');
                loadQuaScenarios();
            },
        });
    }

    /* =====================================================================
       Module 16 — Chính sách tiếp nhận đơn hàng
       ===================================================================== */
    const tnState = {
        tab: 'cases', lookups: null, cases: [], commitments: [], policies: [], evaluation: null,
        cf: { q: '', trang_thai: '', chi_lo: '', duoi_muc_tieu: '' },
        mf: { q: '', trang_thai: '' },
        pf: { q: '', trang_thai: '' },
    };

    function initIntake() {
        bindWsTabs('#intake-tabs', tnState, loadIntakePanel);
        $('#intake-panel')?.addEventListener('click', (event) => {
            const el = event.target.closest('[data-tn]');
            if (!el) return;
            const name = el.dataset.tn;
            const id = Number(el.dataset.id);
            if (name === 'refresh') loadIntakePanel();
            if (name === 'apply-cases') {
                tnState.cf = {
                    q: $('#tn-q')?.value.trim() || '',
                    trang_thai: $('#tn-status')?.value || '',
                    chi_lo: $('#tn-loss')?.checked ? '1' : '',
                    duoi_muc_tieu: $('#tn-below')?.value || '',
                };
                loadTnCases();
            }
            if (name === 'new-case') openTnCaseForm();
            if (name === 'edit-case') openTnCaseForm(id);
            if (name === 'case-detail') openTnCaseDetail(id);
            if (name === 'evaluate-case') openTnEvaluate(id);
            if (name === 'submit-case') tnAction('/tiep-nhan/cases/' + id + '/submit', 'Đã trình duyệt hồ sơ.');
            if (name === 'approve-case') openTnApprove(id);
            if (name === 'return-case') reasonModal({ title: 'Trả sửa hồ sơ tiếp nhận', onSubmit: (p) => tnAction('/tiep-nhan/cases/' + id + '/return', null, p) });
            if (name === 'reject-case') reasonModal({ title: 'Từ chối hồ sơ tiếp nhận', onSubmit: (p) => tnAction('/tiep-nhan/cases/' + id + '/reject', null, p) });
            if (name === 'revise-case') reasonModal({ title: 'Mở đánh giá lại hồ sơ', onSubmit: (p) => tnAction('/tiep-nhan/cases/' + id + '/revise', null, p) });
            if (name === 'delete-case') confirmAction({ title: 'Xóa hồ sơ', text: 'Chỉ hồ sơ nháp/trả sửa mới xóa được.', danger: true, okText: 'Xóa' }).then((ok) => ok && tnAction('/tiep-nhan/cases/' + id, null, null, 'DELETE'));
            if (name === 'apply-commitments') {
                tnState.mf = { q: $('#tn-ck-q')?.value.trim() || '', trang_thai: $('#tn-ck-status')?.value || '' };
                loadTnCommitments();
            }
            if (name === 'new-commitment') openTnCommitmentForm();
            if (name === 'edit-commitment') openTnCommitmentForm(id);
            if (name === 'confirm-commitment') tnAction('/tiep-nhan/commitments/' + id + '/confirm', 'Đã xác nhận cam kết chính thức.');
            if (name === 'delete-commitment') confirmAction({ title: 'Xóa cam kết', text: 'Cam kết sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && tnAction('/tiep-nhan/commitments/' + id, null, null, 'DELETE'));
            if (name === 'apply-policies') {
                tnState.pf = { q: $('#tn-policy-q')?.value.trim() || '', trang_thai: $('#tn-policy-status')?.value || '' };
                loadTnPolicies();
            }
            if (name === 'new-policy') openTnPolicyForm();
            if (name === 'edit-policy') openTnPolicyForm(id);
            if (name === 'delete-policy') confirmAction({ title: 'Xóa chính sách', text: 'Chính sách tiếp nhận sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && tnAction('/tiep-nhan/policies/' + id, null, null, 'DELETE'));
        });
        loadIntakeLookups().finally(loadIntakePanel);
    }

    async function loadIntakeLookups() {
        try { tnState.lookups = (await api('/tiep-nhan/lookups')).data || null; } catch (error) { tnState.lookups = null; }
    }

    function loadIntakePanel() {
        if (tnState.tab === 'commitments') return loadTnCommitments();
        if (tnState.tab === 'policies') return loadTnPolicies();
        return loadTnCases();
    }

    async function tnAction(path, message, body = null, method = 'POST') {
        try {
            const res = await api(path, { method, body });
            toast(message || res.message || 'Đã cập nhật.');
            await loadIntakeLookups();
            loadIntakePanel();
            return res;
        } catch (error) {
            toast(error.message, 'error');
            throw error;
        }
    }

    async function loadTnCases() {
        const panel = $('#intake-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải hồ sơ tiếp nhận…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(tnState.cf).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [res, stats] = await Promise.all([api('/tiep-nhan/cases?' + qs.toString()), api('/tiep-nhan/stats')]);
            tnState.cases = res.data?.rows || [];
            tnState.stats = stats.data || {};
            renderTnCases();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderTnCases() {
        const panel = $('#intake-panel');
        if (!panel) return;
        const f = tnState.cf;
        const s = tnState.stats || {};
        const rows = tnState.cases.map((r) => {
            const acts = [];
            if (['NHAP', 'TRA_SUA'].includes(r.trang_thai)) {
                acts.push(`<button class="icon-btn" type="button" data-tn="edit-case" data-id="${r.id}" title="Sửa">${icon('edit')}</button>`);
                acts.push(`<button class="btn btn-sm btn-outline" type="button" data-tn="submit-case" data-id="${r.id}">Trình duyệt</button>`);
                acts.push(`<button class="icon-btn" type="button" data-tn="delete-case" data-id="${r.id}" title="Xóa">${icon('trash')}</button>`);
            }
            if (r.trang_thai === 'CHO_DUYET') {
                acts.push(`<button class="btn btn-sm btn-primary" type="button" data-tn="approve-case" data-id="${r.id}">Duyệt</button>`);
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-tn="return-case" data-id="${r.id}">Trả sửa</button>`);
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-tn="reject-case" data-id="${r.id}">Từ chối</button>`);
            }
            if (r.trang_thai === 'DA_DUYET') {
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-tn="revise-case" data-id="${r.id}">Đánh giá lại</button>`);
            }
            acts.push(`<button class="icon-btn" type="button" data-tn="case-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>`);
            const loss = Number(r.loi_nhuan) < 0;
            const margin = Number(r.bien_loi_nhuan_pct);
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
                <td>${esc(r.khach_hang_ten || '—')}<small class="cell-sub">${formatDate(r.ngay_can)}</small></td>
                <td class="num">${formatMoney(r.gia_ban_du_kien)}</td>
                <td class="num">${formatMoney(r.chi_phi_du_kien)}</td>
                <td class="num" style="color:${loss ? 'var(--danger,#b42318)' : 'inherit'}">${formatMoney(r.loi_nhuan)}</td>
                <td class="num">${margin===null||isNaN(margin) ? '—' : formatNumber(margin, 2) + '%'}</td>
                <td>${Number(r.kha_thi_ky_thuat) && Number(r.kha_thi_cong_suat) ? '<span class="badge tone-green">Đủ khả thi</span>' : '<span class="badge tone-amber">Chưa đủ khả thi</span>'}</td>
                <td>${badge(r.trang_thai, 'intake_state')}</td>
                <td class="num">${acts.join(' ')}</td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="tn-q" type="search" placeholder="Tìm mã, tên, khách hàng…" value="${esc(f.q)}">
                <select id="tn-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('intake_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <input class="ws-search" id="tn-below" type="number" min="0" max="100" step="0.1" placeholder="Biên dưới (%)" value="${esc(f.duoi_muc_tieu)}" style="max-width:130px">
                <label class="inline-field"><input type="checkbox" id="tn-loss" ${f.chi_lo ? 'checked' : ''}> Chỉ đơn lỗ</label>
                <button class="btn btn-sm btn-primary" type="button" data-tn="apply-cases">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('tn')}
                <button class="btn btn-sm btn-outline" type="button" data-tn="new-case">${icon('plus')} Hồ sơ</button>
            </div>
        </div>
        <div class="ws-stat-strip">
            ${statTile('Hồ sơ', formatNumber(s.ho_so || 0))}
            ${statTile('Chờ duyệt', formatNumber(s.cho_duyet || 0))}
            ${statTile('Dưới mục tiêu', formatNumber(s.duoi_muc_tieu || 0), 'Chỉ cảnh báo')}
            ${statTile('Có lỗ', formatNumber(s.co_lo || 0), 'Cần duyệt ngoại lệ')}
            ${statTile('Chưa đủ khả thi', formatNumber(s.cho_kha_thi || 0), 'Chặn cam kết')}
        </div>
        <p class="ws-kpi-note">Đơn dưới mục tiêu không bị tự động từ chối. Đơn lỗ và cảnh báo nguồn lực cần lý do phê duyệt ngoại lệ. Cam kết chỉ hợp lệ khi đã duyệt và xác nhận khả thi kỹ thuật + công suất.</p>
        ${table([{ label: 'Mã / Tên' }, { label: 'Khách / ngày cần' }, { label: 'Giá dự kiến', num: true }, { label: 'Chi phí', num: true }, { label: 'Lợi nhuận', num: true }, { label: 'Biên', num: true }, { label: 'Khả thi' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có hồ sơ tiếp nhận phù hợp.' })}`;
    }

    function openTnCaseForm(id = null) {
        const row = id ? tnState.cases.find((r) => Number(r.id) === Number(id)) : null;
        const lk = tnState.lookups || {};
        formModal({
            title: row ? 'Cập nhật hồ sơ tiếp nhận' : 'Tạo hồ sơ tiếp nhận',
            eyebrow: 'Module 16 · Nhóm 05',
            wide: true,
            intro: 'Biên lợi nhuận tính tự động từ giá bán và chi phí dự kiến. Hồ sơ đang chờ duyệt/đã duyệt không sửa trực tiếp — dùng đánh giá lại.',
            fields: [
                { name: 'ten', label: 'Tên hồ sơ / cơ hội', required: true, value: row?.ten || '', full: true },
                { name: 'khach_hang_id', label: 'Khách hàng', type: 'select', options: pairMap(lk.customers, (c) => c.ma + ' · ' + c.ten), value: row?.khach_hang_id || '' },
                { name: 'ma', label: 'Mã (bỏ trống tự sinh)', value: row?.ma || '' },
                { name: 'gia_ban_du_kien', label: 'Giá bán dự kiến', type: 'money', required: true, value: row?.gia_ban_du_kien ?? '' },
                { name: 'chi_phi_du_kien', label: 'Chi phí dự kiến', type: 'money', required: true, value: row?.chi_phi_du_kien ?? '' },
                { name: 'ngay_can', label: 'Ngày khách cần', type: 'date', value: row?.ngay_can || '' },
                { name: 'tac_dong_quy', label: 'Tác động quý', value: row?.tac_dong_quy || '' },
                { name: 'tai_cong_suat', label: 'Tải công suất', value: row?.tai_cong_suat || '' },
                { name: 'rui_ro', label: 'Rủi ro', value: row?.rui_ro || '' },
                { name: 'ly_do_chien_luoc', label: 'Lý do chiến lược (bắt buộc nếu lỗ)', value: row?.ly_do_chien_luoc || '', full: true },
                { name: 'nguon_luc_canh_bao', label: 'Cảnh báo nguồn lực', value: row?.nguon_luc_canh_bao || '' },
                { name: 'kha_thi_ky_thuat', label: 'Khả thi kỹ thuật', type: 'checkbox', value: Number(row?.kha_thi_ky_thuat || 0) },
                { name: 'kha_thi_cong_suat', label: 'Khả thi công suất', type: 'checkbox', value: Number(row?.kha_thi_cong_suat || 0) },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: row ? 'Lưu thay đổi' : 'Tạo hồ sơ nháp',
            onSubmit: async (payload) => {
                const res = await api(row ? '/tiep-nhan/cases/' + row.id : '/tiep-nhan/cases', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu hồ sơ.');
                await loadIntakeLookups();
                loadTnCases();
            },
        });
    }

    async function openTnCaseDetail(id) {
        try {
            const data = (await api('/tiep-nhan/cases/' + id)).data;
            const c = data.case;
            const ev = data.evaluation || {};
            const approvals = (data.approvals || []).map((r) => `<tr><td class="num">v${r.phien_ban}</td><td>${badge(r.quyet_dinh, 'approval_decision')}</td><td>${esc(r.nguoi_duyet_ten || '—')}</td><td>${esc(r.ly_do || '—')}</td><td>${esc(r.dieu_kien || '—')}</td><td class="num">${r.thoi_diem ? formatDate(r.thoi_diem) : '—'}</td></tr>`).join('');
            const cks = (data.commitments || []).map((r) => `<tr><td>${esc(r.ma)}</td><td class="num">${formatDate(r.ngay_yeu_cau)}</td><td class="num">${formatDate(r.ngay_cam_ket)}</td><td>${badge(r.trang_thai, 'commitment_state')}</td><td>${esc(r.dieu_kien_coc || '—')}</td></tr>`).join('');
            const warns = (ev.canh_bao || []).map((w) => `<li>${esc(w)}</li>`).join('');
            openModal({
                title: c.ma + ' · Hồ sơ tiếp nhận',
                eyebrow: 'Module 16 · Chi tiết',
                wide: true,
                body: `<div class="ws-facts">
                    <div><dt>Tên</dt><dd>${esc(c.ten)}</dd></div>
                    <div><dt>Khách hàng</dt><dd>${esc(c.khach_hang_ten || '—')}</dd></div>
                    <div><dt>Trạng thái</dt><dd>${badge(c.trang_thai, 'intake_state')} · v${formatNumber(c.phien_ban)}</dd></div>
                    <div><dt>Giá / chi phí</dt><dd>${formatMoney(c.gia_ban_du_kien)} / ${formatMoney(c.chi_phi_du_kien)}</dd></div>
                    <div><dt>Lợi nhuận / biên</dt><dd>${formatMoney(ev.loi_nhuan)} · ${formatNumber(ev.bien_loi_nhuan_pct, 2)}%</dd></div>
                    <div><dt>Mức đánh giá</dt><dd>${esc(ev.muc_danh_gia || '—')}</dd></div>
                    <div><dt>Khả thi kỹ thuật</dt><dd>${Number(c.kha_thi_ky_thuat) ? 'Đã xác nhận' : 'Chưa'}</dd></div>
                    <div><dt>Khả thi công suất</dt><dd>${Number(c.kha_thi_cong_suat) ? 'Đã xác nhận' : 'Chưa'}</dd></div>
                </div>
                ${warns ? `<div class="form-alert is-warning"><ul class="ws-warn-list">${warns}</ul></div>` : ''}
                <h4 class="ws-subtitle">Lịch sử phê duyệt (giữ cả quyết định cũ)</h4>
                ${table([{ label: 'Bản', num: true }, { label: 'Quyết định' }, { label: 'Người duyệt' }, { label: 'Lý do' }, { label: 'Điều kiện' }, { label: 'Thời điểm', num: true }], approvals, { empty: 'Chưa có phê duyệt.' })}
                <h4 class="ws-subtitle">Cam kết khách hàng</h4>
                ${table([{ label: 'Mã' }, { label: 'Yêu cầu', num: true }, { label: 'Cam kết', num: true }, { label: 'Trạng thái' }, { label: 'Điều kiện cọc' }], cks, { empty: 'Chưa có cam kết.' })}`,
            });
        } catch (error) { toast(error.message, 'error'); }
    }

    async function openTnEvaluate(id) {
        try {
            const ev = (await api('/tiep-nhan/cases/' + id + '/evaluate')).data;
            const warns = (ev.canh_bao || []).map((w) => `<li>${esc(w)}</li>`).join('');
            openModal({
                title: 'Đánh giá biên & khả thi',
                eyebrow: 'Chỉ cảnh báo — không tự từ chối',
                body: `<div class="ws-facts">
                    <div><dt>Biên lợi nhuận</dt><dd>${formatNumber(ev.bien_loi_nhuan_pct, 2)}%</dd></div>
                    <div><dt>Lợi nhuận</dt><dd>${formatMoney(ev.loi_nhuan)}</dd></div>
                    <div><dt>Mục tiêu</dt><dd>${formatNumber(ev.muc_tieu_min, 2)}–${formatNumber(ev.muc_tieu_max, 2)}%</dd></div>
                    <div><dt>Ngưỡng cảnh báo</dt><dd>${formatNumber(ev.nguong_canh_bao, 2)}%</dd></div>
                    <div><dt>Mức đánh giá</dt><dd>${esc(ev.muc_danh_gia)}</dd></div>
                    <div><dt>Được cam kết</dt><dd>${ev.duoc_cam_ket ? 'Có' : 'Chưa'}</dd></div>
                </div>
                ${warns ? `<div class="form-alert is-warning"><ul class="ws-warn-list">${warns}</ul></div>` : '<p class="ws-kpi-note">Không có cảnh báo.</p>'}`,
            });
        } catch (error) { toast(error.message, 'error'); }
    }

    function openTnApprove(id) {
        formModal({
            title: 'Phê duyệt hồ sơ tiếp nhận',
            eyebrow: 'Cần xác nhận khả thi kỹ thuật + công suất',
            wide: true,
            fields: [
                { name: 'ly_do', label: 'Lý do / lý do ngoại lệ (bắt buộc nếu lỗ)', type: 'textarea', full: true },
                { name: 'dieu_kien', label: 'Điều kiện phê duyệt', type: 'textarea', full: true },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            submitText: 'Phê duyệt',
            onSubmit: async (payload) => {
                const res = await api('/tiep-nhan/cases/' + id + '/approve', { method: 'POST', body: payload });
                toast(res.message || 'Đã phê duyệt.');
                loadTnCases();
            },
        });
    }

    async function loadTnCommitments() {
        const panel = $('#intake-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải cam kết khách hàng…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(tnState.mf).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const res = await api('/tiep-nhan/commitments?' + qs.toString());
            tnState.commitments = res.data?.rows || [];
            renderTnCommitments();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderTnCommitments() {
        const panel = $('#intake-panel');
        if (!panel) return;
        const f = tnState.mf;
        const rows = tnState.commitments.map((r) => {
            const acts = [];
            acts.push(`<button class="icon-btn" type="button" data-tn="edit-commitment" data-id="${r.id}" title="Sửa">${icon('edit')}</button>`);
            if (r.trang_thai !== 'DA_XAC_NHAN') {
                acts.push(`<button class="btn btn-sm btn-primary" type="button" data-tn="confirm-commitment" data-id="${r.id}">Xác nhận</button>`);
            }
            acts.push(`<button class="icon-btn" type="button" data-tn="delete-commitment" data-id="${r.id}" title="Xóa">${icon('trash')}</button>`);
            const history = Array.isArray(r.lich_su_thay_doi) ? r.lich_su_thay_doi : [];
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ho_so_ma || '—')} ${esc(r.ho_so_ten || '')}</small></td>
                <td class="num">${formatDate(r.ngay_yeu_cau)}</td>
                <td class="num">${formatDate(r.ngay_cam_ket)}</td>
                <td>${esc(r.dieu_kien_coc || '—')}</td>
                <td>${badge(r.trang_thai, 'commitment_state')}</td>
                <td class="num">${history.length ? history.length + ' lần đổi' : '—'}</td>
                <td class="num">${acts.join(' ')}</td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="tn-ck-q" type="search" placeholder="Tìm mã cam kết, hồ sơ…" value="${esc(f.q)}">
                <select id="tn-ck-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('commitment_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-tn="apply-commitments">Lọc</button>
            </div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-tn="new-commitment">${icon('plus')} Cam kết</button></div>
        </div>
        <p class="ws-kpi-note">Chỉ cam kết khi hồ sơ đã duyệt và đã xác nhận khả thi kỹ thuật + công suất. Thay đổi ngày cam kết phải có lý do và mở đánh giá lại hồ sơ.</p>
        ${table([{ label: 'Mã / Hồ sơ' }, { label: 'Ngày yêu cầu', num: true }, { label: 'Ngày cam kết', num: true }, { label: 'Điều kiện cọc' }, { label: 'Trạng thái' }, { label: 'Lịch sử', num: true }, { label: '' }], rows, { empty: 'Chưa có cam kết khách hàng.' })}`;
    }

    function openTnCommitmentForm(id = null) {
        const row = id ? tnState.commitments.find((r) => Number(r.id) === Number(id)) : null;
        const approved = tnState.cases.filter((c) => c.trang_thai === 'DA_DUYET');
        formModal({
            title: row ? 'Điều chỉnh cam kết khách hàng' : 'Ghi nhận cam kết khách hàng',
            eyebrow: 'Module 16 · Nhóm 05',
            wide: true,
            intro: row ? 'Thay đổi ngày cam kết bắt buộc nhập lý do; hồ sơ sẽ được mở đánh giá lại và quyết định cũ vẫn được lưu.' : 'Chỉ chọn được hồ sơ đã duyệt. Ngày cam kết không sớm hơn ngày khách yêu cầu.',
            fields: [
                { name: 'tiep_nhan_ho_so_id', label: 'Hồ sơ đã duyệt', type: 'select', options: pairMap(approved.length ? approved : tnState.cases, (c) => c.ma + ' · ' + c.ten), value: row?.tiep_nhan_ho_so_id || '', required: true },
                { name: 'ngay_yeu_cau', label: 'Ngày khách yêu cầu', type: 'date', value: row?.ngay_yeu_cau || new Date().toISOString().slice(0, 10), required: true },
                { name: 'ngay_cam_ket', label: 'Ngày cam kết', type: 'date', value: row?.ngay_cam_ket || '', required: true },
                { name: 'dieu_kien_coc', label: 'Điều kiện cọc', value: row?.dieu_kien_coc || '' },
                ...(row ? [{ name: 'ly_do', label: 'Lý do thay đổi cam kết', type: 'textarea', full: true, required: true }] : []),
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: row ? 'Lưu thay đổi' : 'Ghi cam kết',
            onSubmit: async (payload) => {
                const res = await api(row ? '/tiep-nhan/commitments/' + row.id : '/tiep-nhan/commitments', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu cam kết.');
                loadTnCommitments();
            },
        });
    }

    async function loadTnPolicies() {
        const panel = $('#intake-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải chính sách tiếp nhận…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(tnState.pf).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const res = await api('/tiep-nhan/policies?' + qs.toString());
            tnState.policies = res.data?.rows || [];
            renderTnPolicies();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderTnPolicies() {
        const panel = $('#intake-panel');
        if (!panel) return;
        const f = tnState.pf;
        const rows = tnState.policies.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
            <td class="num">${formatNumber(r.muc_tieu_min, 2)}–${formatNumber(r.muc_tieu_max, 2)}%</td>
            <td class="num">${formatNumber(r.nguong_canh_bao, 2)}%</td>
            <td class="num">${formatNumber(r.lo_toi_da, 2)}</td>
            <td>${Number(r.bat_buoc_phe_duyet) ? '<span class="badge tone-amber">Bắt buộc</span>' : '<span class="cell-muted">Không</span>'}</td>
            <td>${formatDate(r.hieu_luc_tu)} → ${formatDate(r.hieu_luc_den)}</td>
            <td>${badge(r.trang_thai, 'active')}</td>
            <td class="num">
                <button class="icon-btn" type="button" data-tn="edit-policy" data-id="${r.id}" title="Sửa">${icon('edit')}</button>
                <button class="icon-btn" type="button" data-tn="delete-policy" data-id="${r.id}" title="Xóa">${icon('trash')}</button>
            </td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="tn-policy-q" type="search" placeholder="Tìm mã, tên chính sách…" value="${esc(f.q)}">
                <select id="tn-policy-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('active')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-tn="apply-policies">Lọc</button>
            </div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-tn="new-policy">${icon('plus')} Chính sách</button></div>
        </div>
        <p class="ws-kpi-note">Mục tiêu biên mặc định 12–15%. Ngưỡng cảnh báo chỉ tạo cảnh báo; không tự động từ chối đơn.</p>
        ${table([{ label: 'Mã / Tên' }, { label: 'Mục tiêu', num: true }, { label: 'Ngưỡng CB', num: true }, { label: 'Lỗ tối đa', num: true }, { label: 'Duyệt' }, { label: 'Hiệu lực' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có chính sách tiếp nhận.' })}`;
    }

    function openTnPolicyForm(id = null) {
        const row = id ? tnState.policies.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật chính sách tiếp nhận' : 'Thêm chính sách tiếp nhận',
            eyebrow: 'Module 16 · Nhóm 05',
            wide: true,
            fields: [
                { name: 'ten', label: 'Tên chính sách', required: true, value: row?.ten || '' },
                { name: 'ma', label: 'Mã (bỏ trống tự sinh)', value: row?.ma || '' },
                { name: 'muc_tieu_min', label: 'Mục tiêu biên tối thiểu (%)', type: 'number', value: row?.muc_tieu_min ?? 12, required: true },
                { name: 'muc_tieu_max', label: 'Mục tiêu biên tối đa (%)', type: 'number', value: row?.muc_tieu_max ?? 15, required: true },
                { name: 'nguong_canh_bao', label: 'Ngưỡng cảnh báo (%)', type: 'number', value: row?.nguong_canh_bao ?? 12 },
                { name: 'lo_toi_da', label: 'Lỗ tối đa', type: 'number', value: row?.lo_toi_da ?? 0 },
                { name: 'bat_buoc_phe_duyet', label: 'Bắt buộc phê duyệt', type: 'checkbox', value: Number(row?.bat_buoc_phe_duyet ?? 1) },
                { name: 'hieu_luc_tu', label: 'Hiệu lực từ', type: 'date', value: row?.hieu_luc_tu || '' },
                { name: 'hieu_luc_den', label: 'Hiệu lực đến', type: 'date', value: row?.hieu_luc_den || '' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: optionRows('active'), value: row?.trang_thai || 'HOAT_DONG' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: row ? 'Lưu thay đổi' : 'Thêm chính sách',
            onSubmit: async (payload) => {
                const res = await api(row ? '/tiep-nhan/policies/' + row.id : '/tiep-nhan/policies', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu chính sách.');
                loadTnPolicies();
            },
        });
    }

    /* =====================================================================
       Module 17 — Điều độ sản xuất APS/MES
       ===================================================================== */
    const apsState = {
        tab: 'schedules', lookups: null,
        schedules: [], tasks: [], logs: [], issues: [], routings: [], priorities: [], worker: null,
        sf: { q: '', trang_thai: '', tu_ngay: '', den_ngay: '' },
        tf: { q: '', trang_thai: '', nhom_tho: '' },
        lf: { q: '', trang_thai: '' },
        if: { q: '', trang_thai: '', loai: '' },
        wf: { nhom_tho: '', trang_thai: '' },
    };

    function initAps() {
        bindWsTabs('#aps-tabs', apsState, loadApsPanel);
        $('#aps-panel')?.addEventListener('click', (event) => {
            const el = event.target.closest('[data-aps]');
            if (!el) return;
            const name = el.dataset.aps;
            const id = Number(el.dataset.id);
            if (name === 'refresh') loadApsPanel();
            if (name === 'apply-schedules') {
                apsState.sf = {
                    q: $('#aps-sc-q')?.value.trim() || '', trang_thai: $('#aps-sc-status')?.value || '',
                    tu_ngay: $('#aps-sc-from')?.value || '', den_ngay: $('#aps-sc-to')?.value || '',
                };
                loadApsSchedules();
            }
            if (name === 'generate') openApsGenerate();
            if (name === 'schedule-detail') openApsScheduleDetail(id);
            if (name === 'submit-schedule') apsAction('/dieu-do/schedules/' + id + '/submit', 'Đã trình duyệt lịch.');
            if (name === 'approve-schedule') openApsApproveSchedule(id);
            if (name === 'revise-schedule') reasonModal({ title: 'Điều chỉnh lịch sản xuất', label: 'Lý do thay đổi lịch', onSubmit: (p) => apsAction('/dieu-do/schedules/' + id + '/revise', null, p) });
            if (name === 'delete-schedule') confirmAction({ title: 'Xóa lịch dự kiến', text: 'Chỉ lịch chưa duyệt mới xóa được.', danger: true, okText: 'Xóa' }).then((ok) => ok && apsAction('/dieu-do/schedules/' + id, null, null, 'DELETE'));
            if (name === 'apply-tasks') {
                apsState.tf = { q: $('#aps-task-q')?.value.trim() || '', trang_thai: $('#aps-task-status')?.value || '', nhom_tho: $('#aps-task-group')?.value || '' };
                loadApsTasks();
            }
            if (name === 'new-task') openApsTaskForm();
            if (name === 'edit-task') openApsTaskForm(id);
            if (name === 'apply-logs') {
                apsState.lf = { q: $('#aps-log-q')?.value.trim() || '', trang_thai: $('#aps-log-status')?.value || '' };
                loadApsLogs();
            }
            if (name === 'new-log') openApsLogForm();
            if (name === 'confirm-log') apsAction('/dieu-do/logs/' + id + '/confirm', 'Đã xác nhận nhật ký; tiến độ cập nhật.');
            if (name === 'revise-log') openApsReviseLog(id);
            if (name === 'apply-issues') {
                apsState.if = { q: $('#aps-issue-q')?.value.trim() || '', trang_thai: $('#aps-issue-status')?.value || '', loai: $('#aps-issue-type')?.value || '' };
                loadApsIssues();
            }
            if (name === 'new-issue') openApsIssueForm();
            if (name === 'resolve-issue') apsAction('/dieu-do/issues/' + id + '/resolve', 'Đã đánh dấu xử lý sự cố.');
            if (name === 'apply-worker') {
                apsState.wf = { nhom_tho: $('#aps-worker-group')?.value || '', trang_thai: $('#aps-worker-status')?.value || '' };
                loadApsWorker();
            }
            if (name === 'new-routing') openApsRoutingForm();
            if (name === 'edit-routing') openApsRoutingForm(id);
            if (name === 'delete-routing') confirmAction({ title: 'Xóa ràng buộc công đoạn', text: 'Ràng buộc sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && apsAction('/dieu-do/routings/' + id, null, null, 'DELETE'));
            if (name === 'new-priority') openApsPriorityForm();
            if (name === 'edit-priority') openApsPriorityForm(id);
            if (name === 'delete-priority') confirmAction({ title: 'Xóa bộ ưu tiên', text: 'Bộ ưu tiên sẽ bị ẩn.', danger: true, okText: 'Xóa' }).then((ok) => ok && apsAction('/dieu-do/priorities/' + id, null, null, 'DELETE'));
        });
        loadApsLookups().finally(loadApsPanel);
    }

    async function loadApsLookups() {
        try { apsState.lookups = (await api('/dieu-do/lookups')).data || null; } catch (error) { apsState.lookups = null; }
    }

    function loadApsPanel() {
        if (apsState.tab === 'tasks') return loadApsTasks();
        if (apsState.tab === 'logs') return loadApsLogs();
        if (apsState.tab === 'issues') return loadApsIssues();
        if (apsState.tab === 'worker') return loadApsWorker();
        if (apsState.tab === 'master') return loadApsMaster();
        return loadApsSchedules();
    }

    async function apsAction(path, message, body = null, method = 'POST') {
        try {
            const res = await api(path, { method, body });
            toast(message || res.message || 'Đã cập nhật.');
            await loadApsLookups();
            loadApsPanel();
            return res;
        } catch (error) {
            toast(error.message, 'error');
            throw error;
        }
    }

    function apsLenhOptions(selected = '') {
        const rows = apsState.lookups?.work_orders || [];
        return `<option value="">— Chọn lệnh —</option>` + rows.map((w) => `<option value="${w.id}" ${String(w.id) === String(selected) ? 'selected' : ''}>${esc(w.ma)} · ${esc(w.muc_dich || '')}</option>`).join('');
    }

    function apsTaskOptions(selected = '') {
        return `<option value="">— Chọn nhiệm vụ —</option>` + apsState.tasks.map((t) => `<option value="${t.id}" ${String(t.id) === String(selected) ? 'selected' : ''}>${esc(t.ma)} · ${esc(t.cong_doan)} · ${esc(t.lenh_ma || '')}</option>`).join('');
    }

    async function loadApsSchedules() {
        const panel = $('#aps-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải lịch sản xuất…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(apsState.sf).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [res, stats] = await Promise.all([api('/dieu-do/schedules?' + qs.toString()), api('/dieu-do/stats')]);
            apsState.schedules = res.data?.rows || [];
            apsState.stats = stats.data || {};
            renderApsSchedules();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderApsSchedules() {
        const panel = $('#aps-panel');
        if (!panel) return;
        const f = apsState.sf;
        const s = apsState.stats || {};
        const rows = apsState.schedules.map((r) => {
            const acts = [];
            if (r.trang_thai === 'DU_KIEN') {
                acts.push(`<button class="btn btn-sm btn-outline" type="button" data-aps="submit-schedule" data-id="${r.id}">Trình duyệt</button>`);
                acts.push(`<button class="icon-btn" type="button" data-aps="delete-schedule" data-id="${r.id}" title="Xóa">${icon('trash')}</button>`);
            }
            if (['DU_KIEN', 'CHO_DUYET'].includes(r.trang_thai)) {
                acts.push(`<button class="btn btn-sm btn-primary" type="button" data-aps="approve-schedule" data-id="${r.id}">Duyệt</button>`);
            }
            if (r.trang_thai !== 'HUY') {
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-aps="revise-schedule" data-id="${r.id}">Điều chỉnh</button>`);
            }
            acts.push(`<button class="icon-btn" type="button" data-aps="schedule-detail" data-id="${r.id}" title="Chi tiết">${icon('eye')}</button>`);
            const snap = r.hard_count ?? null;
            return `<tr>
                <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
                <td class="num">${formatDate(r.tu_ngay)} → ${formatDate(r.den_ngay)}</td>
                <td class="num">v${formatNumber(r.phien_ban)}</td>
                <td class="num">${formatNumber(r.so_dong)} dòng · ${formatNumber(r.so_lenh)} lệnh</td>
                <td>${esc(r.uu_tien_ten || 'Mặc định')}</td>
                <td>${badge(r.trang_thai, 'aps_state')}</td>
                <td>${esc(r.nguoi_duyet_ten || '—')}</td>
                <td class="num">${acts.join(' ')}</td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="aps-sc-q" type="search" placeholder="Tìm mã/tên lịch…" value="${esc(f.q)}">
                <select id="aps-sc-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('aps_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <input class="ws-search" id="aps-sc-from" type="date" value="${esc(f.tu_ngay)}" style="max-width:160px">
                <input class="ws-search" id="aps-sc-to" type="date" value="${esc(f.den_ngay)}" style="max-width:160px">
                <button class="btn btn-sm btn-primary" type="button" data-aps="apply-schedules">Lọc</button>
            </div>
            <div class="ws-toolbar-actions">
                ${refreshBtn('aps')}
                <button class="btn btn-sm btn-outline" type="button" data-aps="generate">${icon('plus')} Lập lịch</button>
            </div>
        </div>
        <div class="ws-stat-strip">
            ${statTile('Lịch', formatNumber(s.lich || 0))}
            ${statTile('Chờ duyệt', formatNumber(s.lich_cho_duyet || 0))}
            ${statTile('Đã duyệt', formatNumber(s.lich_da_duyet || 0), 'Chính thức hiệu lực')}
            ${statTile('Dòng lịch', formatNumber(s.dong_lich || 0))}
            ${statTile('Cam kết thay đổi', formatNumber(s.cam_ket || 0), 'Giữ mốc gốc')}
        </div>
        <p class="ws-kpi-note">Lịch dự kiến không tự cập nhật cam kết khách hàng. Lịch chỉ chính thức khi được duyệt; vi phạm ràng buộc cứng (chất lượng/công suất/kỹ thuật) cần lý do phê duyệt ngoại lệ.</p>
        ${table([{ label: 'Mã / Tên' }, { label: 'Khung lịch', num: true }, { label: 'Bản', num: true }, { label: 'Quy mô', num: true }, { label: 'Ưu tiên' }, { label: 'Trạng thái' }, { label: 'Người duyệt' }, { label: '' }], rows, { empty: 'Chưa có lịch sản xuất. Bấm "Lập lịch" để sinh từ lệnh.' })}`;
    }

    function openApsGenerate() {
        const lk = apsState.lookups || {};
        formModal({
            title: 'Lập lịch sản xuất dự kiến',
            eyebrow: 'Module 17 · Nhóm 12 APS',
            wide: true,
            intro: 'Sinh lịch từ công đoạn kỹ thuật của lệnh. Ràng buộc công đoạn, công suất và kỹ thuật áp dụng cứng; lịch chưa hiệu lực tới khi duyệt.',
            fields: [
                { name: 'ten', label: 'Tên lịch' },
                { name: 'ma', label: 'Mã (bỏ trống tự sinh)' },
                { name: 'tu_ngay', label: 'Từ ngày', type: 'date', value: new Date().toISOString().slice(0, 10), required: true },
                { name: 'den_ngay', label: 'Đến ngày', type: 'date', value: addDays(new Date().toISOString().slice(0, 10), 14), required: true },
                { name: 'uu_tien_id', label: 'Bộ ưu tiên', type: 'select', options: pairMap(lk.priorities || [], (p) => p.ten) },
                { name: 'ly_do', label: 'Lý do / ghi chú lập lịch', type: 'textarea', full: true },
            ],
            submitText: 'Lập lịch',
            onSubmit: async (payload) => {
                const res = await api('/dieu-do/schedules/generate', { method: 'POST', body: payload });
                const d = res.data || {};
                toast(res.message || 'Đã lập lịch.');
                if (d.hard?.length) toast('Ràng buộc cứng: ' + d.hard.join(' '), 'error');
                else if (d.soft?.length) toast('Cảnh báo: ' + d.soft.join(' '), 'info');
                loadApsSchedules();
            },
        });
    }

    function openApsApproveSchedule(id) {
        formModal({
            title: 'Phê duyệt lịch sản xuất',
            eyebrow: 'Giữ ảnh hưởng trước/sau',
            wide: true,
            intro: 'Nếu lịch vi phạm ràng buộc cứng, bắt buộc nhập lý do phê duyệt ngoại lệ có thẩm quyền. Cam kết khách hàng không tự đổi.',
            fields: [
                { name: 'ly_do', label: 'Lý do phê duyệt (nếu có ngoại lệ)', type: 'textarea', full: true },
            ],
            submitText: 'Phê duyệt lịch',
            onSubmit: async (payload) => {
                const res = await api('/dieu-do/schedules/' + id + '/approve', { method: 'POST', body: payload });
                toast(res.message || 'Đã duyệt lịch.');
                loadApsSchedules();
            },
        });
    }

    async function openApsScheduleDetail(id) {
        try {
            const data = (await api('/dieu-do/schedules/' + id)).data;
            const s = data.schedule;
            const snap = data.snapshot || {};
            const lines = (data.lines || []).map((r) => `<tr>
                <td><b>${esc(r.lenh_ma || '—')}</b></td><td>${esc(r.cong_doan)}</td><td>${esc(labelOf('work_group', r.nhom_tho) || r.nhom_tho || '—')}</td>
                <td class="num">${formatDate(r.ngay_bat_dau)} → ${formatDate(r.ngay_ket_thuc)}</td>
                <td class="num">${formatNumber(r.gio_du_kien, 2)} h</td>
                <td class="num">${formatDate(r.ngay_cam_ket)}</td>
                <td>${esc(r.ghi_chu || '')}</td>
            </tr>`).join('');
            const cks = (data.commitments || []).map((r) => `<tr><td>${esc(r.ma)}</td><td>${esc(r.lenh_ma || '—')}</td><td class="num">${formatDate(r.moc_cam_ket_goc)}</td><td class="num">${formatDate(r.moc_du_kien_moi)}</td><td>${badge(r.trang_thai, 'commitment_state')}</td><td>${esc(r.ly_do || '—')}</td></tr>`).join('');
            const hard = (snap.hard || []).map((w) => `<li>${esc(w)}</li>`).join('');
            const soft = (snap.soft || []).map((w) => `<li>${esc(w)}</li>`).join('');
            const cap = Object.entries(snap.capacity || {}).map(([g, v]) => `<tr><td>${esc(labelOf('work_group', g) || g)}</td><td class="num">${formatNumber(v.can, 2)}</td><td class="num">${formatNumber(v.co, 2)}</td></tr>`).join('');
            openModal({
                title: s.ma + ' · Lịch sản xuất',
                eyebrow: 'Module 17 · Chi tiết lịch',
                wide: true,
                body: `<div class="ws-facts">
                    <div><dt>Khung</dt><dd>${formatDate(s.tu_ngay)} → ${formatDate(s.den_ngay)}</dd></div>
                    <div><dt>Phiên bản</dt><dd>v${formatNumber(s.phien_ban)}</dd></div>
                    <div><dt>Trạng thái</dt><dd>${badge(s.trang_thai, 'aps_state')}</dd></div>
                    <div><dt>Ưu tiên</dt><dd>${esc(s.uu_tien_ten || 'Mặc định')}</dd></div>
                    <div><dt>Người duyệt</dt><dd>${esc(s.nguoi_duyet_ten || '—')}</dd></div>
                    <div><dt>Lý do</dt><dd>${esc(s.ly_do || '—')}</dd></div>
                </div>
                ${hard ? `<div class="form-alert is-error"><b>Vi phạm ràng buộc cứng</b><ul class="ws-warn-list">${hard}</ul></div>` : ''}
                ${soft ? `<div class="form-alert is-warning"><b>Cảnh báo mềm</b><ul class="ws-warn-list">${soft}</ul></div>` : ''}
                <h4 class="ws-subtitle">Công suất nhóm thợ trong khung</h4>
                ${table([{ label: 'Nhóm' }, { label: 'Cần (giờ)', num: true }, { label: 'Khả dụng (giờ)', num: true }], cap, { empty: 'Không có dữ liệu công suất.' })}
                <h4 class="ws-subtitle">Dòng lịch</h4>
                ${table([{ label: 'Lệnh' }, { label: 'Công đoạn' }, { label: 'Nhóm' }, { label: 'Thời gian', num: true }, { label: 'Giờ dự kiến', num: true }, { label: 'Cam kết gốc', num: true }, { label: 'Ghi chú' }], lines, { empty: 'Không có dòng lịch.' })}
                <h4 class="ws-subtitle">Cam kết & thay đổi</h4>
                ${table([{ label: 'Mã' }, { label: 'Lệnh' }, { label: 'Mốc gốc', num: true }, { label: 'Mốc mới', num: true }, { label: 'Trạng thái' }, { label: 'Lý do' }], cks, { empty: 'Chưa ghi nhận cam kết.' })}`,
            });
        } catch (error) { toast(error.message, 'error'); }
    }

    async function loadApsTasks() {
        const panel = $('#aps-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải nhiệm vụ MES…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(apsState.tf).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const res = await api('/dieu-do/tasks?' + qs.toString());
            apsState.tasks = res.data?.rows || [];
            renderApsTasks();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderApsTasks() {
        const panel = $('#aps-panel');
        if (!panel) return;
        const f = apsState.tf;
        const rows = apsState.tasks.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.lenh_ma || '—')}</small></td>
            <td>${esc(r.cong_doan)}</td>
            <td>${esc(labelOf('work_group', r.nhom_tho) || r.nhom_tho || '—')}</td>
            <td>${esc(r.nguoi_thuc_hien_ten || r.nguoi_thuc_hien_ho_ten || '—')}<small class="cell-sub">Nhập: ${esc(r.nguoi_nhap_ten || '—')}</small></td>
            <td class="num">${formatNumber(r.so_luong_giao, 3)}</td>
            <td class="num">${formatNumber(r.so_luong_dat, 3)}</td>
            <td class="num">${r.ty_le_dat === null ? '—' : formatNumber(r.ty_le_dat, 1) + '%'}</td>
            <td class="num">${formatDate(r.han_hoan_thanh)}</td>
            <td>${badge(r.trang_thai, 'mes_state')}</td>
            <td class="num"><button class="icon-btn" type="button" data-aps="edit-task" data-id="${r.id}" title="Sửa">${icon('edit')}</button></td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="aps-task-q" type="search" placeholder="Tìm mã, công đoạn, người làm, lệnh…" value="${esc(f.q)}">
                <select id="aps-task-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('mes_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <select id="aps-task-group"><option value="">Mọi nhóm</option>${Object.entries(optionRows('work_group')).map(([v, l]) => `<option value="${v}" ${v === f.nhom_tho ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-aps="apply-tasks">Lọc</button>
            </div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-aps="new-task">${icon('plus')} Giao việc</button></div>
        </div>
        <p class="ws-kpi-note">Công nhân không cần tài khoản: chỉ cần nhập tên người thực hiện. Người nhập liệu được ghi nhận riêng.</p>
        ${table([{ label: 'Mã / Lệnh' }, { label: 'Công đoạn' }, { label: 'Nhóm' }, { label: 'Người thực hiện' }, { label: 'Giao', num: true }, { label: 'Đạt', num: true }, { label: 'Tỷ lệ', num: true }, { label: 'Hạn', num: true }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có nhiệm vụ MES.' })}`;
    }

    function openApsTaskForm(id = null) {
        const row = id ? apsState.tasks.find((r) => Number(r.id) === Number(id)) : null;
        const users = (apsState.lookups?.users || []);
        formModal({
            title: row ? 'Cập nhật nhiệm vụ' : 'Giao nhiệm vụ sản xuất',
            eyebrow: 'Module 17 · Nhóm 13 MES',
            wide: true,
            fields: [
                { name: 'lenh_id', label: 'Lệnh sản xuất', type: 'select', options: null, value: row?.lenh_id || '', required: true, help: 'Chọn lệnh nguồn của nhiệm vụ.' },
                { name: 'ma', label: 'Mã nhiệm vụ (bỏ trống tự sinh)', value: row?.ma || '' },
                { name: 'cong_doan', label: 'Công đoạn', required: true, value: row?.cong_doan || '' },
                { name: 'nhom_tho', label: 'Nhóm thợ', type: 'select', options: optionRows('work_group'), value: row?.nhom_tho || 'CHINH' },
                { name: 'nguoi_thuc_hien_ten', label: 'Tên người thực hiện', value: row?.nguoi_thuc_hien_ten || row?.nguoi_thuc_hien_ho_ten || '' },
                { name: 'nguoi_thuc_hien_id', label: 'Tài khoản (nếu có)', type: 'select', options: pairMap(users, (u) => u.ho_ten), value: row?.nguoi_thuc_hien_id || '' },
                { name: 'so_luong_giao', label: 'Số lượng giao', type: 'number', required: true, value: row?.so_luong_giao ?? '' },
                { name: 'ngay_bat_dau', label: 'Ngày bắt đầu', type: 'date', value: row?.ngay_bat_dau || new Date().toISOString().slice(0, 10) },
                { name: 'han_hoan_thanh', label: 'Hạn hoàn thành', type: 'date', value: row?.han_hoan_thanh || '' },
                { name: 'phien_ban_ky_thuat', label: 'Phiên bản kỹ thuật', value: row?.phien_ban_ky_thuat || '' },
                { name: 'anh_ban_ve', label: 'Ảnh/bản vẽ', value: row?.anh_ban_ve || '' },
                { name: 'tieu_chuan', label: 'Tiêu chuẩn', value: row?.tieu_chuan || '' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: optionRows('mes_state'), value: row?.trang_thai || 'CHUA_LAM' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: row ? 'Lưu thay đổi' : 'Giao nhiệm vụ',
            onSubmit: async (payload) => {
                const res = await api(row ? '/dieu-do/tasks/' + row.id : '/dieu-do/tasks', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu nhiệm vụ.');
                loadApsTasks();
            },
        });
        // Nạp danh sách lệnh vào select (formModal dựng xong mới có DOM).
        const select = $('#wsf-lenh_id');
        if (select) { select.innerHTML = apsLenhOptions(row?.lenh_id || ''); select.disabled = false; }
    }

    async function loadApsLogs() {
        const panel = $('#aps-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải nhật ký sản xuất…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(apsState.lf).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [logs, tasks, stats] = await Promise.all([
                api('/dieu-do/logs?' + qs.toString()),
                api('/dieu-do/tasks'),
                api('/dieu-do/stats'),
            ]);
            apsState.logs = logs.data?.rows || [];
            apsState.tasks = tasks.data?.rows || [];
            apsState.stats = stats.data || {};
            renderApsLogs();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderApsLogs() {
        const panel = $('#aps-panel');
        if (!panel) return;
        const f = apsState.lf;
        const s = apsState.stats || {};
        const rows = apsState.logs.map((r) => {
            const acts = [];
            if (r.trang_thai !== 'DA_XAC_NHAN') {
                acts.push(`<button class="btn btn-sm btn-primary" type="button" data-aps="confirm-log" data-id="${r.id}">Xác nhận</button>`);
            }
            if (r.trang_thai === 'DA_XAC_NHAN') {
                acts.push(`<button class="btn btn-sm btn-ghost" type="button" data-aps="revise-log" data-id="${r.id}">Sửa (có lý do)</button>`);
            }
            const history = Array.isArray(r.lich_su) ? r.lich_su : [];
            return `<tr>
                <td><b>${esc(r.nhiem_vu_ma || '—')}</b><small class="cell-sub">${esc(r.lenh_ma || '')} · ${esc(r.cong_doan || '')}</small></td>
                <td>${esc(r.nguoi_thuc_hien_ten || '—')}</td>
                <td class="num">${formatNumber(r.so_luong_hoan_thanh, 3)}</td>
                <td class="num">${formatNumber(r.so_luong_dat, 3)}</td>
                <td class="num">${formatNumber(r.so_luong_loi, 3)}</td>
                <td class="num">${formatNumber(r.gio_thuc_te, 2)} h</td>
                <td>${badge(r.trang_thai, 'mes_log_state')}</td>
                <td class="num">${history.length ? history.length + ' lần sửa' : '—'}</td>
                <td class="num">${acts.join(' ')}</td>
            </tr>`;
        }).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="aps-log-q" type="search" placeholder="Tìm nhiệm vụ, lệnh, người thực hiện…" value="${esc(f.q)}">
                <select id="aps-log-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('mes_log_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-aps="apply-logs">Lọc</button>
            </div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-aps="new-log">${icon('plus')} Ghi nhật ký</button></div>
        </div>
        <div class="ws-stat-strip">
            ${statTile('Sản lượng đạt', formatNumber(s.san_luong_dat || 0, 3))}
            ${statTile('Sản lượng lỗi', formatNumber(s.san_luong_loi || 0, 3))}
            ${statTile('Nhật ký chờ xác nhận', formatNumber(s.nhat_ky_cho || 0))}
            ${statTile('Nhiệm vụ đang mở', formatNumber(s.nhiem_vu_mo || 0))}
        </div>
        <p class="ws-kpi-note">Sản lượng đạt không vượt số lượng giao của nhiệm vụ. Sửa nhật ký đã xác nhận bắt buộc nhập lý do và lưu lịch sử trước/sau.</p>
        ${table([{ label: 'Nhiệm vụ / Lệnh' }, { label: 'Người thực hiện' }, { label: 'Hoàn thành', num: true }, { label: 'Đạt', num: true }, { label: 'Lỗi', num: true }, { label: 'Giờ', num: true }, { label: 'Trạng thái' }, { label: 'Lịch sử', num: true }, { label: '' }], rows, { empty: 'Chưa có nhật ký sản xuất.' })}`;
    }

    function openApsLogForm() {
        if (!apsState.tasks.length) { toast('Chưa có nhiệm vụ để ghi nhật ký.', 'error'); return; }
        formModal({
            title: 'Ghi nhật ký sản xuất',
            eyebrow: 'Module 17 · Nhóm 13 MES',
            wide: true,
            intro: 'Tách người thực hiện và người nhập liệu. Sản lượng đạt + lỗi không vượt số lượng hoàn thành và không vượt lượng giao.',
            fields: [
                { name: 'nhiem_vu_id', label: 'Nhiệm vụ', type: 'select', options: pairMap(apsState.tasks, (t) => t.ma + ' · ' + t.cong_doan), required: true },
                { name: 'nguoi_thuc_hien_ten', label: 'Người thực hiện (tên)', value: '' },
                { name: 'so_luong_hoan_thanh', label: 'Số lượng hoàn thành', type: 'number', required: true },
                { name: 'so_luong_dat', label: 'Số lượng đạt', type: 'number', required: true },
                { name: 'so_luong_loi', label: 'Số lượng lỗi', type: 'number' },
                { name: 'gio_thuc_te', label: 'Giờ thực tế', type: 'number' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            submitText: 'Ghi nhật ký',
            onSubmit: async (payload) => {
                const res = await api('/dieu-do/logs', { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi nhật ký.');
                loadApsLogs();
            },
        });
    }

    function openApsReviseLog(id) {
        const row = apsState.logs.find((r) => Number(r.id) === Number(id));
        formModal({
            title: 'Sửa nhật ký đã xác nhận',
            eyebrow: 'Bắt buộc lý do & lịch sử',
            wide: true,
            fields: [
                { name: 'so_luong_hoan_thanh', label: 'Số lượng hoàn thành', type: 'number', value: row?.so_luong_hoan_thanh ?? '' },
                { name: 'so_luong_dat', label: 'Số lượng đạt', type: 'number', value: row?.so_luong_dat ?? '' },
                { name: 'so_luong_loi', label: 'Số lượng lỗi', type: 'number', value: row?.so_luong_loi ?? '' },
                { name: 'gio_thuc_te', label: 'Giờ thực tế', type: 'number', value: row?.gio_thuc_te ?? '' },
                { name: 'ly_do_sua', label: 'Lý do sửa', type: 'textarea', required: true, full: true },
            ],
            submitText: 'Lưu & chờ xác nhận lại',
            onSubmit: async (payload) => {
                const res = await api('/dieu-do/logs/' + id + '/revise', { method: 'POST', body: payload });
                toast(res.message || 'Đã sửa nhật ký.');
                loadApsLogs();
            },
        });
    }

    async function loadApsIssues() {
        const panel = $('#aps-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải sự cố sản xuất…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(apsState.if).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const [issues, tasks, stats] = await Promise.all([
                api('/dieu-do/issues?' + qs.toString()),
                api('/dieu-do/tasks'),
                api('/dieu-do/stats'),
            ]);
            apsState.issues = issues.data?.rows || [];
            apsState.tasks = tasks.data?.rows || [];
            apsState.stats = stats.data || {};
            renderApsIssues();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderApsIssues() {
        const panel = $('#aps-panel');
        if (!panel) return;
        const f = apsState.if;
        const s = apsState.stats || {};
        const rows = apsState.issues.map((r) => `<tr>
            <td><b>${esc(r.nhiem_vu_ma || r.nhiem_vu_id || '—')}</b><small class="cell-sub">${esc(r.cong_doan || '')}</small></td>
            <td>${badge(r.loai, 'issue_type')}</td>
            <td>${esc(r.mo_ta)}</td>
            <td>${esc(r.anh_huong || '—')}</td>
            <td>${esc(r.nguoi_xu_ly_ten || '—')}</td>
            <td>${badge(r.trang_thai, 'issue_state')}</td>
            <td class="num">${r.trang_thai === 'MO' ? `<button class="btn btn-sm btn-primary" type="button" data-aps="resolve-issue" data-id="${r.id}">Xử lý</button>` : ''}</td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <input class="ws-search" id="aps-issue-q" type="search" placeholder="Tìm mô tả, nhiệm vụ…" value="${esc(f.q)}">
                <select id="aps-issue-type"><option value="">Mọi loại</option>${Object.entries(optionRows('issue_type')).map(([v, l]) => `<option value="${v}" ${v === f.loai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <select id="aps-issue-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('issue_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-aps="apply-issues">Lọc</button>
            </div>
            <div class="ws-toolbar-actions"><button class="btn btn-sm btn-outline" type="button" data-aps="new-issue">${icon('plus')} Sự cố</button></div>
        </div>
        <div class="ws-stat-strip">
            ${statTile('Sự cố đang mở', formatNumber(s.su_co_mo || 0))}
            ${statTile('Nhiệm vụ', formatNumber(s.nhiem_vu || 0))}
        </div>
        <p class="ws-kpi-note">Sự cố nên gắn nhiệm vụ để điều độ và đánh giá tác động. Sự cố chưa xử lý hiển thị nổi bật.</p>
        ${table([{ label: 'Nhiệm vụ / Công đoạn' }, { label: 'Loại' }, { label: 'Mô tả' }, { label: 'Ảnh hưởng' }, { label: 'Người xử lý' }, { label: 'Trạng thái' }, { label: '' }], rows, { empty: 'Chưa có sự cố.' })}`;
    }

    function openApsIssueForm() {
        if (!apsState.tasks.length) { toast('Chưa có nhiệm vụ để gắn sự cố.', 'error'); return; }
        formModal({
            title: 'Báo sự cố sản xuất',
            eyebrow: 'Module 17 · Nhóm 13 MES',
            wide: true,
            fields: [
                { name: 'nhiem_vu_id', label: 'Nhiệm vụ', type: 'select', options: pairMap(apsState.tasks, (t) => t.ma + ' · ' + t.cong_doan), required: true },
                { name: 'loai', label: 'Loại sự cố', type: 'select', options: optionRows('issue_type'), value: 'KHAC' },
                { name: 'mo_ta', label: 'Mô tả', type: 'textarea', required: true, full: true },
                { name: 'anh_huong', label: 'Ảnh hưởng', value: '' },
                { name: 'anh', label: 'Ảnh (đường dẫn)', value: '' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true },
            ],
            submitText: 'Ghi nhận sự cố',
            onSubmit: async (payload) => {
                const res = await api('/dieu-do/issues', { method: 'POST', body: payload });
                toast(res.message || 'Đã ghi nhận sự cố.');
                loadApsIssues();
            },
        });
    }

    async function loadApsWorker() {
        const panel = $('#aps-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải màn hình công nhân…</div>';
        try {
            const qs = new URLSearchParams();
            Object.entries(apsState.wf).forEach(([k, v]) => { if (v !== '') qs.set(k, v); });
            const res = await api('/dieu-do/worker-view?' + qs.toString());
            apsState.worker = res.data || null;
            renderApsWorker();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderApsWorker() {
        const panel = $('#aps-panel');
        if (!panel) return;
        const w = apsState.worker || {};
        const f = apsState.wf;
        const rows = (w.rows || []).map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.lenh_ma || '')}</small></td>
            <td>${esc(r.cong_doan)}</td>
            <td>${esc(labelOf('work_group', r.nhom_tho) || r.nhom_tho || '—')}</td>
            <td>${esc(r.nguoi_thuc_hien_ten || '—')}</td>
            <td class="num">${formatNumber(r.so_luong_giao, 3)}</td>
            <td class="num">${formatNumber(r.so_luong_dat, 3)}</td>
            <td class="num">${formatNumber(r.con_lai, 3)}</td>
            <td class="num">${formatDate(r.han_hoan_thanh)}</td>
            <td>${badge(r.trang_thai, 'mes_state')}</td>
            <td>${esc(r.tieu_chuan || r.ghi_chu || '—')}</td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group">
                <select id="aps-worker-group"><option value="">Mọi nhóm</option>${Object.entries(optionRows('work_group')).map(([v, l]) => `<option value="${v}" ${v === f.nhom_tho ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <select id="aps-worker-status"><option value="">Mọi trạng thái</option>${Object.entries(optionRows('mes_state')).map(([v, l]) => `<option value="${v}" ${v === f.trang_thai ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>
                <button class="btn btn-sm btn-primary" type="button" data-aps="apply-worker">Xem</button>
            </div>
        </div>
        <div class="form-alert is-info">${esc(w.ghi_chu || 'Màn hình công nhân chỉ hiển thị công việc và sản lượng; ẩn giá, lợi nhuận và lương.')}</div>
        ${table([{ label: 'Nhiệm vụ / Lệnh' }, { label: 'Công đoạn' }, { label: 'Nhóm' }, { label: 'Người làm' }, { label: 'Giao', num: true }, { label: 'Đạt', num: true }, { label: 'Còn lại', num: true }, { label: 'Hạn', num: true }, { label: 'Trạng thái' }, { label: 'Tiêu chuẩn' }], rows, { empty: 'Không có nhiệm vụ cho bộ lọc này.' })}`;
    }

    async function loadApsMaster() {
        const panel = $('#aps-panel');
        if (panel) panel.innerHTML = '<div class="ws-loading">Đang tải ràng buộc & ưu tiên…</div>';
        try {
            const [routings, priorities] = await Promise.all([api('/dieu-do/routings'), api('/dieu-do/priorities')]);
            apsState.routings = routings.data?.rows || [];
            apsState.priorities = priorities.data?.rows || [];
            renderApsMaster();
        } catch (error) {
            if (panel) panel.innerHTML = `<div class="panel-empty">${esc(error.message)}</div>`;
        }
    }

    function renderApsMaster() {
        const panel = $('#aps-panel');
        if (!panel) return;
        const rRows = apsState.routings.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b></td>
            <td>${esc(r.cong_doan_truoc)}</td>
            <td>${esc(r.cong_doan_sau)}</td>
            <td class="num">${formatNumber(r.thoi_gian_cho_phut)} phút</td>
            <td class="num">${formatNumber(r.lo_chuyen_tiep_toi_thieu, 3)}</td>
            <td>${badge(r.trang_thai, 'active')}</td>
            <td class="num"><button class="icon-btn" type="button" data-aps="edit-routing" data-id="${r.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn" type="button" data-aps="delete-routing" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');
        const pRows = apsState.priorities.map((r) => `<tr>
            <td><b>${esc(r.ma)}</b><small class="cell-sub">${esc(r.ten)}</small></td>
            <td>${badge(r.pham_vi, 'priority_scope')}</td>
            <td class="num">${formatNumber(r.trong_so_tien_do, 1)}</td>
            <td class="num">${formatNumber(r.trong_so_chi_phi, 1)}</td>
            <td class="num">${formatNumber(r.trong_so_loi_nhuan, 1)}</td>
            <td class="num">${formatNumber(r.trong_so_tai, 1)}</td>
            <td>${esc(r.nguoi_thiet_lap_ten || '—')}</td>
            <td>${badge(r.trang_thai, 'active')}</td>
            <td class="num"><button class="icon-btn" type="button" data-aps="edit-priority" data-id="${r.id}" title="Sửa">${icon('edit')}</button><button class="icon-btn" type="button" data-aps="delete-priority" data-id="${r.id}" title="Xóa">${icon('trash')}</button></td>
        </tr>`).join('');

        panel.innerHTML = `<div class="ws-toolbar">
            <div class="ws-toolbar-group"><h4 class="ws-subtitle" style="margin:0">Ràng buộc công đoạn &amp; bộ ưu tiên</h4></div>
            <div class="ws-toolbar-actions">
                <button class="btn btn-sm btn-outline" type="button" data-aps="new-routing">${icon('plus')} Ràng buộc</button>
                <button class="btn btn-sm btn-outline" type="button" data-aps="new-priority">${icon('plus')} Ưu tiên</button>
            </div>
        </div>
        <h4 class="ws-subtitle">Ràng buộc công đoạn (thời gian chờ, lô chuyển tiếp)</h4>
        ${table([{ label: 'Mã' }, { label: 'Công đoạn trước' }, { label: 'Công đoạn sau' }, { label: 'Chờ', num: true }, { label: 'Lô tối thiểu', num: true }, { label: 'Trạng thái' }, { label: '' }], rRows, { empty: 'Chưa có ràng buộc công đoạn.' })}
        <h4 class="ws-subtitle">Bộ ưu tiên đa mục tiêu</h4>
        ${table([{ label: 'Mã / Tên' }, { label: 'Phạm vi' }, { label: 'Tiến độ', num: true }, { label: 'Chi phí', num: true }, { label: 'Lợi nhuận', num: true }, { label: 'Tải', num: true }, { label: 'Người lập' }, { label: 'Trạng thái' }, { label: '' }], pRows, { empty: 'Chưa có bộ ưu tiên.' })}
        <p class="ws-kpi-note">Tổng trọng số bộ ưu tiên phải bằng 100. Chất lượng, công suất và kỹ thuật luôn là ràng buộc cứng, không phải trọng số mềm.</p>`;
    }

    function openApsRoutingForm(id = null) {
        const row = id ? apsState.routings.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật ràng buộc công đoạn' : 'Thêm ràng buộc công đoạn',
            eyebrow: 'Module 17 · Nhóm 12 APS',
            fields: [
                { name: 'ma', label: 'Mã (bỏ trống tự sinh)', value: row?.ma || '' },
                { name: 'cong_doan_truoc', label: 'Công đoạn trước', required: true, value: row?.cong_doan_truoc || '' },
                { name: 'cong_doan_sau', label: 'Công đoạn sau', required: true, value: row?.cong_doan_sau || '' },
                { name: 'thoi_gian_cho_phut', label: 'Thời gian chờ (phút)', type: 'number', value: row?.thoi_gian_cho_phut ?? 0 },
                { name: 'lo_chuyen_tiep_toi_thieu', label: 'Lô chuyển tiếp tối thiểu', type: 'number', value: row?.lo_chuyen_tiep_toi_thieu ?? 0 },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: optionRows('active'), value: row?.trang_thai || 'HOAT_DONG' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: row ? 'Lưu thay đổi' : 'Thêm ràng buộc',
            onSubmit: async (payload) => {
                const res = await api(row ? '/dieu-do/routings/' + row.id : '/dieu-do/routings', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu ràng buộc.');
                loadApsMaster();
            },
        });
    }

    function openApsPriorityForm(id = null) {
        const row = id ? apsState.priorities.find((r) => Number(r.id) === Number(id)) : null;
        formModal({
            title: row ? 'Cập nhật bộ ưu tiên' : 'Thêm bộ ưu tiên',
            eyebrow: 'Module 17 · Nhóm 12 APS',
            wide: true,
            intro: 'Tổng 4 trọng số phải bằng 100. Trọng số chỉ điều chỉnh mục tiêu mềm; ràng buộc cứng không bị ghi đè.',
            fields: [
                { name: 'ten', label: 'Tên bộ ưu tiên', required: true, value: row?.ten || '' },
                { name: 'ma', label: 'Mã (bỏ trống tự sinh)', value: row?.ma || '' },
                { name: 'pham_vi', label: 'Phạm vi', type: 'select', options: optionRows('priority_scope'), value: row?.pham_vi || 'MAC_DINH' },
                { name: 'trong_so_tien_do', label: 'Trọng số tiến độ', type: 'number', value: row?.trong_so_tien_do ?? 40, required: true },
                { name: 'trong_so_chi_phi', label: 'Trọng số chi phí', type: 'number', value: row?.trong_so_chi_phi ?? 20, required: true },
                { name: 'trong_so_loi_nhuan', label: 'Trọng số lợi nhuận', type: 'number', value: row?.trong_so_loi_nhuan ?? 20, required: true },
                { name: 'trong_so_tai', label: 'Trọng số tải', type: 'number', value: row?.trong_so_tai ?? 20, required: true },
                { name: 'hieu_luc_tu', label: 'Hiệu lực từ', type: 'date', value: row?.hieu_luc_tu || '' },
                { name: 'hieu_luc_den', label: 'Hiệu lực đến', type: 'date', value: row?.hieu_luc_den || '' },
                { name: 'trang_thai', label: 'Trạng thái', type: 'select', options: optionRows('active'), value: row?.trang_thai || 'HOAT_DONG' },
                { name: 'ghi_chu', label: 'Ghi chú', type: 'textarea', full: true, value: row?.ghi_chu || '' },
            ],
            submitText: row ? 'Lưu thay đổi' : 'Thêm bộ ưu tiên',
            onSubmit: async (payload) => {
                const res = await api(row ? '/dieu-do/priorities/' + row.id : '/dieu-do/priorities', { method: row ? 'PUT' : 'POST', body: payload });
                toast(res.message || 'Đã lưu bộ ưu tiên.');
                loadApsMaster();
            },
        });
    }

    /* Giữ nguyên vị trí cuộn khi chuyển tab: khóa chiều cao panel trong lúc tải
       để trang không bị thu nhỏ rồi nhảy về đầu (trông như tải lại trang). */
    function wrapPanelLoader(loader) {
        return function wrappedPanelLoader(...args) {
            const panel = document.querySelector('.workspace-root [id$="-panel"].data-card');
            if (!panel) return loader.apply(this, args);
            const scrollY = window.scrollY;
            const height = panel.offsetHeight;
            if (height > 0) panel.style.minHeight = `${height}px`;
            return Promise.resolve()
                .then(() => loader.apply(this, args))
                .finally(() => {
                    panel.style.minHeight = '';
                    requestAnimationFrame(() => window.scrollTo(0, scrollY));
                });
        };
    }

    loadWhPanel = wrapPanelLoader(loadWhPanel);
    loadMrpPanel = wrapPanelLoader(loadMrpPanel);
    loadPlanningPanel = wrapPanelLoader(loadPlanningPanel);
    loadHrPanel = wrapPanelLoader(loadHrPanel);
    loadOrdPanel = wrapPanelLoader(loadOrdPanel);
    loadQualityPanel = wrapPanelLoader(loadQualityPanel);
    loadFinancePanel = wrapPanelLoader(loadFinancePanel);
    loadAdminPanel = wrapPanelLoader(loadAdminPanel);
    loadPricingPanel = wrapPanelLoader(loadPricingPanel);
    loadWarrantyPanel = wrapPanelLoader(loadWarrantyPanel);
    loadEvaluationPanel = wrapPanelLoader(loadEvaluationPanel);
    loadAnalyticsPanel = wrapPanelLoader(loadAnalyticsPanel);
    loadInternalPanel = wrapPanelLoader(loadInternalPanel);
    loadQuarterlyPanel = wrapPanelLoader(loadQuarterlyPanel);
    loadIntakePanel = wrapPanelLoader(loadIntakePanel);
    loadApsPanel = wrapPanelLoader(loadApsPanel);

    document.addEventListener('DOMContentLoaded', () => {
        if ($('#internal-root')) initInternal();
        if ($('#quarterly-root')) initQuarterly();
        if ($('#intake-root')) initIntake();
        if ($('#aps-root')) initAps();
        if ($('#pdm-root')) initPdm();
        if ($('#warehouse-root')) initWarehouse();
        if ($('#mrp-root')) initMrp();
        if ($('#planning-root')) initPlanning();
        if ($('#hr-root')) initHr();
        if ($('#orders-root')) initOrders();
        if ($('#quality-root')) initQuality();
        if ($('#finance-root')) initFinance();
        if ($('#pricing-root')) initPricing();
        if ($('#warranty-root')) initWarranty();
        if ($('#evaluation-root')) initEvaluation();
        if ($('#analytics-root')) initAnalytics();
        if ($('#admin-root')) initAdmin();
    });
})();
