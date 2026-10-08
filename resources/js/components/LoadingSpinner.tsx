
type SpinnerProps = {
    display?: string;
    aliaLabel?: string;
    size?: number;
};

export default function LoadingSpinner({display, aliaLabel, size} : SpinnerProps) {
    const width = `${size ?? 1}em`;
    const border = (size ?? 1) * 0.1;
    const borderWidth = border > 3 ? `${border}em` : '3px'; 
    return <span style={{display: display ?? 'inline'}} className="loading-spinner" role="status" aria-label={aliaLabel ?? 'loading'}>
            <span aria-hidden="true" style={{width, borderWidth}} />
        </span>;
}
