import { useCallback, useEffect, useState } from 'react';
import { useNavigationType, useOutletContext, useParams } from 'react-router-dom';
import LinkCardView from '../../components/LinkCardView';
import PlyForm from '../../components/PlyForm';
import PlyView from '../../components/PlyView';
import type { DefaultLayoutContext } from '../../components/Layout/DefaultLayout';
import { cacheData, getCachedData } from '../../lib/dataCache';
import { responseMessage } from '../../lib/response';
import useAttachmentThumbnailPolling from '../../lib/useAttachmentThumbnailPolling';
import type { LinkCard, Ply, ReactionSummary } from '../../types/link-card';

type PlysResponse = { rating: number | null; plys: Ply[] };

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
    const [plys, setPlys] = useState<Ply[]>(() => initialData.plys?.plys ?? []);
    const [rating, setRating] = useState<number | null>(() => initialData.plys?.rating ?? null);
    const [isLoading, setIsLoading] = useState(() => initialData.card === undefined || initialData.plys === undefined);

    const loadPlys = useCallback(async (signal?: AbortSignal) => {
        const response = await fetch(`/api/cards/${encodeURIComponent(cardId)}/plys`, {
            headers: { Accept: 'application/json' },
            signal,
        });
        if (!response.ok) throw new Error(await responseMessage(response));
        const data = await response.json() as PlysResponse;
        setPlys(data.plys);
        setRating(data.rating);
        cacheData(`card-plys:${cardId}`, data);
    }, [cardId]);

    useEffect(() => {
        const controller = new AbortController();
        const load = async () => {
            const storedCard = shouldRestoreCache ? getCachedData<LinkCard>(cardCacheKey) : undefined;
            const storedPlys = shouldRestoreCache ? getCachedData<PlysResponse>(plysCacheKey) : undefined;

            setCard(storedCard ?? null);
            setPlys(storedPlys?.plys ?? []);
            setRating(storedPlys?.rating ?? null);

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
        loadPlys,
    );

    const updatePlyReaction = (plyId: string, reactions: ReactionSummary) => {
        setPlys((currentPlys) => {
            const updatedPlys = currentPlys.map((ply) => ply.id === plyId ? { ...ply, reactions } : ply);
            cacheData(plysCacheKey, { rating, plys: updatedPlys });

            return updatedPlys;
        });
    };

    if (isLoading) return <main className="card-page"><p>カードを読み込んでいます…</p></main>;
    if (!card) return <main className="card-page"><p>カードが見つかりませんでした。</p></main>;

    return (
        <main className="card-page">
            <h1>カード</h1>
            <LinkCardView card={card} href={card.url} />
            {currentUser ? (
                <section className="ply-entry" aria-labelledby="ply-entry-title">
                    <h2 id="ply-entry-title">plyを投稿</h2>
                    <PlyForm cardId={card.id} initialRating={rating ?? 5} onPosted={loadPlys} />
                </section>
            ) : <p>plyを投稿するにはログインが必要です。</p>}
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
                            onReactionChanged={(reactions) => updatePlyReaction(ply.id, reactions)}
                        />
                    ))}
            </section>
        </main>
    );
}
