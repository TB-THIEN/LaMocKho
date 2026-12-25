<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Trợ lý AI xưởng.
 *
 * - Có AI_API_KEY (OpenAI-compatible): gửi ngữ cảnh tổng hợp từ CSDL thật sang
 *   mô hình để hỏi đáp / gợi ý BOM nháp (kèm ảnh mẫu nếu mô hình hỗ trợ vision).
 * - Chưa cấu hình hoặc lỗi gọi ngoài: tự phân tích nội bộ bằng SQL trên dữ liệu
 *   thật (lệnh trễ, nhiệm vụ quá hạn, tải nhóm Chính/Phụ/Sơn, thiếu vật tư,
 *   pipeline đơn hàng). Không bịa số liệu, luôn nêu nguồn bảng.
 * - AI chỉ đề xuất: kết quả lưu ở ai_de_xuat với trạng thái CHO_DUYET, quản lý
 *   xưởng/Giám đốc duyệt mới có hiệu lực. Không tự sửa giá, lịch hay tồn kho.
 */
class AiAssistantService
{
    private const FINANCE_ROLES = ['ADMIN', 'QUAN_LY', 'KE_TOAN'];

    public function configured(): bool
    {
        return (bool) config('ai.enabled') && filled(config('ai.api_key'));
    }

    public function canSeeFinance($user): bool
    {
        return in_array($user->vai_tro_chinh ?? null, self::FINANCE_ROLES, true);
    }

    /** Ngữ cảnh vận hành thật để đưa cho mô hình ngoài / làm căn cứ phân tích nội bộ. */
    public function operationContext($user): array
    {
        $ctx = ['nguon' => 'CSDL Là Mộc tại thời điểm hỏi'];
        if (! Schema::hasTable('lenh')) {
            return $ctx;
        }
        $today = now()->toDateString();

        $ctx['lenh_mo'] = DB::table('lenh')->where('deleted', 0)
            ->whereNotIn('trang_thai', ['DONG', 'HUY'])->count();
        $ctx['lenh_qua_cam_ket'] = DB::table('lenh')->where('deleted', 0)
            ->whereNotIn('trang_thai', ['DONG', 'HUY'])
            ->whereNotNull('ngay_cam_ket')->whereDate('ngay_cam_ket', '<', $today)->count();
        $ctx['lenh_sap_cam_ket_7_ngay'] = DB::table('lenh')->where('deleted', 0)
            ->whereNotIn('trang_thai', ['DONG', 'HUY'])
            ->whereBetween('ngay_cam_ket', [$today, now()->addDays(7)->toDateString()])->count();

        if (Schema::hasTable('mes_nhiem_vu')) {
            $ctx['nhiem_vu_mo'] = DB::table('mes_nhiem_vu')->where('deleted', 0)
                ->whereIn('trang_thai', ['CHUA_LAM', 'DANG_LAM', 'CHO', 'CHO_VAT_TU'])->count();
            $ctx['nhiem_vu_qua_han'] = DB::table('mes_nhiem_vu')->where('deleted', 0)
                ->whereIn('trang_thai', ['CHUA_LAM', 'DANG_LAM', 'CHO', 'CHO_VAT_TU'])
                ->whereNotNull('han_hoan_thanh')->whereDate('han_hoan_thanh', '<', $today)->count();
            $ctx['tai_nhom_7_ngay'] = DB::table('lich_san_xuat')->where('deleted', 0)
                ->whereBetween('ngay', [$today, now()->addDays(7)->toDateString()])
                ->selectRaw('nhom_tho, SUM(gio_bo_tri) as gio')
                ->groupBy('nhom_tho')->pluck('gio', 'nhom_tho')->all();
        }

        if (Schema::hasTable('don_hang')) {
            $ctx['don_dang_chay'] = DB::table('don_hang')->where('deleted', 0)
                ->whereNotIn('trang_thai', ['DA_GIAO', 'HUY'])->count();
            $ctx['don_qua_hen'] = DB::table('don_hang')->where('deleted', 0)
                ->whereNotIn('trang_thai', ['DA_GIAO', 'HUY'])
                ->whereNotNull('ngay_hen_giao')->whereDate('ngay_hen_giao', '<', $today)->count();
            $ctx['don_theo_giai_doan'] = DB::table('don_hang')->where('deleted', 0)
                ->selectRaw('giai_doan, COUNT(*) as so_don')->groupBy('giai_doan')
                ->pluck('so_don', 'giai_doan')->all();
        }

        if (Schema::hasTable('vat_tu') && Schema::hasTable('lo_vat_tu')) {
            $ctx['vat_tu_duoi_dinh_muc'] = DB::table('vat_tu as vt')->where('vt.deleted', 0)
                ->where('vt.ton_toi_thieu', '>', 0)
                ->whereRaw('(SELECT COALESCE(SUM(so_luong_con),0) FROM lo_vat_tu WHERE lo_vat_tu.vat_tu_id = vt.id AND lo_vat_tu.deleted = 0) < vt.ton_toi_thieu')
                ->count();
        }

        if ($this->canSeeFinance($user) && Schema::hasTable('chi_phi')) {
            $ctx['chi_phi_thang_nay'] = (float) DB::table('chi_phi')->where('deleted', 0)
                ->whereYear('ngay_ghi_nhan', now()->year)->whereMonth('ngay_ghi_nhan', now()->month)
                ->sum('so_tien');
        }

        return $ctx;
    }

