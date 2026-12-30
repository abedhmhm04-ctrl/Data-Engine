<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportFeedback extends Model
{
    use HasFactory;

    protected $table = 'report_feedback';

    protected $fillable = [
        'user_id',
        'report_id',
        'rating',
        'reason',
        'comment',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    protected $hidden = [
        'user_id',
        'report_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }
}
