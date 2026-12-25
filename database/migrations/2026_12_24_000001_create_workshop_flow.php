<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xuong_dong', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('don_hang_id')->index();
            $t->unsignedBigInteger('dong_id')->unique();
            $t->unsignedBigInteger('lenh_id')->nullable()->unique();
            $t->json('mau');
            $t->json('du_toan');
            $t->json('phan_cong')->nullable();
            $t->json('gia')->nullable();
            $t->unsignedInteger('dat')->default(0);
            $t->timestamps();
        });
        Schema::create('xuong_dot', function (Blueprint $t) {
            $t->id();
            $t->foreignId('xuong_dong_id')->constrained('xuong_dong');
            $t->string('buoc');
            $t->unsignedInteger('so_luong');
            $t->decimal('gio', 8, 2);
            $t->decimal('go', 14, 5);
            $t->decimal('son', 14, 3);
            $t->string('nguoi_giao');
            $t->string('nguoi_nhan');
            $t->unsignedBigInteger('nguoi_ghi_id');
            $t->string('ghi_chu')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xuong_dot');
        Schema::dropIfExists('xuong_dong');
    }
};
