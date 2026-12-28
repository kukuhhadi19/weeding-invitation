import Alpine from 'alpinejs';
import { createQuestControls } from './quest/controls.js';
import { createQuestEngine } from './quest/engine.js';
import { createQuestPhotobooth } from './quest/photobooth.js';

window.Alpine = Alpine;
Alpine.data('questPhotobooth', createQuestPhotobooth);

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
    notifyState() {
        window.dispatchEvent(
            new CustomEvent('kbq-music-state', {
                detail: {
                    playing: this.playing,
                    pending: this.pendingPlay,
                    error: this.errorNote,
                },
            }),
        );
    },
    destroy() {
        if (this.kbqToggleHandler) {
            window.removeEventListener('kbq-toggle-music', this.kbqToggleHandler);
        }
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

        this.kbqToggleHandler = () => this.toggle();
        window.addEventListener('kbq-toggle-music', this.kbqToggleHandler);

        this.$watch('playing', () => this.notifyState());
        this.$watch('pendingPlay', () => this.notifyState());
        this.$watch('errorNote', () => this.notifyState());
        this.notifyState();

        document.addEventListener('click', (e) => {
            if (e.target && e.target.closest('[data-open-invitation]')) {
                if (!this.playing) {
                    this.play();
                }
            }
        });
    },
}));

Alpine.data('voicePlayer', (url, initialDurationSec = 0) => ({
    url,
    playing: false,
    current: 0,
    duration: Number(initialDurationSec) || 0,
    onMeta(event) {
        const d = Number(event?.target?.duration || 0);
        if (Number.isFinite(d) && d > 0) {
            this.duration = d;
        }
    },
    onTime(event) {
        this.current = Number(event?.target?.currentTime || 0);
    },
    onEnded() {
        this.playing = false;
        this.current = 0;
    },
    toggle() {
        const audio = this.$refs.audio;
        if (!audio) return;
        if (this.playing) audio.pause();
        else audio.play().catch(() => {});
    },
    seek(val) {
        const audio = this.$refs.audio;
        const next = Number(val) || 0;
        if (audio) audio.currentTime = next;
        this.current = next;
    },
    format(sec) {
        const safe = Math.max(0, Math.floor(Number(sec) || 0));
        const m = Math.floor(safe / 60);
        const s = String(safe % 60).padStart(2, '0');
        return `${m}:${s}`;
    },
}));

