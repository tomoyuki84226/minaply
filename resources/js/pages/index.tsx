import { useCallback, useEffect, useState } from 'react';
import { useNavigationType } from 'react-router-dom';
import FeedList, { type UpdateFeedItems } from '../components/FeedList';
import { cacheData, getCachedData } from '../lib/dataCache';
import { responseMessage } from '../lib/response';
import useAttachmentThumbnailPolling from '../lib/useAttachmentThumbnailPolling';
import useInfiniteScroll from '../lib/useInfiniteScroll';
import type { CursorPage, FeedItem } from '../types/link-card';

const feedCacheKey = 'feed';
type FeedResponse = CursorPage & { items: FeedItem[] };
const emptyFeed: FeedResponse = { items: [], next_cursor: null, has_more: false };

export default function HomePage() {
    const navigationType = useNavigationType();
    const shouldRestoreCache = navigationType === 'POP';
    const [feed, setFeed] = useState<FeedResponse>(() => (
        shouldRestoreCache ? getCachedData<FeedResponse>(feedCacheKey) ?? emptyFeed : emptyFeed
    ));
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

    const updateItems: UpdateFeedItems = update => {
        setFeed(current => {
            const updated = { ...current, items: update(current.items) };
            cacheData(feedCacheKey, updated);
            return updated;
        });
    };

    return (
        <main className="home-page">
            <section className="timeline" aria-labelledby="timeline-title">
                <h2 id="timeline-title">新着ply</h2>
                {feed.items.length === 0 ? <p>まだplyはありません。</p> : (
                    <FeedList items={feed.items} onChange={updateItems} />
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
