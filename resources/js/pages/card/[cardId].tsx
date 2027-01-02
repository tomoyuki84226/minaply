import { useCallback, useEffect, useState } from 'react';
import { useNavigationType, useOutletContext, useParams } from 'react-router-dom';
import LinkCardView from '../../components/LinkCardView';
import CardRating from '../../components/CardRating';
import RatingBreakdown from '../../components/RatingBreakdown';
import CommentComposer from '../../components/CommentComposer';
import PlyView from '../../components/PlyView';
import type { DefaultLayoutContext } from '../../components/Layout/DefaultLayout';
import { cacheData, clearDataCache, getCachedData } from '../../lib/dataCache';
import { responseMessage } from '../../lib/response';
import useAttachmentThumbnailPolling from '../../lib/useAttachmentThumbnailPolling';
import useDocumentTitle from '../../lib/useDocumentTitle';
import useInfiniteScroll from '../../lib/useInfiniteScroll';
import type { CursorPage, LinkCard, Ply, RatingSummary, ReactionSummary } from '../../types/link-card';

type PlysResponse = CursorPage & { rating: number | null; rating_summary: RatingSummary; comment_count: number; plys: Ply[] };

export default function CardPage() {
    const { cardId = '' } = useParams();
    const { currentUser } = useOutletContext<DefaultLayoutContext>();
    const shouldRestoreCache = useNavigationType() === 'POP';
    const cardCacheKey = `link-card:${cardId}`;
    const plysCacheKey = `card-plys:${cardId}`;
    const [initialData] = useState(() => ({
        card: shouldRestoreCache ? getCachedData<LinkCard>(cardCacheKey) : undefined,
        plys: shouldRestoreCache ? getCachedData<PlysResponse>(plysCacheKey) : undefined,
    }));
    const [card, setCard] = useState<LinkCard | null>(() => initialData.card ?? null);
    const [plyData, setPlyData] = useState<PlysResponse | null>(() => initialData.plys ?? null);
    const [isLoading, setIsLoading] = useState(() => initialData.card === undefined || initialData.plys === undefined);
    const [isLoadingMore, setIsLoadingMore] = useState(false);
    const plys = plyData?.plys ?? [];
    const rating = plyData?.rating ?? null;

    const fetchPlys = useCallback(async (cursor?: string, signal?: AbortSignal) => {
        const query = cursor ? `?cursor=${encodeURIComponent(cursor)}` : '';
        const response = await fetch(`/api/cards/${encodeURIComponent(cardId)}/plys${query}`, {
            headers: { Accept: 'application/json' },
            signal,
        });
        if (!response.ok) throw new Error(await responseMessage(response));
        return await response.json() as PlysResponse;
    }, [cardId]);

    const loadPlys = useCallback(async (signal?: AbortSignal, postedId?: string) => {
        let loaded = await fetchPlys(undefined, signal);
        const items = [...loaded.plys];
        while (postedId && !loaded.plys.some((ply) => ply.id === postedId) && loaded.next_cursor) {
            loaded = await fetchPlys(loaded.next_cursor, signal);
            items.push(...loaded.plys);
        }
        loaded = { ...loaded, plys: items };
        setPlyData(loaded);
        cacheData(plysCacheKey, loaded);
    }, [fetchPlys, plysCacheKey]);

    const refreshPlys = useCallback(async (signal?: AbortSignal) => {
        const loaded = await fetchPlys(undefined, signal);
        setPlyData((current) => {
            if (current === null) {
                cacheData(plysCacheKey, loaded);
                return loaded;
            }

            const refreshedIds = new Set(loaded.plys.map((ply) => ply.id));
            const updated = {
                ...current,
                rating: loaded.rating,
                rating_summary: loaded.rating_summary,
                comment_count: loaded.comment_count,
                plys: [...loaded.plys, ...current.plys.filter((ply) => !refreshedIds.has(ply.id))],
            };
            cacheData(plysCacheKey, updated);

            return updated;
        });
    }, [fetchPlys, plysCacheKey]);

    useEffect(() => {
        const controller = new AbortController();
        const load = async () => {
            const storedCard = shouldRestoreCache ? getCachedData<LinkCard>(cardCacheKey) : undefined;
            const storedPlys = shouldRestoreCache ? getCachedData<PlysResponse>(plysCacheKey) : undefined;

            setCard(storedCard ?? null);
            setPlyData(storedPlys ?? null);

            if (storedCard !== undefined && storedPlys !== undefined) {
                setIsLoading(false);
                return;
            }

            setIsLoading(true);
            try {
                await Promise.all([
                    storedCard === undefined
                        ? fetch(`/api/cards/${encodeURIComponent(cardId)}`, {
                            headers: { Accept: 'application/json' },
                            signal: controller.signal,
                        }).then(async (response) => {
                            if (!response.ok) throw new Error(await responseMessage(response));
                            const loadedCard = await response.json() as LinkCard;
                            setCard(loadedCard);
                            cacheData(cardCacheKey, loadedCard);
                        })
                        : Promise.resolve(),
                    storedPlys === undefined ? loadPlys(controller.signal) : Promise.resolve(),
                ]);
            } catch (error: unknown) {
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    alert(error instanceof Error ? error.message : 'カードを読み込めませんでした。');
                }
            } finally {
                if (!controller.signal.aborted) setIsLoading(false);
            }
        };

        load();
        return () => controller.abort();
    }, [cardCacheKey, cardId, loadPlys, plysCacheKey, shouldRestoreCache]);

    useAttachmentThumbnailPolling(
        plys.flatMap((ply) => ply.attachments),
        refreshPlys,
    );

    const loadMore = useCallback(async () => {
        if (plyData === null || !plyData.has_more || plyData.next_cursor === null || isLoadingMore) return;

        setIsLoadingMore(true);
        try {
            const loaded = await fetchPlys(plyData.next_cursor);
            setPlyData((current) => {
                if (current === null) return loaded;

                const existingIds = new Set(current.plys.map((ply) => ply.id));
                const updated = {
                    ...loaded,
                    rating: current.rating,
                    plys: [...current.plys, ...loaded.plys.filter((ply) => !existingIds.has(ply.id))],
                };
                cacheData(plysCacheKey, updated);

                return updated;
            });
        } catch (error: unknown) {
            alert(error instanceof Error ? error.message : '続きを読み込めませんでした。');
        } finally {
            setIsLoadingMore(false);
        }
    }, [fetchPlys, isLoadingMore, plyData, plysCacheKey]);

    const requestMore = useCallback(() => void loadMore(), [loadMore]);
    const sentinelRef = useInfiniteScroll(requestMore, plyData?.has_more === true && !isLoadingMore);

    const updatePlyReaction = (plyId: string, reactions: ReactionSummary) => {
        setPlyData((current) => {
            if (current === null) return null;

            const updated = {
                ...current,
                plys: current.plys.map((ply) => ply.id === plyId ? { ...ply, reactions } : ply),
            };
            cacheData(plysCacheKey, updated);

            return updated;
        });
    };

    const updatePly = (plyId: string, update: (ply: Ply) => Ply | null) => {
        setPlyData((current) => {
            if (current === null) return null;
            const plys = current.plys.flatMap((ply) => {
                if (ply.id !== plyId) return [ply];
                const updatedPly = update(ply);
                return updatedPly === null ? [] : [updatedPly];
            });
            const wasDeleted = current.plys.some((ply) => ply.id === plyId && !ply.deleted)
                && !plys.some((ply) => ply.id === plyId && !ply.deleted);
            const updated = { ...current, plys, comment_count: current.comment_count - Number(wasDeleted) };
            cacheData(plysCacheKey, updated);
            return updated;
        });
    };

    const title = card ? card.title || card.domain : 'カード';
    useDocumentTitle(title);

    if (isLoading) return <main className="card-page"><p>カードを読み込んでいます…</p></main>;
    if (!card) return <main className="card-page"><p>カードが見つかりませんでした。</p></main>;

    return (
        <main className="card-page">
            <h1>
                <a href={card.url} target="_blank" rel="noopener noreferrer">
                    {title}
                </a>
            </h1>
            {plyData && (
                <div className="card-summary">
                    <RatingBreakdown summary={plyData.rating_summary} />
                    <span><span role="img" aria-label="コメント">💬</span> {plyData.comment_count}件</span>
                </div>
            )}
            {(card.image_url || card.description) && (
                <LinkCardView card={card} href={card.url} showHeading={false} />
            )}
            {currentUser && (
                <section className="ply-entry" aria-labelledby="ply-entry-title">
                    <h2 id="ply-entry-title">あなたの評価</h2>
                    <CardRating cardId={card.id} rating={rating} onChanged={(value, summary) => {
                        clearDataCache();
                        setPlyData((current) => {
                            if (!current) return current;
                            const updated = {
                                ...current,
                                rating: value,
                                rating_summary: summary,
                                plys: current.plys.map((ply) => ply.user.user_id === currentUser.user_id
                                    ? { ...ply, rating: value } : ply),
                            };
                            cacheData(plysCacheKey, updated);
                            return updated;
                        });
                    }} />
                </section>
            )}
            <div className="comment-thread">
                {currentUser ? (
                    <CommentComposer key={card.id} endpoint={`/api/cards/${encodeURIComponent(card.id)}/plys`} onPosted={(id) => loadPlys(undefined, id)} />
                ) : <p>評価やコメントをするにはログインが必要です。</p>}
                <section className="ply-list" aria-labelledby="plys-title">
                    <h2 id="plys-title">ply</h2>
                    {plys.length === 0
                        ? <p>まだplyはありません。</p>
                        : plys.map((ply) => (
                            <PlyView
                                key={ply.id}
                                ply={ply}
                                to={`/ply/${encodeURIComponent(ply.id)}`}
                                canReact={currentUser !== null}
                                canModerate={currentUser?.is_moderator === true}
                                onReactionChanged={(reactions) => updatePlyReaction(ply.id, reactions)}
                                onDeleted={() => updatePly(ply.id, (current) => currentUser?.is_moderator
                                    ? { ...current, deleted: true, is_owner: false, attachments: [], reactions: { good: 0, bad: 0, current: null } }
                                    : null)}
                                onAttachmentsDeleted={(ids) => updatePly(ply.id, (current) => {
                                    const removed = new Set(ids);
                                    return { ...current, attachments: current.attachments.filter((attachment) => !removed.has(attachment.id)) };
                                })}
                            />
                        ))}
                    {plyData?.has_more && (
                        <p ref={sentinelRef} className="pagination-status" aria-live="polite">
                            {isLoadingMore ? '続きを読み込んでいます…' : ''}
                        </p>
                    )}
                </section>
            </div>
        </main>
    );
}
