<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ho_so_phat_sinh', 'don_hang_id')) {
            Schema::table('ho_so_phat_sinh', function (Blueprint $table) {
                $table->unsignedBigInteger('don_hang_id')->nullable()->index()->after('lenh_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ho_so_phat_sinh', 'don_hang_id')) {
            Schema::table('ho_so_phat_sinh', function (Blueprint $table) {
                $table->dropColumn('don_hang_id');
            });
        }
    }
};
