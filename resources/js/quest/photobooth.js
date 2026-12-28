const LAYOUT_DEFS = [
    {
        id: 'strip',
        title: 'Strip 3 Foto',
        badge: 'Paling populer',
        subtitle: 'Klasik memanjang untuk kenangan bertiga pose.',
        count: 3,
        width: 600,
        height: 1800,
        ratioLabel: '1:3',
    },
    {
        id: 'grid',
        title: 'Kolase 2×2',
        badge: '4 Pose',
        subtitle: 'Empat kotak serasi pas untuk dibagikan di cerita.',
        count: 4,
        width: 1200,
        height: 1500,
        ratioLabel: '4:5',
    },
    {
        id: 'portrait',
        title: 'Potret Tunggal',
        badge: '1 Foto',
        subtitle: 'Satu bidikan besar penuh fokus di bingkai undangan.',
        count: 1,
        width: 1080,
        height: 1440,
        ratioLabel: '3:4',
    },
    {
        id: 'duet',
        title: 'Duet Tengah',
        badge: '2 Foto',
        subtitle: 'Dua foto vertikal dengan pita nama pasangan di tengah.',
        count: 2,
        width: 1080,
        height: 1440,
        ratioLabel: '3:4',
    },
];

const FRAME_DEFS = [
    {
        id: 'ivory-floral',
        label: 'Melati Gading',
        desc: 'Krem hangat & sudut botani',
        previewBg: '#FBF7E9',
        previewBorder: '#D4A574',
        svgUrl: '/images/templates/kampung-bahagia-quest/frames/ivory-floral.svg',
    },
    {
        id: 'nusantara-gold',
        label: 'Emas Nusantara',
        desc: 'Bingkai ganda emas klasik',
        previewBg: '#FAF3E0',
        previewBorder: '#C99F4E',
        svgUrl: '/images/templates/kampung-bahagia-quest/frames/nusantara-gold.svg',
    },
    {
        id: 'minimal-clean',
        label: 'Minimalis Bersih',
        desc: 'Putih modern rapi & lega',
        previewBg: '#FFFFFF',
        previewBorder: '#CBD5E1',
        svgUrl: '/images/templates/kampung-bahagia-quest/frames/minimal-clean.svg',
    },
];

const FILTER_DEFS = [
    { id: 'normal', label: 'Normal', canvasFilter: 'none' },
    {
        id: 'warm',
        label: 'Hangat',
        canvasFilter: 'sepia(0.24) saturate(1.16) contrast(1.03) brightness(1.02)',
    },
    {
        id: 'mono',
        label: 'Monokrom',
        canvasFilter: 'grayscale(1) contrast(1.06) brightness(1.02)',
    },
];

const STICKER_DEFS = [
    { key: 'sakinah', label: 'Sakinah', url: '/images/stickers/sakinah.svg' },
    { key: 'selamat', label: 'Selamat', url: '/images/stickers/selamat.svg' },
    { key: 'doa', label: 'Doa Baik', url: '/images/stickers/doa.svg' },
    { key: 'cinta', label: 'Langgeng', url: '/images/stickers/cinta.svg' },
    { key: 'sehat', label: 'Berkah', url: '/images/stickers/sehat.svg' },
    { key: 'meriah', label: 'Meriah', url: '/images/stickers/meriah.svg' },
];

function loadImage(src) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = (err) => reject(err);
        img.src = src;
    });
}

function drawRoundedRect(ctx, x, y, w, h, r) {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.arcTo(x + w, y, x + w, y + h, radius);
    ctx.arcTo(x + w, y + h, x, y + h, radius);
    ctx.arcTo(x, y + h, x, y, radius);
    ctx.arcTo(x, y, x + w, y, radius);
    ctx.closePath();
}

function drawCoverImage(ctx, img, x, y, w, h, r, focusY = 0.36) {
    ctx.save();
    drawRoundedRect(ctx, x, y, w, h, r);
    ctx.clip();

    const srcW = img.naturalWidth || img.width;
    const srcH = img.naturalHeight || img.height;
    const targetRatio = w / h;
    const srcRatio = srcW / srcH;

    let sx = 0;
    let sy = 0;
    let sw = srcW;
    let sh = srcH;

    if (srcRatio > targetRatio) {
        sw = srcH * targetRatio;
        sx = (srcW - sw) / 2;
    } else {
        sh = srcW / targetRatio;
        sy = Math.max(0, Math.min(srcH - sh, (srcH - sh) * focusY));
    }

    ctx.drawImage(img, sx, sy, sw, sh, x, y, w, h);
    ctx.restore();
}

