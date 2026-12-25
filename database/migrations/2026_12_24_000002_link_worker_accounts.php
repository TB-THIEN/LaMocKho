<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tai_khoan', function (Blueprint $table) {
            $table->foreignId('nhan_vien_id')->nullable()->constrained('nhan_vien');
        });
    }

    public function down(): void
    {
        Schema::table('tai_khoan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('nhan_vien_id');
        });
    }
};
