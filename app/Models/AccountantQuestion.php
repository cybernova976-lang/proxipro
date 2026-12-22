<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AccountantQuestion extends Model
{
    protected $fillable = ['kind', 'item_id', 'question', 'answer'];

    protected $casts = ['question' => 'encrypted', 'answer' => 'encrypted'];
}
