import { createAmbientLife } from './ambient.js';
import { clampCamera, createCamera, updateCamera } from './camera.js';
import { moveWithCollision } from './collision.js';
import { loadQuestAssets } from './map-loader.js';

const ROW_INDEX = {
    down: 0,
    left: 1,
    right: 2,
    up: 3,
};

const PLAYER_SPEED = 115; // logical px per second
const WALK_FPS = 8;

export async function createQuestEngine(canvas, options = {}) {
    if (!canvas || typeof canvas.getContext !== 'function') {
        throw new Error('Canvas element unavailable');
    }
    const ctx = canvas.getContext('2d');
    if (!ctx) {
        throw new Error('Canvas 2D context unavailable');
    }

    const { map, images } = await loadQuestAssets(options.mapUrl);

    let activeAvatar = options.avatar === 'wanita' ? 'wanita' : 'pria';
    let paused = Boolean(options.paused);
    const reducedMotion = Boolean(options.reducedMotion);
    const onCameraChange = typeof options.onCameraChange === 'function' ? options.onCameraChange : null;
    let lastCamKey = '';
    let destroyed = false;
    let rafId = null;
    let lastTs = 0;
    let elapsed = 0;
    let animTime = 0;

    const player = {
        x: map.spawn.x,
        y: map.spawn.y,
        facing: ROW_INDEX[map.spawn.facing] !== undefined ? map.spawn.facing : 'down',
        vx: 0,
        vy: 0,
        moving: false,
    };

    const ambient = createAmbientLife(player.x, player.y);
    const onNearestLandmarkChange =
        typeof options.onNearestLandmarkChange === 'function' ? options.onNearestLandmarkChange : null;
    let lastNearestId = null;

    const camera = createCamera(map.worldWidth, map.worldHeight, map.worldWidth, map.worldHeight);
    let scale = 1;
    let viewCssW = map.worldWidth;
    let viewCssH = map.worldHeight;

    function emitCamera() {
        if (!onCameraChange) return;
        const cx = Math.round(camera.x * 10) / 10;
        const cy = Math.round(camera.y * 10) / 10;
        const sc = Math.round(scale * 1000) / 1000;
        const key = `${cx}:${cy}:${sc}`;
        if (key !== lastCamKey) {
            lastCamKey = key;
            onCameraChange({
                x: camera.x,
                y: camera.y,
                scale,
                worldWidth: map.worldWidth,
                worldHeight: map.worldHeight,
            });
        }
    }

    function resize() {
        const rect = canvas.parentElement
            ? canvas.parentElement.getBoundingClientRect()
            : canvas.getBoundingClientRect();
        viewCssW = Math.max(240, Math.round(rect.width || map.worldWidth));
        viewCssH = Math.max(240, Math.round(rect.height || map.worldHeight));
        const dpr = Math.min(window.devicePixelRatio || 1, 2);

        canvas.width = Math.round(viewCssW * dpr);
        canvas.height = Math.round(viewCssH * dpr);
        canvas.style.width = `${viewCssW}px`;
        canvas.style.height = `${viewCssH}px`;

        // Scale to always cover width so mobile 390px and desktop 480px stay crisp without black edges
        scale = Math.max(viewCssW / map.worldWidth, viewCssH / map.worldHeight);
        camera.viewWidth = viewCssW / scale;
        camera.viewHeight = viewCssH / scale;
        clampCamera(camera);

        ctx.setTransform(dpr * scale, 0, 0, dpr * scale, 0, 0);
        ctx.imageSmoothingEnabled = false;
        emitCamera();
    }

    function updateFacing(vx, vy) {
        if (Math.abs(vx) >= Math.abs(vy)) {
            player.facing = vx < 0 ? 'left' : 'right';
        } else {
            player.facing = vy < 0 ? 'up' : 'down';
        }
    }

    function step(dt) {
        elapsed += dt;
        if (paused) {
            player.moving = false;
            return;
        }

        const mag = Math.hypot(player.vx, player.vy);
        if (mag > 0.01) {
            const nx = player.vx / Math.max(1, mag);
            const ny = player.vy / Math.max(1, mag);
            const dx = nx * PLAYER_SPEED * dt;
            const dy = ny * PLAYER_SPEED * dt;
            const next = moveWithCollision(player.x, player.y, dx, dy, map.playerHitbox, map);
            player.moving = next.x !== player.x || next.y !== player.y;
            player.x = next.x;
            player.y = next.y;
            updateFacing(nx, ny);
            animTime += dt;
        } else {
            player.moving = false;
            animTime = 0;
        }

        ambient.step(player);
        if (reducedMotion) {
            camera.x = player.x - camera.viewWidth / 2;
            camera.y = player.y - camera.viewHeight / 2;
            clampCamera(camera);
        } else {
            updateCamera(camera, player.x, player.y, dt, 8);
        }
        emitCamera();

        if (onNearestLandmarkChange) {
            const nearest = getNearestLandmark();
            const nextId = nearest ? nearest.id : null;
            if (nextId !== lastNearestId) {
                lastNearestId = nextId;
                onNearestLandmarkChange(nearest);
            }
        }
    }

    function renderDecorations() {
        if (!images.tileset) return;
        const ts = map.tileSize;
        for (let i = 0; i < map.decorations.length; i += 1) {
            const dec = map.decorations[i];
            const tile = Number(dec.tile) || 0;
            if (tile === 2 || tile === 3) {
                const pulse = 0.45 + 0.55 * Math.sin(elapsed * 3.2 + i * 1.3);
                ctx.save();
                ctx.globalAlpha = pulse;
                ctx.drawImage(images.tileset, tile * ts, 0, ts, ts, dec.x - ts / 2, dec.y - ts / 2, ts, ts);
                ctx.restore();
            } else {
                ctx.drawImage(images.tileset, tile * ts, 0, ts, ts, dec.x - ts / 2, dec.y - ts / 2, ts, ts);
            }
        }
    }

    function renderPlayer() {
        const spriteMeta = map.sprites[activeAvatar] || map.sprites.pria;
        const sheet = images.sprites[activeAvatar] || images.sprites.pria;
        const row = ROW_INDEX[player.facing] ?? 0;
        const col = player.moving ? Math.floor(animTime * WALK_FPS) % spriteMeta.cols : 0;

        const fw = spriteMeta.frameWidth;
        const fh = spriteMeta.frameHeight;
        const baseScale = spriteMeta.scale || 1.0;
        const drawW = fw * baseScale;
        const drawH = fh * baseScale;

        // Soft glowing RPG ground aura ring so character pops cleanly over village terrain
        ctx.save();
        ctx.fillStyle = 'rgba(251, 247, 233, 0.22)';
        ctx.strokeStyle = 'rgba(251, 247, 233, 0.72)';
        ctx.lineWidth = 1.6;
        ctx.beginPath();
        ctx.ellipse(player.x, player.y + 1, 20, 8, 0, 0, Math.PI * 2);
        ctx.fill();
        ctx.stroke();

        // Subtle grounded contact shadow
        ctx.fillStyle = 'rgba(23, 59, 50, 0.34)';
        ctx.beginPath();
        ctx.ellipse(player.x, player.y + 2, 12, 4.5, 0, 0, Math.PI * 2);
        ctx.fill();

        // Smooth walk bounce, gentle squash/stretch, and slight sway (toned down under reducedMotion)
        const stride = player.moving && !reducedMotion ? Math.sin(animTime * 12) : 0;
        const bobY = player.moving && !reducedMotion ? -Math.abs(stride) * 3.5 : 0;
        const tilt = player.moving && !reducedMotion ? stride * 0.045 : 0;
        const breathe = !player.moving && !reducedMotion ? Math.sin(elapsed * 2.6) * 0.015 : 0;
        const sx = 1 + breathe * 0.6;
        const sy = 1 - breathe;

        ctx.translate(player.x, player.y + 3 + bobY);
        ctx.rotate(tilt);
        ctx.scale(sx, sy);

        // Render high-detail sprite smoothly so rounded outlines look crisp & soft
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.drawImage(sheet, col * fw, row * fh, fw, fh, -drawW / 2, -drawH, drawW, drawH);
        ctx.restore();
        ctx.imageSmoothingEnabled = false;
    }

    function render() {
        ctx.imageSmoothingEnabled = false;
        ctx.save();
        ctx.translate(-Math.round(camera.x), -Math.round(camera.y));

        // 1. Richly illustrated village world background
        ctx.drawImage(images.background, 0, 0, map.worldWidth, map.worldHeight);

        // 2. Subtle animated decoration tiles from tileset.png
        renderDecorations();

        // 3. Ambient village life behind player (ripples, waving NPC, following ducklings)
        ambient.renderBack(ctx, elapsed, reducedMotion);

        // 4. Player 4-direction sprite
        renderPlayer();

        // 5. Foreground ambient effects (lantern fireflies & butterflies)
        ambient.renderFront(ctx, elapsed, reducedMotion);

        ctx.restore();
    }

    function frame(ts) {
        if (destroyed) return;
        const dt = lastTs ? Math.min(0.05, Math.max(0.001, (ts - lastTs) / 1000)) : 0.016;
        lastTs = ts;
        step(dt);
        render();
        rafId = window.requestAnimationFrame(frame);
    }

    function getNearestLandmark(maxRadius = 70) {
        let best = null;
        let bestDist = maxRadius;
        for (let i = 0; i < map.landmarks.length; i += 1) {
            const lm = map.landmarks[i];
            const dist = Math.hypot(player.x - lm.interactX, player.y - lm.interactY);
            const threshold = Math.min(maxRadius, lm.radius || maxRadius);
            if (dist <= threshold && dist < bestDist) {
                bestDist = dist;
                best = lm;
            }
        }
        return best;
    }

    function handleResize() {
        if (!destroyed) resize();
    }

    resize();
    // Snap camera immediately on start so spawn frame shows player centered cleanly
    camera.x = player.x - camera.viewWidth / 2;
    camera.y = player.y - camera.viewHeight / 2;
    clampCamera(camera);
    emitCamera();

    window.addEventListener('resize', handleResize);
    rafId = window.requestAnimationFrame(frame);

    return {
        map,
        setVelocity(vx, vy) {
            player.vx = Number(vx) || 0;
            player.vy = Number(vy) || 0;
        },
        setAvatar(kind) {
            if (kind === 'pria' || kind === 'wanita') {
                activeAvatar = kind;
            }
        },
        setPaused(next) {
            paused = Boolean(next);
        },
        getNearestLandmark,
        getPlayerState() {
            return {
                x: player.x,
                y: player.y,
                facing: player.facing,
                moving: player.moving,
                avatar: activeAvatar,
                cameraX: camera.x,
                cameraY: camera.y,
            };
        },
        resize,
        destroy() {
            destroyed = true;
            if (rafId !== null) {
                window.cancelAnimationFrame(rafId);
                rafId = null;
            }
            window.removeEventListener('resize', handleResize);
        },
    };
}
