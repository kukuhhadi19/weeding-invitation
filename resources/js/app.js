import Alpine from 'alpinejs';

window.Alpine = Alpine;

window.copyToClipboard = async function (text) {
    if (!text) return false;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            return true;
        }
    } catch {
        // fallback below
    }
    const ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    const ok = document.execCommand('copy');
    ta.remove();
    return ok;
};

Alpine.data('invitationCountdown', (targetIso, initialStatus) => ({
    status: initialStatus || 'unscheduled',
    days: '00',
    hours: '00',
    minutes: '00',
    seconds: '00',
    timer: null,
    init() {
        if (this.status !== 'upcoming' || !targetIso) return;
        this.tick();
        this.timer = setInterval(() => this.tick(), 1000);
    },
    destroy() {
        if (this.timer) clearInterval(this.timer);
    },
    tick() {
        const diffMs = Date.parse(targetIso) - Date.now();
        if (Number.isNaN(diffMs) || diffMs <= 0) {
            this.status = 'finished';
            this.days = '00';
            this.hours = '00';
            this.minutes = '00';
            this.seconds = '00';
            if (this.timer) clearInterval(this.timer);
            return;
        }
        const totalSeconds = Math.floor(diffMs / 1000);
        this.days = String(Math.floor(totalSeconds / 86400)).padStart(2, '0');
        this.hours = String(Math.floor((totalSeconds % 86400) / 3600)).padStart(2, '0');
        this.minutes = String(Math.floor((totalSeconds % 3600) / 60)).padStart(2, '0');
        this.seconds = String(totalSeconds % 60).padStart(2, '0');
    },
}));

let ytApiPromise = null;

function ensureYouTubeIframeApi() {
    if (window.YT && typeof window.YT.Player === 'function') {
        return Promise.resolve(window.YT);
    }
    if (ytApiPromise) {
        return ytApiPromise;
    }

    ytApiPromise = new Promise((resolve) => {
        const previousReady = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            if (typeof previousReady === 'function') {
                previousReady();
            }
            resolve(window.YT);
        };

        if (!document.querySelector('script[data-youtube-iframe-api]')) {
            const script = document.createElement('script');
            script.src = 'https://www.youtube.com/iframe_api';
            script.async = true;
            script.dataset.youtubeIframeApi = 'true';
            document.head.appendChild(script);
        }
    });

    return ytApiPromise;
}

Alpine.data('invitationMusic', (musicUrl, youtubeId) => ({
    playing: false,
    muted: true,
    ytPlayer: null,
    ytReady: false,
    pendingPlay: false,
    errorNote: '',
    isYouTube: Boolean(youtubeId),
    mountYouTube() {
        if (!youtubeId || this.ytPlayer || !this.$refs.ytContainer) return;
        if (!window.YT || typeof window.YT.Player !== 'function') return;

        this.ytPlayer = new window.YT.Player(this.$refs.ytContainer, {
            width: '256',
            height: '144',
            videoId: youtubeId,
            playerVars: {
                autoplay: 0,
                controls: 0,
                disablekb: 1,
                fs: 0,
                loop: 1,
                playlist: youtubeId,
                modestbranding: 1,
                playsinline: 1,
                rel: 0,
                origin: window.location.origin,
            },
            events: {
                onReady: () => {
                    this.ytReady = true;
                    if (this.pendingPlay) {
                        this.pendingPlay = false;
                        this.play();
                    }
                },
                onStateChange: (event) => {
                    if (!window.YT || !window.YT.PlayerState) return;
                    if (event.data === window.YT.PlayerState.PLAYING) {
                        this.playing = true;
                        this.errorNote = '';
                    } else if (
                        event.data === window.YT.PlayerState.PAUSED ||
                        event.data === window.YT.PlayerState.ENDED
                    ) {
                        this.playing = false;
                    }
                },
                onError: (event) => {
                    this.playing = false;
                    this.pendingPlay = false;
                    if (event.data === 101 || event.data === 150) {
                        this.errorNote = 'Video YouTube ini menonaktifkan pemutaran embed di luar YouTube.';
                    } else {
                        this.errorNote = 'Audio YouTube gagal dimuat atau video tidak tersedia.';
                    }
                },
            },
        });
    },
    play() {
        if (!musicUrl) return;
        if (this.isYouTube) {
            this.errorNote = '';
            if (!this.ytReady || !this.ytPlayer) {
                this.pendingPlay = true;
                ensureYouTubeIframeApi().then(() => this.mountYouTube());
                return;
            }
            try {
                this.ytPlayer.unMute();
                this.ytPlayer.setVolume(100);
                this.ytPlayer.playVideo();
            } catch {
                this.errorNote = 'Klik Putar Musik untuk memulai audio YouTube.';
            }
            return;
        }

        const audio = this.$refs.audio;
        if (!audio) return;
        audio.muted = false;
        this.muted = false;
        audio
            .play()
            .then(() => {
                this.playing = true;
            })
            .catch(() => {});
    },
    pause() {
        if (this.isYouTube) {
            this.pendingPlay = false;
            if (this.ytReady && this.ytPlayer && typeof this.ytPlayer.pauseVideo === 'function') {
                this.ytPlayer.pauseVideo();
            }
            this.playing = false;
            return;
        }

        const audio = this.$refs.audio;
        if (!audio) return;
        audio.pause();
        this.playing = false;
    },
    toggle() {
        if (this.playing || this.pendingPlay) {
            this.pause();
        } else {
            this.play();
        }
    },
    destroy() {
        if (this.ytPlayer && typeof this.ytPlayer.destroy === 'function') {
            this.ytPlayer.destroy();
            this.ytPlayer = null;
        }
    },
    init() {
        if (!musicUrl) return;
        if (this.isYouTube) {
            ensureYouTubeIframeApi().then(() => this.mountYouTube());
        }

        document.addEventListener('click', (e) => {
            if (e.target && e.target.closest('[data-open-invitation]')) {
                if (!this.playing) {
                    this.play();
                }
            }
        });
    },
}));

