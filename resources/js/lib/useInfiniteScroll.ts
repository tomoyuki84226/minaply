import { useEffect, useRef } from 'react';

export default function useInfiniteScroll(onLoad: () => void, enabled: boolean) {
    const sentinelRef = useRef<HTMLParagraphElement | null>(null);

    useEffect(() => {
        const sentinel = sentinelRef.current;
        if (!enabled || sentinel === null) return;

        const observer = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting)) onLoad();
        }, { rootMargin: '400px 0px' });

        observer.observe(sentinel);

        return () => observer.disconnect();
    }, [enabled, onLoad]);

    return sentinelRef;
}
