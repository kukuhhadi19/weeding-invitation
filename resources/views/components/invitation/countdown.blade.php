@props([
    'countdown' => null,
])

@php
    $state = is_array($countdown) ? $countdown : [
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
    $status = $state['status'] ?? 'unscheduled';
    $widgetId = 'inv-countdown-' . substr(md5(($state['target_iso'] ?? $status) . uniqid('', true)), 0, 8);
@endphp

@if ($status !== 'unscheduled')
    <section
        id="{{ $widgetId }}"
        data-countdown-status="{{ $status }}"
        @if ($status === 'upcoming' && filled($state['target_iso']))
            data-countdown-target="{{ $state['target_iso'] }}"
        @endif
        class="rounded-2xl p-5 text-center border space-y-3"
        style="background-color: var(--color-secondary); border-color: var(--color-accent);"
    >
        @if ($status === 'finished')
            <p class="text-[11px] font-bold uppercase tracking-[0.2em]" style="color: var(--color-primary);">
                Status Acara
            </p>
            <p class="inv-heading text-xl font-bold" style="color: var(--color-primary);">
                Acara telah selesai
            </p>
            <p class="text-xs text-slate-600">
                Terima kasih atas doa restu dan kehadiran Anda di hari bahagia kami.
            </p>
        @else
            <div class="space-y-1">
                <p class="text-[11px] font-bold uppercase tracking-[0.2em]" style="color: var(--color-primary);" data-countdown-label>
                    {{ $state['label'] }}
                </p>
                @if (filled($state['target_date_label']))
                    <p class="text-xs text-slate-600">{{ $state['target_date_label'] }}</p>
                @endif
            </div>

            <div class="grid grid-cols-4 gap-2 pt-1" data-countdown-grid>
                <div class="rounded-xl bg-white/95 border py-2.5 px-1 shadow-sm" style="border-color: var(--color-accent);">
                    <p class="inv-heading text-xl sm:text-2xl font-bold leading-none" style="color: var(--color-primary);" data-unit="days">
                        {{ str_pad((string) ($state['days'] ?? 0), 2, '0', STR_PAD_LEFT) }}
                    </p>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 mt-1">Hari</p>
                </div>
                <div class="rounded-xl bg-white/95 border py-2.5 px-1 shadow-sm" style="border-color: var(--color-accent);">
                    <p class="inv-heading text-xl sm:text-2xl font-bold leading-none" style="color: var(--color-primary);" data-unit="hours">
                        {{ str_pad((string) ($state['hours'] ?? 0), 2, '0', STR_PAD_LEFT) }}
                    </p>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 mt-1">Jam</p>
                </div>
                <div class="rounded-xl bg-white/95 border py-2.5 px-1 shadow-sm" style="border-color: var(--color-accent);">
                    <p class="inv-heading text-xl sm:text-2xl font-bold leading-none" style="color: var(--color-primary);" data-unit="minutes">
                        {{ str_pad((string) ($state['minutes'] ?? 0), 2, '0', STR_PAD_LEFT) }}
                    </p>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 mt-1">Menit</p>
                </div>
                <div class="rounded-xl bg-white/95 border py-2.5 px-1 shadow-sm" style="border-color: var(--color-accent);">
                    <p class="inv-heading text-xl sm:text-2xl font-bold leading-none" style="color: var(--color-primary);" data-unit="seconds">
                        {{ str_pad((string) ($state['seconds'] ?? 0), 2, '0', STR_PAD_LEFT) }}
                    </p>
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 mt-1">Detik</p>
                </div>
            </div>

            <div class="hidden pt-1" data-countdown-finished>
                <p class="inv-heading text-xl font-bold" style="color: var(--color-primary);">
                    Acara telah selesai
                </p>
            </div>
        @endif
    </section>

    @if ($status === 'upcoming' && filled($state['target_iso']))
        <script>
            (function () {
                const root = document.getElementById(@js($widgetId));
                if (!root) return;

                const targetIso = root.getAttribute('data-countdown-target');
                const targetMs = Date.parse(targetIso);
                if (Number.isNaN(targetMs)) return;

                const daysEl = root.querySelector('[data-unit="days"]');
                const hoursEl = root.querySelector('[data-unit="hours"]');
                const minutesEl = root.querySelector('[data-unit="minutes"]');
                const secondsEl = root.querySelector('[data-unit="seconds"]');
                const gridEl = root.querySelector('[data-countdown-grid]');
                const finishedEl = root.querySelector('[data-countdown-finished]');
                const labelEl = root.querySelector('[data-countdown-label]');

                const pad = (val) => String(Math.max(0, val)).padStart(2, '0');

                const renderTick = () => {
                    const diffSeconds = Math.floor((targetMs - Date.now()) / 1000);
                    if (diffSeconds <= 0) {
                        root.setAttribute('data-countdown-status', 'finished');
                        if (gridEl) gridEl.classList.add('hidden');
                        if (finishedEl) finishedEl.classList.remove('hidden');
                        if (labelEl) labelEl.textContent = 'Status Acara';
                        return false;
                    }

                    const days = Math.floor(diffSeconds / 86400);
                    const hours = Math.floor((diffSeconds % 86400) / 3600);
                    const minutes = Math.floor((diffSeconds % 3600) / 60);
                    const seconds = diffSeconds % 60;

                    if (daysEl) daysEl.textContent = pad(days);
                    if (hoursEl) hoursEl.textContent = pad(hours);
                    if (minutesEl) minutesEl.textContent = pad(minutes);
                    if (secondsEl) secondsEl.textContent = pad(seconds);

                    return true;
                };

                if (renderTick()) {
                    const timerId = window.setInterval(() => {
                        if (!renderTick()) {
                            window.clearInterval(timerId);
                        }
                    }, 1000);
                }
            })();
        </script>
    @endif
@endif
