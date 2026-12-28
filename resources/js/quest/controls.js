export function isEditableElement(el) {
    if (!el || typeof el !== 'object') return false;
    const tag = String(el.tagName || '').toUpperCase();
    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return true;
    return Boolean(el.isContentEditable);
}

const KEY_VECTORS = {
    ArrowUp: [0, -1],
    ArrowDown: [0, 1],
    ArrowLeft: [-1, 0],
    ArrowRight: [1, 0],
    w: [0, -1],
    W: [0, -1],
    s: [0, 1],
    S: [0, 1],
    a: [-1, 0],
    A: [-1, 0],
    d: [1, 0],
    D: [1, 0],
};

/**
 * Pure helper so focus-guard rules can be unit tested outside the DOM.
 */
export function shouldIgnoreQuestKey({ activeElement, canMove }) {
    if (!canMove) return true;
    return isEditableElement(activeElement);
}

export function computeVectorFromKeys(pressedSet) {
    let x = 0;
    let y = 0;
    for (const key of pressedSet) {
        const vec = KEY_VECTORS[key];
        if (!vec) continue;
        x += vec[0];
        y += vec[1];
    }
    const len = Math.hypot(x, y);
    if (len > 1) {
        return { x: x / len, y: y / len };
    }
    return { x, y };
}

/**
 * Combines keyboard (WASD / Arrow keys / E / Enter / Space) with a virtual
 * touch/mouse joystick via Pointer Events.
 */
export function createQuestControls({ onMove, onAction, canMove = () => true, onKnobChange = () => {} } = {}) {
    const pressed = new Set();
    let joyVec = { x: 0, y: 0 };
    let activePointerId = null;
    let joyOrigin = { x: 0, y: 0 };
    let joyMaxRadius = 26;
    let boundJoyEl = null;

    function emitVelocity() {
        if (!canMove()) {
            onMove?.(0, 0);
            return;
        }
        if (Math.hypot(joyVec.x, joyVec.y) > 0.05) {
            onMove?.(joyVec.x, joyVec.y);
            return;
        }
        const keyVec = computeVectorFromKeys(pressed);
        onMove?.(keyVec.x, keyVec.y);
    }

    function reset() {
        pressed.clear();
        joyVec = { x: 0, y: 0 };
        activePointerId = null;
        onKnobChange(0, 0);
        onMove?.(0, 0);
    }

    function handleKeyDown(event) {
        if (
            shouldIgnoreQuestKey({
                activeElement: document.activeElement,
                canMove: canMove(),
            })
        ) {
            return;
        }

        if (KEY_VECTORS[event.key]) {
            event.preventDefault();
            pressed.add(event.key);
            emitVelocity();
            return;
        }

        if (event.key === 'e' || event.key === 'E' || event.key === 'Enter' || event.key === ' ') {
            if (!event.repeat) {
                const triggered = onAction?.();
                if (triggered) {
                    event.preventDefault();
                }
            }
        }
    }

    function handleKeyUp(event) {
        if (KEY_VECTORS[event.key]) {
            pressed.delete(event.key);
            emitVelocity();
        }
    }

    function handleBlur() {
        reset();
    }

    function handlePointerDown(event) {
        if (!canMove() || activePointerId !== null) return;
        event.preventDefault();
        activePointerId = event.pointerId;
        const rect = boundJoyEl.getBoundingClientRect();
        joyOrigin = {
            x: rect.left + rect.width / 2,
            y: rect.top + rect.height / 2,
        };
        joyMaxRadius = Math.max(18, rect.width * 0.34);
        if (typeof boundJoyEl.setPointerCapture === 'function') {
            try {
                boundJoyEl.setPointerCapture(event.pointerId);
            } catch {
                // ignore synthetic pointer events
            }
        }
        updateJoystick(event.clientX, event.clientY);
    }

    function updateJoystick(clientX, clientY) {
        const dx = clientX - joyOrigin.x;
        const dy = clientY - joyOrigin.y;
        const dist = Math.hypot(dx, dy);
        const clamped = Math.min(dist, joyMaxRadius);
        const angle = Math.atan2(dy, dx);
        const knobX = dist > 0 ? Math.cos(angle) * clamped : 0;
        const knobY = dist > 0 ? Math.sin(angle) * clamped : 0;
        joyVec = {
            x: knobX / joyMaxRadius,
            y: knobY / joyMaxRadius,
        };
        onKnobChange(Math.round(knobX), Math.round(knobY));
        emitVelocity();
    }

    function handlePointerMove(event) {
        if (activePointerId === null || event.pointerId !== activePointerId) return;
        if (!canMove()) {
            reset();
            return;
        }
        event.preventDefault();
        updateJoystick(event.clientX, event.clientY);
    }

    function handlePointerUp(event) {
        if (activePointerId === null || event.pointerId !== activePointerId) return;
        activePointerId = null;
        joyVec = { x: 0, y: 0 };
        onKnobChange(0, 0);
        emitVelocity();
    }

    function bindJoystick(el) {
        unbindJoystick();
        if (!el) return;
        boundJoyEl = el;
        boundJoyEl.addEventListener('pointerdown', handlePointerDown);
        boundJoyEl.addEventListener('pointermove', handlePointerMove);
        boundJoyEl.addEventListener('pointerup', handlePointerUp);
        boundJoyEl.addEventListener('pointercancel', handlePointerUp);
    }

    function unbindJoystick() {
        if (!boundJoyEl) return;
        boundJoyEl.removeEventListener('pointerdown', handlePointerDown);
        boundJoyEl.removeEventListener('pointermove', handlePointerMove);
        boundJoyEl.removeEventListener('pointerup', handlePointerUp);
        boundJoyEl.removeEventListener('pointercancel', handlePointerUp);
        boundJoyEl = null;
    }

    window.addEventListener('keydown', handleKeyDown);
    window.addEventListener('keyup', handleKeyUp);
    window.addEventListener('blur', handleBlur);
    document.addEventListener('visibilitychange', handleBlur);

    return {
        bindJoystick,
        unbindJoystick,
        reset,
        destroy() {
            reset();
            unbindJoystick();
            window.removeEventListener('keydown', handleKeyDown);
            window.removeEventListener('keyup', handleKeyUp);
            window.removeEventListener('blur', handleBlur);
            document.removeEventListener('visibilitychange', handleBlur);
        },
    };
}
