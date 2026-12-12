<?php

namespace App\Console\Commands;

use DOMDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use ZipArchive;

class ImportSampleProducts extends Command
{
    protected $signature = 'lamoc:import-sample
        {--file= : Đường dẫn tệp Excel}
        {--limit=10 : Số dòng dữ liệu cần nhập}
        {--dry-run : Chỉ đọc thử, không ghi CSDL}';

    protected $description = 'Nhập một số dòng sản phẩm mẫu từ Data_La_Moc.xlsx (sản phẩm + biến thể mặc định).';

    public function handle(): int
    {
        $file = $this->option('file') ?: base_path('tài liệu/Data_La_Moc.xlsx');
        if (! is_file($file)) {
            $this->error('Không tìm thấy tệp: '.$file);

            return self::FAILURE;
        }

        $limit = max(1, min(100, (int) $this->option('limit')));
        $rows = $this->readFirstSheet($file, $limit);
        if ($rows === []) {
            $this->error('Không đọc được dữ liệu từ tệp.');

            return self::FAILURE;
        }

        $header = array_shift($rows);
        $this->line('Cột nhận diện: '.implode(' | ', array_slice(array_map(fn ($v) => (string) $v, $header), 0, 15)));

        $dry = (bool) $this->option('dry-run');
        $imported = 0;
        $skipped = 0;
        $variants = 0;

        DB::beginTransaction();
        try {
            foreach ($rows as $index => $row) {
                if ($imported >= $limit) {
                    break;
                }
                $cell = fn (int $i) => trim((string) ($row[$i] ?? ''));
                $code = $cell(2) ?: ($cell(0).$cell(1));
                $name = $cell(3);
                if ($code === '' || $name === '') {
                    continue;
                }
                if (DB::table('san_pham')->where('ma', $code)->exists()) {
                    $skipped++;
                    continue;
                }

                $dims = array_filter([$cell(5), $cell(6), $cell(7)], fn ($v) => $v !== '' && (float) $v > 0);
                $dimension = $dims ? implode(' x ', $dims).' cm' : $cell(12);
                $price = $this->number($cell(9));
                $material = $cell(8) ?: $cell(13);
                $supplier = $cell(11);
                $note = array_filter([
                    $material ? 'Vật liệu: '.$material : null,
                    $dimension ? 'Kích thước gốc: '.$dimension : null,
                    $price > 0 ? 'Giá nhập tham khảo: '.number_format($price, 0, ',', '.').' đ' : null,
                    $supplier ? 'Nhà cung cấp: '.$supplier : null,
                    $cell(10) ? 'Mã cũ: '.$cell(10) : null,
                ]);

                if (! $dry) {
                    $productId = DB::table('san_pham')->insertGetId([
                        'ma' => $code,
                        'ten' => $name,
                        'nhom' => $cell(4) ?: null,
                        'loai' => 'SAN_XUAT_MOI',
                        'don_vi_tinh' => 'cai',
                        'mo_ta' => $note ? implode('; ', $note) : null,
                        'trang_thai' => 'HOAT_DONG',
                        'deleted' => 0,
                        'created_date' => now(),
                        'created_user' => null,
                        'updated_date' => now(),
                        'updated_user' => null,
                    ]);

                    $variantCode = $this->uniqueCode('bien_the', 'ma', $code.'-BT');
                    DB::table('bien_the')->insert([
                        'san_pham_id' => $productId,
                        'ma' => $variantCode,
                        'ten' => $name.($dimension ? ' · '.$dimension : ''),
                        'kich_thuoc' => $dimension ?: null,
                        'vat_lieu' => $material ?: null,
                        'mau_sac' => null,
                        'do_bong' => null,
                        'deleted' => 0,
                        'created_date' => now(),
                        'created_user' => null,
                        'updated_date' => now(),
                        'updated_user' => null,
                    ]);
                    $variants++;
                }

                $imported++;
                $this->line('  + '.$code.' · '.$name.($dimension ? ' · '.$dimension : ''));
            }

            if ($dry) {
                DB::rollBack();
                $this->warn('Chế độ thử: không ghi CSDL.');
            } else {
                DB::commit();
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Lỗi khi nhập: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Đã nhập '.$imported.' sản phẩm và '.$variants.' biến thể; bỏ qua '.$skipped.' dòng đã tồn tại.');
        if ($imported < $limit) {
            $this->warn('Tệp chỉ có '.count($rows).' dòng dữ liệu đọc được.');
        }

        return self::SUCCESS;
    }

    /**
     * Đọc tối đa $limit dòng đầu của sheet đầu tiên trong tệp xlsx.
     * Hỗ trợ shared strings, inline strings và giá trị số.
     */
    protected function readFirstSheet(string $file, int $limit): array
    {
        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            return [];
        }

        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $doc = new DOMDocument();
            if (@$doc->loadXML($xml)) {
                foreach ($doc->getElementsByTagName('si') as $si) {
                    $text = '';
                    foreach ($si->getElementsByTagName('t') as $t) {
                        $text .= $t->textContent;
                    }
                    $shared[] = $text;
                }
            }
        }

        $sheetName = 'xl/worksheets/sheet1.xml';
        if ($zip->getFromName($sheetName) === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name && str_starts_with($name, 'xl/worksheets/sheet') && str_ends_with($name, '.xml')) {
                    $sheetName = $name;
                    break;
                }
            }
        }
        $sheetXml = $zip->getFromName($sheetName);
        $zip->close();
        if ($sheetXml === false) {
            return [];
        }

        $doc = new DOMDocument();
        if (! @$doc->loadXML($sheetXml)) {
            return [];
        }

        $rows = [];
        foreach ($doc->getElementsByTagName('row') as $rowNode) {
            if (count($rows) > $limit) {
                break;
            }
            $cells = [];
            $maxIndex = -1;
            foreach ($rowNode->getElementsByTagName('c') as $cellNode) {
                $ref = $cellNode->getAttribute('r');
                $index = $this->columnIndex($ref);
                $type = $cellNode->getAttribute('t');
                $value = '';
                if ($type === 's') {
                    $v = $cellNode->getElementsByTagName('v')->item(0);
                    $value = $v ? ($shared[(int) $v->textContent] ?? '') : '';
                } elseif ($type === 'inlineStr') {
                    $is = $cellNode->getElementsByTagName('is')->item(0);
                    if ($is) {
                        foreach ($is->getElementsByTagName('t') as $t) {
                            $value .= $t->textContent;
                        }
                    }
                } else {
                    $v = $cellNode->getElementsByTagName('v')->item(0);
                    $value = $v ? $v->textContent : '';
                }
                $cells[$index] = $value;
                $maxIndex = max($maxIndex, $index);
            }
            if ($maxIndex < 0) {
                continue;
            }
            $line = [];
            for ($i = 0; $i <= $maxIndex; $i++) {
                $line[$i] = $cells[$i] ?? '';
            }
            $rows[] = $line;
        }

        return $rows;
    }

    protected function columnIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    protected function uniqueCode(string $table, string $column, string $base): string
    {
        $code = $base;
        $seq = 2;
        while (DB::table($table)->where($column, $code)->exists()) {
            $code = $base.str_pad((string) $seq, 2, '0', STR_PAD_LEFT);
            $seq++;
        }

        return $code;
    }

    protected function number(string $value): float
    {
        $clean = preg_replace('/[^0-9,.\-]/', '', $value);
        if ($clean === '') {
            return 0;
        }
        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        } elseif (str_contains($clean, ',')) {
            $clean = str_replace(',', '.', $clean);
        }

        return (float) $clean;
    }
}
