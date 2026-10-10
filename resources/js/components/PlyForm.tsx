import { useEffect, useRef, useState } from 'react';
import type { DragEvent, FormEvent } from 'react';
import csrfToken from '../lib/csrfToken';

type PendingAttachment = {
    id: string;
    file: File;
    mediaType: 'image' | 'video';
    previewUrl: string | null;
};

let pendingAttachmentSequence = 0;

type PlyFormProps = {
    cardId: string;
    initialRating: number;
    onPosted: () => Promise<void>;
};

export default function PlyForm({ cardId, initialRating, onPosted }: PlyFormProps) {
    const [rating, setRating] = useState(initialRating);
    const [body, setBody] = useState('');
    const [attachments, setAttachments] = useState<PendingAttachment[]>([]);
    const [isDraggingAttachments, setIsDraggingAttachments] = useState(false);
    const [error, setError] = useState('');
    const [isPosting, setIsPosting] = useState(false);
    const attachmentsRef = useRef(attachments);
    attachmentsRef.current = attachments;

    useEffect(() => () => {
        revokePreviewUrls(attachmentsRef.current);
    }, []);

    const addAttachments = (files: File[]) => {
        const next = files.map((file): PendingAttachment => {
            const mediaType = file.type.startsWith('video/') ? 'video' : 'image';

            return {
                id: `pending-attachment-${++pendingAttachmentSequence}`,
                file,
                mediaType,
                previewUrl: mediaType === 'image' ? URL.createObjectURL(file) : null,
            };
        });

        setAttachments((current) => [...current, ...next]);

        next.filter((attachment) => attachment.mediaType === 'video').forEach((attachment) => {
            void createVideoThumbnail(attachment.file).then((previewUrl) => {
                setAttachments((current) => {
                    if (!current.some((item) => item.id === attachment.id)) {
                        URL.revokeObjectURL(previewUrl);
                        return current;
                    }

                    return current.map((item) => item.id === attachment.id ? { ...item, previewUrl } : item);
                });
            }).catch(() => {
                // The file remains selectable even if this browser cannot decode its thumbnail.
            });
        });
    };

    const removeAttachment = (id: string) => {
        setAttachments((current) => {
            const removed = current.find((attachment) => attachment.id === id);
            if (removed?.previewUrl) URL.revokeObjectURL(removed.previewUrl);
            return current.filter((attachment) => attachment.id !== id);
        });
    };

    const postPly = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = event.currentTarget;
        setError('');
        setIsPosting(true);

        const formData = new FormData();
        formData.append('body', body);
        formData.append('rating', String(rating));
        attachments.forEach((attachment) => formData.append('attachments[]', attachment.file));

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
            setAttachments((current) => {
                revokePreviewUrls(current);
                return [];
            });
            const fileInput = form.elements.namedItem('attachments') as HTMLInputElement | null;
            if (fileInput) fileInput.value = '';
            await onPosted();
        } catch {
            alert('plyを投稿できませんでした。');
        } finally {
            setIsPosting(false);
        }
    };

    const dropAttachments = (event: DragEvent<HTMLLabelElement>) => {
        event.preventDefault();
        setIsDraggingAttachments(false);

        if (!isPosting) {
            addAttachments(Array.from(event.dataTransfer.files));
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
            <label
                className={isDraggingAttachments ? 'drop-zone is-dragging' : 'drop-zone'}
                htmlFor="ply-attachments"
                onDragEnter={(event) => {
                    event.preventDefault();
                    if (!isPosting) setIsDraggingAttachments(true);
                }}
                onDragOver={(event) => event.preventDefault()}
                onDragLeave={() => setIsDraggingAttachments(false)}
                onDrop={dropAttachments}
            >
                画像・動画を選択、またはここへドロップ (画像2枚まで、または動画1本)
                <input
                    id="ply-attachments"
                    name="attachments"
                    type="file"
                    accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
                    multiple
                    disabled={isPosting}
                    onChange={(event) => {
                        addAttachments(Array.from(event.target.files ?? []));
                        event.target.value = '';
                    }}
                />
            </label>
            {attachments.length > 0 && (
                <ul className="pending-attachments" aria-label="投稿予定の添付ファイル">
                    {attachments.map((attachment) => (
                        <li key={attachment.id}>
                            <div className="media">
                                {attachment.previewUrl
                                    ? <img src={attachment.previewUrl} alt={attachment.mediaType === 'video' ? `${attachment.file.name}の動画サムネイル` : `${attachment.file.name}のプレビュー`} />
                                    : <p>動画のサムネイルを作成しています…</p>}
                                {attachment.mediaType === 'video' && <span className="media-type">動画</span>}
                            </div>
                            <span className="name">{attachment.file.name}</span>
                            <button type="button" onClick={() => removeAttachment(attachment.id)} disabled={isPosting}>削除</button>
                        </li>
                    ))}
                </ul>
            )}
            {error && <p className="field-error">{error}</p>}
            <button type="submit" disabled={isPosting}>{isPosting ? '投稿しています…' : 'plyを投稿'}</button>
        </form>
    );
}

function revokePreviewUrls(attachments: PendingAttachment[]) {
    attachments.forEach((attachment) => {
        if (attachment.previewUrl) URL.revokeObjectURL(attachment.previewUrl);
    });
}

function createVideoThumbnail(file: File): Promise<string> {
    return new Promise((resolve, reject) => {
        const video = document.createElement('video');
        const sourceUrl = URL.createObjectURL(file);
        const requestVideoFrame = (video as unknown as {
            requestVideoFrameCallback?: (callback: () => void) => number;
        }).requestVideoFrameCallback?.bind(video);
        let frameCount = 0;
        let isSettled = false;

        const cleanUp = () => {
            video.pause();
            video.removeAttribute('src');
            video.load();
            URL.revokeObjectURL(sourceUrl);
        };
        const fail = () => {
            if (isSettled) return;
            isSettled = true;
            cleanUp();
            reject(new Error('動画のサムネイルを作成できませんでした。'));
        };
        const capture = () => {
            if (isSettled || video.videoWidth === 0 || video.videoHeight === 0) return;
            isSettled = true;

            const canvas = document.createElement('canvas');
            canvas.width = video.videoWidth;
            canvas.height = video.videoHeight;
            const context = canvas.getContext('2d');
            if (!context) {
                cleanUp();
                reject(new Error('動画のサムネイルを作成できませんでした。'));
                return;
            }

            context.drawImage(video, 0, 0, canvas.width, canvas.height);
            cleanUp();
            canvas.toBlob((blob) => {
                if (blob) resolve(URL.createObjectURL(blob));
                else reject(new Error('動画のサムネイルを作成できませんでした。'));
            }, 'image/jpeg', 0.85);
        };
        const captureSecondFrame = () => {
            requestVideoFrame?.(() => {
                frameCount += 1;
                if (frameCount >= 2) capture();
                else captureSecondFrame();
            });
        };

        video.muted = true;
        video.playsInline = true;
        video.preload = 'auto';
        video.addEventListener('error', fail, { once: true });
        video.addEventListener('ended', capture, { once: true });
        video.addEventListener('loadeddata', () => {
            if (requestVideoFrame) {
                captureSecondFrame();
                void video.play().catch(fail);
                return;
            }

            const secondFrameTime = Number.isFinite(video.duration) ? Math.min(1 / 30, video.duration) : 1 / 30;
            video.addEventListener('seeked', capture, { once: true });
            video.currentTime = secondFrameTime;
        }, { once: true });
        video.src = sourceUrl;
    });
}
