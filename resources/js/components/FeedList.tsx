import { useOutletContext } from 'react-router-dom';
import type { FeedItem, Ply } from '../types/link-card';
import type { DefaultLayoutContext } from './Layout/DefaultLayout';
import LinkCardView from './LinkCardView';
import PlyView from './PlyView';

export type UpdateFeedItems = (update: (items: FeedItem[]) => FeedItem[]) => void;

export default function FeedList({ items, onChange }: { items: FeedItem[]; onChange: UpdateFeedItems }) {
    const { currentUser } = useOutletContext<DefaultLayoutContext>();
    const canModerate = currentUser?.is_moderator === true;

    function updatePly(id: string, update: (ply: Ply) => Ply) {
        onChange(current => current.map(item => item.ply.id === id ? { ...item, ply: update(item.ply) } : item));
    }

    function remove(id: string) {
        if (canModerate) {
            updatePly(id, ply => ({
                ...ply, deleted: true, is_owner: false, attachments: [], reactions: { good: 0, bad: 0, current: null },
            }));
        } else {
            onChange(current => current.filter(item => item.ply.id !== id));
        }
    }

    return (
        <div className="feed-list">
            {items.map(({ card, ply }) => (
                <article key={ply.id} className="feed-item">
                    <LinkCardView card={card} compact to={`/card/${encodeURIComponent(card.id)}`} />
                    <PlyView
                        ply={ply}
                        to={`/ply/${encodeURIComponent(ply.id)}`}
                        canReact={currentUser !== null}
                        canModerate={canModerate}
                        onReactionChanged={reactions => updatePly(ply.id, current => ({ ...current, reactions }))}
                        onDeleted={() => remove(ply.id)}
                        onAttachmentsDeleted={ids => updatePly(ply.id, current => ({
                            ...current, attachments: current.attachments.filter(attachment => !ids.includes(attachment.id)),
                        }))}
                    />
                </article>
            ))}
        </div>
    );
}
