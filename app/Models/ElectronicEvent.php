<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ElectronicEvent extends Model
{
    protected $fillable = ['token', 'code', 'proof', 'remote_id'];

    protected $casts = ['proof' => 'encrypted:array'];

    protected $hidden = ['proof'];
}
