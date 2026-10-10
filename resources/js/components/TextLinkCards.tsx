import { useEffect, useMemo, useState } from 'react';
import { useLocation } from 'react-router-dom';
import { fetchLinkCardPreview } from '../lib/linkCardPreview';
import type { LinkCard } from '../types/link-card';
import { urlsInText } from './AutoLinkText';
import LinkCardView from './LinkCardView';

export default function TextLinkCards({ text }: { text: string }) {
    const location = useLocation();
    const urls = useMemo(() => urlsInText(text), [text]);
    const [cards, setCards] = useState<LinkCard[]>([]);

    useEffect(() => {
        let isCurrent = true;

        setCards([]);

        Promise.all(urls.map((url) => fetchLinkCardPreview(url, location.key)))
            .then((loadedCards) => {
                if (!isCurrent) return;

                const uniqueCards = new Map<string, LinkCard>();

                for (const card of loadedCards) {
                    if (card) uniqueCards.set(card.id, card);
                }

                setCards([...uniqueCards.values()]);
            });

        return () => {
            isCurrent = false;
        };
    }, [location.key, urls]);

    if (cards.length === 0) return null;

    return (
        <div className="text-link-cards" aria-label="本文内のリンク">
            {cards.map((card) => (
                <LinkCardView key={card.id} card={card} compact href={card.url} />
            ))}
        </div>
    );
}
