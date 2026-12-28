function loadImage(src) {
    return new Promise((resolve, reject) => {
        if (!src) {
            reject(new Error('Missing image source'));
            return;
        }
        const img = new Image();
        img.decoding = 'async';
        img.onload = () => resolve(img);
        img.onerror = () => reject(new Error(`Failed to load image: ${src}`));
        img.src = src;
    });
}

function validateMap(raw) {
    if (!raw || typeof raw !== 'object') {
        throw new Error('Invalid map.json payload');
    }
    const worldWidth = Number(raw.worldWidth);
    const worldHeight = Number(raw.worldHeight);
    if (!Number.isFinite(worldWidth) || !Number.isFinite(worldHeight) || worldWidth <= 0 || worldHeight <= 0) {
        throw new Error('Invalid map world dimensions');
    }
    if (!raw.background || !raw.sprites || !raw.sprites.pria || !raw.sprites.wanita) {
        throw new Error('Missing map background or sprite definitions');
    }
    return {
        ...raw,
        worldWidth,
        worldHeight,
        tileSize: Number(raw.tileSize) || 16,
        collisions: Array.isArray(raw.collisions) ? raw.collisions : [],
        landmarks: Array.isArray(raw.landmarks) ? raw.landmarks : [],
        decorations: Array.isArray(raw.decorations) ? raw.decorations : [],
        playerHitbox: raw.playerHitbox || { offsetX: -9, offsetY: -6, width: 18, height: 12 },
        spawn: raw.spawn || { x: worldWidth / 2, y: worldHeight / 2, facing: 'down' },
    };
}

export async function loadQuestAssets(mapUrl = '/images/templates/kampung-bahagia-quest/map.json') {
    const res = await fetch(mapUrl, { headers: { Accept: 'application/json' } });
    if (!res.ok) {
        throw new Error(`Failed to fetch quest map (${res.status})`);
    }
    const map = validateMap(await res.json());

    const [background, tileset, priaSprite, wanitaSprite] = await Promise.all([
        loadImage(map.background),
        map.tileset ? loadImage(map.tileset).catch(() => null) : Promise.resolve(null),
        loadImage(map.sprites.pria.src),
        loadImage(map.sprites.wanita.src),
    ]);

    return {
        map,
        images: {
            background,
            tileset,
            sprites: {
                pria: priaSprite,
                wanita: wanitaSprite,
            },
        },
    };
}
