<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Inquiry extends Model
{
    protected $fillable = ['contact_id', 'service_id', 'event_date', 'requirement', 'consent_at', 'source', 'submitted_name', 'submitted_phone', 'submitted_email', 'status', 'assigned_to', 'verified_at', 'intent', 'opportunity_id', 'handling_status'];

    protected function casts(): array { return ['event_date' => 'date', 'consent_at' => 'datetime', 'verified_at' => 'datetime']; }

    protected static function booted(): void
    {
        static::creating(function (Inquiry $inquiry) {
            $inquiry->consent_at ??= now();
        });
    }

    public function contact(): BelongsTo { return $this->belongsTo(Contact::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }
    public function service(): BelongsTo { return $this->belongsTo(Service::class); }
    public function opportunity(): BelongsTo { return $this->belongsTo(Opportunity::class); }
    public function tickets(): HasMany { return $this->hasMany(Ticket::class); }
}