function drawCornerFloralMotif(ctx, x, y, flipX, flipY) {
    ctx.save();
    ctx.translate(x, y);
    ctx.scale(flipX ? -1 : 1, flipY ? -1 : 1);

    // Sage leaves
    ctx.fillStyle = 'rgba(132, 169, 140, 0.72)';
    ctx.beginPath();
    ctx.moveTo(8, 72);
    ctx.quadraticCurveTo(18, 22, 72, 10);
    ctx.quadraticCurveTo(38, 36, 8, 72);
    ctx.fill();

    ctx.fillStyle = 'rgba(156, 185, 161, 0.65)';
    ctx.beginPath();
    ctx.moveTo(22, 42);
    ctx.quadraticCurveTo(56, 36, 62, 18);
    ctx.quadraticCurveTo(36, 18, 22, 42);
    ctx.fill();

    // Soft blush/jasmine blossom
    ctx.fillStyle = 'rgba(224, 163, 178, 0.85)';
    for (let i = 0; i < 5; i += 1) {
        const angle = (i * Math.PI * 2) / 5;
        ctx.beginPath();
        ctx.arc(28 + Math.cos(angle) * 9, 28 + Math.sin(angle) * 9, 7.5, 0, Math.PI * 2);
        ctx.fill();
    }
    ctx.fillStyle = '#FBF7E9';
    ctx.beginPath();
    ctx.arc(28, 28, 5, 0, Math.PI * 2);
    ctx.fill();
    ctx.fillStyle = '#E1C27A';
    ctx.beginPath();
    ctx.arc(28, 28, 2.5, 0, Math.PI * 2);
    ctx.fill();

    ctx.restore();
}

function drawFrameDecoration(ctx, w, h, frameStyle) {
    if (frameStyle === 'ivory-floral') {
        ctx.strokeStyle = 'rgba(212, 165, 116, 0.72)';
        ctx.lineWidth = Math.max(3, Math.round(w * 0.004));
        drawRoundedRect(ctx, 22, 22, w - 44, h - 44, 24);
        ctx.stroke();

        ctx.strokeStyle = 'rgba(132, 169, 140, 0.35)';
        ctx.lineWidth = 2;
        drawRoundedRect(ctx, 34, 34, w - 68, h - 68, 18);
        ctx.stroke();

        drawCornerFloralMotif(ctx, 16, 16, false, false);
        drawCornerFloralMotif(ctx, w - 16, h - 16, true, true);
    } else if (frameStyle === 'nusantara-gold') {
        ctx.strokeStyle = '#C99F4E';
        ctx.lineWidth = Math.max(5, Math.round(w * 0.007));
        drawRoundedRect(ctx, 20, 20, w - 40, h - 40, 12);
        ctx.stroke();

        ctx.strokeStyle = 'rgba(141, 106, 49, 0.65)';
        ctx.lineWidth = 2;
        drawRoundedRect(ctx, 34, 34, w - 68, h - 68, 8);
        ctx.stroke();

        const tri = Math.round(Math.min(w, h) * 0.055);
        ctx.fillStyle = 'rgba(201, 159, 78, 0.85)';
        const corners = [
            [
                [34, 34],
                [34 + tri, 34],
                [34, 34 + tri],
            ],
            [
                [w - 34, 34],
                [w - 34 - tri, 34],
                [w - 34, 34 + tri],
            ],
            [
                [34, h - 34],
                [34 + tri, h - 34],
                [34, h - 34 - tri],
            ],
            [
                [w - 34, h - 34],
                [w - 34 - tri, h - 34],
                [w - 34, h - 34 - tri],
            ],
        ];
        for (const pts of corners) {
            ctx.beginPath();
            ctx.moveTo(pts[0][0], pts[0][1]);
            ctx.lineTo(pts[1][0], pts[1][1]);
            ctx.lineTo(pts[2][0], pts[2][1]);
            ctx.closePath();
            ctx.fill();
        }
    } else {
        ctx.strokeStyle = '#CBD5E1';
        ctx.lineWidth = 3;
        drawRoundedRect(ctx, 24, 24, w - 48, h - 48, 16);
        ctx.stroke();
    }
}

