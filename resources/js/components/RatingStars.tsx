export default function RatingStars({ rating }: { rating: number }) {
    const label = `評価: 5点中${rating}点`;

    return (
        <span className="rating-stars" role="img" aria-label={label} title={label}>
            ★★★★★
            <span className="fill-overlay" aria-hidden="true" style={{ width: `${rating * 20}%` }}>★★★★★</span>
        </span>
    );
}
