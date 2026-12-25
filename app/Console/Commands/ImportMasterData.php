<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use XMLReader;
use ZipArchive;

/**
 * Import dữ liệu thật từ folder tài liệu:
 *  - Data_La_Moc.xlsx          -> san_pham + bien_the + gia_von_ncc + nha_cung_cap
 *  - Các file bảng giá *.xlsx  -> gia_von_ncc (khử trùng theo hash file)
 *  - Các file báo giá *.pdf    -> gia_von_ncc (bóc text lớp FlateDecode)
 *
 * Chạy lại không nhân bản: san_pham tra theo ma, gia_von_ncc tra theo
 * (ma_ncc, ma_hang, nguon_file, ten_hang). Không xoá dữ liệu cũ.
 */
class ImportMasterData extends Command
{
    protected $signature = 'lamoc:import-master {--dir=} {--only=} {--limit=0}';

    protected $description = 'Import danh mục Data_La_Moc và bảng giá vốn NCC từ folder tài liệu vào CSDL';

    private int $suppliers = 0;

    private int $products = 0;

    private int $variants = 0;

    private int $prices = 0;

    private array $supplierCache = [];

    public function handle(): int
    {
        $dir = $this->option('dir') ?: base_path('tài liệu');
        $only = (string) $this->option('only');
        $limit = (int) $this->option('limit');

        if (! is_dir($dir)) {
            $this->error('Không thấy thư mục: ' . $dir);

            return self::FAILURE;
        }

        if ($only === '' || $only === 'data') {
            $dataFile = $dir . DIRECTORY_SEPARATOR . 'Data_La_Moc.xlsx';
            if (is_file($dataFile)) {
                $this->info('Import danh mục chính: ' . $dataFile);
                $this->importDataMaster($dataFile, $limit);
            } else {
                $this->warn('Không thấy Data_La_Moc.xlsx trong thư mục tài liệu.');
            }
        }

        if ($only === '' || $only === 'gia') {
            $priceDir = $dir . DIRECTORY_SEPARATOR . 'FILE GIÁ VỐN NCC - LM';
            if (is_dir($priceDir)) {
                $files = [];
                $seen = [];
                $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($priceDir, \FilesystemIterator::SKIP_DOTS));
                foreach ($iterator as $file) {
                    $path = $file->getPathname();
                    $ext = strtolower($file->getExtension());
                    if (! in_array($ext, ['xlsx', 'pdf'], true) || str_starts_with($file->getFilename(), '~$')) {
                        continue;
                    }
                    $hash = md5_file($path);
                    if (isset($seen[$hash])) {
                        continue; // file trùng lặp (nhiều bản copy y hệt)
                    }
                    $seen[$hash] = true;
                    $files[] = $path;
                }
                sort($files);
                $this->info('Tìm thấy ' . count($files) . ' file giá khác nhau (sau khử trùng).');
                foreach ($files as $path) {
                    $this->line(' - ' . basename($path));
                    try {
                        strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf'
                            ? $this->importPdfPrices($path, $limit)
                            : $this->importXlsxPrices($path, $limit);
                    } catch (\Throwable $e) {
                        $this->warn('Bỏ qua file lỗi: ' . basename($path) . ' — ' . $e->getMessage());
                    }
                }
            }
        }

        $this->info("Hoàn tất: NCC mới {$this->suppliers}, sản phẩm (mã mới/cập nhật) {$this->products}, biến thể {$this->variants}, dòng giá vốn {$this->prices}.");

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------ Data
    private function importDataMaster(string $path, int $limit): void
    {
        $rows = $this->readXlsxRows($path, $limit);
        if (! $rows) {
            return;
        }
        $header = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $rows[0]);
        $col = function (array $row, array $keys) use ($header) {
            foreach ($keys as $key) {
                $i = array_search($key, $header, true);
                if ($i !== false && isset($row[$i]) && trim((string) $row[$i]) !== '') {
                    return trim((string) $row[$i]);
                }
            }
            return '';
        };

