import { useCallback, useEffect, useRef, useState } from 'react';

import { useReducedMotion } from './use-reduced-motion';

export interface SpringOptions {
    stiffness?: number;
    damping?: number;
    mass?: number;
}

interface SpringState {
    x: number;
    v: number;
    raf: number | null;
}

const DEFAULT_OPTIONS = { stiffness: 200, damping: 26, mass: 1 };

function cancelFrame(state: SpringState): void {
    if (state.raf !== null) {
        cancelAnimationFrame(state.raf);
        state.raf = null;
    }
}

/**
 * Animates a single numeric value with a spring. Retargeting mid-flight
 * starts from the current presentation value and carries velocity, so
 * gestures can be reversed without a visible jump. Under
 * `prefers-reduced-motion` it jumps straight to the target.
 *
 * Returns the live value plus a setter that accepts the next target.
 */
export function useSpring(
    initial: number,
    options: SpringOptions = {},
): [number, (target: number) => void] {
    const reducedMotion = useReducedMotion();
    const config = { ...DEFAULT_OPTIONS, ...options };
    const [value, setValue] = useState(initial);
    const state = useRef<SpringState>({ x: initial, v: 0, raf: null });

    const set = useCallback(
        (target: number) => {
            const current = state.current;
            cancelFrame(current);

            const settled =
                Math.abs(current.x - target) < 0.5 && Math.abs(current.v) < 0.5;

            if (reducedMotion || settled) {
                current.x = target;
                current.v = 0;
                setValue(target);
                return;
            }

            let last: number | null = null;

            const tick = (now: number): void => {
                if (last === null) {
                    last = now;
                }

                const dt = Math.min((now - last) / 1000, 0.064);
                last = now;

                const force =
                    -config.stiffness * (current.x - target) -
                    config.damping * current.v;
                current.v += (force / config.mass) * dt;
                current.x += current.v * dt;
                setValue(current.x);

                const resting =
                    Math.abs(current.v) < 0.5 &&
                    Math.abs(current.x - target) < 0.5;

                if (resting) {
                    current.x = target;
                    current.v = 0;
                    setValue(target);
                    current.raf = null;
                    return;
                }

                current.raf = requestAnimationFrame(tick);
            };

            current.raf = requestAnimationFrame(tick);
        },
        [reducedMotion, config.stiffness, config.damping, config.mass],
    );

    useEffect(() => () => cancelFrame(state.current), []);

    return [value, set];
}