Alpine.data('wishesWall', (postUrl, listUrl, initialGuest, initialWishes, initialSummary) => ({
    hydrated: false,
    postUrl,
    listUrl,
    guestName: initialGuest || '',
    attendance: 'hadir',
    message: '',
    stickerKey: '',
    stickers: [
        { key: 'sakinah', label: 'Sakinah', url: '/images/stickers/sakinah.svg' },
        { key: 'selamat', label: 'Selamat', url: '/images/stickers/selamat.svg' },
        { key: 'doa', label: 'Doa Baik', url: '/images/stickers/doa.svg' },
        { key: 'cinta', label: 'Langgeng', url: '/images/stickers/cinta.svg' },
        { key: 'sehat', label: 'Berkah', url: '/images/stickers/sehat.svg' },
        { key: 'meriah', label: 'Meriah', url: '/images/stickers/meriah.svg' },
    ],
    mediaSupported:
        typeof window !== 'undefined' &&
        Boolean(navigator.mediaDevices && typeof navigator.mediaDevices.getUserMedia === 'function') &&
        typeof window.MediaRecorder === 'function',
    recording: false,
    recordingSec: 0,
    recordTimer: null,
    mediaRecorder: null,
    mediaStream: null,
    voiceChunks: [],
    voiceBlob: null,
    voicePreviewUrl: '',
    voiceDurationSec: 0,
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
        this.cleanupRecorder();
        this.clearVoiceNote();
    },
    toggleSticker(key) {
        this.stickerKey = this.stickerKey === key ? '' : key;
    },
    formatVoiceTime(sec) {
        const safe = Math.max(0, Math.floor(Number(sec) || 0));
        return `${Math.floor(safe / 60)}:${String(safe % 60).padStart(2, '0')}`;
    },
    cleanupRecorder() {
        if (this.recordTimer) {
            clearInterval(this.recordTimer);
            this.recordTimer = null;
        }
        if (this.mediaStream) {
            for (const track of this.mediaStream.getTracks()) track.stop();
            this.mediaStream = null;
        }
        this.mediaRecorder = null;
        this.recording = false;
    },
    clearVoiceNote() {
        if (this.voicePreviewUrl) {
            URL.revokeObjectURL(this.voicePreviewUrl);
            this.voicePreviewUrl = '';
        }
        this.voiceBlob = null;
        this.voiceChunks = [];
        this.voiceDurationSec = 0;
        this.recordingSec = 0;
    },
    async startRecording() {
        if (!this.mediaSupported || this.recording) return;
        this.errorMessage = '';
        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const preferredMime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'].find(
                (mime) => window.MediaRecorder.isTypeSupported && window.MediaRecorder.isTypeSupported(mime),
            );
            const recorder = preferredMime
                ? new window.MediaRecorder(stream, { mimeType: preferredMime })
                : new window.MediaRecorder(stream);

            this.clearVoiceNote();
            this.mediaStream = stream;
            this.mediaRecorder = recorder;
            this.voiceChunks = [];
            this.recording = true;
            this.recordingSec = 0;

            recorder.ondataavailable = (ev) => {
                if (ev.data && ev.data.size > 0) this.voiceChunks.push(ev.data);
            };
            recorder.onstop = () => {
                const mimeType = recorder.mimeType || preferredMime || 'audio/webm';
                const blob = new Blob(this.voiceChunks, { type: mimeType });
                if (blob.size > 2 * 1024 * 1024) {
                    this.errorMessage = 'Ukuran rekaman melebihi batas 2 MB. Coba rekam lebih singkat.';
                    this.clearVoiceNote();
                } else if (blob.size > 0) {
                    this.voiceBlob = blob;
                    this.voiceDurationSec = Math.max(1, Math.min(60, this.recordingSec));
                    this.voicePreviewUrl = URL.createObjectURL(blob);
                }
                this.cleanupRecorder();
            };

            recorder.start();
            this.recordTimer = setInterval(() => {
                this.recordingSec += 1;
                if (this.recordingSec >= 60) {
                    this.stopRecording();
                }
            }, 1000);
        } catch {
            this.cleanupRecorder();
            this.errorMessage = 'Izin mikrofon ditolak atau tidak tersedia pada perangkat ini.';
        }
    },
    stopRecording() {
        if (this.mediaRecorder && this.mediaRecorder.state !== 'inactive') {
            this.mediaRecorder.stop();
        } else {
            this.cleanupRecorder();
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
            let res;
            if (this.voiceBlob) {
                const fd = new FormData();
                const ext = this.voiceBlob.type.includes('ogg')
                    ? 'ogg'
                    : this.voiceBlob.type.includes('mp4')
                      ? 'm4a'
                      : 'webm';
                fd.append('guest_name', this.guestName);
                fd.append('attendance', this.attendance);
                fd.append('message', this.message);
                fd.append('sticker_key', this.stickerKey);
                fd.append('duration_sec', String(this.voiceDurationSec || 1));
                fd.append('website', this.website);
                fd.append('voice_note', this.voiceBlob, `voice-note.${ext}`);

                res = await fetch(`${this.postUrl}/voice-note`, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken(),
                    },
                    body: fd,
                });
            } else {
                res = await fetch(this.postUrl, {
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
                        sticker_key: this.stickerKey,
                        website: this.website,
                    }),
                });
            }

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
            this.stickerKey = '';
            this.clearVoiceNote();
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

