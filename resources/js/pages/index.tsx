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
import type { FeedItem, LinkCard, ReactionSummary } from '../types/link-card';

const feedCacheKey = 'feed';

export default function HomePage() {
    const { currentUser } = useOutletContext<DefaultLayoutContext>();
    const navigate = useNavigate();
    const navigationType = useNavigationType();
    const shouldRestoreCache = navigationType === 'POP';
    const [items, setItems] = useState<FeedItem[]>(() => shouldRestoreCache ? getCachedData<FeedItem[]>(feedCacheKey) ?? [] : []);
    const [url, setUrl] = useState('');
    const [urlError, setUrlError] = useState('');
    const [isRegistering, setIsRegistering] = useState(false);

    const loadFeed = useCallback(async (signal?: AbortSignal) => {
        const response = await fetch('/api/feed', { headers: { Accept: 'application/json' }, signal });
        if (!response.ok) throw new Error(await responseMessage(response));
        const data = await response.json() as { items: FeedItem[] };
        setItems(data.items);
        cacheData(feedCacheKey, data.items);
    }, []);

    useEffect(() => {
        if (shouldRestoreCache && getCachedData<FeedItem[]>(feedCacheKey) !== undefined) {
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
        items.flatMap((item) => item.ply.attachments),
        loadFeed,
    );

    const updatePlyReaction = (plyId: string, reactions: ReactionSummary) => {
        setItems((currentItems) => {
            const updatedItems = currentItems.map((item) => item.ply.id === plyId
                ? { ...item, ply: { ...item.ply, reactions } }
                : item);
            cacheData(feedCacheKey, updatedItems);

            return updatedItems;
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
                {items.length === 0 ? <p>まだplyはありません。</p> : (
                    <div className="feed-list">
                        {items.map((item) => (
                            <article key={item.ply.id} className="feed-item">
                                <LinkCardView card={item.card} compact to={`/card/${encodeURIComponent(item.card.id)}`} />
                                <PlyView
                                    ply={item.ply}
                                    to={`/ply/${encodeURIComponent(item.ply.id)}`}
                                    canReact={currentUser !== null}
                                    onReactionChanged={(reactions) => updatePlyReaction(item.ply.id, reactions)}
                                />
                            </article>
                        ))}
                    </div>
                )}
            </section>
        </main>
    );
}
