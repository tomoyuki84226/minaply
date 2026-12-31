import { Link } from 'react-router-dom';
import type { LinkCard } from '../types/link-card';

type LinkCardViewProps = {
    card: LinkCard;
    compact?: boolean;
    showHeading?: boolean;
    to?: string;
    href?: string;
};

export default function LinkCardView({ card, compact = false, showHeading = true, to, href }: LinkCardViewProps) {
    const content = (
        <>
            {card.image_url && (
                <figure className="media">
                    <img src={card.image_url} alt="" loading="lazy" />
                </figure>
            )}
            {(showHeading || card.description || (!to && !href)) && (
                <div className="content">
                    {showHeading && !compact && <p className="domain">{card.domain}</p>}
                    {showHeading && card.title && <p className="title">{card.title}</p>}
                    {card.description && <p className="description">{card.description}</p>}
                    {!to && !href && <a href={card.url} target="_blank" rel="noreferrer">元のページを開く</a>}
                </div>
            )}
        </>
    );

    return (
        <article className={`link-card-view${compact ? ' compact' : ''}`}>
            {to
                ? <Link className="card-link" to={to}>{content}</Link>
                : href
                    ? <a className="card-link" href={href} target="_blank" rel="noopener noreferrer" aria-label={showHeading ? undefined : card.title || card.domain}>{content}</a>
                    : content}
        </article>
    );
}