function fileToCompressedDataUrl(file, maxDim = 1400) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onerror = () => reject(new Error('Gagal membaca file gambar.'));
        reader.onload = async () => {
            try {
                const rawUrl = String(reader.result || '');
                const img = await loadImage(rawUrl);
                const srcW = img.naturalWidth || img.width;
                const srcH = img.naturalHeight || img.height;
                const scale = Math.min(1, maxDim / Math.max(srcW, srcH));
                const dstW = Math.max(1, Math.round(srcW * scale));
                const dstH = Math.max(1, Math.round(srcH * scale));
                const off = document.createElement('canvas');
                off.width = dstW;
                off.height = dstH;
                const ctx = off.getContext('2d');
                ctx.drawImage(img, 0, 0, dstW, dstH);
                resolve(off.toDataURL('image/jpeg', 0.9));
            } catch (err) {
                reject(err);
            }
        };
        reader.readAsDataURL(file);
    });
}

function drawCenteredText(ctx, text, x, y, maxWidth, font, color) {
    ctx.save();
    ctx.font = font;
    ctx.fillStyle = color;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(text, x, y, maxWidth);
    ctx.restore();
}

export function createQuestPhotobooth(config = {}) {
    return {
        slug: config.slug || 'undangan',
        coupleLabel: config.coupleLabel || 'Pasangan Bahagia',
        dateLabel: config.dateLabel || '',
        eventLabel: config.eventLabel || 'Resepsi Pernikahan',
        venueLabel: config.venueLabel || '',
        heroUrl: config.heroUrl || '/images/templates/kampung-bahagia-quest/photobooth-hero.jpg',

        layouts: LAYOUT_DEFS,
        frames: FRAME_DEFS,
        filters: FILTER_DEFS,
        stickers: STICKER_DEFS,

        step: 1,
        layout: 'strip',
        step2Mode: 'primer',
        slots: [null, null, null],
        activeSlotIndex: 0,

        facingMode: 'user',
        stream: null,
        cameraReady: false,
        cameraBusy: false,
        countdown: 0,
        countdownTimer: null,
        flash: false,
        cameraError: '',

        frameStyle: 'ivory-floral',
        filterMode: 'normal',
        stickerKey: '',
        caption: '',
        rendering: false,
        downloadSuccess: false,
        renderSeq: 0,
        imageCache: new Map(),

        pageHideHandler: null,
        resizeHandler: null,
        resizeTimer: null,

        get currentLayout() {
            return this.layouts.find((l) => l.id === this.layout) || this.layouts[0];
        },
        get filledCount() {
            return this.slots.filter(Boolean).length;
        },
        get allSlotsFilled() {
            return this.filledCount >= this.currentLayout.count;
        },
        get statusAnnouncement() {
            if (this.step === 1) {
                return 'Pilih tata letak cetak foto untuk memulai sesi.';
            }
            if (this.step === 2) {
                if (this.step2Mode === 'primer') {
                    return 'Privasi terjaga: foto hanya diproses di perangkat Anda.';
                }
                return `${this.filledCount} dari ${this.currentLayout.count} foto terisi.`;
            }
            return 'Hias bingkai, filter, dan stiker lalu unduh hasil PNG.';
        },
        get currentFilterCss() {
            const match = this.filters.find((f) => f.id === this.filterMode);
            return match ? match.canvasFilter : 'none';
        },

        init() {
            this.syncSlotsLength();
            this.pageHideHandler = () => this.stopCamera();
            window.addEventListener('pagehide', this.pageHideHandler);
            window.addEventListener('beforeunload', this.pageHideHandler);

            // Preserve step/layout/slots across resize/orientation changes; only repaint canvas if on step 3.
            this.resizeHandler = () => {
                if (this.resizeTimer) clearTimeout(this.resizeTimer);
                this.resizeTimer = setTimeout(() => {
                    if (this.step === 3 && this.filledCount > 0) {
                        this.renderCanvas();
                    }
                }, 150);
            };
            window.addEventListener('resize', this.resizeHandler);
        },

        destroy() {
            this.stopCamera();
            if (this.countdownTimer) {
                clearInterval(this.countdownTimer);
                this.countdownTimer = null;
            }
            if (this.resizeTimer) {
                clearTimeout(this.resizeTimer);
                this.resizeTimer = null;
            }
            if (this.pageHideHandler) {
                window.removeEventListener('pagehide', this.pageHideHandler);
                window.removeEventListener('beforeunload', this.pageHideHandler);
            }
            if (this.resizeHandler) {
                window.removeEventListener('resize', this.resizeHandler);
            }
        },

        syncSlotsLength() {
            const targetLen = this.currentLayout.count;
            const next = [];
            for (let i = 0; i < targetLen; i += 1) {
                next.push(this.slots[i] || null);
            }
            this.slots = next;
            const firstEmpty = this.slots.findIndex((s) => !s);
            this.activeSlotIndex = firstEmpty === -1 ? 0 : firstEmpty;
        },

        selectLayout(layoutId) {
            if (!this.layouts.some((l) => l.id === layoutId)) return;
            this.layout = layoutId;
            this.syncSlotsLength();
            this.cameraError = '';
            this.downloadSuccess = false;
            this.step2Mode = 'primer';
            this.step = 2;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        canEnterStep(targetStep) {
            if (targetStep === 1 || targetStep === 2) return true;
            if (targetStep === 3) return this.filledCount > 0;
            return false;
        },

        goToStep(targetStep) {
            if (!this.canEnterStep(targetStep)) return;
            this.cameraError = '';
            this.downloadSuccess = false;
            if (targetStep === 1) {
                this.stopCamera();
                this.step = 1;
            } else if (targetStep === 2) {
                this.step = 2;
                if (this.step2Mode === 'camera' && !this.allSlotsFilled && !this.stream) {
                    this.startCamera();
                }
            } else if (targetStep === 3) {
                this.stopCamera();
                this.step = 3;
                this.$nextTick(() => this.renderCanvas());
            }
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        async startCamera() {
            if (this.cameraBusy) return;
            this.cameraError = '';
            if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
                this.cameraError =
                    'Browser ini belum mendukung akses kamera langsung. Gunakan tombol "Pilih foto dari galeri".';
                return;
            }

            this.cameraBusy = true;
            this.stopCamera();
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: {
                        facingMode: this.facingMode,
                        width: { ideal: 1280 },
                        height: { ideal: 960 },
                    },
                    audio: false,
                });
                this.stream = stream;
                this.step2Mode = 'camera';
                this.$nextTick(() => {
                    const video = this.$refs.video;
                    if (video) {
                        video.srcObject = stream;
                        video.play().catch(() => {});
                        this.cameraReady = true;
                    }
                });
            } catch (err) {
                const name = err && err.name ? String(err.name) : '';
                if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
                    this.cameraError =
                        'Izin kamera belum diaktifkan. Anda dapat mengizinkan kamera di pengaturan browser atau memilih foto dari galeri.';
                } else {
                    this.cameraError =
                        'Kamera tidak ditemukan atau sedang dipakai aplikasi lain. Silakan pilih foto dari galeri.';
                }
                this.cameraReady = false;
            } finally {
                this.cameraBusy = false;
            }
        },

        stopCamera() {
            if (this.countdownTimer) {
                clearInterval(this.countdownTimer);
                this.countdownTimer = null;
            }
            this.countdown = 0;
            this.cameraReady = false;
            if (this.stream) {
                for (const track of this.stream.getTracks()) {
                    track.stop();
                }
                this.stream = null;
            }
            const video = this.$refs?.video;
            if (video) {
                video.srcObject = null;
            }
        },

        async swapCamera() {
            this.facingMode = this.facingMode === 'user' ? 'environment' : 'user';
            if (this.stream) {
                await this.startCamera();
            }
        },

        triggerCapture() {
            if (this.countdown > 0 || !this.cameraReady || !this.$refs.video) return;
            this.cameraError = '';
            this.countdown = 3;
            this.countdownTimer = setInterval(() => {
                this.countdown -= 1;
                if (this.countdown <= 0) {
                    clearInterval(this.countdownTimer);
                    this.countdownTimer = null;
                    this.snapFrame();
                }
            }, 850);
        },

        snapFrame() {
            const video = this.$refs.video;
            if (!video || !video.videoWidth || !video.videoHeight) {
                this.cameraError = 'Frame kamera belum siap. Coba ketuk Ambil Foto sekali lagi.';
                return;
            }

            const vw = video.videoWidth;
            const vh = video.videoHeight;
            const maxDim = 1280;
            const scale = Math.min(1, maxDim / Math.max(vw, vh));
            const outW = Math.max(1, Math.round(vw * scale));
            const outH = Math.max(1, Math.round(vh * scale));

            const off = document.createElement('canvas');
            off.width = outW;
            off.height = outH;
            const ctx = off.getContext('2d');
            if (this.facingMode === 'user') {
                ctx.translate(outW, 0);
                ctx.scale(-1, 1);
            }
            ctx.drawImage(video, 0, 0, outW, outH);

            const dataUrl = off.toDataURL('image/jpeg', 0.9);
            this.flash = true;
            setTimeout(() => {
                this.flash = false;
            }, 180);

            this.assignSlot(this.activeSlotIndex, dataUrl);
        },

        assignSlot(index, dataUrl) {
            const next = [...this.slots];
            next[index] = dataUrl;
            this.slots = next;
            this.downloadSuccess = false;

            const nextEmpty = this.slots.findIndex((s) => !s);
            if (nextEmpty !== -1) {
                this.activeSlotIndex = nextEmpty;
            } else {
                this.activeSlotIndex = Math.min(index, this.currentLayout.count - 1);
            }
        },

        retakeSlot(index) {
            const next = [...this.slots];
            next[index] = null;
            this.slots = next;
            this.activeSlotIndex = index;
            this.downloadSuccess = false;
            if (this.step !== 2) {
                this.step = 2;
            }
            if (this.step2Mode === 'camera' && !this.stream) {
                this.startCamera();
            }
        },

        openGalleryPicker() {
            const input = this.$refs.galleryInput;
            if (input) input.click();
        },

        async handleGalleryFiles(event) {
            const input = event && event.target;
            const files = input && input.files ? Array.from(input.files) : [];
            if (files.length === 0) return;

            this.cameraError = '';
            const count = this.currentLayout.count;
            let cursor = this.slots[this.activeSlotIndex] ? this.slots.findIndex((s) => !s) : this.activeSlotIndex;
            if (cursor < 0) cursor = 0;

            try {
                for (const file of files) {
                    if (!file.type.startsWith('image/')) continue;
                    const dataUrl = await fileToCompressedDataUrl(file, 1400);
                    this.assignSlot(cursor % count, dataUrl);
                    const empty = this.slots.findIndex((s) => !s);
                    if (empty !== -1) {
                        cursor = empty;
                    } else {
                        cursor = (cursor + 1) % count;
                    }
                    if (this.allSlotsFilled && files.length >= count) {
                        break;
                    }
                }

                if (this.allSlotsFilled) {
                    this.stopCamera();
                    this.step = 3;
                    this.$nextTick(() => this.renderCanvas());
                } else {
                    this.step2Mode = 'camera';
                }
            } catch {
                this.cameraError = 'Sebagian foto tidak dapat dibuka. Gunakan format JPG, PNG, atau WebP.';
            } finally {
                if (input) input.value = '';
            }
        },

        setFrameStyle(styleId) {
            this.frameStyle = styleId;
            this.downloadSuccess = false;
            this.renderCanvas();
        },

        setFilterMode(filterId) {
            this.filterMode = filterId;
            this.downloadSuccess = false;
            this.renderCanvas();
        },

        toggleSticker(key) {
            this.stickerKey = this.stickerKey === key ? '' : key;
            this.downloadSuccess = false;
            this.renderCanvas();
        },

        onCaptionInput() {
            this.downloadSuccess = false;
            this.renderCanvas();
        },

        async getCachedImage(src) {
            if (this.imageCache.has(src)) {
                return this.imageCache.get(src);
            }
            const img = await loadImage(src);
            this.imageCache.set(src, img);
            return img;
        },

        computeSlotRects(w, h) {
            if (this.layout === 'strip') {
                const padX = 52;
                const padTop = 64;
                const gap = 28;
                const footerH = 260;
                const slotW = w - padX * 2;
                const slotH = Math.floor((h - padTop - footerH - gap * 2) / 3);
                return [
                    { x: padX, y: padTop, w: slotW, h: slotH },
                    { x: padX, y: padTop + slotH + gap, w: slotW, h: slotH },
                    { x: padX, y: padTop + (slotH + gap) * 2, w: slotW, h: slotH },
                ];
            }

            if (this.layout === 'grid') {
                const padX = 64;
                const padTop = 76;
                const gap = 30;
                const footerH = 240;
                const slotW = Math.floor((w - padX * 2 - gap) / 2);
                const slotH = Math.floor((h - padTop - footerH - gap) / 2);
                return [
                    { x: padX, y: padTop, w: slotW, h: slotH },
                    { x: padX + slotW + gap, y: padTop, w: slotW, h: slotH },
                    { x: padX, y: padTop + slotH + gap, w: slotW, h: slotH },
                    { x: padX + slotW + gap, y: padTop + slotH + gap, w: slotW, h: slotH },
                ];
            }

            if (this.layout === 'duet') {
                const padX = 68;
                const padY = 68;
                const bandH = 190;
                const slotW = w - padX * 2;
                const slotH = Math.floor((h - padY * 2 - bandH) / 2);
                return [
                    { x: padX, y: padY, w: slotW, h: slotH },
                    { x: padX, y: padY + slotH + bandH, w: slotW, h: slotH },
                ];
            }

            // portrait (1 photo)
            const padX = 68;
            const padTop = 76;
            const footerH = 250;
            return [{ x: padX, y: padTop, w: w - padX * 2, h: h - padTop - footerH }];
        },

        async renderCanvas() {
            const canvas = this.$refs?.canvas;
            if (!canvas) return;

            const seq = ++this.renderSeq;
            this.rendering = true;
            const def = this.currentLayout;
            const w = def.width;
            const h = def.height;
            canvas.width = w;
            canvas.height = h;

            const ctx = canvas.getContext('2d');
            if (!ctx) {
                this.rendering = false;
                return;
            }

            // Paper canvas backdrop
            const bgColor =
                this.frameStyle === 'ivory-floral'
                    ? '#FBF7E9'
                    : this.frameStyle === 'nusantara-gold'
                      ? '#FAF3E0'
                      : '#FFFFFF';
            ctx.fillStyle = bgColor;
            ctx.fillRect(0, 0, w, h);

            // Subtle tactile paper grain lines
            if (this.frameStyle !== 'minimal-clean') {
                ctx.fillStyle = 'rgba(214, 174, 128, 0.05)';
                for (let y = 0; y < h; y += 6) {
                    ctx.fillRect(0, y, w, 1);
                }
            }

            const rects = this.computeSlotRects(w, h);
            const activeImages = this.slots.filter(Boolean);
            const radius = this.frameStyle === 'minimal-clean' ? 14 : 18;
            const filterCss = this.currentFilterCss;

            for (let i = 0; i < rects.length; i += 1) {
                const rect = rects[i];
                const src = this.slots[i] || activeImages[i % Math.max(1, activeImages.length)] || null;

                // Soft photo slot mat
                ctx.save();
                ctx.fillStyle = '#EFE9DC';
                drawRoundedRect(ctx, rect.x, rect.y, rect.w, rect.h, radius);
                ctx.fill();
                ctx.restore();

                if (src) {
                    try {
                        const img = await this.getCachedImage(src);
                        if (seq !== this.renderSeq) return;
                        ctx.save();
                        try {
                            ctx.filter = filterCss;
                        } catch {
                            // Ignore browsers without CanvasRenderingContext2D.filter support
                        }
                        drawCoverImage(ctx, img, rect.x, rect.y, rect.w, rect.h, radius, 0.36);
                        ctx.restore();
                    } catch {
                        // Leave matte placeholder if decode fails
                    }
                }

                // Hairline frame around each printed photo
                ctx.save();
                ctx.strokeStyle =
                    this.frameStyle === 'nusantara-gold'
                        ? 'rgba(201, 159, 78, 0.72)'
                        : this.frameStyle === 'ivory-floral'
                          ? 'rgba(212, 165, 116, 0.55)'
                          : 'rgba(148, 163, 184, 0.45)';
                ctx.lineWidth = 3;
                drawRoundedRect(ctx, rect.x, rect.y, rect.w, rect.h, radius);
                ctx.stroke();
                ctx.restore();
            }

            // Outer frame motif
            drawFrameDecoration(ctx, w, h, this.frameStyle);

            // Typography Colors
            const headingColor = this.frameStyle === 'minimal-clean' ? '#0F172A' : '#213F35';
            const metaColor = this.frameStyle === 'minimal-clean' ? '#64748B' : '#8D6A31';
            const captionText = (this.caption || '').trim().slice(0, 60);
            const headingFont = (size) => `600 ${size}px Georgia, "Times New Roman", serif`;
            const bodyFont = (size) => `500 ${size}px "Segoe UI", system-ui, -apple-system, sans-serif`;

            if (this.layout === 'duet') {
                const centerY = h / 2;
                // Cream center horizontal band
                ctx.fillStyle = bgColor;
                ctx.fillRect(36, centerY - 92, w - 72, 184);
                ctx.strokeStyle = this.frameStyle === 'minimal-clean' ? '#E2E8F0' : 'rgba(212, 165, 116, 0.45)';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(180, centerY - 70);
                ctx.lineTo(w - 180, centerY - 70);
                ctx.moveTo(180, centerY + 70);
                ctx.lineTo(w - 180, centerY + 70);
                ctx.stroke();

                drawCenteredText(ctx, this.coupleLabel, w / 2, centerY - 16, w - 180, headingFont(56), headingColor);
                const subLine = captionText || this.dateLabel || this.eventLabel;
                drawCenteredText(ctx, subLine, w / 2, centerY + 34, w - 200, bodyFont(26), metaColor);
            } else {
                const footerCenterY = this.layout === 'strip' ? h - 130 : h - 122;
                const nameSize = this.layout === 'strip' ? 42 : 54;
                const subSize = this.layout === 'strip' ? 20 : 24;

                drawCenteredText(
                    ctx,
                    this.coupleLabel,
                    w / 2,
                    footerCenterY - 26,
                    w - 120,
                    headingFont(nameSize),
                    headingColor,
                );
                if (this.dateLabel) {
                    drawCenteredText(
                        ctx,
                        this.dateLabel,
                        w / 2,
                        footerCenterY + 20,
                        w - 120,
                        bodyFont(subSize),
                        metaColor,
                    );
                }
                if (captionText) {
                    drawCenteredText(
                        ctx,
                        `"${captionText}"`,
                        w / 2,
                        footerCenterY + (this.dateLabel ? 58 : 24),
                        w - 140,
                        `italic 500 ${subSize}px Georgia, serif`,
                        headingColor,
                    );
                }
            }

            // Optional curated sticker stamp
            if (this.stickerKey) {
                const stickerDef = this.stickers.find((s) => s.key === this.stickerKey);
                if (stickerDef) {
                    try {
                        const stickerImg = await this.getCachedImage(stickerDef.url);
                        if (seq !== this.renderSeq) return;
                        const size = this.layout === 'strip' ? 112 : 148;
                        const sx = this.layout === 'duet' ? w - size - 68 : w - size - 56;
                        const sy = this.layout === 'duet' ? h / 2 - size / 2 : h - size - 54;
                        ctx.save();
                        ctx.translate(sx + size / 2, sy + size / 2);
                        ctx.rotate(-0.1);
                        ctx.drawImage(stickerImg, -size / 2, -size / 2, size, size);
                        ctx.restore();
                    } catch {
                        // Ignore sticker render error cleanly
                    }
                }
            }

            this.rendering = false;
        },

        downloadPng() {
            const canvas = this.$refs?.canvas;
            if (!canvas || this.filledCount === 0) return;

            const safeSlug = String(this.slug || 'undangan')
                .toLowerCase()
                .replace(/[^a-z0-9-]+/g, '-');
            const filename = `photobooth-${safeSlug}-${this.layout}.png`;

            const triggerDownload = (url, shouldRevoke) => {
                const a = document.createElement('a');
                a.href = url;
                a.download = filename;
                document.body.appendChild(a);
                a.click();
                a.remove();
                if (shouldRevoke) {
                    setTimeout(() => URL.revokeObjectURL(url), 1500);
                }
                this.downloadSuccess = true;
            };

            if (typeof canvas.toBlob === 'function') {
                canvas.toBlob((blob) => {
                    if (!blob) {
                        triggerDownload(canvas.toDataURL('image/png'), false);
                        return;
                    }
                    const objectUrl = URL.createObjectURL(blob);
                    triggerDownload(objectUrl, true);
                }, 'image/png');
            } else {
                triggerDownload(canvas.toDataURL('image/png'), false);
            }
        },

        resetSession() {
            this.stopCamera();
            this.downloadSuccess = false;
            this.cameraError = '';
            this.caption = '';
            this.stickerKey = '';
            this.frameStyle = 'ivory-floral';
            this.filterMode = 'normal';
            this.step2Mode = 'primer';
            this.slots = Array.from({ length: this.currentLayout.count }, () => null);
            this.activeSlotIndex = 0;
            this.step = 1;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },
    };
}
