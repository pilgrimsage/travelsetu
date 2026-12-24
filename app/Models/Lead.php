<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Enums\PipelineStage;
use App\Enums\TripStatus;
use App\Services\Leads\LeadScore;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One enquiry, from the first message to the trip it becomes.
 *
 * stage, score, temperature and phone_norm are worked out from the other
 * columns on every save. Don't set them, and don't update leads with a bulk
 * query, or they will go stale.
 */
class Lead extends TenantModel
{
    use SoftDeletes;

    protected $attributes = [
        'status' => 'new', 'stage' => 'new', 'children' => 0, 'score' => 0, 'temperature' => 'cold',
        'labels' => '[]', 'automation' => '{}', 'gates' => '{}', 'needs_human' => false,
    ];

    protected function casts(): array
    {
        return [
            'status' => LeadStatus::class, 'stage' => PipelineStage::class, 'channel' => Channel::class,
            'travel_date' => 'date', 'quote_valid_until' => 'date', 'budget_per_person' => 'float',
            'quoted_amount' => 'float', 'booked_amount' => 'float', 'lost_at' => 'datetime', 'confirmed_at' => 'datetime',
            'won_at' => 'datetime', 'first_replied_at' => 'datetime', 'last_inbound_at' => 'datetime',
            'last_outbound_at' => 'datetime', 'next_follow_up_at' => 'datetime', 'needs_human' => 'boolean',
            'labels' => 'array', 'automation' => 'array', 'gates' => 'array', 'ad_trace' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $lead) {
            $lead->phone_norm = Phone::normalise($lead->phone);
            $lead->email = $lead->email ? mb_strtolower(trim($lead->email)) : null;
            $lead->stage = $lead->deriveStage();
            [$lead->score, $lead->temperature] = app(LeadScore::class)->rate($lead);
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(LeadTransfer::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(LeadEvent::class);
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function plan(): HasOne
    {
        return $this->hasOne(LeadPlan::class);
    }

    public function itineraries(): HasMany
    {
        return $this->hasMany(Itinerary::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    public function trip(): HasOne
    {
        return $this->hasOne(Trip::class)->latestOfMany();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function calls(): HasMany
    {
        return $this->hasMany(Call::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function noteList(): MorphMany
    {
        return $this->morphMany(Note::class, 'subject');
    }

    /** The trip is over or called off, so the next message is a new enquiry. */
    public function isFinished(): bool
    {
        return $this->status === LeadStatus::Won
            && $this->trips()->whereNotIn('status', [TripStatus::Completed, TripStatus::Cancelled])->doesntExist();
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', LeadStatus::openValues());
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);
        if ($term === '') {
            return;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term).'%';
        $digits = preg_replace('/\D+/', '', $term);
        $query->where(function (Builder $q) use ($like, $digits) {
            $q->where('leads.name', 'ilike', $like)
                ->orWhere('leads.ref', 'ilike', $like)
                ->orWhere('leads.email', 'ilike', $like)
                ->orWhere('leads.destination', 'ilike', $like);
            if (strlen($digits) >= 4) {
                $q->orWhere('leads.phone_norm', 'like', "%{$digits}%");
            }
        });
    }

    public function deriveStage(): PipelineStage
    {
        return match (true) {
            $this->status->isClosed() => PipelineStage::Lost,
            $this->status === LeadStatus::Won, $this->won_at !== null => PipelineStage::Paid,
            $this->confirmed_at !== null => PipelineStage::Confirmed,
            in_array($this->status, [LeadStatus::ItinerarySent, LeadStatus::Negotiating], true) => PipelineStage::Quoted,
            $this->last_outbound_at !== null, $this->status !== LeadStatus::New => PipelineStage::Engaged,
            default => PipelineStage::New,
        };
    }

    public function people(): int
    {
        return (int) $this->adults + (int) $this->children;
    }

    public function firstName(): string
    {
        return explode(' ', trim($this->name))[0];
    }

    /** What the deal is worth as far as anyone knows, or null. */
    public function value(): ?float
    {
        if ($this->booked_amount) {
            return $this->booked_amount;
        }
        if ($this->quoted_amount) {
            return $this->quoted_amount;
        }

        return $this->budget_per_person && $this->people() ? $this->budget_per_person * $this->people() : null;
    }

    /**
     * Details we still need before a quote can be written.
     *
     * @return array<string, string>
     */
    public function missingDetails(): array
    {
        return array_filter([
            'destination' => $this->destination ? null : 'destination',
            'travel_date' => $this->travel_date ? null : 'travel dates',
            'group_size' => $this->adults ? null : 'number of travellers',
            'budget' => $this->budget_per_person || $this->hotel_category ? null : 'budget or hotel category',
            'contact' => $this->phone || $this->email ? null : 'phone number or email',
        ]);
    }

    public function firstReplyMinutes(): ?int
    {
        return $this->first_replied_at === null ? null : (int) max(0, $this->created_at->diffInMinutes($this->first_replied_at));
    }

    public function automationPaused(): bool
    {
        return (bool) ($this->automation['paused'] ?? false);
    }

    /** Whether one automation may act on this lead. */
    public function allowsAutomation(string $key): bool
    {
        return ! $this->automationPaused() && ! in_array($key, $this->automation['off'] ?? [], true);
    }

    public function hasLabel(string $label): bool
    {
        return in_array($label, $this->labels ?? [], true);
    }
}
