import { useState } from 'react';
import type { Attachment } from '../types/link-card';
import Modal from './Modal';

type MediaAttachmentsProps = {
    attachments: Attachment[];
    isSelecting?: boolean;
    selectedIds?: Set<string>;
    onSelectionChange?: (attachmentId: string, selected: boolean) => void;
};

export default function MediaAttachments({
    attachments,
    isSelecting = false,
    selectedIds = new Set(),
    onSelectionChange,
}: MediaAttachmentsProps) {
    const [selectedAttachment, setSelectedAttachment] = useState<Attachment | null>(null);

    if (attachments.length === 0) return null;

    return (
        <>
            <div className="media-attachments">
                {attachments.map((attachment) => {
                    if (attachment.status === 'failed' && attachment.media_type === 'video') {
                        return <p key={attachment.id} className="status">サムネイルを作成できませんでした。</p>;
                    }

                    const source = attachment.thumbnail_url
                        ?? (attachment.media_type === 'image' ? attachment.url : null);

                    if (!source) {
                        return <p key={attachment.id} className="status">サムネイルを処理しています…</p>;
                    }

                    return isSelecting ? (
                        <label key={attachment.id} className="selectable-attachment">
                            <input
                                type="checkbox"
                                checked={selectedIds.has(attachment.id)}
                                onChange={(event) => onSelectionChange?.(attachment.id, event.target.checked)}
                            />
                            <img
                                src={source}
                                alt={attachment.media_type === 'video' ? '添付動画のサムネイル' : '添付画像のサムネイル'}
                                loading="lazy"
                            />
                            {attachment.media_type === 'video' && <span className="media-type">動画</span>}
                        </label>
                    ) : (
                        <button
                            key={attachment.id}
                            className="thumbnail"
                            type="button"
                            aria-label={attachment.media_type === 'video' ? '動画を表示' : '元の画像を表示'}
                            onClick={() => setSelectedAttachment(attachment)}
                        >
                            <img
                                src={source}
                                alt={attachment.media_type === 'video'
                                    ? '添付動画のサムネイル'
                                    : attachment.thumbnail_url ? '添付画像のサムネイル' : '添付画像'}
                                loading="lazy"
                            />
                            {attachment.media_type === 'video' && <span className="media-type">動画</span>}
                        </button>
                    );
                })}
            </div>
            <Modal
                className="media-viewer"
                isOpen={selectedAttachment !== null}
                onClose={() => setSelectedAttachment(null)}
                title={selectedAttachment?.media_type === 'video' ? '動画' : '画像'}
            >
                {selectedAttachment?.media_type === 'image' && (
                    <img src={selectedAttachment.url} alt="添付画像" />
                )}
                {selectedAttachment?.media_type === 'video' && (
                    <video autoPlay controls preload="metadata" poster={selectedAttachment.thumbnail_url ?? undefined}>
                        <source src={selectedAttachment.url} type={selectedAttachment.mime_type} />
                        動画を再生できません。
                    </video>
                )}
            </Modal>
        </>
    );
}
