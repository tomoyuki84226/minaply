import { useState, type FormEvent } from 'react';
import csrfToken from '../lib/csrfToken';

type PlyCommentFormProps = {
    plyId: string;
    onPosted: () => Promise<void>;
};

export default function PlyCommentForm({ plyId, onPosted }: PlyCommentFormProps) {
    const [body, setBody] = useState('');
    const [error, setError] = useState('');
    const [isPosting, setIsPosting] = useState(false);

    const postComment = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setError('');
        setIsPosting(true);

        try {
            const response = await fetch(`/api/plys/${encodeURIComponent(plyId)}/comments`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ body }),
            });
            if (!response.ok) {
                const data = await response.json().catch(() => null) as { message?: string; errors?: { body?: string[] } } | null;
                setError(data?.errors?.body?.[0] ?? data?.message ?? 'コメントを投稿できませんでした。');
                return;
            }

            setBody('');
            await onPosted();
        } catch {
            alert('コメントを投稿できませんでした。');
        } finally {
            setIsPosting(false);
        }
    };

    return (
        <form className="ply-comment-form" onSubmit={postComment}>
            <label htmlFor="ply-comment">コメント</label>
            <textarea id="ply-comment" value={body} onChange={(event) => setBody(event.target.value)} required maxLength={2000} rows={5} />
            {error && <p className="field-error">{error}</p>}
            <button type="submit" disabled={isPosting}>{isPosting ? '投稿しています…' : 'コメントを投稿'}</button>
        </form>
    );
}
