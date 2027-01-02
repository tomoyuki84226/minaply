import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate, useNavigationType, useOutletContext, useParams } from 'react-router-dom';
import LinkCardView from '../../components/LinkCardView';
import CommentComposer from '../../components/CommentComposer';
import PlyCommentView from '../../components/PlyCommentView';
import PlyView from '../../components/PlyView';
import UserAvatar from '../../components/UserAvatar';
import type { DefaultLayoutContext } from '../../components/Layout/DefaultLayout';
import { cacheData, deleteCachedData, getCachedData } from '../../lib/dataCache';
import { responseMessage } from '../../lib/response';
import useAttachmentThumbnailPolling from '../../lib/useAttachmentThumbnailPolling';
import useDocumentTitle from '../../lib/useDocumentTitle';
import useInfiniteScroll from '../../lib/useInfiniteScroll';
import type { CursorPage, LinkCard, Ply, PlyComment, ReactionSummary } from '../../types/link-card';

type PlyResponse = CursorPage & { card: LinkCard; ply: Ply; comments: PlyComment[] };

export default function PlyPage() {
    const { plyId = '' } = useParams();
    const { currentUser } = useOutletContext<DefaultLayoutContext>();
    const navigate = useNavigate();
    const shouldRestoreCache = useNavigationType() === 'POP';
    const cacheKey = `ply:${plyId}`;
    const [data, setData] = useState<PlyResponse | null>(() => (
        shouldRestoreCache ? getCachedData<PlyResponse>(cacheKey) ?? null : null
    ));
    const [isLoading, setIsLoading] = useState(data === null);
    const [isLoadingMore, setIsLoadingMore] = useState(false);
    const user = data?.ply.user;
    const userName = user?.display_name?.trim() || user?.user_id;
    const cardTitle = data && (data.card.title || data.card.domain);
    useDocumentTitle(data ? `「${cardTitle}」への${userName}の投稿` : 'ply');

    const fetchPly = useCallback(async (cursor?: string, signal?: AbortSignal) => {
        const query = cursor ? `?cursor=${encodeURIComponent(cursor)}` : '';
        const response = await fetch(`/api/plys/${encodeURIComponent(plyId)}${query}`, {
            headers: { Accept: 'application/json' },
            signal,
        });
        if (!response.ok) throw new Error(await responseMessage(response));
        return await response.json() as PlyResponse;
    }, [plyId]);

    const loadPly = useCallback(async (signal?: AbortSignal, postedId?: string) => {
        let loaded = await fetchPly(undefined, signal);
        const items = [...loaded.comments];
        while (postedId && !loaded.comments.some((comment) => comment.id === postedId) && loaded.next_cursor) {
            loaded = await fetchPly(loaded.next_cursor, signal);
            items.push(...loaded.comments);
        }
        loaded = { ...loaded, comments: items };
        setData(loaded);
        cacheData(cacheKey, loaded);
    }, [cacheKey, fetchPly]);

    const refreshPly = useCallback(async (signal?: AbortSignal) => {
        const loaded = await fetchPly(undefined, signal);
        setData((current) => {
            if (current === null) {
                cacheData(cacheKey, loaded);
                return loaded;
            }

            const refreshedIds = new Set(loaded.comments.map((comment) => comment.id));
            const updated = {
                ...current,
                card: loaded.card,
                ply: loaded.ply,
                comments: [...loaded.comments, ...current.comments.filter((comment) => !refreshedIds.has(comment.id))],
            };
            cacheData(cacheKey, updated);

            return updated;
        });
    }, [cacheKey, fetchPly]);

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
        refreshPly,
    );

    const loadMore = useCallback(async () => {
        if (data === null || !data.has_more || data.next_cursor === null || isLoadingMore) return;

        setIsLoadingMore(true);
        try {
            const loaded = await fetchPly(data.next_cursor);
            setData((current) => {
                if (current === null) return loaded;

                const existingIds = new Set(current.comments.map((comment) => comment.id));
                const updated = {
                    ...current,
                    next_cursor: loaded.next_cursor,
                    has_more: loaded.has_more,
                    comments: [...current.comments, ...loaded.comments.filter((comment) => !existingIds.has(comment.id))],
                };
                cacheData(cacheKey, updated);

                return updated;
            });
        } catch (error: unknown) {
            alert(error instanceof Error ? error.message : 'コメントの続きを読み込めませんでした。');
        } finally {
            setIsLoadingMore(false);
        }
    }, [cacheKey, data, fetchPly, isLoadingMore]);

    const requestMore = useCallback(() => void loadMore(), [loadMore]);
    const sentinelRef = useInfiniteScroll(requestMore, data?.has_more === true && !isLoadingMore);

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

    const updatePlyAttachments = (attachmentIds: string[]) => {
        const removed = new Set(attachmentIds);
        setData((current) => {
            if (current === null) return null;
            const updated = { ...current, ply: { ...current.ply, attachments: current.ply.attachments.filter((attachment) => !removed.has(attachment.id)) } };
            cacheData(cacheKey, updated);
            return updated;
        });
    };

    const deletePly = () => {
        deleteCachedData('feed');
        if (data) deleteCachedData(`card-plys:${data.card.id}`);
        if (currentUser?.is_moderator) {
            setData((current) => {
                if (current === null) return null;
                const updated = { ...current, ply: { ...current.ply, deleted: true, is_owner: false, attachments: [], reactions: { good: 0, bad: 0, current: null } } };
                cacheData(cacheKey, updated);
                return updated;
            });
            return;
        }
        deleteCachedData(cacheKey);
        if (data) navigate(`/card/${encodeURIComponent(data.card.id)}`, { replace: true });
    };

    const updateComment = (commentId: string, update: (comment: PlyComment) => PlyComment | null) => {
        setData((current) => {
            if (current === null) return null;
            let ply = current.ply;
            const comments = current.comments.flatMap((comment) => {
                if (comment.id !== commentId) return [comment];
                const updatedComment = update(comment);
                if (!comment.deleted && (updatedComment === null || updatedComment.deleted)) {
                    ply = { ...ply, comment_count: Math.max(0, ply.comment_count - 1) };
                }
                return updatedComment === null ? [] : [updatedComment];
            });
            const updated = { ...current, ply, comments };
            cacheData(cacheKey, updated);
            return updated;
        });
    };

    if (isLoading) return <main className="ply-page"><p>plyを読み込んでいます…</p></main>;
    if (!data || !user) return <main className="ply-page"><p>plyが見つかりませんでした。</p></main>;

    return (
        <main className="ply-page">
            <h1>
                「{cardTitle}」への
                <Link className="user" to={`/user/${encodeURIComponent(user.user_id)}`}>
                    {user.avatar_url && <UserAvatar user={user} className="avatar" />}
                    {userName}
                </Link>
                の投稿
            </h1>
            <LinkCardView card={data.card} compact to={`/card/${encodeURIComponent(data.card.id)}`} />
            <PlyView
                ply={data.ply}
                canReact={currentUser !== null}
                canModerate={currentUser?.is_moderator === true}
                onReactionChanged={updatePlyReaction}
                onDeleted={deletePly}
                onAttachmentsDeleted={updatePlyAttachments}
            />
            <div className="comment-thread">
                {currentUser && !data.ply.deleted ? (
                    <CommentComposer key={data.ply.id} endpoint={`/api/plys/${encodeURIComponent(data.ply.id)}/comments`} onPosted={(id) => loadPly(undefined, id)} />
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
                                canModerate={currentUser?.is_moderator === true}
                                onReactionChanged={(reactions) => updateCommentReaction(comment.id, reactions)}
                                onDeleted={() => updateComment(comment.id, (current) => currentUser?.is_moderator
                                    ? { ...current, deleted: true, is_owner: false, attachments: [], reactions: { good: 0, bad: 0, current: null } }
                                    : null)}
                                onAttachmentsDeleted={(ids) => updateComment(comment.id, (current) => {
                                    const removed = new Set(ids);
                                    return { ...current, attachments: current.attachments.filter((attachment) => !removed.has(attachment.id)) };
                                })}
                            />
                        ))}
                    {data.has_more && (
                        <p ref={sentinelRef} className="pagination-status" aria-live="polite">
                            {isLoadingMore ? 'コメントの続きを読み込んでいます…' : ''}
                        </p>
                    )}
                </section>
            </div>
        </main>
    );
}
