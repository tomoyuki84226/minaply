import { useEffect, useRef, useState } from 'react';
import type { DragEvent } from 'react';

type PendingAttachment = {
    id: string;
    file: File;
    mediaType: 'image' | 'video';
    previewUrl: string | null;
};

type AttachmentPickerProps = {
    inputId: string;
    disabled: boolean;
    onChange: (files: File[]) => void;
};

let pendingAttachmentSequence = 0;

export default function AttachmentPicker({ inputId, disabled, onChange }: AttachmentPickerProps) {
    const [attachments, setAttachments] = useState<PendingAttachment[]>([]);
    const [isDragging, setIsDragging] = useState(false);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const attachmentsRef = useRef(attachments);
    attachmentsRef.current = attachments;
    const isLimitReached = attachments.some((attachment) => attachment.mediaType === 'video')
        || attachments.length >= 2;

    useEffect(() => () => revokePreviewUrls(attachmentsRef.current), []);

    const updateAttachments = (next: PendingAttachment[]) => {
        setAttachments(next);
        onChange(next.map((attachment) => attachment.file));
    };

    const addAttachments = (files: File[]) => {
        if (disabled || isLimitReached) return;

        const next = selectAttachments(files, attachments).map((file): PendingAttachment => {
            const mediaType = file.type.startsWith('video/') ? 'video' : 'image';

            return {
                id: `pending-attachment-${++pendingAttachmentSequence}`,
                file,
                mediaType,
                previewUrl: mediaType === 'image' ? URL.createObjectURL(file) : null,
            };
        });

        updateAttachments([...attachments, ...next]);
        next.filter((attachment) => attachment.mediaType === 'video').forEach((attachment) => {
            void createVideoThumbnail(attachment.file).then((previewUrl) => {
                setAttachments((current) => {
                    if (!current.some((item) => item.id === attachment.id)) {
                        URL.revokeObjectURL(previewUrl);
                        return current;
                    }

                    return current.map((item) => item.id === attachment.id ? { ...item, previewUrl } : item);
                });
            }).catch(() => undefined);
        });
    };

    const removeAttachment = (id: string) => {
        const removed = attachments.find((attachment) => attachment.id === id);
        if (removed?.previewUrl) URL.revokeObjectURL(removed.previewUrl);
        updateAttachments(attachments.filter((attachment) => attachment.id !== id));
    };

    const dropAttachments = (event: DragEvent<HTMLElement>) => {
        event.preventDefault();
        setIsDragging(false);
        addAttachments(Array.from(event.dataTransfer.files));
    };

    return (
        <section
            className={isDragging ? 'attachment-picker is-dragging' : 'attachment-picker'}
            aria-label="添付ファイル"
            onDragEnter={(event) => {
                event.preventDefault();
                if (!disabled && !isLimitReached) setIsDragging(true);
            }}
            onDragOver={(event) => event.preventDefault()}
            onDragLeave={() => setIsDragging(false)}
            onDrop={dropAttachments}
        >
            {attachments.length > 0 && (
                <ul className="items" aria-label="投稿予定の添付ファイル">
                    {attachments.map((attachment) => (
                        <li key={attachment.id}>
                            <div className="media">
                                {attachment.previewUrl
                                    ? <img src={attachment.previewUrl} alt={attachment.mediaType === 'video' ? `${attachment.file.name}の動画サムネイル` : `${attachment.file.name}のプレビュー`} />
                                    : <p>動画のサムネイルを作成しています…</p>}
                                {attachment.mediaType === 'video' && <span className="media-type">動画</span>}
                                <button type="button" onClick={() => removeAttachment(attachment.id)} disabled={disabled}>削除</button>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <input
                ref={fileInputRef}
                id={inputId}
                className="file-input"
                type="file"
                accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"
                multiple
                disabled={disabled || isLimitReached}
                onChange={(event) => {
                    addAttachments(Array.from(event.target.files ?? []));
                    event.target.value = '';
                }}
            />
            <button
                type="button"
                className="add-attachment"
                disabled={disabled || isLimitReached}
                onClick={() => fileInputRef.current?.click()}
            >
                画像・動画を追加
            </button>
        </section>
    );
}

function selectAttachments(files: File[], current: PendingAttachment[]): File[] {
    const supportedFiles = files.filter((file) => [
        'image/jpeg',
        'image/png',
        'image/webp',
        'video/mp4',
        'video/webm',
    ].includes(file.type));

    if (current.some((attachment) => attachment.mediaType === 'video') || current.length >= 2) return [];
    if (current.length === 0 && supportedFiles[0]?.type.startsWith('video/')) return [supportedFiles[0]];

    return supportedFiles.filter((file) => file.type.startsWith('image/')).slice(0, 2 - current.length);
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

        video.muted = true;
        video.playsInline = true;
        video.preload = 'auto';
        video.addEventListener('error', fail, { once: true });
        video.addEventListener('loadeddata', () => {
            const previewTime = Number.isFinite(video.duration) ? Math.min(1, video.duration / 2) : 1;
            video.addEventListener('seeked', capture, { once: true });
            video.currentTime = previewTime;
        }, { once: true });
        video.src = sourceUrl;
    });
}
