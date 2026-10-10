import { useState, type FormEvent } from 'react';
import csrfToken from '../lib/csrfToken';
import AttachmentPicker from './AttachmentPicker';

type PlyCommentFormProps = {
    plyId: string;
    onPosted: () => Promise<void>;
};

export default function PlyCommentForm({ plyId, onPosted }: PlyCommentFormProps) {
    const [body, setBody] = useState('');
    const [attachments, setAttachments] = useState<File[]>([]);
    const [attachmentPickerKey, setAttachmentPickerKey] = useState(0);
    const [isPosting, setIsPosting] = useState(false);

    const postComment = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setIsPosting(true);
        const formData = new FormData();
        formData.append('body', body);
        attachments.forEach((attachment) => formData.append('attachments[]', attachment));

        try {
            const response = await fetch(`/api/plys/${encodeURIComponent(plyId)}/comments`, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: formData,
            });
            if (!response.ok) {
                const data = await response.json().catch(() => null) as { message?: string; errors?: { body?: string[] } } | null;
                alert(data?.errors?.body?.[0] ?? data?.message ?? 'コメントを投稿できませんでした。');
                return;
            }

            setBody('');
            setAttachments([]);
            setAttachmentPickerKey((key) => key + 1);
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
            <AttachmentPicker
                key={attachmentPickerKey}
                inputId="comment-attachments"
                disabled={isPosting}
                onChange={setAttachments}
            >
                <textarea id="ply-comment" value={body} onChange={(event) => setBody(event.target.value)} required maxLength={2000} rows={5} />
            </AttachmentPicker>
            <button type="submit" disabled={isPosting}>{isPosting ? '投稿しています…' : 'コメントを投稿'}</button>
        </form>
    );
}
