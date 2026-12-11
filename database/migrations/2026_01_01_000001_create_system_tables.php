<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $audit = function (Blueprint $t): void {
            $t->boolean('deleted')->default(false)->index();
            $t->dateTime('created_date')->nullable();
            $t->unsignedBigInteger('created_user')->nullable();
            $t->dateTime('updated_date')->nullable();
            $t->unsignedBigInteger('updated_user')->nullable();
        };

        Schema::create('tai_khoan', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ten_dang_nhap', 60)->unique();
            $t->string('mat_khau');
            $t->string('ho_ten', 150);
            $t->string('email', 150)->nullable()->unique();
            $t->string('so_dien_thoai', 30)->nullable();
            $t->string('vai_tro_chinh', 30)->default('SALE')->index();
            $t->string('trang_thai', 30)->default('HOAT_DONG')->index();
            $t->dateTime('lan_dang_nhap_cuoi')->nullable();
            $t->rememberToken();
            $audit($t);
        });

        Schema::create('vai_tro', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 40)->unique();
            $t->string('ten', 120);
            $t->string('mo_ta', 255)->nullable();
            $t->string('trang_thai', 30)->default('HOAT_DONG');
            $audit($t);
        });

        Schema::create('quyen', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('ma', 60)->unique();
            $t->string('ten', 150);
            $t->string('nhom', 60)->nullable();
            $t->string('mo_ta', 255)->nullable();
            $audit($t);
        });

        Schema::create('tai_khoan_vai_tro', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('tai_khoan_id')->index();
            $t->unsignedBigInteger('vai_tro_id')->index();
            $t->unique(['tai_khoan_id', 'vai_tro_id']);
            $audit($t);
        });

        Schema::create('vai_tro_quyen', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('vai_tro_id')->index();
            $t->unsignedBigInteger('quyen_id')->index();
            $t->unique(['vai_tro_id', 'quyen_id']);
            $audit($t);
        });

        Schema::create('api_token', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('tai_khoan_id')->index();
            $t->string('token_hash', 64)->unique();
            $t->string('ten_thiet_bi', 120)->nullable();
            $t->dateTime('het_han')->nullable();
            $t->boolean('thu_hoi')->default(false);
            $t->dateTime('lan_su_dung_cuoi')->nullable();
            $audit($t);
        });

        Schema::create('nhat_ky', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->unsignedBigInteger('tai_khoan_id')->nullable()->index();
            $t->string('ten_dang_nhap', 60)->nullable();
            $t->string('su_kien', 40)->index();
            $t->string('doi_tuong', 60)->nullable();
            $t->unsignedBigInteger('doi_tuong_id')->nullable();
            $t->longText('du_lieu')->nullable();
            $t->string('ip', 45)->nullable();
            $t->dateTime('thoi_diem')->nullable()->index();
            $audit($t);
        });

        Schema::create('cau_hinh', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('khoa', 80)->unique();
            $t->text('gia_tri')->nullable();
            $t->string('mo_ta', 255)->nullable();
            $audit($t);
        });

        Schema::create('dat_lai_mat_khau', function (Blueprint $t) use ($audit) {
            $t->id();
            $t->string('email', 150)->index();
            $t->string('token_hash', 64)->index();
            $t->dateTime('het_han')->nullable();
            $t->boolean('da_dung')->default(false);
            $audit($t);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dat_lai_mat_khau');
        Schema::dropIfExists('cau_hinh');
        Schema::dropIfExists('nhat_ky');
        Schema::dropIfExists('api_token');
        Schema::dropIfExists('vai_tro_quyen');
        Schema::dropIfExists('tai_khoan_vai_tro');
        Schema::dropIfExists('quyen');
        Schema::dropIfExists('vai_tro');
        Schema::dropIfExists('tai_khoan');
    }
};
