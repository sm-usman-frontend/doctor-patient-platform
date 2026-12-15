<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class AdminAuditLog extends Model
{
    protected $fillable = ['admin_id', 'action', 'entity_type', 'entity_id', 'meta', 'ip_address'];
    protected function casts(): array { return ['meta' => 'array']; }
    public function admin(): BelongsTo { return $this->belongsTo(User::class, 'admin_id'); }
    public static function record(?User $admin, string $action, ?string $entityType = null, ?int $entityId = null, array $meta = []): void
    {
        if (! $admin) return;
        static::create([
            'admin_id' => $admin->id, 'action' => $action,
            'entity_type' => $entityType, 'entity_id' => $entityId,
            'meta' => $meta ?: null, 'ip_address' => request()?->ip(),
        ]);
    }
}
