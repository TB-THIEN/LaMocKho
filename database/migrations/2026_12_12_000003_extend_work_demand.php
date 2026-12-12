<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lenh_nhu_cau', function (Blueprint $t) {
            if (! Schema::hasColumn('lenh_nhu_cau', 'don_hang_san_pham_id')) {
                $t->unsignedBigInteger('don_hang_san_pham_id')->nullable()->index();
            }
        });

        Schema::table('lenh_nhu_cau', function (Blueprint $t) {
            $t->unsignedBigInteger('yeu_cau_dong_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('lenh_nhu_cau', function (Blueprint $t) {
            if (Schema::hasColumn('lenh_nhu_cau', 'don_hang_san_pham_id')) {
                $t->dropColumn('don_hang_san_pham_id');
            }
        });
    }
};