    /** Danh sách lệnh cần chú ý (quá hoặc sắp tới mốc cam kết). */
    public function attentionOrders(int $limit = 8): array
    {
        if (! Schema::hasTable('lenh')) {
            return [];
        }
        $today = now()->toDateString();

        return DB::table('lenh')->where('deleted', 0)
            ->whereNotIn('trang_thai', ['DONG', 'HUY'])
            ->whereNotNull('ngay_cam_ket')
            ->whereDate('ngay_cam_ket', '<=', now()->addDays(7)->toDateString())
            ->orderBy('ngay_cam_ket')
            ->limit($limit)
            ->get(['ma', 'muc_dich', 'ngay_cam_ket', 'trang_thai', 'uu_tien'])
            ->map(fn ($r) => (array) $r)->all();
    }

    /**
     * Hỏi trợ lý. Trả: answer, sources[], kenh (LLM/NOI_BO), saved_id.
     */
    public function ask($user, string $question): array
    {
        $started = microtime(true);
        $ctx = $this->operationContext($user);
        $answer = null;
        $kenh = 'NOI_BO';

        if ($this->configured()) {
            try {
                $answer = $this->callChat([
                    ['role' => 'system', 'content' => $this->systemPrompt($user, $ctx)],
                    ['role' => 'user', 'content' => $question],
                ]);
                if ($answer) {
                    $kenh = 'LLM';
                }
            } catch (\Throwable $e) {
                $answer = null; // rơi xuống phân tích nội bộ, quy trình lõi không gián đoạn
            }
        }

        if (! $answer) {
            $answer = $this->localAnalysis($question, $ctx);
        }

        $id = null;
        if (Schema::hasTable('ai_phan_hoi')) {
            $id = DB::table('ai_phan_hoi')->insertGetId([
                'ma' => 'AI-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'tai_khoan_id' => $user->id ?? null,
                'kenh' => $kenh === 'LLM' ? 'CHAT_LLM' : 'CHAT_NOI_BO',
                'cau_hoi' => $question,
                'tra_loi' => $answer,
                'nguon_du_lieu' => json_encode($ctx, JSON_UNESCAPED_UNICODE),
                'trang_thai' => 'HOAN_THANH',
                'thoi_gian_ms' => (int) ((microtime(true) - $started) * 1000),
                'deleted' => 0,
                'created_date' => now(), 'created_user' => $user->id ?? null,
                'updated_date' => now(), 'updated_user' => $user->id ?? null,
            ]);
        }

        return [
            'answer' => $answer,
            'sources' => ['Bảng lenh, mes_nhiem_vu, lich_san_xuat, don_hang, vat_tu/lo_vat_tu (CSDL thật)'],
            'kenh' => $kenh,
            'phan_hoi_id' => $id,
            'de_xuat_id' => null,
        ];
    }

