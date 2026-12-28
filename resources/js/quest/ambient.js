/**
 * Ambient village life rendered directly on the 2D canvas:
 * - Flock of 3 golden ducklings (meri) smoothly trailing the player's walkable breadcrumb trail
 * - Friendly villager NPC near the Rumah Panggung path gently waving
 * - Fluttering butterflies, glowing lantern fireflies, and soft stream ripples
 */
export function createAmbientLife(spawnX, spawnY) {
    // Trail holds walkable positions already validated by collision.js so ducklings never snag on walls
    const trail = [];
    for (let i = 0; i < 60; i += 1) {
        trail.push({ x: spawnX - 18 - i * 0.25, y: spawnY + 14 });
    }

    const butterflies = [
        { baseX: 215, baseY: 345, ampX: 36, ampY: 18, speed: 0.75, phase: 0.2, color: '#E1C27A' },
        { baseX: 340, baseY: 540, ampX: 26, ampY: 14, speed: 0.95, phase: 2.1, color: '#F4A6BA' },
    ];

    const fireflies = [
        { x: 184, y: 372, r: 16, phase: 0.0 },
        { x: 320, y: 372, r: 16, phase: 1.4 },
        { x: 256, y: 300, r: 12, phase: 2.8 },
    ];

    const ripples = [
        { x: 96, y: 690, phase: 0.0 },
        { x: 356, y: 616, phase: 1.7 },
    ];

    const npc = { x: 274, y: 334 };

    function recordTrail(playerX, playerY) {
        const head = trail[0];
        const dist = Math.hypot(playerX - head.x, playerY - head.y);
        if (dist >= 3.5) {
            trail.unshift({ x: playerX, y: playerY });
            if (trail.length > 64) {
                trail.pop();
            }
        }
    }

    function getDuckPositions() {
        return [
            trail[Math.min(10, trail.length - 1)],
            trail[Math.min(18, trail.length - 1)],
            trail[Math.min(26, trail.length - 1)],
        ];
    }

    function drawDuckling(ctx, pos, elapsed, idx) {
        const waddle = Math.sin(elapsed * 8 + idx * 1.4) * 1.2;
        const x = Math.round(pos.x);
        const y = Math.round(pos.y + waddle);

        // Shadow
        ctx.fillStyle = 'rgba(23, 59, 50, 0.28)';
        ctx.fillRect(x - 5, y + 3, 10, 3);

        // Outline & yellow body
        ctx.fillStyle = '#3B261C';
        ctx.fillRect(x - 5, y - 4, 10, 7);
        ctx.fillRect(x - 3, y - 8, 7, 5);
        ctx.fillStyle = '#F5D061';
        ctx.fillRect(x - 4, y - 3, 8, 5);
        ctx.fillRect(x - 2, y - 7, 5, 4);

        // Wing highlight, eye & tiny orange beak
        ctx.fillStyle = '#FBE8A6';
        ctx.fillRect(x - 3, y - 2, 4, 2);
        ctx.fillStyle = '#2B1B14';
        ctx.fillRect(x + 1, y - 6, 1, 1);
        ctx.fillStyle = '#D97706';
        ctx.fillRect(x + 3, y - 5, 2, 1);
    }

    function drawNpc(ctx, elapsed) {
        const x = npc.x;
        const y = npc.y;
        const wave = Math.sin(elapsed * 4.5) > 0 ? -2 : 0;

        // Shadow
        ctx.fillStyle = 'rgba(23, 59, 50, 0.30)';
        ctx.fillRect(x - 7, y + 10, 14, 3);

        // Cute Sundanese villager (cream baju kampret & dark pangsi)
        ctx.fillStyle = '#3B261C';
        ctx.fillRect(x - 6, y - 10, 12, 10);
        ctx.fillRect(x - 6, y, 12, 10);
        // Face & iket
        ctx.fillStyle = '#6A3E24';
        ctx.fillRect(x - 5, y - 9, 10, 3);
        ctx.fillStyle = '#C58C60';
        ctx.fillRect(x - 5, y - 6, 10, 5);
        ctx.fillStyle = '#2B1B14';
        ctx.fillRect(x - 3, y - 4, 1, 2);
        ctx.fillRect(x + 2, y - 4, 1, 2);
        // Cream tunic & waving arm
        ctx.fillStyle = '#FBF7E9';
        ctx.fillRect(x - 5, y + 1, 10, 5);
        ctx.fillRect(x + 5, y - 1 + wave, 3, 4);
        ctx.fillStyle = '#213F35';
        ctx.fillRect(x - 5, y + 6, 10, 4);

        // Occasional tiny warm greeting dot above NPC
        if (Math.sin(elapsed * 1.1) > 0.45) {
            ctx.fillStyle = '#FBF7E9';
            ctx.fillRect(x - 5, y - 18, 10, 6);
            ctx.fillStyle = '#3B261C';
            ctx.fillRect(x - 6, y - 18, 1, 6);
            ctx.fillRect(x + 5, y - 18, 1, 6);
            ctx.fillRect(x - 5, y - 19, 10, 1);
            ctx.fillRect(x - 5, y - 12, 10, 1);
            ctx.fillStyle = '#A03C5B';
            ctx.fillRect(x - 1, y - 16, 2, 2);
        }
    }

    function drawButterflies(ctx, elapsed) {
        for (const b of butterflies) {
            const x = Math.round(b.baseX + Math.sin(elapsed * b.speed + b.phase) * b.ampX);
            const y = Math.round(b.baseY + Math.cos(elapsed * b.speed * 1.4 + b.phase) * b.ampY);
            const flap = Math.sin(elapsed * 18 + b.phase) > 0 ? 3 : 1;
            ctx.fillStyle = b.color;
            ctx.fillRect(x - flap, y - 1, flap, 3);
            ctx.fillRect(x + 1, y - 1, flap, 3);
            ctx.fillStyle = '#3B261C';
            ctx.fillRect(x, y - 2, 1, 4);
        }
    }

    function drawFireflies(ctx, elapsed) {
        for (const f of fireflies) {
            const pulse = 0.2 + 0.35 * (0.5 + 0.5 * Math.sin(elapsed * 2.4 + f.phase));
            ctx.save();
            ctx.globalAlpha = pulse;
            ctx.fillStyle = '#FDE68A';
            ctx.beginPath();
            ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
            ctx.fill();
            ctx.restore();
        }
    }

    function drawRipples(ctx, elapsed) {
        for (const r of ripples) {
            const t = (elapsed * 0.45 + r.phase) % 1;
            const radius = 3 + t * 13;
            ctx.save();
            ctx.globalAlpha = (1 - t) * 0.55;
            ctx.strokeStyle = '#FFFFFF';
            ctx.lineWidth = 1.2;
            ctx.beginPath();
            ctx.arc(r.x, r.y, radius, 0, Math.PI * 2);
            ctx.stroke();
            ctx.restore();
        }
    }

    return {
        npc,
        recordTrail,
        getDuckPositions,
        step(player) {
            if (player.moving) {
                recordTrail(player.x, player.y);
            }
        },
        renderBack(ctx, elapsed, reducedMotion = false) {
            if (!reducedMotion) {
                drawRipples(ctx, elapsed);
            }
            drawNpc(ctx, reducedMotion ? 0 : elapsed);
            const ducks = getDuckPositions();
            for (let i = ducks.length - 1; i >= 0; i -= 1) {
                drawDuckling(ctx, ducks[i], reducedMotion ? 0 : elapsed, i);
            }
        },
        renderFront(ctx, elapsed, reducedMotion = false) {
            if (reducedMotion) return;
            drawFireflies(ctx, elapsed);
            drawButterflies(ctx, elapsed);
        },
    };
}
