<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    use HasUuids;

    public const REASONS = [
        'scam' => 'Arnaque ou tentative de fraude',
        'fake' => 'Article contrefait ou non conforme',
        'prohibited' => 'Article interdit',
        'inappropriate' => 'Contenu inapproprié',
        'harassment' => 'Harcèlement ou comportement abusif',
        'other' => 'Autre',
    ];

    protected $fillable = ['reporter_id', 'target_type', 'target_id', 'reason', 'details', 'status', 'handled_by', 'handled_note', 'handled_at'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
