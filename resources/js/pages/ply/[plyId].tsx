import { useCallback, useEffect, useState } from 'react';
import { useNavigationType, useOutletContext, useParams } from 'react-router-dom';
import LinkCardView from '../../components/LinkCardView';
import PlyCommentForm from '../../components/PlyCommentForm';
import PlyCommentView from '../../components/PlyCommentView';
import PlyView from '../../components/PlyView';
import type { DefaultLayoutContext } from '../../components/Layout/DefaultLayout';
import { cacheData, getCachedData } from '../../lib/dataCache';
import { responseMessage } from '../../lib/response';
import useAttachmentThumbnailPolling from '../../lib/useAttachmentThumbnailPolling';
import type { LinkCard, Ply, PlyComment, ReactionSummary } from '../../types/link-card';

type PlyResponse = { card: LinkCard; ply: Ply; comments: PlyComment[] };

export default function PlyPage() {
    const { plyId = '' } = useParams();
    const { currentUser } = useOutletContext<DefaultLayoutContext>();
    const shouldRestoreCache = useNavigationType() === 'POP';
    const cacheKey = `ply:${plyId}`;
    const [data, setData] = useState<PlyResponse | null>(() => (
        shouldRestoreCache ? getCachedData<PlyResponse>(cacheKey) ?? null : null
    ));
    const [isLoading, setIsLoading] = useState(data === null);

    const loadPly = useCallback(async (signal?: AbortSignal) => {
        const response = await fetch(`/api/plys/${encodeURIComponent(plyId)}`, {
            headers: { Accept: 'application/json' },
            signal,
        });
        if (!response.ok) throw new Error(await responseMessage(response));
        const loaded = await response.json() as PlyResponse;
        setData(loaded);
        cacheData(`ply:${plyId}`, loaded);
    }, [plyId]);

    useEffect(() => {
        if (shouldRestoreCache && getCachedData<PlyResponse>(cacheKey) !== undefined) return;

        const controller = new AbortController();
        setIsLoading(true);
        loadPly(controller.signal)
            .catch((error: unknown) => {
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    alert(error instanceof Error ? error.message : 'plyを読み込めませんでした。');
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) setIsLoading(false);
            });

        return () => controller.abort();
    }, [cacheKey, loadPly, shouldRestoreCache]);

    useAttachmentThumbnailPolling(
        data === null
            ? []
            : [data.ply, ...data.comments].flatMap((item) => item.attachments),
        loadPly,
    );

    const updatePlyReaction = (reactions: ReactionSummary) => {
        setData((currentData) => {
            if (currentData === null) return null;

            const updatedData = { ...currentData, ply: { ...currentData.ply, reactions } };
            cacheData(cacheKey, updatedData);

            return updatedData;
        });
    };

    const updateCommentReaction = (commentId: string, reactions: ReactionSummary) => {
        setData((currentData) => {
            if (currentData === null) return null;

            const updatedData = {
                ...currentData,
                comments: currentData.comments.map((comment) => comment.id === commentId
                    ? { ...comment, reactions }
                    : comment),
            };
            cacheData(cacheKey, updatedData);

            return updatedData;
        });
    };

    if (isLoading) return <main className="ply-page"><p>plyを読み込んでいます…</p></main>;
    if (!data) return <main className="ply-page"><p>plyが見つかりませんでした。</p></main>;

    return (
        <main className="ply-page">
            <h1>ply</h1>
            <LinkCardView card={data.card} compact to={`/card/${encodeURIComponent(data.card.id)}`} />
            <PlyView
                ply={data.ply}
                canReact={currentUser !== null}
                onReactionChanged={updatePlyReaction}
            />
            {currentUser ? (
                <section className="comment-entry" aria-labelledby="comment-entry-title">
                    <h2 id="comment-entry-title">コメントを投稿</h2>
                    <PlyCommentForm plyId={data.ply.id} onPosted={loadPly} />
                </section>
            ) : <p>コメントするにはログインが必要です。</p>}
            <section className="comment-list" aria-labelledby="comments-title">
                <h2 id="comments-title">コメント</h2>
                {data.comments.length === 0
                    ? <p>まだコメントはありません。</p>
                    : data.comments.map((comment) => (
                        <PlyCommentView
                            key={comment.id}
                            comment={comment}
                            canReact={currentUser !== null}
                            onReactionChanged={(reactions) => updateCommentReaction(comment.id, reactions)}
                        />
                    ))}
            </section>
        </main>
    );
}
