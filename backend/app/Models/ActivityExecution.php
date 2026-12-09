<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ActivityExecution extends Model
{
    use SoftDeletes;


    protected $fillable = [
        'executed_at',
    ];


    public function casts(): array 
    {
        return [
            'executed_at' => 'datetime',
        ];
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

}
