<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampaignDailyMetric extends Model
{
    protected $fillable = [
        'metric_date',
        'event_name',
        'source',
        'medium',
        'campaign',
        'term',
        'count',
    ];

    protected function casts(): array
    {
        return [
            'metric_date' => 'immutable_date',
            'count' => 'integer',
        ];
    }
}
