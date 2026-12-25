<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'tai_khoan';

    public const CREATED_AT = 'created_date';

    public const UPDATED_AT = 'updated_date';

    protected $fillable = [
        'ten_dang_nhap',
        'mat_khau',
        'ho_ten',
        'email',
        'so_dien_thoai',
        'vai_tro_chinh',
        'trang_thai',
        'lan_dang_nhap_cuoi',
        'phai_doi_mat_khau',
    ];

    protected $hidden = [
        'mat_khau',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'lan_dang_nhap_cuoi' => 'datetime',
            'deleted' => 'boolean',
            'phai_doi_mat_khau' => 'boolean',
        ];
    }

    public function getAuthPassword(): string
    {
        return $this->mat_khau;
    }

    public function getAuthIdentifierName(): string
    {
        return 'id';
    }

    public function isAdmin(): bool
    {
        return $this->vai_tro_chinh === 'ADMIN';
    }

    public function isActive(): bool
    {
        return $this->trang_thai === 'HOAT_DONG' && ! $this->deleted;
    }
}
