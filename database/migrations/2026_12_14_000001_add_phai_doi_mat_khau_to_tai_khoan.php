<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tai_khoan', function (Blueprint $table) {
            $table->boolean('phai_doi_mat_khau')->default(false)->after('mat_khau')->index();
        });

        // Mọi tài khoản hiện hữu (kể cả admin) phải đổi mật khẩu ở lần đăng nhập kế tiếp.
        DB::table('tai_khoan')->update(['phai_doi_mat_khau' => true]);
    }

    public function down(): void
    {
        Schema::table('tai_khoan', function (Blueprint $table) {
            $table->dropColumn('phai_doi_mat_khau');
        });
    }
};
