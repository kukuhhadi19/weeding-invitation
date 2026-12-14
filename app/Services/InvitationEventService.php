<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Invitation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class InvitationEventService
{
    public const EVENT_TYPES = [
        Event::TYPE_AKAD,
        Event::TYPE_RESEPSI,
    ];

    /**
     * Allowed Google Maps hosts to prevent arbitrary iframe XSS injection.
     *
     * @var array<int, string>
     */
    private const ALLOWED_MAPS_HOSTS = [
        'google.com',
        'www.google.com',
        'maps.google.com',
        'google.co.id',
        'www.google.co.id',
    ];

    /**
     * Build editor default/persisted form state for both Akad and Resepsi.
     *
     * @return array<string, array<string, mixed>>
     */
    public function editorStateFor(Invitation $invitation): array
    {
        $events = $invitation->events()->ordered()->get()->keyBy('type');

        return [
            Event::TYPE_AKAD => $this->mapEventToForm($events->get(Event::TYPE_AKAD), [
                'is_active' => true,
                'title' => 'Akad Nikah',
                'event_date' => '',
                'start_time' => '08:00',
                'end_time' => '10:00',
                'venue_name' => '',
                'venue_address' => '',
                'maps_embed_url' => '',
            ]),
            Event::TYPE_RESEPSI => $this->mapEventToForm($events->get(Event::TYPE_RESEPSI), [
                'is_active' => true,
                'title' => 'Resepsi Pernikahan',
                'event_date' => '',
                'start_time' => '11:00',
                'end_time' => '14:00',
                'venue_name' => '',
                'venue_address' => '',
                'maps_embed_url' => '',
            ]),
        ];
    }

    /**
     * Validate and synchronize dual event records (Akad & Resepsi) for an invitation.
     *
     * @param  array<string, mixed>  $eventsInput
     * @return Collection<int, Event>
     *
     * @throws ValidationException
     */
    public function syncEvents(Invitation $invitation, array $eventsInput): Collection
    {
        $existingEvents = $invitation->events()->get()->keyBy('type');
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $today = CarbonImmutable::now($timezone)->startOfDay();

        $normalized = [];
        $activeCount = 0;

        foreach (self::EVENT_TYPES as $type) {
            $raw = is_array($eventsInput[$type] ?? null) ? $eventsInput[$type] : [];
            $isActive = filter_var($raw['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($isActive) {
                $activeCount++;
            }

            $normalized[$type] = [
                'is_active' => $isActive,
                'title' => trim((string) ($raw['title'] ?? ($type === Event::TYPE_AKAD ? 'Akad Nikah' : 'Resepsi Pernikahan'))),
                'event_date' => trim((string) ($raw['event_date'] ?? '')),
                'start_time' => trim((string) ($raw['start_time'] ?? '')),
                'end_time' => trim((string) ($raw['end_time'] ?? '')),
                'venue_name' => trim((string) ($raw['venue_name'] ?? '')),
                'venue_address' => trim((string) ($raw['venue_address'] ?? '')),
                'maps_embed_url' => trim((string) ($raw['maps_embed_url'] ?? '')),
            ];
        }

        if ($activeCount === 0) {
            throw ValidationException::withMessages([
                'events' => ['Minimal satu rangkaian acara (Akad atau Resepsi) harus aktif.'],
            ]);
        }

        $rules = [];
        $messages = [];

        foreach (self::EVENT_TYPES as $type) {
            $label = $type === Event::TYPE_AKAD ? 'Akad' : 'Resepsi';

            if (! $normalized[$type]['is_active']) {
                $rules["{$type}.title"] = ['nullable', 'string', 'max:100'];
                $rules["{$type}.event_date"] = ['nullable', 'date'];
                $rules["{$type}.start_time"] = ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'];
                $rules["{$type}.end_time"] = ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'];
                $rules["{$type}.venue_name"] = ['nullable', 'string', 'max:150'];
                $rules["{$type}.venue_address"] = ['nullable', 'string', 'max:500'];
                $rules["{$type}.maps_embed_url"] = ['nullable', 'string', 'max:1500'];

                continue;
            }

            $rules["{$type}.title"] = ['required', 'string', 'min:2', 'max:100'];
            $rules["{$type}.event_date"] = ['required', 'date'];
            $rules["{$type}.start_time"] = ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'];
            $rules["{$type}.end_time"] = ['nullable', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'];
            $rules["{$type}.venue_name"] = ['required', 'string', 'min:2', 'max:150'];
            $rules["{$type}.venue_address"] = ['required', 'string', 'min:5', 'max:500'];
            $rules["{$type}.maps_embed_url"] = ['nullable', 'string', 'max:1500'];

            $messages["{$type}.title.required"] = "Judul acara {$label} wajib diisi.";
            $messages["{$type}.event_date.required"] = "Tanggal acara {$label} wajib diisi.";
            $messages["{$type}.event_date.date"] = "Format tanggal acara {$label} tidak valid.";
            $messages["{$type}.start_time.required"] = "Waktu mulai acara {$label} wajib diisi.";
            $messages["{$type}.start_time.regex"] = "Format waktu mulai {$label} harus JJ:MM (contoh: 08:00).";
            $messages["{$type}.end_time.regex"] = "Format waktu selesai {$label} harus JJ:MM (contoh: 10:00).";
            $messages["{$type}.venue_name.required"] = "Nama lokasi / gedung {$label} wajib diisi.";
            $messages["{$type}.venue_address.required"] = "Alamat lengkap lokasi {$label} wajib diisi.";
        }

        $validator = Validator::make($normalized, $rules, $messages);

        $validator->after(function ($validator) use ($normalized, $existingEvents, $today, $timezone): void {
            foreach (self::EVENT_TYPES as $type) {
                $row = $normalized[$type];
                $label = $type === Event::TYPE_AKAD ? 'Akad' : 'Resepsi';

                if (! $row['is_active']) {
                    continue;
                }

                // Enforce non-past date when creating a new event or modifying the event date.
                if ($row['event_date'] !== '' && strtotime($row['event_date']) !== false) {
                    $submittedDate = CarbonImmutable::parse($row['event_date'], $timezone)->startOfDay();
                    /** @var Event|null $existing */
                    $existing = $existingEvents->get($type);
                    $existingDate = $existing?->event_date?->format('Y-m-d');
                    $isNewlyCreatedOrChanged = $existing === null || ! $existing->is_active || $existingDate !== $submittedDate->format('Y-m-d');

                    if ($isNewlyCreatedOrChanged && $submittedDate->lt($today)) {
                        $validator->errors()->add("events.{$type}.event_date", "Tanggal acara {$label} tidak boleh di masa lampau.");
                    }
                }

                if ($row['start_time'] !== '' && $row['end_time'] !== '') {
                    $startHm = substr($row['start_time'], 0, 5);
                    $endHm = substr($row['end_time'], 0, 5);

                    if ($endHm <= $startHm) {
                        $validator->errors()->add("events.{$type}.end_time", "Waktu selesai {$label} harus lebih akhir dari waktu mulai.");
                    }
                }

                if ($row['maps_embed_url'] !== '') {
                    $parsedMaps = $this->parseMapsLocation($row['maps_embed_url']);
                    if (! $parsedMaps['is_valid']) {
                        $validator->errors()->add(
                            "events.{$type}.maps_embed_url",
                            "Format lokasi Google Maps {$label} tidak valid. Gunakan link Google Maps resmi, kode iframe Google Maps, atau koordinat (contoh: -6.2088, 106.8456)."
                        );
                    }
                }
            }
        });

        if ($validator->fails()) {
            // Re-key flat validation attributes under events.{type}.{field} so Livewire forms bind seamlessly.
            $prefixedErrors = [];
            foreach ($validator->errors()->toArray() as $field => $msgs) {
                $prefixedKey = str_starts_with($field, 'events.') || $field === 'events' ? $field : "events.{$field}";
                $prefixedErrors[$prefixedKey] = $msgs;
            }

            throw ValidationException::withMessages($prefixedErrors);
        }

        return DB::transaction(function () use ($invitation, $normalized): Collection {
            foreach (self::EVENT_TYPES as $type) {
                $row = $normalized[$type];
                $parsedMaps = $row['maps_embed_url'] !== ''
                    ? $this->parseMapsLocation($row['maps_embed_url'])
                    : ['embed_url' => null, 'external_url' => null, 'is_valid' => true];

                Event::updateOrCreate(
                    [
                        'invitation_id' => $invitation->id,
                        'type' => $type,
                    ],
                    [
                        'title' => $row['title'] !== '' ? $row['title'] : ($type === Event::TYPE_AKAD ? 'Akad Nikah' : 'Resepsi Pernikahan'),
                        'event_date' => $row['event_date'] !== '' ? $row['event_date'] : null,
                        'start_time' => $row['start_time'] !== '' ? substr($row['start_time'], 0, 5) : null,
                        'end_time' => $row['end_time'] !== '' ? substr($row['end_time'], 0, 5) : null,
                        'venue_name' => $row['venue_name'] !== '' ? $row['venue_name'] : null,
                        'venue_address' => $row['venue_address'] !== '' ? $row['venue_address'] : null,
                        'maps_embed_url' => $parsedMaps['embed_url'],
                        'is_active' => $row['is_active'],
                    ],
                );
            }

            return $invitation->events()->ordered()->get();
        });
    }

    /**
     * Validate and convert Google Maps embed URLs, pasted iframe HTML snippets, or lat/lng pairs.
     *
     * @return array{embed_url: ?string, external_url: ?string, is_valid: bool}
     */
    public function parseMapsLocation(?string $rawInput): array
    {
        $trimmed = trim((string) $rawInput);

        if ($trimmed === '') {
            return [
                'embed_url' => null,
                'external_url' => null,
                'is_valid' => true,
            ];
        }

        // Handle lat,lng coordinate pairs such as "-6.2088, 106.8456".
        if (preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $trimmed, $matches)) {
            $lat = (float) $matches[1];
            $lng = (float) $matches[2];

            if ($lat < -90.0 || $lat > 90.0 || $lng < -180.0 || $lng > 180.0) {
                return ['embed_url' => null, 'external_url' => null, 'is_valid' => false];
            }

            $query = rawurlencode("{$matches[1]},{$matches[2]}");

            return [
                'embed_url' => "https://maps.google.com/maps?q={$query}&z=15&output=embed",
                'external_url' => "https://www.google.com/maps/search/?api=1&query={$query}",
                'is_valid' => true,
            ];
        }

        // Extract src="..." cleanly if user pasted full Google Maps <iframe ...> snippet.
        $candidateUrl = $trimmed;
        if (str_contains(strtolower($trimmed), '<iframe')) {
            if (preg_match('/src\s*=\s*["\']([^"\']+)["\']/i', $trimmed, $srcMatch)) {
                $candidateUrl = html_entity_decode(trim($srcMatch[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } else {
                return ['embed_url' => null, 'external_url' => null, 'is_valid' => false];
            }
        }

        if (! filter_var($candidateUrl, FILTER_VALIDATE_URL)) {
            return ['embed_url' => null, 'external_url' => null, 'is_valid' => false];
        }

        $parsed = parse_url($candidateUrl);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));
        $path = (string) ($parsed['path'] ?? '');
        $queryStr = (string) ($parsed['query'] ?? '');

        if ($scheme !== 'https' || ! in_array($host, self::ALLOWED_MAPS_HOSTS, true)) {
            return ['embed_url' => null, 'external_url' => null, 'is_valid' => false];
        }

        if (! str_starts_with(strtolower($path), '/maps')) {
            return ['embed_url' => null, 'external_url' => null, 'is_valid' => false];
        }

        if (str_contains(strtolower($path), '/maps/embed')) {
            parse_str($queryStr, $queryParams);
            $externalQuery = $queryParams['q'] ?? ($queryParams['pb'] ?? null);
            $externalUrl = is_string($externalQuery) && ! str_starts_with($externalQuery, '!')
                ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($externalQuery)
                : 'https://www.google.com/maps';

            return [
                'embed_url' => $candidateUrl,
                'external_url' => $externalUrl,
                'is_valid' => true,
            ];
        }

        parse_str($queryStr, $params);
        $embedUrl = $candidateUrl;
        if (($params['output'] ?? null) !== 'embed') {
            $separator = $queryStr !== '' ? '&' : '?';
            $embedUrl = $candidateUrl.$separator.'output=embed';
        }

        return [
            'embed_url' => $embedUrl,
            'external_url' => $candidateUrl,
            'is_valid' => true,
        ];
    }

    /**
     * Determine nearest upcoming active event for countdown or 'Acara telah selesai' state.
     *
     * @param  \Illuminate\Support\Collection<int, Event>  $events
     * @return array{
     *     status: string,
     *     label: string,
     *     event_title: ?string,
     *     target_iso: ?string,
     *     target_date_label: ?string,
     *     days: int,
     *     hours: int,
     *     minutes: int,
     *     seconds: int,
     * }
     */
    public function resolveCountdownState(\Illuminate\Support\Collection $events, ?CarbonInterface $referenceNow = null): array
    {
        $timezone = config('app.timezone', 'Asia/Jakarta');
        $now = $referenceNow
            ? CarbonImmutable::instance($referenceNow)->setTimezone($timezone)
            : CarbonImmutable::now($timezone);

        $datedActiveEvents = $events
            ->filter(fn (Event $event) => (bool) $event->is_active && $event->startsAt() !== null)
            ->sortBy(fn (Event $event) => $event->startsAt()->getTimestamp())
            ->values();

        if ($datedActiveEvents->isEmpty()) {
            return [
                'status' => 'unscheduled',
                'label' => 'Jadwal acara belum diatur',
                'event_title' => null,
                'target_iso' => null,
                'target_date_label' => null,
                'days' => 0,
                'hours' => 0,
                'minutes' => 0,
                'seconds' => 0,
            ];
        }

        /** @var Event|null $upcoming */
        $upcoming = $datedActiveEvents->first(fn (Event $event) => $event->startsAt()->gt($now));

        if (! $upcoming) {
            /** @var Event $lastEvent */
            $lastEvent = $datedActiveEvents->last();

            return [
                'status' => 'finished',
                'label' => 'Acara telah selesai',
                'event_title' => $lastEvent->title,
                'target_iso' => null,
                'target_date_label' => $lastEvent->formattedDate(),
                'days' => 0,
                'hours' => 0,
                'minutes' => 0,
                'seconds' => 0,
            ];
        }

        $targetAt = $upcoming->startsAt();
        $totalSeconds = max(0, (int) $now->diffInSeconds($targetAt, false));
        $days = intdiv($totalSeconds, 86400);
        $hours = intdiv($totalSeconds % 86400, 3600);
        $minutes = intdiv($totalSeconds % 3600, 60);
        $seconds = $totalSeconds % 60;

        return [
            'status' => 'upcoming',
            'label' => 'Menuju '.$upcoming->title,
            'event_title' => $upcoming->title,
            'target_iso' => $targetAt->toIso8601String(),
            'target_date_label' => $upcoming->formattedDate().' • '.$upcoming->formattedTime(),
            'days' => $days,
            'hours' => $hours,
            'minutes' => $minutes,
            'seconds' => $seconds,
        ];
    }

    /**
     * Prepare persisted active events & countdown payload for Blade invitation templates.
     *
     * @param  array<string, mixed>  $fallbackDummyData
     * @return array<string, mixed>
     */
    public function buildRenderPayload(Invitation $invitation, array $fallbackDummyData): array
    {
        $allEvents = $invitation->events()->ordered()->get();

        if ($allEvents->isEmpty()) {
            return [
                'events' => $fallbackDummyData['events'],
                'primary_event_date' => $fallbackDummyData['primary_event_date'],
                'primary_event_location' => $fallbackDummyData['primary_event_location'],
                'countdown' => $fallbackDummyData['countdown'],
            ];
        }

        $activeEvents = $allEvents->where('is_active', true)->values();
        $primaryEvent = $activeEvents->first();

        $formattedEvents = $activeEvents->map(function (Event $event): array {
            $maps = $this->parseMapsLocation($event->maps_embed_url);

            return [
                'type' => $event->type,
                'title' => $event->title,
                'date' => $event->formattedDate(),
                'time' => $event->formattedTime(),
                'venue' => $event->venue_name ?: 'Lokasi akan diinformasikan',
                'address' => $event->venue_address ?: '',
                'maps_embed_url' => $maps['embed_url'],
                'maps_external_url' => $maps['external_url'],
            ];
        })->all();

        return [
            'events' => $formattedEvents,
            'primary_event_date' => $primaryEvent?->formattedDate() ?? $fallbackDummyData['primary_event_date'],
            'primary_event_location' => $primaryEvent?->venue_name ?: $fallbackDummyData['primary_event_location'],
            'countdown' => $this->resolveCountdownState($activeEvents),
        ];
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    private function mapEventToForm(?Event $event, array $defaults): array
    {
        if (! $event) {
            return $defaults;
        }

        return [
            'is_active' => (bool) $event->is_active,
            'title' => (string) ($event->title ?: $defaults['title']),
            'event_date' => $event->event_date?->format('Y-m-d') ?? '',
            'start_time' => $event->normalizedTimeValue($event->start_time) ?? $defaults['start_time'],
            'end_time' => $event->normalizedTimeValue($event->end_time) ?? '',
            'venue_name' => (string) ($event->venue_name ?? ''),
            'venue_address' => (string) ($event->venue_address ?? ''),
            'maps_embed_url' => (string) ($event->maps_embed_url ?? ''),
        ];
    }
}
