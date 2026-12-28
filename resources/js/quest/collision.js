export function rectsOverlap(a, b) {
    return a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;
}

export function playerRectAt(x, y, hitbox) {
    return {
        x: x + hitbox.offsetX,
        y: y + hitbox.offsetY,
        w: hitbox.width,
        h: hitbox.height,
    };
}

export function isPositionBlocked(x, y, hitbox, map) {
    const box = playerRectAt(x, y, hitbox);
    if (box.x < 0 || box.y < 0 || box.x + box.w > map.worldWidth || box.y + box.h > map.worldHeight) {
        return true;
    }
    for (let i = 0; i < map.collisions.length; i += 1) {
        if (rectsOverlap(box, map.collisions[i])) {
            return true;
        }
    }
    return false;
}

/**
 * Axis-separated movement so the player smoothly slides along walls,
 * fences, and stream edges instead of snagging.
 */
export function moveWithCollision(x, y, dx, dy, hitbox, map) {
    let nextX = x;
    let nextY = y;

    if (dx !== 0 && !isPositionBlocked(nextX + dx, nextY, hitbox, map)) {
        nextX += dx;
    }
    if (dy !== 0 && !isPositionBlocked(nextX, nextY + dy, hitbox, map)) {
        nextY += dy;
    }

    return { x: nextX, y: nextY };
}
