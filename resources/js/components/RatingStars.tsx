export default function RatingStars({ rating }: { rating: number }) {
    const label = `評価: 5点中${rating}点`;
    const whole = Math.floor(rating);
    const fraction = rating - whole;

    return (
        <span className="rating-stars" role="img" aria-label={label} title={label}>
            <span className="filled">{'★'.repeat(whole)}</span>
            {fraction > 0 && (
                <span className="partial" style={{ backgroundSize: `${fraction * 100}% 100%` }}>★</span>
            )}
            <span>{'★'.repeat(5 - Math.ceil(rating))}</span>
        </span>
    );
}
