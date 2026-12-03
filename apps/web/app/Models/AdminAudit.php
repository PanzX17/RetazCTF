<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminAudit extends Model
{
    protected $connection = 'mysql_audit';

    protected $table = 'admin_audit';

    public $timestamps = false;

    protected $fillable = [
        'prev_hash',
        'current_hash',
        'correlation_id',
        'actor_id',
        'actor_email',
        'operational_mode',
        'action',
        'target_type',
        'target_id',
        'details_sanitized',
        'ip_address',
        'user_agent_sanitized',
        'created_at',
    ];

    protected $casts = [
        'details_sanitized' => 'array',
        'created_at' => 'datetime',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
