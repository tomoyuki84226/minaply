import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import csrfToken from '../lib/csrfToken';
import { responseMessage } from '../lib/response';
import type { Ply, ReactionSummary } from '../types/link-card';
import UserAvatar from './UserAvatar';
import AutoLinkText from './AutoLinkText';
import TextLinkCards from './TextLinkCards';
import MediaAttachments from './MediaAttachments';
import ReactionButtons from './ReactionButtons';
import RatingStars from './RatingStars';

type PlyViewProps = {
    ply: Ply;
    to?: string;
    canReact: boolean;
    canModerate: boolean;
    onReactionChanged: (reactions: ReactionSummary) => void;
    onDeleted: () => void;
    onAttachmentsDeleted: (attachmentIds: string[]) => void;
};

export default function PlyView({ ply, to, canReact, canModerate, onReactionChanged, onDeleted, onAttachmentsDeleted }: PlyViewProps) {
    const [isMenuOpen, setIsMenuOpen] = useState(false);
    const [isSelectingAttachments, setIsSelectingAttachments] = useState(false);
    const [selectedAttachmentIds, setSelectedAttachmentIds] = useState<Set<string>>(new Set());
    const [isDeleting, setIsDeleting] = useState(false);
    const menuRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!isMenuOpen) return;
        const closeMenu = (event: PointerEvent) => {
            if (event.target instanceof Node && !menuRef.current?.contains(event.target)) setIsMenuOpen(false);
        };
        document.addEventListener('pointerdown', closeMenu);
        return () => document.removeEventListener('pointerdown', closeMenu);
    }, [isMenuOpen]);

    if (ply.deleted) {
        if (!canModerate) return null;
        return (
            <article className="ply-view deleted">
                <details>
                    <summary>削除されています</summary>
                    <header>
                        <Link className="user" to={`/user/${encodeURIComponent(ply.user.user_id)}`}>
                            <UserAvatar user={ply.user} className="avatar" />
                            <span>{ply.user.display_name?.trim() || ply.user.user_id}</span>
                        </Link>
                        {ply.rating !== null && <RatingStars rating={ply.rating} />}
                    </header>
                    <p className="body unconfirmet"><AutoLinkText text={ply.body} /></p>
                    <time dateTime={ply.created_at}>{formatDate(ply.created_at)}</time>
                </details>
            </article>
        );
    }

    const remove = async () => {
        if (!window.confirm('このplyを削除しますか?')) return;
        setIsDeleting(true);
        try {
            const response = await fetch(`/api/plys/${encodeURIComponent(ply.id)}`, {
                method: 'DELETE', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken() },
            });
            if (!response.ok) throw new Error(await responseMessage(response));
            onDeleted();
        } catch (error: unknown) {
            alert(error instanceof Error ? error.message : 'plyを削除できませんでした。');
        } finally { setIsDeleting(false); }
    };

    const removeAttachments = async () => {
        if (selectedAttachmentIds.size === 0 || !window.confirm('選択した添付ファイルを削除しますか?')) return;
        setIsDeleting(true);
        try {
            const attachmentIds = Array.from(selectedAttachmentIds);
            const response = await fetch(`/api/plys/${encodeURIComponent(ply.id)}/attachments`, {
                method: 'DELETE', credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify({ attachment_ids: attachmentIds }),
            });
            if (!response.ok) throw new Error(await responseMessage(response));
            onAttachmentsDeleted(attachmentIds);
            setSelectedAttachmentIds(new Set());
            setIsSelectingAttachments(false);
        } catch (error: unknown) {
            alert(error instanceof Error ? error.message : '添付ファイルを削除できませんでした。');
        } finally { setIsDeleting(false); }
    };

    return (
        <article id={`thread-item-${ply.id}`} className="ply-view">
            <header>
                <Link className="user" to={`/user/${encodeURIComponent(ply.user.user_id)}`}><UserAvatar user={ply.user} className="avatar" /><span>{ply.user.display_name?.trim() || ply.user.user_id}</span></Link>
                {ply.rating !== null && <RatingStars rating={ply.rating} />}
            </header>
            {(ply.is_owner || canModerate) && (
                <div ref={menuRef} className="content-menu">
                    <button type="button" className="menu" aria-label="plyメニュー" aria-expanded={isMenuOpen} onClick={() => setIsMenuOpen((open) => !open)}>⋯</button>
                    {isMenuOpen && <div className="popup">{ply.attachments.length > 0 && <button type="button" onClick={() => { setIsMenuOpen(false); setIsSelectingAttachments(true); }}>添付ファイルを削除</button>}<button type="button" disabled={isDeleting} onClick={() => { setIsMenuOpen(false); void remove(); }}>削除</button></div>}
                </div>
            )}
            <p className="body unconfirmet"><AutoLinkText text={ply.body} /></p>
            <TextLinkCards text={ply.body} />
            <MediaAttachments attachments={ply.attachments} isSelecting={isSelectingAttachments} selectedIds={selectedAttachmentIds} onSelectionChange={(id, selected) => setSelectedAttachmentIds((current) => { const next = new Set(current); if (selected) next.add(id); else next.delete(id); return next; })} />
            {isSelectingAttachments && <div className="attachment-delete-actions"><button type="button" disabled={selectedAttachmentIds.size === 0 || isDeleting} onClick={() => void removeAttachments()}>選択した添付ファイルを削除</button><button type="button" disabled={isDeleting} onClick={() => { setSelectedAttachmentIds(new Set()); setIsSelectingAttachments(false); }}>閉じる</button></div>}
            <div className="meta">
                <ReactionButtons target="ply" targetId={ply.id} reactions={ply.reactions} commentCount={ply.comment_count} canReact={canReact} onChanged={onReactionChanged} />
                <time dateTime={ply.created_at}>{formatDate(ply.created_at)}</time>
            </div>
            {to && <Link className="detail-link" to={to} aria-label="plyの詳細とコメントを表示" />}
        </article>
    );
}

function formatDate(value: string): string {
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
}
