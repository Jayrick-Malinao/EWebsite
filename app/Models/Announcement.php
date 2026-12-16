<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Announcement extends Model
{
    protected $fillable = [
        'title',
        'message',
        'target_type',
        'min_age',
        'max_age',
        'priority',
        'status',
        'published_at',
        'created_by',
        'submission_token',
    ];

    protected $casts = [
        'min_age' => 'integer',
        'max_age' => 'integer',
        'published_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(AnnouncementRecipient::class);
    }

    public function smsDeliveries(): HasMany
    {
        return $this->hasMany(AnnouncementSmsDelivery::class);
    }

    public function smsStatus(): string
    {
        $deliveries = $this->smsDeliveries;

        if ($deliveries->isEmpty()) {
            return 'Published';
        }

        $delivered = $deliveries->where('status', 'Delivered')->count();

        if ($delivered === $deliveries->count()) {
            return 'Sent';
        }

        if ($delivered > 0) {
            return 'Partially Sent';
        }

        if ($deliveries->contains(fn (AnnouncementSmsDelivery $delivery): bool => in_array($delivery->status, ['Pending', 'Unknown'], true)
            || ($delivery->status === 'Prepared' && $delivery->queue_token !== null))) {
            return 'Sent';
        }

        return $deliveries->every(fn (AnnouncementSmsDelivery $delivery): bool => $delivery->status === 'Failed')
            ? 'Failed'
            : 'Published';
    }
}
