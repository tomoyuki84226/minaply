import { Link } from 'react-router-dom';
import type { PlyComment, ReactionSummary } from '../types/link-card';
import UserAvatar from './UserAvatar';
import AutoLinkText from './AutoLinkText';
import TextLinkCards from './TextLinkCards';
import MediaAttachments from './MediaAttachments';
import ReactionButtons from './ReactionButtons';

type PlyCommentViewProps = {
    comment: PlyComment;
    canReact: boolean;
    onReactionChanged: (reactions: ReactionSummary) => void;
};

export default function PlyCommentView({ comment, canReact, onReactionChanged }: PlyCommentViewProps) {
    return (
        <article className="ply-comment-view">
            <header>
                <Link className="user" to={`/user/${encodeURIComponent(comment.user.user_id)}`}>
                    <UserAvatar user={comment.user} className="avatar" />
                    <span>{comment.user.display_name?.trim() || comment.user.user_id}</span>
                </Link>
            </header>
            <p className="body unconfirmet"><AutoLinkText text={comment.body} /></p>
            <TextLinkCards text={comment.body} />
            <MediaAttachments attachments={comment.attachments} />
            <div className="meta">
                <ReactionButtons
                    target="comment"
                    targetId={comment.id}
                    reactions={comment.reactions}
                    canReact={canReact}
                    onChanged={onReactionChanged}
                />
                <time dateTime={comment.created_at}>
                    {new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(comment.created_at))}
                </time>
            </div>
        </article>
    );
}
