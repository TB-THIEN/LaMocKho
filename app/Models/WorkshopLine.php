<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkshopLine extends Model
{
    protected $table = 'xuong_dong';

    protected $guarded = ['id'];

    protected $casts = ['mau' => 'array', 'du_toan' => 'array', 'phan_cong' => 'array', 'gia' => 'array'];
}
