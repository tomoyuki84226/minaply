import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import csrfToken from '../lib/csrfToken';
import { cacheData, deleteCachedData, getCachedData } from '../lib/dataCache';
import { responseMessage } from '../lib/response';
import type { LinkCard } from '../types/link-card';

type SearchResult = { query: string; cards: LinkCard[] };
const suggestionDelayMs = 350;
const urlPattern = /^[a-z][a-z0-9+.-]*:\/\//i;

export default function CardSearch({ historyKey, canRegister }: { historyKey: string; canRegister: boolean }) {
    const cacheKey = `card-search:${historyKey}`;
    const navigate = useNavigate();
    const location = useLocation();
    const [result, setResult] = useState(() => getCachedData<SearchResult>(cacheKey));
    const [query, setQuery] = useState(() => result?.query
        ?? (location.pathname === '/search' ? new URLSearchParams(location.search).get('q') : '') ?? '');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [open, setOpen] = useState(false);
    const container = useRef<HTMLDivElement>(null);
    const input = useRef<HTMLInputElement>(null);
    const request = useRef<AbortController | null>(null);
    const timer = useRef<number | undefined>(undefined);
    const composing = useRef(false);
    function cancelSearch() {
        window.clearTimeout(timer.current);
        request.current?.abort();
    }
    useEffect(() => cancelSearch, []);
    useEffect(() => {
        if (!open) return;
        function dismiss(event: PointerEvent) {
            if (event.target instanceof Node && !container.current?.contains(event.target)) setOpen(false);
        }
        document.addEventListener('pointerdown', dismiss);
        return () => document.removeEventListener('pointerdown', dismiss);
    }, [open]);

    async function search(value: string, submitted: boolean) {
        const register = submitted && urlPattern.test(value) && canRegister;
        const controller = new AbortController();
        request.current = controller;
        setBusy(submitted);
        setError('');
        setResult(undefined);
        deleteCachedData(cacheKey);
        try {
            const headers = { Accept: 'application/json' };
            const response = register
                ? await fetch('/api/cards', {
                    method: 'POST',
                    headers: { ...headers, 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken() },
                    body: JSON.stringify({ url: value }),
                    signal: controller.signal,
                })
                : await fetch(`/api/cards?${new URLSearchParams({ q: value })}`, { headers, signal: controller.signal });
            if (response.status === 422) {
                const data = await response.json();
                if (submitted && !controller.signal.aborted) {
                    setError(data.errors?.url?.[0] ?? data.errors?.q?.[0] ?? data.message);
                }
                return;
            }
            if (!response.ok) throw new Error(await responseMessage(response));
            const data = await response.json();
            if (controller.signal.aborted) return;
            const updated: SearchResult = { query: value, cards: register ? [data] : data.cards };
            setResult(updated);
            cacheData(cacheKey, updated);
        } catch (cause) {
            if (!controller.signal.aborted) alert(cause instanceof Error ? cause.message : '検索できませんでした。');
        } finally {
            if (!controller.signal.aborted) setBusy(false);
        }
    }

    function updateQuery(raw: string) {
        cancelSearch();
        setQuery(raw);
        setBusy(false);
        setOpen(true);
        setError('');
        setResult(undefined);
        deleteCachedData(cacheKey);
        const value = raw.trim();
        if (value && !composing.current) {
            timer.current = window.setTimeout(() => void search(value, false), suggestionDelayMs);
        }
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const value = query.trim();
        if (!value || busy || composing.current) return;
        cancelSearch();
        if (!urlPattern.test(value)) {
            const params = new URLSearchParams({ q: value });
            const type = new URLSearchParams(location.search).get('type');
            if (type){
                params.set('type', type);
            }
            if (result?.query === value && result.cards.length === 0) {
                params.set('type', 'ply');
            }
            navigate(`/search?${params}`);
            return;
        }
        setOpen(true);
        void search(value, true);
    }

    const showLoginHint = !canRegister && result?.cards.length === 0 && /^https:\/\//i.test(result.query);
    return (
        <div className="card-search" ref={container}
            onBlur={(event) => {
                if (event.relatedTarget && !event.currentTarget.contains(event.relatedTarget)) setOpen(false);
            }}
            onKeyDown={(event) => {
                if (event.nativeEvent.isComposing || event.nativeEvent.keyCode === 229) return;
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    const links = Array.from(event.currentTarget.querySelectorAll<HTMLAnchorElement>('.results > a'));
                    if (links.length) {
                        event.preventDefault();
                        const index = links.indexOf(document.activeElement as HTMLAnchorElement);
                        const next = event.key === 'ArrowDown' ? Math.min(index + 1, links.length - 1)
                            : index < 0 ? links.length - 1 : Math.max(index - 1, 0);
                        links[next].focus();
                    }
                }
                if (event.key === 'Escape' && open) {
                    event.preventDefault();
                    input.current?.focus();
                    setOpen(false);
                }
            }}>
            <form role="search" onSubmit={submit}>
                <input ref={input} type="search" aria-label="サイト内検索" placeholder="URLまたはキーワード" required
                    maxLength={2048} value={query} onFocus={() => setOpen(true)} onClick={() => setOpen(true)}
                    onCompositionStart={() => { composing.current = true; cancelSearch(); setBusy(false); }}
                    onCompositionEnd={(event) => {
                        composing.current = false;
                        updateQuery(event.currentTarget.value);
                    }}
                    onChange={(event) => updateQuery(event.target.value)} />
                <button type="submit" disabled={busy || !query.trim()}>{busy ? '検索中…' : '検索'}</button>
            </form>
            {error && <p className="field-error">{error}</p>}
            {open && result && result.query === query.trim() && (result.cards.length > 0 || showLoginHint) && <div className="results" aria-label="検索結果" aria-live="polite">
                {showLoginHint && <p>未登録のURLです。ログインするとカードを取得できます。</p>}
                {result.cards.map(card => (
                    <Link key={card.id} to={`/card/${card.id}`}>
                        {card.image_url && <img src={card.image_url} alt="" loading="lazy" />}
                        <span>{card.title || 'タイトルなし'}</span>
                    </Link>
                ))}
            </div>}
        </div>
    );
}
