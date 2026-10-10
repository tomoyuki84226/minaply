import { useState } from 'react';
import type { FormEvent } from 'react';
import csrfToken from '../lib/csrfToken';
import AttachmentPicker from './AttachmentPicker';

type PlyFormProps = {
    cardId: string;
    initialRating: number;
    onPosted: () => Promise<void>;
};

export default function PlyForm({ cardId, initialRating, onPosted }: PlyFormProps) {
    const [rating, setRating] = useState(initialRating);
    const [body, setBody] = useState('');
    const [attachments, setAttachments] = useState<File[]>([]);
    const [attachmentPickerKey, setAttachmentPickerKey] = useState(0);
    const [error, setError] = useState('');
    const [isPosting, setIsPosting] = useState(false);

    const postPly = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setError('');
        setIsPosting(true);
        const formData = new FormData();
        formData.append('body', body);
        formData.append('rating', String(rating));
        attachments.forEach((attachment) => formData.append('attachments[]', attachment));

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
            setAttachments([]);
            setAttachmentPickerKey((key) => key + 1);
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
            <AttachmentPicker
                key={attachmentPickerKey}
                inputId="ply-attachments"
                disabled={isPosting}
                onChange={setAttachments}
            >
                <textarea id="card-ply" value={body} onChange={(event) => setBody(event.target.value)} required maxLength={2000} rows={5} />
            </AttachmentPicker>
            {error && <p className="field-error">{error}</p>}
            <button type="submit" disabled={isPosting}>{isPosting ? '投稿しています…' : 'plyを投稿'}</button>
        </form>
    );
}
