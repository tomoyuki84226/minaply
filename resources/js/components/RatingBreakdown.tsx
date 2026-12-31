import { useEffect, useRef } from 'react';
import type { RatingSummary } from '../types/link-card';
import RatingStars from './RatingStars';

export default function RatingBreakdown({ summary }: { summary: RatingSummary }) {
    const detailsRef = useRef<HTMLDetailsElement>(null);

    useEffect(() => {
        const closeOutside = (event: PointerEvent) => {
            const details = detailsRef.current;
            if (details?.open && event.target instanceof Node && !details.contains(event.target)) details.open = false;
        };
        const closeOnEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && detailsRef.current) detailsRef.current.open = false;
        };
        document.addEventListener('pointerdown', closeOutside);
        document.addEventListener('keydown', closeOnEscape);
        return () => {
            document.removeEventListener('pointerdown', closeOutside);
            document.removeEventListener('keydown', closeOnEscape);
        };
    }, []);

    if (summary.average === null) {
        return <span><span className="rating-stars" role="img" aria-label="未評価">★★★★★</span> (0件)</span>;
    }

    return (
        <details className="rating-breakdown" ref={detailsRef}
            onPointerEnter={(event) => { if (event.pointerType === 'mouse') event.currentTarget.open = true; }}
            onPointerLeave={(event) => { if (event.pointerType === 'mouse') event.currentTarget.open = false; }}>
            <summary aria-label={`評価の内訳、平均 ${summary.average}、${summary.count}件`}>
                <RatingStars rating={summary.average} /> {summary.average} ({summary.count}件)
            </summary>
            <div className="panel">
                <strong>評価の内訳</strong>
                <dl className="averages">
                    <dt>平均</dt><dd>{summary.average}</dd>
                    {summary.counts[0] > 0 && summary.average_without_zero != null && (
                        <>
                            <dt>除く0点</dt><dd>{summary.average_without_zero}</dd>
                        </>
                    )}
                </dl>
                {[5, 4, 3, 2, 1, 0].filter((score) => score !== 0 || summary.counts[0] > 0).map((score) => (
                    <div className="row" key={score}>
                        <span>{score}点</span>
                        <span className="track" aria-hidden="true">
                            <span style={{ width: `${summary.count ? summary.counts[score] / summary.count * 100 : 0}%` }} />
                        </span>
                        <span>{summary.counts[score]}件</span>
                    </div>
                ))}
            </div>
        </details>
    );
}
