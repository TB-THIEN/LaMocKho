<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class WoodEstimate
{
    /** Cắt theo thớ dọc, không tự xoay hay ghép chi tiết. Kích thước tính bằng mm. */
    public function calculate(array $m, ?array $wood, ?array $paint): array
    {
        $pieces = $m['pieces'] ?? [];
        $volume = $area = $count = 0;
        $errors = [];
        if (! $pieces) {
            $errors[] = 'Bổ sung chi tiết cấu tạo trước khi duyệt.';
        }
        if (! isset($m['kerf'])) {
            $errors[] = 'Cần xác nhận độ rộng đường cưa.';
        }
        $blank = $wood ? [$wood['dai_mm'], $wood['rong_mm'], $wood['day_mm']] : null;
        foreach ($pieces as $p) {
            [$x, $y, $z] = [$p['x'], $p['y'], $p['z']];
            $n = $p['n'] * $m['qty'];
            $count += $n;
            $volume += $n * $x * $y * $z;
            $area += $n * 2 * ($x * $y + $y * $z + $z * $x) / 1e6;
            if ($blank && ($x > $blank[0] || $y > $blank[1] || $z > $blank[2])) {
                $errors[] = $p['name'].' vượt quy cách phôi. Chọn lại phôi hoặc tách chi tiết.';
            }
        }
        if ($count > 5000) {
            throw ValidationException::withMessages(['pieces' => 'Tối đa 5.000 chi tiết mỗi lệnh. Vui lòng tách lô.']);
        }
        $used = $boards = null;
        if (! $wood) {
            $errors[] = 'Chưa chọn phôi có quy cách và đơn giá.';
        } elseif (! $errors) {
            $used = ceil($volume / array_product($blank) * 100000) / 100000;
            $boards = $this->cut($pieces, $m['qty'], $blank, $m['kerf']);
        }
        if (! $paint) {
            $errors[] = 'Chưa chọn lô sơn có đơn giá.';
        }
        $litres = $pieces && ! empty($m['coverage']) && isset($m['coats'], $m['loss'])
            ? ceil(100 * $area * $m['coats'] * (1 + $m['loss'] / 100) / $m['coverage']) / 100 : null;
        if (! $litres) {
            $errors[] = 'Kiểm tra diện tích, số lớp, hao hụt và độ phủ sơn.';
        }

        return [
            'wood' => $wood, 'paint' => $paint, 'volume' => round($volume / 1e9, 6),
            'area' => round($area, 3), 'used' => $used, 'boards' => $boards,
            'offcut' => $boards ? round($boards - $used, 5) : null, 'litres' => $litres,
            'woodCost' => $used && $paint ? round($used * $wood['don_gia'] * 1.5) : null,
            'paintCost' => $litres && $wood && $paint ? round($litres * $paint['don_gia']) : null,
            'errors' => $errors,
        ];
    }

    /** First fit decreasing. Ba khối dư rời nhau, trừ đường cưa sau mỗi nhát cắt. */
    private function cut(array $pieces, int $qty, array $blank, float $kerf): int
    {
        $size = fn ($p) => $p['x'] * $p['y'] * $p['z'];
        usort($pieces, fn ($a, $b) => $size($b) <=> $size($a));
        $free = [];
        $boards = 0;
        $min = array_map(fn ($k) => min(array_column($pieces, $k)), ['x', 'y', 'z']);
        foreach ($pieces as $p) {
            [$x, $y, $z] = [$p['x'], $p['y'], $p['z']];
            for ($n = $p['n'] * $qty; $n > 0; $n--) {
                $block = null;
                foreach ($free as $i => $f) {
                    if ($x <= $f[0] && $y <= $f[1] && $z <= $f[2]) {
                        $block = $f;
                        unset($free[$i]);
                        break;
                    }
                }
                if (! $block) {
                    $block = $blank;
                    $boards++;
                }
                [$a,$b,$c] = $block;
                foreach ([[$a - $x - $kerf, $b, $c], [$x, $b - $y - $kerf, $c], [$x, $y, $c - $z - $kerf]] as $r) {
                    if ($r[0] >= $min[0] && $r[1] >= $min[1] && $r[2] >= $min[2]) {
                        $free[] = $r;
                    }
                }
            }
        }

        return $boards;
    }

    public function price(array $estimate, array $actual, array $assignment, int $qty): array
    {
        $wood = round($estimate['wood']['don_gia'] * $actual['go'] * 1.5);
        $paint = round($estimate['paint']['don_gia'] * $actual['son']);
        $labor = [];
        foreach ($assignment['rates'] as $group => $rate) {
            $labor[$group] = round($rate * ($actual['hours'][$group] ?? 0));
        }
        $total = $wood + $paint + array_sum($labor) + $assignment['transport'] + $assignment['other'];

        return compact('wood', 'paint', 'labor', 'total') + ['unit' => round($total / $qty)];
    }
}
