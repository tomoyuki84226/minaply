import { useCallback, useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { useNavigate, useNavigationType, useOutletContext } from 'react-router-dom';
import LinkCardView from '../components/LinkCardView';
import PlyView from '../components/PlyView';
import type { DefaultLayoutContext } from '../components/Layout/DefaultLayout';
import csrfToken from '../lib/csrfToken';
import { cacheData, getCachedData } from '../lib/dataCache';
import { responseMessage } from '../lib/response';
import useAttachmentThumbnailPolling from '../lib/useAttachmentThumbnailPolling';
import useInfiniteScroll from '../lib/useInfiniteScroll';
import type { CursorPage, FeedItem, LinkCard, ReactionSummary } from '../types/link-card';

const feedCacheKey = 'feed';
type FeedResponse = CursorPage & { items: FeedItem[] };
const emptyFeed: FeedResponse = { items: [], next_cursor: null, has_more: false };

export default function HomePage() {
    const { currentUser } = useOutletContext<DefaultLayoutContext>();
    const navigate = useNavigate();
    const navigationType = useNavigationType();
    const shouldRestoreCache = navigationType === 'POP';
    const [feed, setFeed] = useState<FeedResponse>(() => (
        shouldRestoreCache ? getCachedData<FeedResponse>(feedCacheKey) ?? emptyFeed : emptyFeed
    ));
    const [url, setUrl] = useState('');
    const [urlError, setUrlError] = useState('');
    const [isRegistering, setIsRegistering] = useState(false);
    const [isLoadingMore, setIsLoadingMore] = useState(false);

    const fetchFeed = useCallback(async (cursor?: string, signal?: AbortSignal) => {
        const query = cursor ? `?cursor=${encodeURIComponent(cursor)}` : '';
        const response = await fetch(`/api/feed${query}`, { headers: { Accept: 'application/json' }, signal });
        if (!response.ok) throw new Error(await responseMessage(response));
        return await response.json() as FeedResponse;
    }, []);

    const loadFeed = useCallback(async (signal?: AbortSignal) => {
        const loaded = await fetchFeed(undefined, signal);
        setFeed(loaded);
        cacheData(feedCacheKey, loaded);
    }, [fetchFeed]);

    const refreshFeed = useCallback(async (signal?: AbortSignal) => {
        const loaded = await fetchFeed(undefined, signal);
        setFeed((current) => {
            const refreshedIds = new Set(loaded.items.map((item) => item.ply.id));
            const updated = {
                ...current,
                items: [...loaded.items, ...current.items.filter((item) => !refreshedIds.has(item.ply.id))],
            };
            cacheData(feedCacheKey, updated);

            return updated;
        });
    }, [fetchFeed]);

    useEffect(() => {
        if (shouldRestoreCache && getCachedData<FeedResponse>(feedCacheKey) !== undefined) {
            return;
        }

        const controller = new AbortController();

        loadFeed(controller.signal).catch((error: unknown) => {
            if (!(error instanceof DOMException && error.name === 'AbortError')) {
                alert(error instanceof Error ? error.message : '投稿を読み込めませんでした。');
            }
        });

        return () => controller.abort();
    }, [loadFeed, shouldRestoreCache]);

    useAttachmentThumbnailPolling(
        feed.items.flatMap((item) => item.ply.attachments),
        refreshFeed,
    );

    const loadMore = useCallback(async () => {
        if (!feed.has_more || feed.next_cursor === null || isLoadingMore) return;

        setIsLoadingMore(true);
        try {
            const loaded = await fetchFeed(feed.next_cursor);
            setFeed((current) => {
                const existingIds = new Set(current.items.map((item) => item.ply.id));
                const updated = {
                    ...loaded,
                    items: [...current.items, ...loaded.items.filter((item) => !existingIds.has(item.ply.id))],
                };
                cacheData(feedCacheKey, updated);

                return updated;
            });
        } catch (error: unknown) {
            alert(error instanceof Error ? error.message : '続きを読み込めませんでした。');
        } finally {
            setIsLoadingMore(false);
        }
    }, [feed.has_more, feed.next_cursor, fetchFeed, isLoadingMore]);

    const requestMore = useCallback(() => void loadMore(), [loadMore]);
    const sentinelRef = useInfiniteScroll(requestMore, feed.has_more && !isLoadingMore);

    const updatePlyReaction = (plyId: string, reactions: ReactionSummary) => {
        setFeed((current) => {
            const updated = {
                ...current,
                items: current.items.map((item) => item.ply.id === plyId
                    ? { ...item, ply: { ...item.ply, reactions } }
                    : item),
            };
            cacheData(feedCacheKey, updated);

            return updated;
        });
    };

    const updateDeletedPly = (plyId: string) => {
        setFeed((current) => {
            const updated = {
                ...current,
                items: currentUser?.is_moderator
                    ? current.items.map((item) => item.ply.id === plyId
                        ? { ...item, ply: { ...item.ply, deleted: true, is_owner: false, attachments: [], reactions: { good: 0, bad: 0, current: null } } }
                        : item)
                    : current.items.filter((item) => item.ply.id !== plyId),
            };
            cacheData(feedCacheKey, updated);
            return updated;
        });
    };

    const removePlyAttachments = (plyId: string, attachmentIds: string[]) => {
        setFeed((current) => {
            const removed = new Set(attachmentIds);
            const updated = { ...current, items: current.items.map((item) => item.ply.id === plyId ? { ...item, ply: { ...item.ply, attachments: item.ply.attachments.filter((attachment) => !removed.has(attachment.id)) } } : item) };
            cacheData(feedCacheKey, updated);
            return updated;
        });
    };

    const registerCard = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setUrlError('');
        setIsRegistering(true);

        try {
            const response = await fetch('/api/cards', {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                body: JSON.stringify({ url }),
            });
            if (!response.ok) {
                const data = await response.json().catch(() => null) as { message?: string; errors?: { url?: string[] } } | null;
                setUrlError(data?.errors?.url?.[0] ?? data?.message ?? 'URLを登録できませんでした。');
                return;
            }
            const card = await response.json() as LinkCard;
            navigate(`/card/${encodeURIComponent(card.id)}`);
        } catch {
            alert('URLを登録できませんでした。');
        } finally {
            setIsRegistering(false);
        }
    };

    return (
        <main className="home-page">
            <section className="url-registration" aria-labelledby="url-registration-title">
                <h2 id="url-registration-title">URLからカードを作成</h2>
                {currentUser ? (
                    <form onSubmit={registerCard}>
                        <label htmlFor="card-url">URL</label>
                        <input id="card-url" type="url" value={url} onChange={(event) => setUrl(event.target.value)} required maxLength={2048} />
                        {urlError && <p className="field-error">{urlError}</p>}
                        <button type="submit" disabled={isRegistering}>{isRegistering ? '取得しています…' : 'カード情報を取得'}</button>
                    </form>
                ) : <p>カードの登録とplyの投稿にはログインが必要です。</p>}
            </section>

            <section className="timeline" aria-labelledby="timeline-title">
                <h2 id="timeline-title">新着ply</h2>
                {feed.items.length === 0 ? <p>まだplyはありません。</p> : (
                    <div className="feed-list">
                        {feed.items.map((item) => (
                            <article key={item.ply.id} className="feed-item">
                                <LinkCardView card={item.card} compact to={`/card/${encodeURIComponent(item.card.id)}`} />
                                <PlyView
                                    ply={item.ply}
                                    to={`/ply/${encodeURIComponent(item.ply.id)}`}
                                    canReact={currentUser !== null}
                                    canModerate={currentUser?.is_moderator === true}
                                    onReactionChanged={(reactions) => updatePlyReaction(item.ply.id, reactions)}
                                    onDeleted={() => updateDeletedPly(item.ply.id)}
                                    onAttachmentsDeleted={(ids) => removePlyAttachments(item.ply.id, ids)}
                                />
                            </article>
                        ))}
                    </div>
                )}
                {feed.has_more && (
                    <p ref={sentinelRef} className="pagination-status" aria-live="polite">
                        {isLoadingMore ? '続きを読み込んでいます…' : ''}
                    </p>
                )}
            </section>
        </main>
    );
}
