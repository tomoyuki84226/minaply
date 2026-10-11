import { Link } from 'react-router-dom';
import type { LinkCard } from '../types/link-card';

type LinkCardViewProps = {
    card: LinkCard;
    compact?: boolean;
    to?: string;
    href?: string;
};

export default function LinkCardView({ card, compact = false, to, href }: LinkCardViewProps) {
    const content = (
        <>
            {card.image_url && (
                <figure className="media">
                    <img src={card.image_url} alt="" loading="lazy" />
                </figure>
            )}
            <div className="content">
                {!compact && <p className="domain">{card.domain}</p>}
                {card.title && <p className="title">{card.title}</p>}
                {card.description && <p className="description">{card.description}</p>}
                {!to && !href && <a href={card.url} target="_blank" rel="noreferrer">元のページを開く</a>}
            </div>
        </>
    );

    return (
        <article className={`link-card-view${compact ? ' compact' : ''}`}>
            {to
                ? <Link className="card-link" to={to}>{content}</Link>
                : href
                    ? <a className="card-link" href={href} target="_blank" rel="noopener noreferrer">{content}</a>
                    : content}
        </article>
    );
}
