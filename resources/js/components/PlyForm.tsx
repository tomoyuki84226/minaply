import { useState } from 'react';
import type { FormEvent } from 'react';
import csrfToken from '../lib/csrfToken';

type PlyFormProps = {
    cardId: string;
    initialRating: number;
    onPosted: () => Promise<void>;
};

export default function PlyForm({ cardId, initialRating, onPosted }: PlyFormProps) {
    const [rating, setRating] = useState(initialRating);
    const [body, setBody] = useState('');
    const [attachments, setAttachments] = useState<FileList | null>(null);
    const [error, setError] = useState('');
    const [isPosting, setIsPosting] = useState(false);

    const postPly = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = event.currentTarget;
        setError('');
        setIsPosting(true);

        const formData = new FormData();
        formData.append('body', body);
        formData.append('rating', String(rating));
        Array.from(attachments ?? []).forEach((file) => formData.append('attachments[]', file));

        try {
            const response = await fetch(`/api/cards/${encodeURIComponent(cardId)}/plys`, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: formData,
            });
            if (!response.ok) {
                const data = await response.json().catch(() => null) as { message?: string; errors?: Record<string, string[]> } | null;
                const firstError = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
                setError(firstError ?? data?.message ?? 'plyを投稿できませんでした。');
                return;
            }
            setBody('');
            setAttachments(null);
            const fileInput = form.elements.namedItem('attachments') as HTMLInputElement | null;
            if (fileInput) fileInput.value = '';
            await onPosted();
        } catch {
            alert('plyを投稿できませんでした。');
        } finally {
            setIsPosting(false);
        }
    };

    return (
        <form className="ply-form" onSubmit={postPly}>
            <label htmlFor="card-rating">評価</label>
            <select id="card-rating" value={rating} onChange={(event) => setRating(Number(event.target.value))} required>
                {[0, 1, 2, 3, 4, 5].map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
            <label htmlFor="card-ply">ply</label>
            <textarea id="card-ply" value={body} onChange={(event) => setBody(event.target.value)} required maxLength={2000} rows={5} />
            <label htmlFor="ply-attachments">画像2枚まで、または動画1本</label>
            <input id="ply-attachments" name="attachments" type="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/webm" multiple onChange={(event) => setAttachments(event.target.files)} />
            {error && <p className="field-error">{error}</p>}
            <button type="submit" disabled={isPosting}>{isPosting ? '投稿しています…' : 'plyを投稿'}</button>
        </form>
    );
}
