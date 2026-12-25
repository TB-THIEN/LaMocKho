@extends('layouts.app')

@section('title', 'Trợ lý AI xưởng · Là Mộc')

@section('content')
    <div class="page-head">
        <div class="page-head-copy">
            <div class="page-kicker"><span>Trợ lý AI</span></div>
            <h1>Hỏi trợ lý vận hành xưởng</h1>
            <p>
                @if($aiConfigured)
                    Đang dùng mô hình <b>{{ $aiModel }}</b> (OpenAI-compatible) trên ngữ cảnh dữ liệu thật của web.
                @else
                    Chưa cấu hình <code>AI_API_KEY</code> trong <code>.env</code> — trợ lý đang phân tích nội bộ bằng dữ liệu thật (lệnh trễ, tải nhóm thợ, thiếu vật tư).
                @endif
                AI chỉ đề xuất; Giám đốc/Quản lý xưởng duyệt mới có hiệu lực.
            </p>
        </div>
        <span class="ai-badge {{ $aiConfigured ? 'ok' : '' }}">{{ $aiConfigured ? 'AI ngoài: đã cấu hình' : 'AI ngoài: chưa cấu hình' }}</span>
    </div>

    <div class="ai-grid">
        <section class="panel">
            <header class="panel-head">
                <div><h2>Đặt câu hỏi</h2><p>Trả lời từ bảng lenh, mes_nhiem_vu, lich_san_xuat, don_hang, vật tư — không bịa số</p></div>
            </header>
            <div class="panel-body">
                <div class="ai-chips">
                    <button type="button" class="ai-chip" data-q="Lệnh nào nguy cơ trễ, quá mốc cam kết?">Lệnh nguy cơ trễ</button>
                    <button type="button" class="ai-chip" data-q="Nhóm thợ Chính Phụ Sơn nào quá tải tuần tới?">Tải nhóm thợ</button>
                    <button type="button" class="ai-chip" data-q="Vật tư nào đang thiếu dưới định mức?">Thiếu vật tư</button>
                    <button type="button" class="ai-chip" data-q="Đơn hàng đang kẹt ở giai đoạn nào của quy trình 9 bước?">Pipeline đơn hàng</button>
                    <button type="button" class="ai-chip" data-q="Tình hình vận hành xưởng hôm nay thế nào?">Tổng quan hôm nay</button>
                </div>

                <div class="ai-thread" id="ai-thread">
                    <div class="ai-msg assistant">Chào {{ auth()->user()->ho_ten }}. Tôi đọc dữ liệu thật trên web để trả lời — bạn hỏi theo các nút phía trên hoặc tự gõ câu hỏi về lệnh, tiến độ, vật tư, nhóm thợ.</div>
                </div>

                <form id="ai-ask-form" class="ai-ask-row">
                    @csrf
                    <input type="text" id="ai-question" placeholder="Ví dụ: Lệnh nào quá mốc cam kết?" maxlength="2000" required>
                    <button class="btn btn-primary" type="submit" id="ai-ask-btn">Hỏi AI</button>
                </form>
            </div>
        </section>

        <div>
            <section class="panel" style="margin-bottom:16px">
                <header class="panel-head">
                    <div><h2>Gợi ý định mức từ mẫu</h2><p>Quản lý xưởng xem và duyệt từng đề xuất.</p></div>
                </header>
                <div class="panel-body">
                    <button class="btn btn-primary" type="button" id="ai-bom-open">Tạo đề xuất BOM</button>
                    <dialog id="ai-bom-dialog" aria-labelledby="ai-bom-heading">
                    <header class="panel-head"><h2 id="ai-bom-heading">Định mức vật tư và công</h2><button class="btn btn-outline" type="button" id="ai-bom-close">Đóng</button></header>
                    <form id="ai-bom-form" class="panel-body" enctype="multipart/form-data">
                        @csrf
                        <div class="field" style="margin-bottom:10px">
                            <label for="bom-ten">Tên mẫu *</label>
                            <input id="bom-ten" name="ten_mau" type="text" required placeholder="Ví dụ: Bàn gỗ sồi 4 chân">
                        </div>
                        <div class="field" style="margin-bottom:10px">
                            <label for="bom-kt">Kích thước (dài × rộng × cao)</label>
                            <input id="bom-kt" name="kich_thuoc" type="text" placeholder="1400 × 800 × 750 mm">
                        </div>
                        <div class="field" style="margin-bottom:10px">
                            <label for="bom-vl">Vật liệu dự kiến</label>
                            <select id="bom-vl" name="vat_lieu">
                                <option value="">— Chọn nhóm vật liệu chính —</option>
                                <option value="Gỗ tự nhiên (sồi, ASH, gỗ cao su…)">Gỗ tự nhiên (sồi, ASH, gỗ cao su…)</option>
                                <option value="Gỗ công nghiệp (MDF, veneer, dán phủ…)">Gỗ công nghiệp (MDF, veneer, dán phủ…)</option>
                                <option value="Kim loại (sắt, thép, inox, đồng)">Kim loại (sắt, thép, inox, đồng)</option>
                                <option value="Mây tre / dây đan">Mây tre / dây đan</option>
                                <option value="Da / nệm / vải bọc">Da / nệm / vải bọc</option>
                                <option value="Kính / đá / giả đá">Kính / đá / giả đá</option>
                                <option value="Nhựa / phụ kiện khác">Nhựa / phụ kiện khác</option>
                            </select>
                            <span class="help">Chi tiết màu sơn, mã vật liệu cụ thể ghi thêm ở ô Mô tả bên dưới.</span>
                        </div>
                        <div class="field" style="margin-bottom:10px">
                            <label for="bom-mt">Mô tả / yêu cầu đặc biệt</label>
                            <textarea id="bom-mt" name="mo_ta" rows="3" placeholder="Số lượng dự kiến, mẫu tham chiếu, màu sơn..."></textarea>
                        </div>
                        <div class="field" style="margin-bottom:12px">
                            <label for="bom-anh">Ảnh mẫu (chỉ gửi cho AI khi đã cấu hình key)</label>
                            <input id="bom-anh" name="anh" type="file" accept="image/*">
                        </div>
                        <p role="alert" id="ai-bom-error"></p>
                        <button class="btn btn-primary btn-block" type="submit" id="ai-bom-btn">Soạn BOM nháp</button>
                    </form>
                    </dialog>
                </div>
            </section>

            <section class="panel">
                <header class="panel-head">
                    <div><h2>Đề xuất AI gần đây</h2><p>{{ $canReview ? 'Bạn duyệt được các đề xuất chờ duyệt' : 'Đề xuất của bạn' }}</p></div>
                </header>
                <div class="panel-body">
                    @forelse($proposals as $p)
                        <div class="ai-prop">
                            <h4>{{ $p['tieu_de'] ?: 'Đề xuất AI' }}
                                <span class="ai-badge {{ $p['trang_thai'] === 'DA_DUYET' ? 'ok' : ($p['trang_thai'] === 'TU_CHOI' ? 'no' : '') }}">{{ $p['trang_thai'] }}</span>
                            </h4>
                            <small class="muted">{{ $p['ma'] }} · {{ $p['created_date'] ? \Illuminate\Support\Carbon::parse($p['created_date'])->format('d/m/Y H:i') : '' }}</small>
                            <pre>{{ $p['noi_dung'] }}</pre>
                            @if($canReview && ($p['trang_thai'] ?? '') === 'CHO_DUYET')
                                <div class="ai-prop-actions">
                                    <button class="btn btn-primary" type="button" data-review="{{ $p['id'] }}" data-decision="duyet">Duyệt đề xuất</button>
                                    <button class="btn btn-outline" type="button" data-review="{{ $p['id'] }}" data-decision="tu-choi">Từ chối</button>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="empty-note">Chưa có đề xuất nào. Soạn BOM nháp ở ô phía trên để thử.</div>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var thread = document.getElementById('ai-thread');
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    function addMsg(text, who, sources) {
        var div = document.createElement('div');
        div.className = 'ai-msg ' + who;
        div.textContent = text;
        if (sources && sources.length) {
            var s = document.createElement('span');
            s.className = 'ai-src';
            s.textContent = 'Nguồn: ' + sources.join(' · ');
            div.appendChild(s);
        }
        thread.appendChild(div);
        thread.scrollTop = thread.scrollHeight;
        return div;
    }

    function ask(question) {
        addMsg(question, 'user');
        var pending = addMsg('Đang đọc dữ liệu vận hành...', 'assistant');
        var btn = document.getElementById('ai-ask-btn');
        btn.disabled = true;
        fetch('{{ route('ai.ask') }}', {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, 'Accept': 'application/json'},
            body: JSON.stringify({cau_hoi: question})
        }).then(function (r) { return r.json(); }).then(function (data) {
            pending.remove();
            addMsg(data.answer || 'Không có câu trả lời.', 'assistant', data.sources);
        }).catch(function () {
            pending.textContent = 'Lỗi kết nối. Vui lòng thử lại.';
        }).finally(function () { btn.disabled = false; });
    }

    document.getElementById('ai-ask-form').addEventListener('submit', function (e) {
        e.preventDefault();
        var input = document.getElementById('ai-question');
        var q = input.value.trim();
        if (!q) return;
        input.value = '';
        ask(q);
    });

    document.querySelectorAll('[data-q]').forEach(function (chip) {
        chip.addEventListener('click', function () { ask(chip.getAttribute('data-q')); });
    });

    const dialog = document.getElementById('ai-bom-dialog');
    const error = document.getElementById('ai-bom-error');
    document.getElementById('ai-bom-open').onclick = () => dialog.showModal();
    document.getElementById('ai-bom-close').onclick = () => dialog.close();
    document.getElementById('ai-bom-form').addEventListener('submit', function (e) {
        e.preventDefault();
        error.textContent = '';
        var form = e.target;
        var btn = document.getElementById('ai-bom-btn');
        btn.disabled = true;
        addMsg('Đang soạn BOM nháp cho mẫu "' + form.ten_mau.value + '"...', 'assistant');
        fetch('{{ route('ai.bom') }}', {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'},
            body: new FormData(form)
        }).then(async function (r) {
            const data = await r.json();
            if (!r.ok) throw Error(data.message || 'Không soạn được nháp.');
            return data;
        }).then(function (data) {
            dialog.close();
            addMsg(data.answer || 'Không soạn được nháp.', 'assistant', data.sources);
            setTimeout(function () { location.reload(); }, 1200);
        }).catch(function (e) {
            error.textContent = e.message;
        }).finally(function () { btn.disabled = false; });
    });

    document.querySelectorAll('[data-review]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var id = btn.getAttribute('data-review');
            var decision = btn.getAttribute('data-decision');
            fetch('/tro-ly-ai/de-xuat/' + id + '/' + decision, {
                method: 'POST',
                headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json'}
            }).then(function () { location.reload(); });
        });
    });
})();
</script>
@endpush
