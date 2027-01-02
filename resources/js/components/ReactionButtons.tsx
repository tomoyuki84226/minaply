import { useState } from 'react';
import csrfToken from '../lib/csrfToken';
import { responseMessage } from '../lib/response';
import type { ReactionSummary, ReactionValue } from '../types/link-card';

type ReactionButtonsProps = {
    target: 'ply' | 'comment';
    targetId: string;
    reactions: ReactionSummary;
    commentCount?: number;
    canReact: boolean;
    onChanged: (reactions: ReactionSummary) => void;
};

export default function ReactionButtons({ target, targetId, reactions, commentCount = 0, canReact, onChanged }: ReactionButtonsProps) {
    const [isUpdating, setIsUpdating] = useState(false);

    const updateReaction = async (selected: ReactionValue) => {
        if (!canReact || isUpdating) return;

        setIsUpdating(true);
        const reaction = reactions.current === selected ? null : selected;
        const path = target === 'ply'
            ? `/api/plys/${encodeURIComponent(targetId)}/reaction`
            : `/api/ply-comments/${encodeURIComponent(targetId)}/reaction`;

        try {
            const response = await fetch(path, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({ reaction }),
            });
            if (!response.ok) throw new Error(await responseMessage(response));
            onChanged(await response.json() as ReactionSummary);
        } catch (error: unknown) {
            alert(error instanceof Error ? error.message : '評価を更新できませんでした。');
        } finally {
            setIsUpdating(false);
        }
    };

    return (
        <div className="reaction-buttons" aria-label="投稿の評価">
            <button
                type="button"
                aria-label={`good ${reactions.good}件`}
                aria-pressed={reactions.current === 'good'}
                title={canReact ? 'good' : '評価するにはログインが必要です'}
                disabled={!canReact || isUpdating}
                onClick={() => updateReaction('good')}
            >
                <span aria-hidden="true">👍️</span> {reactions.good}
            </button>
            <button
                type="button"
                aria-label={`bad ${reactions.bad}件`}
                aria-pressed={reactions.current === 'bad'}
                title={canReact ? 'bad' : '評価するにはログインが必要です'}
                disabled={!canReact || isUpdating}
                onClick={() => updateReaction('bad')}
            >
                <span aria-hidden="true">👎️</span> {reactions.bad}
            </button>
            {commentCount > 0 && (
                <span><span role="img" aria-label="コメント">💬</span>{commentCount}</span>
            )}
        </div>
    );
}
