import { Link } from 'react-router-dom';
import type { Ply, ReactionSummary } from '../types/link-card';
import UserAvatar from './UserAvatar';
import AutoLinkText from './AutoLinkText';
import TextLinkCards from './TextLinkCards';
import MediaAttachments from './MediaAttachments';
import ReactionButtons from './ReactionButtons';

type PlyViewProps = {
    ply: Ply;
    to?: string;
    canReact: boolean;
    onReactionChanged: (reactions: ReactionSummary) => void;
};

export default function PlyView({ ply, to, canReact, onReactionChanged }: PlyViewProps) {
    return (
        <article className="ply-view">
            <header>
                <Link className="user" to={`/user/${encodeURIComponent(ply.user.user_id)}`}>
                    <UserAvatar user={ply.user} className="avatar" />
                    <span>{ply.user.display_name?.trim() || ply.user.user_id}</span>
                </Link>
                <strong>評価: {ply.rating}</strong>
            </header>
            <p className="body unconfirmet"><AutoLinkText text={ply.body} /></p>
            <TextLinkCards text={ply.body} />
            <MediaAttachments attachments={ply.attachments} />
            <div className="meta">
                <ReactionButtons
                    target="ply"
                    targetId={ply.id}
                    reactions={ply.reactions}
                    canReact={canReact}
                    onChanged={onReactionChanged}
                />
                <time dateTime={ply.created_at}>
                    {new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(ply.created_at))}
                </time>
            </div>
            {to && <Link className="detail-link" to={to} aria-label="plyの詳細とコメントを表示" />}
        </article>
    );
}
