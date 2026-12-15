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

Alpine.data('invitationMusic', (musicUrl) => ({
    playing: false,
    muted: true,
    toggle() {
        const audio = this.$refs.audio;
        if (!audio || !musicUrl) return;
        if (audio.paused) {
            audio.muted = false;
            this.muted = false;
            audio
                .play()
                .then(() => {
                    this.playing = true;
                })
                .catch(() => {});
        } else {
            audio.pause();
            this.playing = false;
        }
    },
    init() {
        const audio = this.$refs.audio;
        if (!audio || !musicUrl) return;
        const unlock = () => {
            if (!this.playing) {
                audio.muted = false;
                this.muted = false;
                audio
                    .play()
                    .then(() => {
                        this.playing = true;
                    })
                    .catch(() => {});
            }
            window.removeEventListener('pointerdown', unlock);
        };
        document.addEventListener('click', (e) => {
            if (e.target && e.target.closest('[data-open-invitation]')) {
                unlock();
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
