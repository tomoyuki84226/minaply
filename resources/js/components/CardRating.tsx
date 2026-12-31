import { useState } from 'react';
import csrfToken from '../lib/csrfToken';
import { responseMessage } from '../lib/response';
import type { RatingSummary } from '../types/link-card';

type Props = {
    cardId: string;
    rating: number | null;
    onChanged: (rating: number, summary: RatingSummary) => void;
};

export default function CardRating({ cardId, rating, onChanged }: Props) {
    const [saving, setSaving] = useState(false);

    const save = async (value: number) => {
        if (saving || value === rating) return;
        setSaving(true);
        try {
            const response = await fetch(`/api/cards/${encodeURIComponent(cardId)}/rating`, {
                method: 'PUT',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify({ rating: value }),
            });
            if (!response.ok) throw new Error(await responseMessage(response));
            const result = await response.json() as { rating: number; rating_summary: RatingSummary };
            onChanged(result.rating, result.rating_summary);
        } catch (error) {
            alert(error instanceof Error ? error.message : '評価を保存できませんでした。');
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="card-rating" role="group" aria-label="あなたの評価">
            <span className="rating-stars">
                <button type="button" className="zero-rating" aria-label="0点" title="0点"
                    aria-pressed={rating === 0} disabled={saving} onClick={() => void save(0)}>
                    <span className="cracked-star" aria-hidden="true">★</span>
                </button>
                {[1, 2, 3, 4, 5].map((value) => (
                    <button
                        key={value}
                        type="button"
                        className={rating !== null && value <= rating ? 'filled' : undefined}
                        aria-label={`${value}点`}
                        aria-pressed={rating === value}
                        disabled={saving}
                        onClick={() => void save(value)}
                    >★</button>
                ))}
            </span>
            <span role="status">{saving ? '保存中…' : rating === null ? '未評価' : `${rating}点`}</span>
        </div>
    );
}