const QUEST_I18N = {
    id: {
        invitationKicker: 'UNDANGAN PERNIKAHAN',
        dear: 'Kepada Yth.',
        coverIntro:
            'Dengan penuh suka cita, kami mengundang Anda menyusuri halaman kampung halaman kami untuk merayakan hari bahagia bersama.',
        chooseAvatar: 'Pilih Karakter',
        avatarPria: 'Pria',
        avatarWanita: 'Wanita',
        enterVillage: '▶ MASUK KAMPUNG',
        simpleMode: 'Mode Sederhana (Gulir Biasa)',
        simpleShort: 'Gulir',
        controlHint: 'Pilih karakter · Ketuk untuk menjelajah',
        backCover: 'Sampul',
        musicLabel: 'Musik',
        musicOn: 'Matikan Musik',
        musicOff: 'Putar Musik',
        welcomeTitle: 'Selamat Datang di Desa!',
        welcomeTip:
            'Ketuk bangunan adat di peta atau dock di bawah untuk membuka detail acara, galeri, ucapan, dan hadiah.',
        close: 'Tutup',
        navCouple: 'MEMPELAI',
        navEvents: 'ACARA',
        navGallery: 'GALERI',
        navWishes: 'UCAPAN & RSVP',
        navGift: 'HADIAH',
        navPhotobooth: 'PHOTOBOOTH',
        dockCouple: 'MEMPELAI',
        dockEvents: 'ACARA',
        dockGallery: 'GALERI',
        dockWishes: 'UCAPAN',
        dockGift: 'HADIAH',
        dockPhotobooth: 'PHOTOBOOTH',
        modalCoupleTitle: 'Pasangan Bahagia',
        modalEventsTitle: 'Kapan & di Mana',
        modalGalleryTitle: 'Album Foto',
        modalWishesTitle: 'Ucapan & RSVP',
        modalGiftTitle: 'Kotak Hadiah',
        brideLabel: 'Mempelai Wanita',
        groomLabel: 'Mempelai Pria',
        daughterOf: 'Putri Dari',
        sonOf: 'Putra Dari',
        loveStoryTitle: 'Kisah Cinta',
        labelDate: 'Tanggal',
        labelTime: 'Waktu',
        labelAddress: 'Alamat',
        openMaps: 'BUKA DI MAPS',
        eventsEmpty: 'Jadwal acara akan segera diumumkan.',
        galleryEmpty: 'Album foto prewedding belum diunggah. Momen terbaik akan tampil di sini.',
        giftEmpty: 'Informasi amplop digital belum ditambahkan. Doa restu Anda adalah hadiah terindah.',
        photoboothSoon: 'Virtual Photobooth aktif pada tautan undangan publik yang sudah diterbitkan.',
        openSimple: 'Buka Undangan Lengkap',
        simpleBanner: 'Mode Sederhana',
        backToMap: 'Peta Desa',
        moveLabel: 'GERAK',
        actionLabel: 'AKSI',
        actionOpenPrefix: 'Buka',
        actionOpenBadge: 'BUKA',
        actionHint: 'Tombol aksi landmark',
        bannerCouple: 'Kenalan dengan mempelai',
        bannerEvents: 'Lihat susunan acara',
        bannerGallery: 'Jelajahi album foto',
        bannerWishes: 'Kirim ucapan & RSVP',
        bannerGift: 'Lihat kotak hadiah',
        bannerPhotobooth: 'Coba Saung Foto',
        shortCouple: 'Mempelai',
        shortEvents: 'Acara',
        shortGallery: 'Galeri',
        shortWishes: 'Ucapan',
        shortGift: 'Hadiah',
        shortPhotobooth: 'Foto',
        greetingFrom: 'DARI',
        greetingDefaultLine: 'Dengarkan salam hangat dari kami berdua...',
        greetingPlay: 'Putar sambutan',
        greetingPause: 'Jeda sambutan',
        greetingSkip: 'Lewati sambutan',
        sapaBtn: 'Sapa',
        sapaTitle: 'Sapa Tamu',
        sapaQuickReactions: 'REAKSI CEPAT',
        sapaNamePlaceholder: 'Nama Anda...',
        sapaMsgPlaceholder: 'Kirim sapaan singkat...',
        sapaCancel: 'BATAL',
        sapaSend: 'KIRIM',
    },
    en: {
        invitationKicker: 'WEDDING INVITATION',
        dear: 'Dear',
        coverIntro:
            'With joyful hearts, we invite you to stroll through our humble village courtyard and celebrate our wedding day together.',
        chooseAvatar: 'Choose Avatar',
        avatarPria: 'Groom',
        avatarWanita: 'Bride',
        enterVillage: '▶ ENTER VILLAGE',
        simpleMode: 'Simple Mode (Classic Scroll)',
        simpleShort: 'Scroll',
        controlHint: 'Pick an avatar · Tap to explore',
        backCover: 'Cover',
        musicLabel: 'Music',
        musicOn: 'Pause Music',
        musicOff: 'Play Music',
        welcomeTitle: 'Welcome to the Village!',
        welcomeTip: 'Tap any village landmark or use the bottom dock to open details, gallery, wishes, and gifts.',
        close: 'Close',
        navCouple: 'COUPLE',
        navEvents: 'EVENTS',
        navGallery: 'GALLERY',
        navWishes: 'WISHES & RSVP',
        navGift: 'GIFTS',
        navPhotobooth: 'PHOTOBOOTH',
        dockCouple: 'COUPLE',
        dockEvents: 'EVENTS',
        dockGallery: 'GALLERY',
        dockWishes: 'WISHES',
        dockGift: 'GIFTS',
        dockPhotobooth: 'PHOTOBOOTH',
        modalCoupleTitle: 'Happy Couple',
        modalEventsTitle: 'When & Where',
        modalGalleryTitle: 'Photo Album',
        modalWishesTitle: 'Wishes & RSVP',
        modalGiftTitle: 'Gift Box',
        brideLabel: 'The Bride',
        groomLabel: 'The Groom',
        daughterOf: 'Daughter Of',
        sonOf: 'Son Of',
        loveStoryTitle: 'Our Love Story',
        labelDate: 'Date',
        labelTime: 'Time',
        labelAddress: 'Address',
        openMaps: 'OPEN IN MAPS',
        eventsEmpty: 'Event schedule will be announced soon.',
        galleryEmpty: 'No prewedding photos uploaded yet. Our favorite moments will appear here.',
        giftEmpty: 'No digital gift accounts added yet. Your warm prayers are the greatest gift.',
        photoboothSoon: 'Virtual Photobooth is available on published public invitation links.',
        openSimple: 'Read Full Invitation',
        simpleBanner: 'Simple Mode',
        backToMap: 'Village Map',
        moveLabel: 'MOVE',
        actionLabel: 'ACT',
        actionOpenPrefix: 'Open',
        actionOpenBadge: 'OPEN',
        actionHint: 'Interact with nearby landmark',
        bannerCouple: 'Meet the couple',
        bannerEvents: 'View event schedule',
        bannerGallery: 'Browse photo album',
        bannerWishes: 'Send wishes & RSVP',
        bannerGift: 'Open gift box',
        bannerPhotobooth: 'Try Photo Booth',
        shortCouple: 'Couple',
        shortEvents: 'Events',
        shortGallery: 'Gallery',
        shortWishes: 'Wishes',
        shortGift: 'Gifts',
        shortPhotobooth: 'Photo',
        greetingFrom: 'FROM',
        greetingDefaultLine: 'Listen to a warm greeting from both of us...',
        greetingPlay: 'Play greeting',
        greetingPause: 'Pause greeting',
        greetingSkip: 'Skip greeting',
        sapaBtn: 'Greet',
        sapaTitle: 'Greet Guests',
        sapaQuickReactions: 'QUICK REACTIONS',
        sapaNamePlaceholder: 'Your name...',
        sapaMsgPlaceholder: 'Send a quick hello...',
        sapaCancel: 'CANCEL',
        sapaSend: 'SEND',
    },
};

