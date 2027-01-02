import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import csrfToken from '../lib/csrfToken';
import { responseMessage } from '../lib/response';
import type { PlyComment, ReactionSummary } from '../types/link-card';
import UserAvatar from './UserAvatar';
import AutoLinkText from './AutoLinkText';
import TextLinkCards from './TextLinkCards';
import MediaAttachments from './MediaAttachments';
import ReactionButtons from './ReactionButtons';

type Props = {
    comment: PlyComment;
    canReact: boolean;
    canModerate: boolean;
    onReactionChanged: (reactions: ReactionSummary) => void;
    onDeleted: () => void;
    onAttachmentsDeleted: (attachmentIds: string[]) => void;
};

export default function PlyCommentView({ comment, canReact, canModerate, onReactionChanged, onDeleted, onAttachmentsDeleted }: Props) {
    const [isMenuOpen, setIsMenuOpen] = useState(false);
    const [isSelecting, setIsSelecting] = useState(false);
    const [selectedIds, setSelectedIds] = useState<Set<string>>(new Set());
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

    if (comment.deleted) {
        if (!canModerate) return null;
        return <article className="ply-comment-view deleted"><details><summary>削除されています</summary><header><Link className="user" to={`/user/${encodeURIComponent(comment.user.user_id)}`}><UserAvatar user={comment.user} className="avatar" /><span>{comment.user.display_name?.trim() || comment.user.user_id}</span></Link></header><p className="body unconfirmet"><AutoLinkText text={comment.body} /></p><time dateTime={comment.created_at}>{formatDate(comment.created_at)}</time></details></article>;
    }

    const remove = async (attachments: boolean) => {
        if (!window.confirm(attachments ? '選択した添付ファイルを削除しますか?' : 'このコメントを削除しますか?')) return;
        setIsDeleting(true);
        try {
            const ids = Array.from(selectedIds);
            const response = await fetch(`/api/ply-comments/${encodeURIComponent(comment.id)}${attachments ? '/attachments' : ''}`, {
                method: 'DELETE', credentials: 'same-origin',
                headers: { Accept: 'application/json', ...(attachments ? { 'Content-Type': 'application/json' } : {}), 'X-CSRF-TOKEN': csrfToken() },
                body: attachments ? JSON.stringify({ attachment_ids: ids }) : undefined,
            });
            if (!response.ok) throw new Error(await responseMessage(response));
            if (attachments) { onAttachmentsDeleted(ids); setSelectedIds(new Set()); setIsSelecting(false); } else onDeleted();
        } catch (error: unknown) {
            alert(error instanceof Error ? error.message : 'コメントを削除できませんでした。');
        } finally { setIsDeleting(false); }
    };

    return (
        <article id={`thread-item-${comment.id}`} className="ply-comment-view">
            <header><Link className="user" to={`/user/${encodeURIComponent(comment.user.user_id)}`}><UserAvatar user={comment.user} className="avatar" /><span>{comment.user.display_name?.trim() || comment.user.user_id}</span></Link></header>
            {(comment.is_owner || canModerate) && <div ref={menuRef} className="content-menu"><button type="button" className="menu" aria-label="コメントメニュー" aria-expanded={isMenuOpen} onClick={() => setIsMenuOpen((open) => !open)}>⋯</button>{isMenuOpen && <div className="popup">{comment.attachments.length > 0 && <button type="button" onClick={() => { setIsMenuOpen(false); setIsSelecting(true); }}>添付ファイルを削除</button>}<button type="button" disabled={isDeleting} onClick={() => { setIsMenuOpen(false); void remove(false); }}>削除</button></div>}</div>}
            <p className="body unconfirmet"><AutoLinkText text={comment.body} /></p><TextLinkCards text={comment.body} />
            <MediaAttachments attachments={comment.attachments} isSelecting={isSelecting} selectedIds={selectedIds} onSelectionChange={(id, selected) => setSelectedIds((current) => { const next = new Set(current); if (selected) next.add(id); else next.delete(id); return next; })} />
            {isSelecting && <div className="attachment-delete-actions"><button type="button" disabled={selectedIds.size === 0 || isDeleting} onClick={() => void remove(true)}>選択した添付ファイルを削除</button><button type="button" disabled={isDeleting} onClick={() => { setSelectedIds(new Set()); setIsSelecting(false); }}>閉じる</button></div>}
            <div className="meta"><ReactionButtons target="comment" targetId={comment.id} reactions={comment.reactions} canReact={canReact} onChanged={onReactionChanged} /><time dateTime={comment.created_at}>{formatDate(comment.created_at)}</time></div>
        </article>
    );
}

function formatDate(value: string): string {
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
}
