<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ProInvoiceReceipt extends Model
{
    protected $fillable = ['reference', 'amount', 'received_on', 'settles', 'method', 'allocation'];

    protected $casts = ['amount' => 'decimal:2', 'received_on' => 'date', 'settles' => 'boolean', 'allocation' => 'encrypted:array'];

    protected $hidden = ['allocation'];
}
