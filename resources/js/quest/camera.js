export function createCamera(viewWidth, viewHeight, worldWidth, worldHeight) {
    return {
        x: 0,
        y: 0,
        viewWidth,
        viewHeight,
        worldWidth,
        worldHeight,
    };
}

export function clampCamera(camera) {
    const maxX = Math.max(0, camera.worldWidth - camera.viewWidth);
    const maxY = Math.max(0, camera.worldHeight - camera.viewHeight);
    camera.x = Math.min(Math.max(0, camera.x), maxX);
    camera.y = Math.min(Math.max(0, camera.y), maxY);
    return camera;
}

export function updateCamera(camera, targetX, targetY, dt = 0.016, smoothing = 8) {
    const desiredX = targetX - camera.viewWidth / 2;
    const desiredY = targetY - camera.viewHeight / 2;
    const alpha = 1 - Math.exp(-smoothing * Math.max(0.001, dt));
    camera.x += (desiredX - camera.x) * alpha;
    camera.y += (desiredY - camera.y) * alpha;
    return clampCamera(camera);
}
