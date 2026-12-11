<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TokenService
{
    public function issue(User $user, string $device = 'Web', int $hours = 24): array
    {
        $plain = Str::random(64);
        $expiresAt = now()->addHours($hours);

        $id = DB::table('api_token')->insertGetId([
            'tai_khoan_id' => $user->id,
            'token_hash' => hash('sha256', $plain),
            'ten_thiet_bi' => $device,
            'het_han' => $expiresAt,
            'thu_hoi' => 0,
            'lan_su_dung_cuoi' => null,
            'deleted' => 0,
            'created_date' => now(),
            'created_user' => $user->id,
            'updated_date' => now(),
            'updated_user' => $user->id,
        ]);

        return [
            'id' => $id,
            'token' => $plain,
            'expires_at' => $expiresAt->toIso8601String(),
        ];
    }

    public function resolve(string $plain): ?array
    {
        if ($plain === '') {
            return null;
        }

        $row = DB::table('api_token')
            ->where('token_hash', hash('sha256', $plain))
            ->where('deleted', 0)
            ->where('thu_hoi', 0)
            ->where(function ($q) {
                $q->whereNull('het_han')->orWhere('het_han', '>', now());
            })
            ->first();

        if (! $row) {
            return null;
        }

        $user = User::where('id', $row->tai_khoan_id)
            ->where('deleted', 0)
            ->where('trang_thai', 'HOAT_DONG')
            ->first();

        if (! $user) {
            return null;
        }

        DB::table('api_token')->where('id', $row->id)->update(['lan_su_dung_cuoi' => now()]);

        return ['user' => $user, 'token_id' => (int) $row->id];
    }

    public function revoke(int $tokenId): void
    {
        DB::table('api_token')->where('id', $tokenId)->update([
            'thu_hoi' => 1,
            'updated_date' => now(),
        ]);
    }

    public function revokeAllForUser(int $userId): void
    {
        DB::table('api_token')->where('tai_khoan_id', $userId)->where('deleted', 0)->update([
            'thu_hoi' => 1,
            'updated_date' => now(),
        ]);
    }
}
