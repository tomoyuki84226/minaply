import type { LinkCard } from '../types/link-card';
import csrfToken from './csrfToken';
import { cacheData, getCachedData } from './dataCache';

type CachedPreviews = Record<string, LinkCard | null>;

const pendingRequests = new Map<string, Promise<LinkCard | null>>();

export function fetchLinkCardPreview(url: string, locationKey: string): Promise<LinkCard | null> {
    const cacheKey = `link-card-previews:${locationKey}`;
    const cachedPreviews = getCachedData<CachedPreviews>(cacheKey) ?? {};

    if (Object.hasOwn(cachedPreviews, url)) {
        return Promise.resolve(cachedPreviews[url] ?? null);
    }

    const requestKey = `${locationKey}:${url}`;
    const pendingRequest = pendingRequests.get(requestKey);

    if (pendingRequest) return pendingRequest;

    const request = fetch('/api/cards', {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify({ url }),
    })
        .then(async (response): Promise<LinkCard | null> => (
            response.ok ? await response.json() as LinkCard : null
        ))
        .catch((): null => null)
        .then((card) => {
            cacheData(cacheKey, {
                ...(getCachedData<CachedPreviews>(cacheKey) ?? {}),
                [url]: card,
            });

            return card;
        })
        .finally(() => pendingRequests.delete(requestKey));

    pendingRequests.set(requestKey, request);

    return request;
}
