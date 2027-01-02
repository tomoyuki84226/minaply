import { useEffect, useState, type FormEvent } from 'react';
import csrfToken from '../lib/csrfToken';
import AttachmentPicker from './AttachmentPicker';

type Props = {
    endpoint: string;
    onPosted: (id: string) => Promise<void>;
};

export default function CommentComposer({ endpoint, onPosted }: Props) {
    const [open, setOpen] = useState(false);
    const [posting, setPosting] = useState(false);
    const [attachments, setAttachments] = useState<File[]>([]);
    const [error, setError] = useState('');
    const [postedId, setPostedId] = useState<string | null>(null);

    useEffect(() => {
        if (postedId !== null) {
            const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            document.getElementById(`thread-item-${postedId}`)?.scrollIntoView({
                behavior: reduceMotion ? 'instant' : 'smooth',
                block: 'center',
            });
        }
    }, [postedId]);

    const close = () => {
        if (posting) return;
        setOpen(false);
        setAttachments([]);
        setError('');
    };

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        attachments.forEach((file) => data.append('attachments[]', file));
        setPosting(true);
        setError('');
        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: data,
            });
            if (!response.ok) {
                const result = await response.json().catch(() => null) as { message?: string; errors?: Record<string, string[]> } | null;
                if (response.status === 422 && result?.errors) {
                    setError(Object.values(result.errors).flat()[0] ?? '入力内容を確認してください。');
                    return;
                }
                throw new Error(result?.message ?? 'コメントを投稿できませんでした。');
            }
            setOpen(false);
            setAttachments([]);
            try {
                const { id } = await response.json() as { id: string };
                await onPosted(id);
                setPostedId(id);
            } catch {
                alert('投稿しましたが、一覧を更新できませんでした。');
            }
        } catch (error) {
            alert(error instanceof Error ? error.message : 'コメントを投稿できませんでした。');
        } finally {
            setPosting(false);
        }
    };

    return (
        <div className="comment-composer">
            {open ? (
                <form className="ply-form" onSubmit={submit}>
                    <label htmlFor="comment-body">コメント</label>
                    <AttachmentPicker inputId="comment-attachments" disabled={posting} onChange={setAttachments}>
                        <textarea id="comment-body" name="body" required maxLength={2000} rows={5} disabled={posting} autoFocus />
                    </AttachmentPicker>
                    {error && <p className="field-error">{error}</p>}
                    <button type="submit" disabled={posting}>{posting ? '投稿中…' : '投稿する'}</button>
                    <button type="button" className="close" disabled={posting} onClick={close}>閉じる</button>
                </form>
            ) : (
                <button type="button" disabled={posting} onClick={() => setOpen(true)}>コメントを書く</button>
            )}
        </div>
    );
}