        foreach (array_slice($rows, 1) as $row) {
            $ma = $col($row, ['id', 'mã số', 'ma so']);
            $ten = $col($row, ['tên sản phẩm']);
            if ($ma === '' && $ten === '') {
                continue;
            }
            $loai = $col($row, ['loại sản phẩm']);
            $vatLieu = $col($row, ['vật liệu (nhiều loại)', 'vật liệu']);
            $ktGoc = $col($row, ['kích thước gốc']);
            $nccTen = $col($row, ['nhà cung cấp']);
            $giaNhap = $this->toMoney($col($row, ['giá nhập']));
            $ton = $this->toMoney($col($row, ['số lượng tồn kho']));

            $moTa = trim(implode(' | ', array_filter([
                'Vật liệu: ' . $vatLieu,
                'Kích thước gốc: ' . $ktGoc,
                $col($row, ['id cũ']) !== '' ? 'ID cũ: ' . $col($row, ['id cũ']) : '',
                $col($row, ['trạng thái']) !== '' ? 'Tình trạng nguồn: ' . $col($row, ['trạng thái']) : '',
            ])));

            $now = now();
            $productId = DB::table('san_pham')->where('ma', $ma)->value('id');
            $productData = [
                'ten' => $ten ?: $ma, 'nhom' => $loai ?: null, 'loai' => 'SAN_XUAT_MOI',
                'don_vi_tinh' => 'CÁI', 'mo_ta' => Str::limit($moTa, 1000), 'trang_thai' => 'HOAT_DONG',
                'deleted' => 0, 'updated_date' => $now, 'updated_user' => 0,
            ];
            if ($productId) {
                DB::table('san_pham')->where('id', $productId)->update($productData);
            } else {
                $productId = DB::table('san_pham')->insertGetId($productData + [
                    'ma' => $ma, 'created_date' => $now, 'created_user' => 0,
                ]);
            }
            $this->products++;

            if ($ma !== '') {
                $variantExists = DB::table('bien_the')->where('ma', $ma)->exists();
                if (! $variantExists) {
                    DB::table('bien_the')->insert([
                        'san_pham_id' => $productId, 'ma' => $ma, 'ten' => $ten,
                        'kich_thuoc' => $ktGoc ?: null, 'vat_lieu' => $vatLieu ?: null,
                        'deleted' => 0, 'created_date' => $now, 'created_user' => 0,
                        'updated_date' => $now, 'updated_user' => 0,
                    ]);
                    $this->variants++;
                }
            }

            if ($giaNhap > 0 || $nccTen !== '') {
                $this->upsertPrice([
                    'ten_ncc' => $nccTen ?: 'Chưa rõ NCC',
                    'ma_hang' => $ma, 'ten_hang' => $ten,
                    'quy_cach' => $ktGoc ?: null, 'chat_lieu' => $vatLieu ?: null,
                    'gia_von' => $giaNhap, 'don_vi' => 'CÁI', 'ton_kho' => $ton ?: null,
                    'nguon_file' => 'Data_La_Moc.xlsx',
                ]);
            }
        }
    }

    // ------------------------------------------------------------- Giá xlsx
    private function importXlsxPrices(string $path, int $limit): void
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            return;
        }
        $fileName = basename($path);
        if (str_contains(mb_strtolower($fileName), 'chị thơm') || str_contains(mb_strtolower($fileName), 'chị thom')) {
            $this->warn('Giữ nguyên ô giá để đối chiếu trong thư viện (tools/catalog_photos.py): ' . $fileName);

            return;
        }

        $rows = $this->readXlsxRows($path, $limit);
        if (count($rows) < 3) {
            return;
        }

        // Tìm dòng tiêu đề chứa chữ "giá"
        $headerIdx = null;
        foreach ($rows as $i => $row) {
            foreach ($row as $cell) {
                if (is_string($cell) && str_contains(mb_strtolower($cell), 'giá')) {
                    $headerIdx = $i;
                    break 2;
                }
            }
        }
        if ($headerIdx === null) {
            $this->warn('Không nhận diện được bảng giá trong: ' . $fileName);

            return;
        }

        $headers = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $rows[$headerIdx]);
        $vendor = $this->vendorFromName($fileName);

        foreach (array_slice($rows, $headerIdx + 1) as $row) {
            $name = '';
            $dim = '';
            foreach ($headers as $ci => $h) {
                $val = trim((string) ($row[$ci] ?? ''));
                if ($val === '') {
                    continue;
                }
                if ($name === '' && (str_contains($h, 'tên') || str_contains($h, 'mã') || str_contains($h, 'sản phẩm'))) {
                    $name = $val;
                }
                if ($dim === '' && str_contains($h, 'kích thước')) {
                    $dim = $val;
                }
            }
            if ($name === '' && $dim !== '') {
                $name = $dim;
            }

            $price = 0.0;
            foreach ($row as $cell) {
                $v = $this->toMoney(is_numeric($cell) ? (string) $cell : '');
                if ($v >= 10000) {
                    $price = $v;
                    break;
                }
            }
            if ($name === '' || $price <= 0) {
                continue;
            }

            $code = null;
            if (preg_match('/\b([A-Z]{1,5}\d{2,}[A-Z0-9-]*)\b/', mb_strtoupper($name), $m)) {
                $code = $m[1];
            }

            $this->upsertPrice([
                'ten_ncc' => $vendor, 'ma_hang' => $code, 'ten_hang' => Str::limit($name, 250),
                'quy_cach' => $dim ?: null, 'gia_von' => $price, 'don_vi' => 'CÁI',
                'nguon_file' => Str::limit($fileName, 250),
            ]);
        }
    }

    // -------------------------------------------------------------- Giá pdf
    private function importPdfPrices(string $path, int $limit): void
    {
        $text = $this->extractPdfText($path);
        if (mb_strlen(trim($text)) < 200) {
            $this->warn('PDF không có text bóc được: ' . basename($path));

            return;
        }
        $fileName = basename($path);
        $vendor = $this->vendorFromName($fileName);
        $count = 0;

        // Mẫu: MÃ HÀNG ... KÍCH THƯỚC kiểu 45*50*88 ... GIÁ 460,000 / 460.000
        if (! preg_match_all('/\b([A-Z]{1,5}\d{2,}[A-Z0-9-]*)\b/', mb_strtoupper($text), $codes, PREG_OFFSET_CAPTURE)) {
            return;
        }
        foreach ($codes[1] as [$code, $pos]) {
            if ($limit > 0 && $count >= $limit) {
                break;
            }
            $segment = substr($text, $pos, 600);
            if (! preg_match('/(\d{2,4})\s*[\*x×]\s*(\d{2,4})\s*[\*x×]\s*(\d{2,4})/u', $segment, $dm, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $afterDim = substr($segment, $dm[0][1] + strlen($dm[0][0]), 120);
            if (! preg_match('/(\d{1,3}(?:[.,]\d{3}){1,2})\s*(?:đ|VND)?/iu', $afterDim, $pm)) {
                continue;
            }
            $price = $this->toMoney($pm[1]);
            if ($price <= 0) {
                continue;
            }
            $namePart = substr($segment, strlen($code), $dm[0][1] - strlen($code));
            $namePart = trim(preg_replace('/\s+/', ' ', $namePart) ?? '');
            $namePart = Str::limit($namePart, 120);

            $this->upsertPrice([
                'ten_ncc' => $vendor, 'ma_hang' => Str::limit($code, 80),
                'ten_hang' => $namePart ?: $code,
                'quy_cach' => $dm[1][0] . '*' . $dm[2][0] . '*' . $dm[3][0],
                'gia_von' => $price, 'don_vi' => 'CÁI',
                'nguon_file' => Str::limit($fileName, 250),
            ]);
            $count++;
        }

        // Mẫu SANTANG: mã thuần số theo STT — "1 3060 760*560*990 330.000"
        if (preg_match_all('/(?<![\d])\d{1,3}\s+(\d{3,4})\s+(\d{2,4})\*(\d{2,4})\*(\d{2,4})\D{0,40}?(\d{1,3}(?:[.,]\d{3}){1,2})/s', mb_strtoupper($text), $santang)) {
            foreach ($santang[1] as $i => $code) {
                if ($limit > 0 && $count >= $limit) {
                    break;
                }
                $price = $this->toMoney($santang[5][$i]);
                if ($price <= 0) {
                    continue;
                }
                $this->upsertPrice([
                    'ten_ncc' => $vendor, 'ma_hang' => $code, 'ten_hang' => $code,
                    'quy_cach' => $santang[2][$i] . '*' . $santang[3][$i] . '*' . $santang[4][$i],
                    'gia_von' => $price, 'don_vi' => 'CÁI',
                    'nguon_file' => Str::limit($fileName, 250),
                ]);
                $count++;
            }
        }
    }

    private function extractPdfText(string $path): string
    {
        $raw = file_get_contents($path);
        $out = '';
        if (preg_match_all('/stream\r?\n(.*?)endstream/s', $raw, $streams)) {
            foreach ($streams[1] as $data) {
                $decoded = @gzuncompress($data);
                if ($decoded === false) {
                    $decoded = @gzinflate($data);
                }
                if ($decoded === false) {
                    continue;
                }
                $text = '';
                if (preg_match_all('/\\((?:\\\\.|[^()\\\\])*\\)\\s*(?:Tj|\')/', $decoded, $m1)) {
                    foreach ($m1[0] as $t) {
                        $text .= $this->pdfString($t) . ' ';
                    }
                }
                if (preg_match_all('/\\[((?:\\((?:\\\\.|[^()\\\\])*\\)(?:\\s*-?\\d*\\s*)?)+)\\]\\s*TJ/', $decoded, $m2)) {
                    foreach ($m2[1] as $arr) {
                        if (preg_match_all('/\\((?:\\\\.|[^()\\\\])*\\)/', $arr, $parts)) {
                            foreach ($parts[0] as $p) {
                                $text .= $this->pdfString($p);
                            }
                            $text .= ' ';
                        }
                    }
                }
                // Text PDF thường mã WinAnsi/latin1 — chuyển về UTF-8 trước khi dùng
                if (! mb_check_encoding($text, 'UTF-8')) {
                    $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
                }
                if (preg_match('/[A-Za-z]{3,}/', $text)) {
                    $out .= $text . "\n";
                }
            }
        }

        return $out;
    }

    private function pdfString(string $literal): string
    {
        $inner = substr($literal, 1, strpos($literal, ')') === false ? -1 : -1);
        // Cắt tại dấu ) kết thúc chuỗi đầu tiên không thoát
        $s = '';
        $len = strlen($literal);
        for ($i = 1; $i < $len; $i++) {
            $c = $literal[$i];
            if ($c === '\\' && $i + 1 < $len) {
                $n = $literal[++$i];
                $s .= match ($n) {
                    'n' => "\n", 'r' => "\r", 't' => "\t",
                    default => $n,
                };
                continue;
            }
            if ($c === ')') {
                break;
            }
            $s .= $c;
        }

        return $s;
    }

    // ------------------------------------------------------------ Tiện ích
    private function upsertPrice(array $data): void
    {
        $vendorId = $this->supplierId($data['ten_ncc']);
        $now = now();
        $row = [
            'ten_ncc' => $data['ten_ncc'], 'nha_cung_cap_id' => $vendorId,
            'ma_hang' => $data['ma_hang'] ?? null, 'ten_hang' => $data['ten_hang'] ?? null,
            'quy_cach' => $data['quy_cach'] ?? null, 'chat_lieu' => $data['chat_lieu'] ?? null,
            'gia_von' => $data['gia_von'], 'don_vi' => $data['don_vi'] ?? 'CÁI',
            'ton_kho' => $data['ton_kho'] ?? null, 'nguon_file' => $data['nguon_file'] ?? null,
            'ngay_cap_nhat_gia' => now()->toDateString(), 'trang_thai' => 'HOAT_DONG',
            'deleted' => 0, 'updated_date' => $now, 'updated_user' => 0,
        ];

        $exists = DB::table('gia_von_ncc')
            ->where('ma_ncc', $this->vendorCode($data['ten_ncc']))
            ->where('nguon_file', $row['nguon_file'])
            ->where(function ($q) use ($row) {
                if ($row['ma_hang']) {
                    $q->where('ma_hang', $row['ma_hang']);
                } else {
                    $q->where('ten_hang', $row['ten_hang']);
                }
            })->exists();

        if ($exists) {
            DB::table('gia_von_ncc')
                ->where('ma_ncc', $this->vendorCode($data['ten_ncc']))
                ->where('nguon_file', $row['nguon_file'])
                ->where(function ($q) use ($row) {
                    if ($row['ma_hang']) {
                        $q->where('ma_hang', $row['ma_hang']);
                    } else {
                        $q->where('ten_hang', $row['ten_hang']);
                    }
                })
                ->update($row + ['ma_ncc' => $this->vendorCode($data['ten_ncc'])]);
        } else {
            DB::table('gia_von_ncc')->insert($row + [
                'ma_ncc' => $this->vendorCode($data['ten_ncc']),
                'created_date' => $now, 'created_user' => 0,
            ]);
        }
        $this->prices++;
    }

    private function supplierId(string $ten): int
    {
        if (isset($this->supplierCache[$ten])) {
            return $this->supplierCache[$ten];
        }
        $id = DB::table('nha_cung_cap')->where('ten', $ten)->where('deleted', 0)->value('id');
        if (! $id) {
            $id = DB::table('nha_cung_cap')->insertGetId([
                'ma' => 'NCC-' . Str::upper(Str::ascii($this->vendorCode($ten))),
                'ten' => $ten, 'trang_thai' => 'HOAT_DONG', 'deleted' => 0,
                'created_date' => now(), 'created_user' => 0,
                'updated_date' => now(), 'updated_user' => 0,
            ]);
            $this->suppliers++;
        }

        return $this->supplierCache[$ten] = (int) $id;
    }

    private function vendorFromName(string $fileName): string
    {
        $upper = mb_strtoupper(Str::ascii($fileName));
        return match (true) {
            str_contains($upper, 'OSCAR') => 'OSCAR',
            str_contains($upper, 'SANTANG') => 'SANTANG',
            str_contains($upper, 'THOM') => 'Chị Thơm',
            str_contains($upper, 'HAI TRIEU') => 'Hải Triều',
            str_contains($upper, 'HT-') || str_contains($upper, 'BANG GIA HT') => 'HT',
            str_contains($upper, 'FAHA') => 'FAHA',
            default => 'NCC khác',
        };
    }

    private function vendorCode(string $ten): string
    {
        return Str::upper(Str::ascii(Str::replace(' ', '', trim($ten)))) ?: 'KHAC';
    }

    private function toMoney(string $value): float
    {
        $value = trim($value);
        if ($value === '') {
            return 0.0;
        }
        $value = str_replace([' ', "\u{00A0}"], '', $value);
        if (preg_match('/^-?\d{1,3}([.,]\d{3})+$/', $value)) {
            $value = str_replace(['.', ','], '', $value);
        } elseif (preg_match('/^-?\d+,\d+$/', $value)) {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * Đọc xlsx bằng ZipArchive + XMLReader (streaming, không cần PhpSpreadsheet).
     * Trả các dòng tối đa $limit (0 = tất cả), mỗi ô là string.
     */
    private function readXlsxRows(string $path, int $limit = 0): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            $this->warn('Không mở được xlsx: ' . $path);

            return [];
        }

        $shared = [];
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            $xml = new XMLReader();
            $xml->open($this->zipEntryToTemp($zip, 'xl/sharedStrings.xml'));
            $current = null;
            while ($xml->read()) {
                if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'si') {
                    $current = '';
                } elseif ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 't' && $current !== null) {
                    $current .= $xml->readString();
                } elseif ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === 'si') {
                    $shared[] = $current;
                    $current = null;
                }
            }
            $xml->close();
        }

        $sheets = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                $sheets[] = $name;
            }
        }
        sort($sheets);

        $rows = [];
        foreach ($sheets as $sheet) {
            $xml = new XMLReader();
            $xml->open($this->zipEntryToTemp($zip, $sheet));
            $currentRow = [];
            while ($xml->read()) {
                if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'row') {
                    $currentRow = [];
                } elseif ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'c') {
                    $ref = $xml->getAttribute('r') ?? '';
                    $type = $xml->getAttribute('t') ?? '';
                    $colIdx = $this->colIndex($ref);
                    $xml->read(); // xuống v hoặc is
                    $value = '';
                    if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'v') {
                        $value = $xml->readString();
                        if ($type === 's') {
                            $value = $shared[(int) $value] ?? '';
                        }
                    } elseif ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'is') {
                        $value = $xml->readString();
                    }
                    if ($colIdx !== null) {
                        $currentRow[$colIdx] = $value;
                    }
                    // Bỏ qua phần còn lại của ô
                    while ($xml->read()) {
                        if ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === 'c') {
                            break;
                        }
                    }
                } elseif ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === 'row') {
                    if ($currentRow !== []) {
                        ksort($currentRow);
                        $max = max(array_keys($currentRow));
                        $row = array_fill(0, $max + 1, '');
                        foreach ($currentRow as $k => $v) {
                            $row[$k] = $v;
                        }
                        $rows[] = $row;
                        if ($limit > 0 && count($rows) >= $limit) {
                            $xml->close();
                            $zip->close();

                            return $rows;
                        }
                    }
                }
            }
            $xml->close();
        }
        $zip->close();

        return $rows;
    }

    private function zipEntryToTemp(ZipArchive $zip, string $entry): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lamoc-xlsx-');
        $in = $zip->getStream($entry);
        $out = fopen($tmp, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);

        return $tmp;
    }

    private function colIndex(string $ref): ?int
    {
        if (! preg_match('/^([A-Z]+)/', $ref, $m)) {
            return null;
        }
        $n = 0;
        foreach (str_split($m[1]) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}