Alpine.data('wishesWall', (postUrl, listUrl, initialGuest, initialWishes, initialSummary) => ({
    hydrated: false,
    postUrl,
    listUrl,
    guestName: initialGuest || '',
    attendance: 'hadir',
    message: '',
    website: '',
    wishes: Array.isArray(initialWishes) ? initialWishes : [],
    summary: initialSummary || {
        total: 0,
        hadir: 0,
        tidak_hadir: 0,
        belum_pasti: 0,
        current_page: 1,
        last_page: 1,
        has_more: false,
        next_page: null,
        per_page: 10,
    },
    submitting: false,
    loadingMore: false,
    statusMessage: '',
    errorMessage: '',
    fieldErrors: {},
    pollTimer: null,
    init() {
        this.hydrated = true;
        this.pollTimer = setInterval(() => {
            if (document.visibilityState === 'visible' && !this.submitting && !this.loadingMore) {
                this.refreshLatest();
            }
        }, 30000);
    },
    destroy() {
        if (this.pollTimer) {
            clearInterval(this.pollTimer);
            this.pollTimer = null;
        }
    },
    get messageCount() {
        return [...(this.message || '')].length;
    },
    csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        const input = this.$el?.querySelector('input[name="_token"]');
        return input ? input.value : '';
    },
    mergeSummary(nextSummary) {
        if (nextSummary && typeof nextSummary === 'object') {
            this.summary = nextSummary;
        }
    },
    prependWish(item) {
        if (!item || typeof item.id === 'undefined') return;
        const withoutDup = this.wishes.filter((w) => w.id !== item.id);
        this.wishes = [item, ...withoutDup];
    },
    appendWishes(items) {
        if (!Array.isArray(items) || items.length === 0) return;
        const seen = new Set(this.wishes.map((w) => w.id));
        const fresh = items.filter((item) => item && !seen.has(item.id));
        if (fresh.length > 0) {
            this.wishes = [...this.wishes, ...fresh];
        }
    },
    async submitWish() {
        if (this.submitting) return;
        this.submitting = true;
        this.statusMessage = '';
        this.errorMessage = '';
        this.fieldErrors = {};

        try {
            const res = await fetch(this.postUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                },
                body: JSON.stringify({
                    guest_name: this.guestName,
                    attendance: this.attendance,
                    message: this.message,
                    website: this.website,
                }),
            });

            const data = await res.json().catch(() => ({}));

            if (res.status === 422) {
                this.fieldErrors = data.errors || {};
                const firstErr = Object.values(this.fieldErrors).flat()[0];
                this.errorMessage = firstErr || data.message || 'Mohon periksa kembali isian ucapan Anda.';
                return;
            }

            if (res.status === 429) {
                this.errorMessage = data.message || 'Anda baru saja mengirim ucapan. Silakan tunggu 5 menit lagi.';
                return;
            }

            if (!res.ok) {
                this.errorMessage = data.message || 'Gagal mengirim ucapan. Silakan coba beberapa saat lagi.';
                return;
            }

            if (data.wish) {
                this.prependWish(data.wish);
            }
            if (data.summary) {
                this.mergeSummary(data.summary);
            }
            this.statusMessage = data.message || 'Ucapan dan doa Anda berhasil dikirim!';
            this.message = '';
            this.website = '';
        } catch {
            this.errorMessage = 'Terjadi gangguan jaringan saat mengirim ucapan. Silakan coba lagi.';
        } finally {
            this.submitting = false;
        }
    },
    async loadMore() {
        if (this.loadingMore || !this.summary.has_more || !this.summary.next_page) return;
        this.loadingMore = true;

        try {
            const sep = this.listUrl.includes('?') ? '&' : '?';
            const res = await fetch(`${this.listUrl}${sep}page=${this.summary.next_page}`, {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) return;
            const data = await res.json().catch(() => null);
            if (!data) return;

            this.appendWishes(data.wishes);
            if (data.summary) {
                this.mergeSummary(data.summary);
            }
        } catch {
            // Silent ignore so user can retry
        } finally {
            this.loadingMore = false;
        }
    },
    async refreshLatest() {
        try {
            const sep = this.listUrl.includes('?') ? '&' : '?';
            const res = await fetch(`${this.listUrl}${sep}page=1`, {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) return;
            const data = await res.json().catch(() => null);
            if (!data || !Array.isArray(data.wishes)) return;

            const existingIds = new Set(this.wishes.map((w) => w.id));
            const brandNew = data.wishes.filter((item) => item && !existingIds.has(item.id));
            if (brandNew.length > 0) {
                this.wishes = [...brandNew, ...this.wishes];
            }
            if (data.summary) {
                const loadedCount = this.wishes.length;
                const serverTotal = Number(data.summary.total || 0);
                this.summary = {
                    ...data.summary,
                    current_page: this.summary.current_page,
                    has_more: loadedCount < serverTotal,
                    next_page: loadedCount < serverTotal ? this.summary.next_page || 2 : null,
                };
            }
        } catch {
            // Ignore transient poll errors
        }
    },
}));

Alpine.start();
