<?php

namespace App\Models;

use App\Services\InvitationEventService;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    public const TYPE_AKAD = 'akad';

    public const TYPE_RESEPSI = 'resepsi';

    protected $fillable = [
        'invitation_id',
        'type',
        'title',
        'event_date',
        'start_time',
        'end_time',
        'venue_name',
        'venue_address',
        'maps_embed_url',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderByRaw("CASE WHEN type = 'akad' THEN 0 ELSE 1 END")
            ->orderBy('event_date')
            ->orderBy('start_time');
    }

    /**
     * Build the event start timestamp in application timezone for countdown comparisons.
     */
    public function startsAt(): ?CarbonImmutable
    {
        if (! $this->event_date) {
            return null;
        }

        $timezone = config('app.timezone', 'Asia/Jakarta');
        $dateString = $this->event_date->format('Y-m-d');
        $startTime = $this->normalizedTimeValue($this->start_time) ?? '08:00';

        return CarbonImmutable::createFromFormat('Y-m-d H:i', "{$dateString} {$startTime}", $timezone);
    }

    public function formattedDate(): string
    {
        if (! $this->event_date) {
            return 'Tanggal belum ditentukan';
        }

        return $this->event_date->locale('id')->translatedFormat('l, d F Y');
    }

    public function formattedTime(): string
    {
        $start = $this->normalizedTimeValue($this->start_time);
        $end = $this->normalizedTimeValue($this->end_time);

        if (! $start) {
            return 'Waktu belum ditentukan';
        }

        if ($end) {
            return "{$start} - {$end} WIB";
        }

        return "{$start} WIB - Selesai";
    }

    public function normalizedTimeValue(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        if (preg_match('/^(\d{2}:\d{2})/', trim($value), $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Resolve validated iframe embed src & external map URL cleanly.
     *
     * @return array{embed_url: ?string, external_url: ?string, is_valid: bool}
     */
    public function resolvedMapLinks(?InvitationEventService $eventService = null): array
    {
        $service = $eventService ?? app(InvitationEventService::class);

        return $service->parseMapsLocation($this->maps_embed_url);
    }
}
