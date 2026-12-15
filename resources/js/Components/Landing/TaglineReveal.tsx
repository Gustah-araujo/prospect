import { useEffect, useRef, useState } from 'react';

import { useReducedMotion } from '@/hooks/use-reduced-motion';

const EASE = 'cubic-bezier(0.22, 1, 0.36, 1)';

interface TaglineRevealProps {
    text: string;
    className?: string;
}

/**
 * Large-type tagline that activates word by word as it scrolls into
 * view. Words start muted (22% opacity) and ease to full color in
 * reading order; reduced motion shows the final text immediately.
 */
export default function TaglineReveal({ text, className }: TaglineRevealProps) {
    const ref = useRef<HTMLParagraphElement>(null);
    const reduced = useReducedMotion();
    const words = text.split(' ');
    const [active, setActive] = useState(reduced ? words.length : 0);

    useEffect(() => {
        const el = ref.current;

        if (reduced || !el) {
            return;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (!entry.isIntersecting) {
                    return;
                }

                observer.disconnect();

                let index = 0;
                const timer = window.setInterval(() => {
                    index += 1;
                    setActive(index);

                    if (index >= words.length) {
                        window.clearInterval(timer);
                    }
                }, 70);
            },
            { threshold: 0.3 },
        );

        observer.observe(el);

        return () => observer.disconnect();
    }, [reduced, words.length]);

    return (
        <p ref={ref} className={className} aria-label={text}>
            {words.map((word, index) => (
                <span
                    key={`${word}-${index}`}
                    aria-hidden
                    className="inline-block"
                    style={{
                        opacity: index < active ? 1 : 0.22,
                        transition: `opacity 500ms ${EASE} ${index * 70}ms`,
                    }}
                >
                    {word}
                    {index < words.length - 1 ? ' ' : ''}
                </span>
            ))}
        </p>
    );
}
