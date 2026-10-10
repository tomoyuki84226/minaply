import { Link } from 'react-router-dom';
import type { Ply } from '../types/link-card';
import UserAvatar from './UserAvatar';
import AutoLinkText from './AutoLinkText';
import TextLinkCards from './TextLinkCards';

type PlyViewProps = {
    ply: Ply;
    to?: string;
};

export default function PlyView({ ply, to }: PlyViewProps) {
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
            {ply.attachments.length > 0 && (
                <div className="attachments">
                    {ply.attachments.map((attachment) => attachment.media_type === 'video'
                        ? <video key={attachment.id} src={attachment.url} controls preload="metadata" />
                        : <img key={attachment.id} src={attachment.url} alt="plyの添付画像" loading="lazy" />)}
                </div>
            )}
            <time dateTime={ply.created_at}>
                {new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(ply.created_at))}
            </time>
            {to && <Link className="detail-link" to={to} aria-label="plyの詳細とコメントを表示" />}
        </article>
    );
}
