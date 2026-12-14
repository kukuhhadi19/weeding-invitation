@props([
    'musicUrl' => null,
])

@if (filled($musicUrl))
    @php
        $playerId = 'inv-music-'.substr(md5((string) $musicUrl), 0, 8);
    @endphp

    <div
        id="{{ $playerId }}"
        data-music-player
        class="fixed bottom-5 right-5 z-50"
    >
        <audio
            data-music-audio
            src="{{ $musicUrl }}"
            autoplay
            muted
            loop
            playsinline
            preload="metadata"
        ></audio>

        <button
            type="button"
            data-music-toggle
            aria-pressed="false"
            aria-label="Putar musik latar"
            class="inline-flex items-center gap-2 px-4 py-2.5 rounded-full text-xs font-bold shadow-xl cursor-pointer transition-transform hover:scale-105 border border-white/25"
            style="background-color: var(--inv-btn-bg); color: var(--inv-btn-text);"
        >
            <svg data-music-icon-muted class="size-4 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5" />
                <line x1="22" x2="16" y1="9" y2="15" />
                <line x1="16" x2="22" y1="9" y2="15" />
            </svg>
            <svg data-music-icon-playing class="size-4 shrink-0 hidden animate-pulse" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5" />
                <path d="M15.54 8.46a5 5 0 0 1 0 7.07" />
                <path d="M19.07 4.93a10 10 0 0 1 0 14.14" />
            </svg>
            <span data-music-label>Putar Musik</span>
        </button>
    </div>

    <script>
        (function () {
            const root = document.getElementById(@js($playerId));
            if (!root) return;

            const audio = root.querySelector('[data-music-audio]');
            const toggleBtn = root.querySelector('[data-music-toggle]');
            const labelEl = root.querySelector('[data-music-label]');
            const iconMuted = root.querySelector('[data-music-icon-muted]');
            const iconPlaying = root.querySelector('[data-music-icon-playing]');

            if (!audio || !toggleBtn) return;

            const syncUi = (playingUnmuted) => {
                toggleBtn.setAttribute('aria-pressed', playingUnmuted ? 'true' : 'false');
                toggleBtn.setAttribute('aria-label', playingUnmuted ? 'Matikan musik latar' : 'Putar musik latar');
                if (labelEl) labelEl.textContent = playingUnmuted ? 'Musik Aktif' : 'Putar Musik';
                if (iconMuted) iconMuted.classList.toggle('hidden', playingUnmuted);
                if (iconPlaying) iconPlaying.classList.toggle('hidden', !playingUnmuted);
            };

            const enableAudio = () => {
                audio.muted = false;
                const playPromise = audio.play();
                if (playPromise && typeof playPromise.catch === 'function') {
                    playPromise.catch(() => {});
                }
                syncUi(true);
            };

            const muteAudio = () => {
                audio.muted = true;
                syncUi(false);
            };

            toggleBtn.addEventListener('click', () => {
                if (audio.muted || audio.paused) {
                    enableAudio();
                } else {
                    muteAudio();
                }
            });

            document.querySelectorAll('[data-open-invitation]').forEach((openBtn) => {
                openBtn.addEventListener('click', () => {
                    if (audio.muted || audio.paused) {
                        enableAudio();
                    }
                    const target = document.getElementById('invitation-content');
                    if (target) {
                        target.scrollIntoView({ behavior: 'smooth' });
                    }
                });
            });

            syncUi(false);
        })();
    </script>
@endif
