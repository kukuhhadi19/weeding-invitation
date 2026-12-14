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

Alpine.start();
