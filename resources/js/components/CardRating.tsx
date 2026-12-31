import { useState } from 'react';
import csrfToken from '../lib/csrfToken';
import { responseMessage } from '../lib/response';

type Props = {
    cardId: string;
    rating: number | null;
    onChanged: (rating: number) => void;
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
            onChanged(value);
        } catch (error) {
            alert(error instanceof Error ? error.message : '評価を保存できませんでした。');
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="card-rating" role="group" aria-label="あなたの評価">
            {[0, 1, 2, 3, 4, 5].map((value) => (
                <button key={value} type="button" aria-label={`${value}点`} aria-pressed={rating === value}
                    disabled={saving} onClick={() => void save(value)}>{value}</button>
            ))}
            <span role="status">{saving ? '保存中…' : rating === null ? '未評価' : `${rating}点`}</span>
        </div>
    );
}