Alpine.data('kampungBahagiaQuest', (initialLocale = 'id', options = {}) => ({
    stage: 'cover',
    avatar: 'pria',
    locale: initialLocale === 'en' ? 'en' : 'id',
    activeModal: null,
    visitedCouple: false,
    toastOpen: false,
    toastTimer: null,
    musicPlaying: false,
    musicPending: false,
    musicError: '',
    musicStateHandler: null,
    keyHandler: null,
    lastFocusedEl: null,
    useCanvas: true,
    canvasReady: false,
    reducedMotion: false,
    questEngine: null,
    questControls: null,
    nearbyLandmark: null,
    joyKnobX: 0,
    joyKnobY: 0,
    hasGreetingAudio: Boolean(options && options.hasGreetingAudio),
    greetingScript: Array.isArray(options && options.greetingScript) ? options.greetingScript : [],
    greetingPlaying: false,
    greetingCurrentMs: 0,
    greetingDurationMs: 0,
    sapaUrl: options && options.sapaUrl ? String(options.sapaUrl) : '',
    sapaOpen: false,
    sapaName: options && options.sapaGuest ? String(options.sapaGuest) : '',
    sapaEmote: '',
    sapaMessage: '',
    sapaWebsite: '',
    sapaSending: false,
    sapaError: '',
    sapaStatus: '',
    sapaList: [],
    sapaLastId: 0,
    sapaPollTimer: null,
    sapaToast: null,
    sapaToastTimer: null,
    sapaEmotes: [
        { key: 'wave', icon: '👋' },
        { key: 'confetti', icon: '🎉' },
        { key: 'heart', icon: '❤️' },
        { key: 'smile', icon: '😊' },
        { key: 'clap', icon: '👏' },
        { key: 'party', icon: '🥳' },
    ],
    get sapaMessageCount() {
        return [...(this.sapaMessage || '')].length;
    },
    init() {
        try {
            const savedAvatar = window.sessionStorage.getItem('quest_avatar');
            if (savedAvatar === 'pria' || savedAvatar === 'wanita') {
                this.avatar = savedAvatar;
            }
            const savedLocale = window.sessionStorage.getItem('quest_locale');
            if (savedLocale === 'id' || savedLocale === 'en') {
                this.locale = savedLocale;
            }
        } catch {
            // ignore storage errors in private browsing contexts
        }

        this.musicStateHandler = (event) => {
            const detail = event && event.detail ? event.detail : {};
            this.musicPlaying = Boolean(detail.playing);
            this.musicPending = Boolean(detail.pending);
            this.musicError = detail.error || '';
        };
        window.addEventListener('kbq-music-state', this.musicStateHandler);

        const prefersReduced =
            typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.reducedMotion = prefersReduced;
        // Keep playable canvas, joystick, and WASD active even when OS reduced-motion is enabled;
        // reducedMotion only tones down decorative ambient motion and camera easing.
        this.useCanvas = true;

        this.keyHandler = (event) => {
            if (event.key === 'Escape' && this.sapaOpen) {
                event.preventDefault();
                this.closeSapa();
                return;
            }
            if (!this.activeModal || this.stage !== 'world') return;
            if (event.key === 'Escape') {
                event.preventDefault();
                this.closeModal();
                return;
            }
            if (event.key === 'Tab') {
                this.trapModalFocus(event);
            }
        };
        window.addEventListener('keydown', this.keyHandler);
    },
    destroy() {
        this.pauseGreeting();
        this.stopSapaPolling();
        if (this.sapaToastTimer) clearTimeout(this.sapaToastTimer);
        if (this.toastTimer) clearTimeout(this.toastTimer);
        if (this.musicStateHandler) window.removeEventListener('kbq-music-state', this.musicStateHandler);
        if (this.keyHandler) window.removeEventListener('keydown', this.keyHandler);
        if (this.questControls) {
            this.questControls.destroy();
            this.questControls = null;
        }
        if (this.questEngine) {
            this.questEngine.destroy();
            this.questEngine = null;
        }
    },
    async ensureQuestEngine() {
        if (!this.useCanvas || this.questEngine) {
            if (this.questEngine) {
                this.questEngine.setAvatar(this.avatar);
                this.questEngine.setPaused(Boolean(this.activeModal));
                this.questEngine.resize();
                if (this.questControls) {
                    this.$nextTick(() => this.questControls.bindJoystick(this.$refs?.questJoystick));
                }
            }
            return;
        }
        const canvas = this.$refs ? this.$refs.questCanvas : null;
        if (!canvas) {
            this.useCanvas = false;
            return;
        }
        try {
            const engine = await createQuestEngine(canvas, {
                avatar: this.avatar,
                paused: Boolean(this.activeModal),
                reducedMotion: this.reducedMotion,
                onCameraChange: ({ x, y, scale, worldWidth, worldHeight }) => {
                    const layer = this.$refs ? this.$refs.landmarkLayer : null;
                    if (!layer) return;
                    layer.style.width = `${worldWidth * scale}px`;
                    layer.style.height = `${worldHeight * scale}px`;
                    layer.style.transform = `translate3d(${-Math.round(x * scale)}px, ${-Math.round(y * scale)}px, 0)`;
                },
                onNearestLandmarkChange: (lm) => {
                    this.nearbyLandmark = lm || null;
                },
            });
            if (this.stage !== 'world') {
                engine.setPaused(true);
            }
            this.questEngine = engine;
            this.canvasReady = true;
            this.nearbyLandmark = engine.getNearestLandmark() || null;

            if (!this.questControls) {
                this.questControls = createQuestControls({
                    canMove: () => this.stage === 'world' && !this.activeModal && !this.sapaOpen && this.canvasReady,
                    onMove: (vx, vy) => {
                        if (this.questEngine) {
                            this.questEngine.setVelocity(vx, vy);
                        }
                    },
                    onAction: () => this.triggerAction(),
                    onKnobChange: (x, y) => {
                        this.joyKnobX = x;
                        this.joyKnobY = y;
                    },
                });
            }
            this.$nextTick(() => {
                if (this.questControls) {
                    this.questControls.bindJoystick(this.$refs?.questJoystick);
                }
            });
        } catch {
            // Automatic fallback to Q1 clickable DOM village map
            this.useCanvas = false;
            this.canvasReady = false;
        }
    },
    triggerAction() {
        if (this.stage !== 'world' || this.activeModal || !this.questEngine) return false;
        const lm = this.nearbyLandmark || this.questEngine.getNearestLandmark();
        if (!lm) return false;
        this.openLandmark(lm.id);
        return true;
    },
    actionPromptLabel() {
        if (!this.nearbyLandmark) return '';
        return `${this.t('actionOpenPrefix')} ${this.t(this.nearbyLandmark.labelKey)}`;
    },
    actionBannerText() {
        if (!this.nearbyLandmark) return '';
        const map = {
            couple: 'bannerCouple',
            events: 'bannerEvents',
            gallery: 'bannerGallery',
            wishes: 'bannerWishes',
            gift: 'bannerGift',
            photobooth: 'bannerPhotobooth',
        };
        return this.t(map[this.nearbyLandmark.id] || 'bannerCouple');
    },
    actionBannerShortLabel() {
        if (!this.nearbyLandmark) return '';
        const map = {
            couple: 'shortCouple',
            events: 'shortEvents',
            gallery: 'shortGallery',
            wishes: 'shortWishes',
            gift: 'shortGift',
            photobooth: 'shortPhotobooth',
        };
        return this.t(map[this.nearbyLandmark.id] || 'shortCouple');
    },
    actionBannerIcon() {
        if (!this.nearbyLandmark) return '/images/templates/kampung-bahagia-quest/icons/mempelai.svg';
        const iconMap = {
            couple: 'mempelai.svg',
            events: 'acara.svg',
            gallery: 'galeri.svg',
            wishes: 'ucapan.svg',
            gift: 'hadiah.svg',
            photobooth: 'photobooth.svg',
        };
        return `/images/templates/kampung-bahagia-quest/icons/${iconMap[this.nearbyLandmark.id] || 'mempelai.svg'}`;
    },
    activeModalEl() {
        if (!this.activeModal) return null;
        return this.$el.querySelector(`[data-quest-modal="${this.activeModal}"]`);
    },
    focusableInside(container) {
        if (!container) return [];
        return Array.from(
            container.querySelectorAll(
                'a[href], button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])',
            ),
        ).filter((el) => el.offsetParent !== null);
    },
    trapModalFocus(event) {
        const dialog = this.activeModalEl();
        const items = this.focusableInside(dialog);
        if (items.length === 0) return;
        const first = items[0];
        const last = items[items.length - 1];
        if (event.shiftKey && (document.activeElement === first || !dialog.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !dialog.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    },
    t(key) {
        const dict = QUEST_I18N[this.locale] || QUEST_I18N.id;
        return dict[key] || QUEST_I18N.id[key] || key;
    },
    selectAvatar(kind) {
        if (kind !== 'pria' && kind !== 'wanita') return;
        this.avatar = kind;
        if (this.questEngine) {
            this.questEngine.setAvatar(kind);
        }
        try {
            window.sessionStorage.setItem('quest_avatar', kind);
        } catch {
            // ignore storage errors
        }
    },
    setLocale(next) {
        if (next !== 'id' && next !== 'en') return;
        this.locale = next;
        try {
            window.sessionStorage.setItem('quest_locale', next);
        } catch {
            // ignore storage errors
        }
    },
    toggleMusic() {
        window.dispatchEvent(new CustomEvent('kbq-toggle-music'));
    },
    enterWorld() {
        if (this.hasGreetingAudio && this.$refs?.greetingAudio) {
            this.stage = 'greeting';
            this.activeModal = null;
            this.greetingCurrentMs = 0;
            this.$nextTick(() => {
                const audio = this.$refs?.greetingAudio;
                if (audio && typeof audio.play === 'function') {
                    audio.currentTime = 0;
                    audio.play().catch(() => {
                        this.greetingPlaying = false;
                    });
                }
            });
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return;
        }
        this.showVillageWorld();
    },
    showVillageWorld() {
        this.stage = 'world';
        this.activeModal = null;
        this.toastOpen = true;
        if (this.toastTimer) clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(() => {
            this.toastOpen = false;
        }, 7000);
        this.startSapaPolling();
        window.scrollTo({ top: 0, behavior: 'smooth' });
        this.$nextTick(() => this.ensureQuestEngine());
    },
    startSapaPolling() {
        if (!this.sapaUrl || this.sapaPollTimer) return;
        this.pollSapa(false);
        this.sapaPollTimer = setInterval(() => {
            if (this.stage === 'world' && document.visibilityState === 'visible' && !this.sapaSending) {
                this.pollSapa(true);
            }
        }, 9000);
    },
    stopSapaPolling() {
        if (this.sapaPollTimer) {
            clearInterval(this.sapaPollTimer);
            this.sapaPollTimer = null;
        }
    },
    toggleSapa() {
        if (this.sapaOpen) {
            this.closeSapa();
        } else {
            this.sapaOpen = true;
            this.sapaError = '';
            this.sapaStatus = '';
            this.dismissToast();
            if (this.questControls) this.questControls.reset();
            this.pollSapa(false);
        }
    },
    closeSapa() {
        this.sapaOpen = false;
        this.sapaError = '';
    },
    toggleSapaEmote(key) {
        this.sapaEmote = this.sapaEmote === key ? '' : key;
    },
    showSapaToast(item) {
        if (!item) return;
        this.sapaToast = item;
        if (this.sapaToastTimer) clearTimeout(this.sapaToastTimer);
        this.sapaToastTimer = setTimeout(() => {
            this.sapaToast = null;
        }, 5000);
    },
    csrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta && meta.content ? meta.content : '';
    },
    async pollSapa(notifyNew) {
        if (!this.sapaUrl) return;
        try {
            const sep = this.sapaUrl.includes('?') ? '&' : '?';
            const res = await fetch(`${this.sapaUrl}${sep}after_id=${this.sapaLastId}`, {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) return;
            const data = await res.json().catch(() => null);
            if (!data || !Array.isArray(data.greetings)) return;
            const seen = new Set(this.sapaList.map((g) => g.id));
            const fresh = data.greetings.filter((g) => g && !seen.has(g.id));
            if (fresh.length > 0) {
                this.sapaList = [...this.sapaList, ...fresh].slice(-30);
                if (notifyNew) {
                    this.showSapaToast(fresh[fresh.length - 1]);
                }
            }
            if (typeof data.last_id === 'number' && data.last_id > this.sapaLastId) {
                this.sapaLastId = data.last_id;
            }
        } catch {
            // silent ignore for transient polling hiccups
        }
    },
    async sendSapa() {
        if (!this.sapaUrl || this.sapaSending) return;
        this.sapaError = '';
        this.sapaStatus = '';
        this.sapaSending = true;
        try {
            const res = await fetch(this.sapaUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                },
                body: JSON.stringify({
                    guest_name: this.sapaName,
                    emote: this.sapaEmote,
                    message: this.sapaMessage,
                    website: this.sapaWebsite,
                }),
            });
            const data = await res.json().catch(() => ({}));
            if (res.status === 422) {
                const firstErr = Object.values(data.errors || {}).flat()[0];
                this.sapaError = firstErr || data.message || 'Periksa kembali sapaan Anda.';
                return;
            }
            if (res.status === 429) {
                this.sapaError = data.message || 'Tunggu beberapa detik sebelum mengirim sapaan lagi.';
                return;
            }
            if (!res.ok) {
                this.sapaError = data.message || 'Gagal mengirim sapaan.';
                return;
            }
            if (data.greeting) {
                const exists = this.sapaList.some((g) => g.id === data.greeting.id);
                if (!exists) {
                    this.sapaList = [...this.sapaList, data.greeting].slice(-30);
                }
                if (data.greeting.id > this.sapaLastId) {
                    this.sapaLastId = data.greeting.id;
                }
                this.showSapaToast(data.greeting);
            }
            this.sapaMessage = '';
            this.sapaEmote = '';
            this.sapaWebsite = '';
            this.sapaStatus = data.message || 'Sapaan terkirim!';
            setTimeout(() => {
                this.sapaStatus = '';
            }, 2500);
        } catch {
            this.sapaError = 'Gangguan jaringan saat mengirim sapaan.';
        } finally {
            this.sapaSending = false;
        }
    },
    pauseGreeting() {
        const audio = this.$refs?.greetingAudio;
        if (audio && typeof audio.pause === 'function') {
            audio.pause();
        }
        this.greetingPlaying = false;
    },
    toggleGreeting() {
        const audio = this.$refs?.greetingAudio;
        if (!audio) return;
        if (this.greetingPlaying) {
            audio.pause();
        } else {
            audio.play().catch(() => {});
        }
    },
    skipGreeting() {
        this.pauseGreeting();
        this.showVillageWorld();
        if (!this.musicPlaying && !this.musicPending) {
            this.toggleMusic();
        }
    },
    onGreetingLoaded(event) {
        const dur = Number(event?.target?.duration || 0);
        this.greetingDurationMs = Number.isFinite(dur) && dur > 0 ? Math.round(dur * 1000) : 0;
    },
    onGreetingTimeUpdate(event) {
        const cur = Number(event?.target?.currentTime || 0);
        this.greetingCurrentMs = Number.isFinite(cur) && cur >= 0 ? Math.round(cur * 1000) : 0;
        if (!this.greetingDurationMs) {
            this.onGreetingLoaded(event);
        }
    },
    onGreetingEnded() {
        this.greetingPlaying = false;
        this.skipGreeting();
    },
    activeGreetingIndex() {
        for (let i = 0; i < this.greetingScript.length; i += 1) {
            const line = this.greetingScript[i];
            if (this.greetingCurrentMs >= Number(line.start_ms) && this.greetingCurrentMs <= Number(line.end_ms)) {
                return i;
            }
        }
        let fallbackIdx = -1;
        for (let i = 0; i < this.greetingScript.length; i += 1) {
            if (this.greetingCurrentMs >= Number(this.greetingScript[i].start_ms)) {
                fallbackIdx = i;
            }
        }
        return fallbackIdx;
    },
    activeGreetingText() {
        const idx = this.activeGreetingIndex();
        return idx >= 0 && this.greetingScript[idx] ? this.greetingScript[idx].text : '';
    },
    nextGreetingText() {
        const idx = this.activeGreetingIndex();
        const nextIdx = idx >= 0 ? idx + 1 : 1;
        return this.greetingScript[nextIdx] ? this.greetingScript[nextIdx].text : '';
    },
    greetingProgressPercent() {
        if (!this.greetingDurationMs || this.greetingDurationMs <= 0) return 0;
        return Math.min(100, Math.round((this.greetingCurrentMs / this.greetingDurationMs) * 100));
    },
    formatSeconds(sec) {
        const safe = Math.max(0, Math.floor(Number(sec) || 0));
        const mins = Math.floor(safe / 60);
        const rem = String(safe % 60).padStart(2, '0');
        return `${mins}:${rem}`;
    },
    dismissToast() {
        this.toastOpen = false;
        if (this.toastTimer) {
            clearTimeout(this.toastTimer);
            this.toastTimer = null;
        }
    },
    openLandmark(key) {
        if (!key) return;
        this.closeSapa();
        if (!this.activeModal && document.activeElement instanceof HTMLElement) {
            this.lastFocusedEl = document.activeElement;
        }
        if (key === 'couple') {
            this.visitedCouple = true;
        }
        this.activeModal = key;
        if (this.questControls) {
            this.questControls.reset();
        }
        if (this.questEngine) {
            this.questEngine.setPaused(true);
        }
        this.$nextTick(() => {
            const dialog = this.activeModalEl();
            const closeBtn = dialog ? dialog.querySelector('[data-quest-modal-close]') : null;
            if (closeBtn instanceof HTMLElement) {
                closeBtn.focus();
            }
        });
    },
    closeModal() {
        if (!this.activeModal) return;
        this.activeModal = null;
        if (this.questEngine && this.stage === 'world') {
            this.questEngine.setPaused(false);
        }
        const restore = this.lastFocusedEl;
        this.lastFocusedEl = null;
        if (restore instanceof HTMLElement) {
            this.$nextTick(() => {
                if (restore.isConnected) restore.focus();
            });
        }
    },
    modalTitle() {
        const map = {
            couple: 'navCouple',
            events: 'navEvents',
            gallery: 'navGallery',
            wishes: 'navWishes',
            gift: 'navGift',
            photobooth: 'navPhotobooth',
        };
        return this.t(map[this.activeModal] || 'navCouple');
    },
    openSimpleMode() {
        this.pauseGreeting();
        this.stopSapaPolling();
        this.closeSapa();
        this.stage = 'simple';
        this.activeModal = null;
        if (this.questControls) {
            this.questControls.reset();
        }
        if (this.questEngine) {
            this.questEngine.setPaused(true);
        }
        this.dismissToast();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    },
    backToWorld() {
        this.stage = 'world';
        this.activeModal = null;
        window.scrollTo({ top: 0, behavior: 'smooth' });
        this.$nextTick(() => this.ensureQuestEngine());
    },
    backToCover() {
        this.pauseGreeting();
        this.stopSapaPolling();
        this.closeSapa();
        this.stage = 'cover';
        this.activeModal = null;
        if (this.questControls) {
            this.questControls.reset();
        }
        if (this.questEngine) {
            this.questEngine.setPaused(true);
        }
        this.dismissToast();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    },
    avatarSrc() {
        return this.avatar === 'wanita'
            ? '/images/templates/kampung-bahagia-quest/avatar-wanita.png'
            : '/images/templates/kampung-bahagia-quest/avatar-pria.png';
    },
}));

Alpine.start();
