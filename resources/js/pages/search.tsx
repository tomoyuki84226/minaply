import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useSearchParams } from 'react-router-dom';
import { cacheData, getCachedData } from '../lib/dataCache';
import { responseMessage } from '../lib/response';
import useDocumentTitle from '../lib/useDocumentTitle';
import FeedList, { type UpdateFeedItems } from '../components/FeedList';
import RatingStars from '../components/RatingStars';
import UserAvatar from '../components/UserAvatar';
import useAttachmentThumbnailPolling from '../lib/useAttachmentThumbnailPolling';
import type { FeedItem } from '../types/link-card';

const labels = { card: 'カード', ply: 'ply', user: 'ユーザー' } as const;
type SearchType = keyof typeof labels;
type SearchItem = { id: string; title: string; description: string | null; image_url: string | null };
type CardResult = SearchItem & { rating_average: number | null; rating_count: number; comment_count: number };
type SearchResponse =
    | { type: 'ply'; items: FeedItem[]; has_more: boolean }
    | { type: 'card'; items: CardResult[]; has_more: boolean }
    | { type: 'user'; items: SearchItem[]; has_more: boolean };

function CardTiles({ cards }: { cards: CardResult[] }) {
    return (
        <div className="card-tiles">
            {cards.map(card => (
                <article key={card.id}>
                    <Link to={`/card/${encodeURIComponent(card.id)}`}>
                        {card.image_url && <img src={card.image_url} alt="" loading="lazy" />}
                        <div className="content">
                            <strong>{card.title}</strong>
                            {card.description !== card.title && <small>{card.description}</small>}
                            <div className="stats">
                                <span>{card.rating_average === null ? '未評価' : (
                                    <><RatingStars rating={card.rating_average} /> {card.rating_average} ({card.rating_count}件)</>
                                )}</span>
                                <span><span role="img" aria-label="コメント">💬</span> {card.comment_count}件</span>
                            </div>
                        </div>
                    </Link>
                </article>
            ))}
        </div>
    );
}

function searchParams(q: string, type: SearchType, page = 1) {
    const params = new URLSearchParams({ q, type });
    if (page > 1) params.set('page', String(page));
    return params;
}

function Results({ query, type, page, cacheKey }: {
    query: string; type: SearchType; page: number; cacheKey: string;
}) {
    const [data, setData] = useState(() => getCachedData<SearchResponse>(cacheKey));
    const [failed, setFailed] = useState(false);
    const load = useCallback(async (signal?: AbortSignal) => {
        const response = await fetch(`/api/search?${searchParams(query, type, page)}`, {
            headers: { Accept: 'application/json' }, signal,
        });
        if (!response.ok) throw new Error(await responseMessage(response));
        const result: SearchResponse = { ...await response.json(), type };
        if (!signal?.aborted) {
            cacheData(cacheKey, result);
            setData(result);
        }
    }, [cacheKey, page, query, type]);
    useEffect(() => {
        if (data) return;
        const controller = new AbortController();
        load(controller.signal).catch((error: unknown) => {
            if (!controller.signal.aborted) {
                setFailed(true);
                alert(error instanceof Error ? error.message : '検索できませんでした。');
            }
        });
        return () => controller.abort();
    }, [data, load]);

    useAttachmentThumbnailPolling(data?.type === 'ply' ? data.items.flatMap(item => item.ply.attachments) : [], load);

    const updateItems: UpdateFeedItems = update => {
        setData(current => {
            if (current?.type !== 'ply') return current;
            const updated = { ...current, items: update(current.items) };
            cacheData(cacheKey, updated);
            return updated;
        });
    };

    if (failed) return <p>検索できませんでした。</p>;
    if (!data) return <p role="status">検索しています…</p>;
    return (
        <>
            {data.items.length === 0 ? <p>該当する{labels[type]}はありません。</p>
                : data.type === 'ply' ? <FeedList items={data.items} onChange={updateItems} />
                : data.type === 'card' ? <CardTiles cards={data.items} /> : (
                <ul className="matches">
                    {data.items.map(item => (
                        <li key={item.id}>
                            <Link to={`/${type}/${encodeURIComponent(item.id)}`}>
                                <UserAvatar className="avatar" loading="lazy"
                                    user={{ user_id: item.id, display_name: item.title, avatar_url: item.image_url }} />
                                <div>
                                    <strong>{item.title}</strong>
                                    {item.description && <p>{item.description}</p>}
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
            {(page > 1 || data.has_more) && <nav className="pagination" aria-label="検索結果のページ">
                {page > 1 && <Link to={`?${searchParams(query, type, page - 1)}`}>前の50件</Link>}
                {data.has_more && <Link to={`?${searchParams(query, type, page + 1)}`}>次の50件</Link>}
            </nav>}
        </>
    );
}

export default function SearchPage() {
    const [params] = useSearchParams();
    const location = useLocation();
    const query = params.get('q')?.trim() ?? '';
    const requested = params.get('type');
    const type = requested === 'user' || requested === 'ply' ? requested : 'card';
    const requestedPage = Number(params.get('page'));
    const page = Number.isSafeInteger(requestedPage) && requestedPage > 0 ? requestedPage : 1;
    const title = query ? `「${query}」の検索結果` : '検索結果';
    useDocumentTitle(title);
    return (
        <main className="search-page">
            <section>
                <h2>{title}</h2>
                <nav className="tabs" aria-label="検索対象">
                    {(Object.keys(labels) as SearchType[]).map(tab => (
                        <Link key={tab} to={`?${searchParams(query, tab)}`} aria-current={type === tab ? 'page' : undefined}>
                            {labels[tab]}
                        </Link>
                    ))}
                </nav>
                {query ? <Results key={location.key} cacheKey={`search:${location.key}`} query={query} type={type} page={page} />
                    : <p>検索フォームにキーワードを入力してください。</p>}
            </section>
        </main>
    );
}
