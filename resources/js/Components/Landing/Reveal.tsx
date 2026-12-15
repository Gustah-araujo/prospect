import { useEffect, useRef, useState, type ReactNode } from 'react';

import { useReducedMotion } from '@/hooks/use-reduced-motion';

const EASE = 'cubic-bezier(0.22, 1, 0.36, 1)';

interface RevealProps {
    children: ReactNode;
    className?: string;
    /** Stagger delay in ms. */
    delay?: number;
}

/**
 * Scroll reveal: rises 32px and fades in once, with a weighted ease.
 * Uses IntersectionObserver (never an unthrottled scroll listener) and
 * respects reduced motion by starting already visible.
 */
export default function Reveal({
    children,
    className,
    delay = 0,
}: RevealProps) {
    const ref = useRef<HTMLDivElement>(null);
    const reduced = useReducedMotion();
    const [visible, setVisible] = useState(reduced);

    useEffect(() => {
        const el = ref.current;

        if (!el || reduced) {
            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setVisible(true);
                    observer.disconnect();
                }
            },
            { threshold: 0.15 },
        );

        observer.observe(el);

        return () => observer.disconnect();
    }, [reduced]);

    return (
        <div
            ref={ref}
            className={className}
            style={{
                opacity: visible ? 1 : 0,
                transform: visible ? 'none' : 'translateY(32px)',
                transition: `opacity 700ms ${EASE} ${delay}ms, transform 700ms ${EASE} ${delay}ms`,
            }}
        >
            {children}
        </div>
    );
}