    /**
     * Gợi ý BOM + định mức công nháp cho một mẫu. Lưu ở ai_de_xuat (CHO_DUYET).
     * Tìm mẫu tương tự trong danh mục để làm căn cứ; ảnh mẫu chỉ gửi khi có AI key.
     */
    public function suggestBom($user, array $input, ?UploadedFile $image = null): array
    {
        $started = microtime(true);
        $similar = $this->similarProducts($input['ten_mau'] ?? '', $input['mo_ta'] ?? '');
        $content = null;
        $kenh = 'NOI_BO';

        if ($this->configured()) {
            try {
                $userContent = $this->bomPrompt($input, $similar);
                if ($image) {
                    $userContent = [
                        ['type' => 'text', 'text' => $userContent],
                        ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$image->getMimeType().';base64,'.base64_encode(file_get_contents($image->getRealPath()))]],
                    ];
                }
                $content = $this->callChat([
                    ['role' => 'system', 'content' => 'Bạn là kỹ thuật xưởng gỗ tự nhiên Là Mộc. Chỉ đề xuất nháp BOM/định mức, đánh dấu phần tạm tính, không khẳng định kích thước/cấu tạo từ một ảnh. Trả lời tiếng Việt, dạng bảng ngắn, tách nhóm Chính/Phụ/Sơn.'],
                    ['role' => 'user', 'content' => $userContent],
                ]);
                if ($content) {
                    $kenh = 'LLM';
                }
            } catch (\Throwable $e) {
                $content = null;
            }
        }

        if (! $content) {
            $content = $this->localBomDraft($input, $similar);
        }

        $title = trim(($input['ten_mau'] ?? 'Mẫu mới').(! empty($input['kich_thuoc']) ? ' · '.$input['kich_thuoc'] : ''));
        $proposalId = null;
        $phanHoiId = null;

        if (Schema::hasTable('ai_phan_hoi')) {
            $phanHoiId = DB::table('ai_phan_hoi')->insertGetId([
                'ma' => 'AI-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'tai_khoan_id' => $user->id ?? null,
                'kenh' => 'BOM_NHAP',
                'cau_hoi' => 'Gợi ý BOM/định mức: '.$title,
                'tra_loi' => $content,
                'nguon_du_lieu' => json_encode(['mau_tuong_tu' => $similar, 'kich_thuoc' => $input['kich_thuoc'] ?? null, 'vat_lieu' => $input['vat_lieu'] ?? null], JSON_UNESCAPED_UNICODE),
                'trang_thai' => 'CHO_DUYET',
                'thoi_gian_ms' => (int) ((microtime(true) - $started) * 1000),
                'deleted' => 0,
                'created_date' => now(), 'created_user' => $user->id ?? null,
                'updated_date' => now(), 'updated_user' => $user->id ?? null,
            ]);
        }

        if (Schema::hasTable('ai_de_xuat')) {
            $proposalId = DB::table('ai_de_xuat')->insertGetId([
                'ma' => 'DX-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4)),
                'phan_hoi_id' => $phanHoiId,
                'loai' => 'BOM',
                'tieu_de' => 'BOM nháp: '.$title,
                'noi_dung' => $content,
                'du_lieu' => json_encode($input, JSON_UNESCAPED_UNICODE),
                'trang_thai' => 'CHO_DUYET',
                'deleted' => 0,
                'created_date' => now(), 'created_user' => $user->id ?? null,
                'updated_date' => now(), 'updated_user' => $user->id ?? null,
            ]);
        }

        $note = $kenh === 'LLM'
            ? 'AI (mô hình ngoài) đã soạn nháp từ mô tả'.($image ? ' và ảnh mẫu' : '').'.'
            : 'Chưa cấu hình AI_API_KEY nên hệ thống tự soạn nháp từ danh mục mẫu tương tự.';

        return [
            'answer' => $note."\n\n".$content."\n\n⚠ Đây là đề xuất NHÁP ở trạng thái chờ duyệt. Quản lý xưởng kiểm tra cấu tạo, quy cách phôi, hao hụt và giờ Chính/Phụ/Sơn rồi mới tạo phiên bản kỹ thuật chính thức trong Sản phẩm & định mức.",
            'sources' => array_map(fn ($s) => 'Mẫu tương tự: '.($s['ma'] ?? '').' — '.($s['ten'] ?? ''), $similar) ?: ['Chưa tìm thấy mẫu tương tự trong danh mục'],
            'kenh' => $kenh,
            'phan_hoi_id' => $phanHoiId,
            'de_xuat_id' => $proposalId,
        ];
    }

    public function reviewProposal($user, int $id, string $decision): void
    {
        abort_unless(in_array($user->vai_tro_chinh ?? null, ['ADMIN', 'QUAN_LY'], true), 403, 'Chỉ Giám đốc hoặc Quản lý xưởng duyệt đề xuất AI.');
        abort_unless(Schema::hasTable('ai_de_xuat'), 404, 'Chưa có bảng đề xuất AI.');

        DB::table('ai_de_xuat')->where('id', $id)->where('deleted', 0)->update([
            'trang_thai' => $decision === 'duyet' ? 'DA_DUYET' : 'TU_CHOI',
            'nguoi_duyet_id' => $user->id,
            'ngay_duyet' => now(),
            'updated_date' => now(), 'updated_user' => $user->id,
        ]);

        if (Schema::hasTable('ai_phan_hoi')) {
            DB::table('ai_phan_hoi')->where('id', function ($q) use ($id) {
                $q->select('phan_hoi_id')->from('ai_de_xuat')->where('id', $id);
            })->update(['trang_thai' => $decision === 'duyet' ? 'DA_DUYET' : 'TU_CHOI', 'updated_date' => now(), 'updated_user' => $user->id]);
        }
    }

    public function myProposals($user): array
    {
        if (! Schema::hasTable('ai_de_xuat')) {
            return [];
        }
        $isApprover = in_array($user->vai_tro_chinh ?? null, ['ADMIN', 'QUAN_LY'], true);

        $q = DB::table('ai_de_xuat')->where('deleted', 0);
        if (! $isApprover) {
            $q->where('created_user', $user->id);
        }

        return $q->orderByDesc('id')->limit(10)->get()->map(fn ($r) => (array) $r)->all();
    }

    private function similarProducts(string $name, string $desc): array
    {
        if (! Schema::hasTable('san_pham')) {
            return [];
        }
        $query = DB::table('san_pham')->where('deleted', 0);
        $terms = array_filter(preg_split('/\s+/', mb_strtolower(trim($name.' '.$desc))) ?: []);
        $query->where(function ($q) use ($terms) {
            foreach (array_slice($terms, 0, 4) as $term) {
                if (mb_strlen($term) >= 3) {
                    $q->orWhereRaw('LOWER(ten) LIKE ?', ['%'.$term.'%'])
                        ->orWhereRaw('LOWER(ma) LIKE ?', ['%'.$term.'%']);
                }
            }
        });

        return $query->limit(5)->get(['ma', 'ten', 'nhom', 'loai'])->map(fn ($r) => (array) $r)->all();
    }

    private function localAnalysis(string $question, array $ctx): string
    {
        $q = mb_strtolower($question);
        $lines = ['Phân tích nội bộ từ dữ liệu thật trên web (chưa cấu hình AI_API_KEY):', ''];

        if (Str::contains($q, ['trễ', 'chậm', 'nguy cơ', 'tiến độ', 'lệnh'])) {
            $lines[] = '• Lệnh đang mở: '.($ctx['lenh_mo'] ?? 0).', quá mốc cam kết: '.($ctx['lenh_qua_cam_ket'] ?? 0).', sẽ tới hạn trong 7 ngày: '.($ctx['lenh_sap_cam_ket_7_ngay'] ?? 0).'.';
            $lines[] = '• Nhiệm vụ MES mở: '.($ctx['nhiem_vu_mo'] ?? 0).', quá hạn hoàn thành: '.($ctx['nhiem_vu_qua_han'] ?? 0).'.';
            foreach ($this->attentionOrders(5) as $o) {
                $lines[] = '  - '.$o['ma'].' · '.($o['muc_dich'] ?? '').' · cam kết '.$o['ngay_cam_ket'].' · '.$o['trang_thai'];
            }
            $lines[] = 'Hướng xử lý: xem Điều độ APS/MES để tách nguyên nhân (chờ vật tư / chờ duyệt / vượt giờ), giữ mốc cam kết gốc và chỉ dời khi có người duyệt.';
        } elseif (Str::contains($q, ['vật tư', 'thiếu', 'tồn kho', 'mua', 'phôi'])) {
            $lines[] = '• Vật tư có tồn thực tế dưới định mức tối thiểu: '.($ctx['vat_tu_duoi_dinh_muc'] ?? 0).' mã (bảng vat_tu + lo_vat_tu). Tồn khả dụng = còn − đã giữ cho lệnh.';
            $lines[] = 'Hướng xử lý: mở Kho & vật tư để xem theo lô/quy cách, rồi Hoạch định MRP tính thiếu theo ngày cần; hệ thống không tự phát hành đơn mua.';
        } elseif (Str::contains($q, ['giờ', 'thợ', 'năng suất', 'tải', 'công suất'])) {
            $taiText = 'chưa có lịch bố trí';
            if (! empty($ctx['tai_nhom_7_ngay'] ?? null)) {
                $parts = [];
                foreach ($ctx['tai_nhom_7_ngay'] as $nhom => $gio) {
                    $parts[] = $nhom.': '.rtrim(rtrim(number_format((float) $gio, 1), '0'), '.').'h';
                }
                $taiText = implode(', ', $parts);
            }
            $lines[] = '• Tải đã bố trí 7 ngày tới theo nhóm (giờ): '.$taiText.'.';
            $lines[] = 'Lưu ý: giờ chờ khô kéo dài lịch nhưng không tính là giờ thợ; quá tải là tín hiệu điều độ, không phải kết luận năng suất cá nhân.';
        } elseif (Str::contains($q, ['đơn', 'pipeline', 'giai đoạn', 'báo giá'])) {
            $lines[] = '• Đơn đang chạy: '.($ctx['don_dang_chay'] ?? 0).', quá ngày hẹn giao: '.($ctx['don_qua_hen'] ?? 0).'.';
            foreach (($ctx['don_theo_giai_doan'] ?? []) as $gd => $n) {
                $lines[] = '  - Giai đoạn '.$gd.': '.$n.' đơn';
            }
            $lines[] = 'Luồng chuẩn TO-BE: 9 giai đoạn, cổng CG01–CG08; đơn đủ hàng thì giữ tồn (CG03) trước khi bàn giao Supply.';
        } elseif (Str::contains($q, ['biên', 'quý', 'lãi', 'lợi nhuận', 'chi phí'])) {
            if (isset($ctx['chi_phi_thang_nay'])) {
                $lines[] = '• Chi phí ghi nhận tháng này (theo quyền xem tài chính): '.number_format($ctx['chi_phi_thang_nay']).' đ ở bảng chi_phi.';
            } else {
                $lines[] = '• Bạn không có quyền xem số liệu tài chính chi tiết nên trợ lý không đưa con số lãi/chi phí. Mở Tài chính & chi phí hoặc Lợi nhuận quý theo quyền được cấp.';
            }
            $lines[] = 'Mục tiêu quý 12–15% tính trên tổng lãi/tổng doanh thu cả quý (không trung bình % từng đơn).';
        } else {
            $lines[] = '• Lệnh mở: '.($ctx['lenh_mo'] ?? 0).' (quá cam kết: '.($ctx['lenh_qua_cam_ket'] ?? 0).'); nhiệm vụ MES quá hạn: '.($ctx['nhiem_vu_qua_han'] ?? 0).'.';
            $lines[] = '• Đơn đang chạy: '.($ctx['don_dang_chay'] ?? 0).' (quá hẹn: '.($ctx['don_qua_hen'] ?? 0).'); vật tư dưới định mức: '.($ctx['vat_tu_duoi_dinh_muc'] ?? 0).' mã.';
            $lines[] = 'Bạn có thể hỏi tiếp: “lệnh nào nguy cơ trễ?”, “nhóm thợ nào quá tải?”, “vật tư nào thiếu?”, “đơn đang kẹt giai đoạn nào?”';
        }

        return implode("\n", $lines);
    }

    private function localBomDraft(array $input, array $similar): string
    {
        $loai = mb_strtolower(($input['ten_mau'] ?? '').' '.($input['mo_ta'] ?? ''));
        $parts = ['Chưa rõ mẫu'];
        if (Str::contains($loai, 'bàn')) {
            $parts = ['Mặt bàn', 'Chân bàn', 'Yếm/giằng', 'Phụ kiện liên kết'];
        } elseif (Str::contains($loai, 'ghế')) {
            $parts = ['Mặt ghế', 'Chân ghế', 'Nan tựa', 'Giằng', 'Phụ kiện liên kết'];
        } elseif (Str::contains($loai, 'tủ') || Str::contains($loai, 'kệ')) {
            $parts = ['Cánh/hộc tủ', 'Khung', 'Đợt', 'Tay nắm – bản lề'];
        } elseif (Str::contains($loai, 'giường')) {
            $parts = ['Đầu giường', 'Vai giường', 'Nan giường', 'Phụ kiện liên kết'];
        }

        $out = [
            'Mẫu: '.($input['ten_mau'] ?? '(chưa đặt tên)').(! empty($input['kich_thuoc']) ? ' · Kích thước: '.$input['kich_thuoc'] : ' · Kích thước: CHƯA CÓ — cần bổ sung').(! empty($input['vat_lieu']) ? ' · Vật liệu: '.$input['vat_lieu'] : ' · Vật liệu: CHƯA CÓ'),
            '',
            'Cấu kiện gợi ý (tạm tính, cần QLX đối chiếu bản vẽ/mẫu thật):',
        ];
        foreach ($parts as $i => $p) {
            $out[] = '  '.($i + 1).'. '.$p.' — quy cách phôi: theo bản vẽ, hao hụt để trống để QLX điền';
        }
        $out[] = '';
        $out[] = 'Định mức NVL: ghi theo chiếc cho phôi chính + theo lô cho sơn/keo/phụ kiện dùng chung; tách hao hụt %.';
        $out[] = 'Routing: Chính (đo/cắt/ghép/tạo hình) → Phụ (chà nhám) → Sơn (hoàn thiện, ghi thời gian chờ khô riêng).';
        if ($similar) {
            $out[] = 'Mẫu tương tự trong danh mục: '.implode(', ', array_map(fn ($s) => $s['ma'].' '.$s['ten'], $similar)).' — nên mở hồ sơ các mẫu này để kế thừa phiên bản đã duyệt.';
        }

        return implode("\n", $out);
    }

    private function bomPrompt(array $input, array $similar): string
    {
        return 'Mẫu: '.($input['ten_mau'] ?? '')."\nKích thước: ".($input['kich_thuoc'] ?? 'chưa rõ')
            ."\nVật liệu dự kiến: ".($input['vat_lieu'] ?? 'chưa rõ')."\nMô tả/yêu cầu: ".($input['mo_ta'] ?? '')
            ."\nMẫu tương tự đã có trong danh mục: ".json_encode($similar, JSON_UNESCAPED_UNICODE)
            ."\nHãy soạn BOM nháp (cấu kiện + quy cách phôi + số lượng theo chiếc), gợi ý hao hụt, và routing Chính/Phụ/Sơn với giờ/[chiếc hoặc lô]. Đánh dấu mọi chỗ thiếu thông tin là TẠM TÍNH.";
    }

    private function systemPrompt($user, array $ctx): string
    {
        $role = $user->vai_tro_chinh ?? '';

        return 'Bạn là trợ lý vận hành xưởng gỗ Là Mộc, trả lời tiếng Việt ngắn gọn, chỉ dựa trên ngữ cảnh CSDL dưới đây, không bịa số liệu. '
            .'AI chỉ đề xuất, không tự quyết định giá/lịch/tồn. Vai trò người hỏi: '.$role.'. '
            .'Ngữ cảnh: '.json_encode($ctx, JSON_UNESCAPED_UNICODE);
    }

    private function callChat(array $messages): ?string
    {
        $resp = Http::withToken(config('ai.api_key'))
            ->timeout((int) config('ai.timeout', 45))
            ->acceptJson()
            ->post(rtrim(config('ai.base_url'), '/').'/chat/completions', [
                'model' => config('ai.model'),
                'messages' => $messages,
                'temperature' => 0.3,
            ]);

        if (! $resp->successful()) {
            return null;
        }

        return $resp->json('choices.0.message.content');
    }
}
