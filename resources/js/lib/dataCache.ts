const maximumEntryCount = 10;
const entries = new Map<string, unknown>();

export function getCachedData<T>(key: string): T | undefined {
    if (!entries.has(key)) {
        return undefined;
    }

    const data = entries.get(key) as T;
    entries.delete(key);
    entries.set(key, data);

    return data;
}

export function cacheData<T>(key: string, data: T): void {
    entries.delete(key);
    entries.set(key, data);

    if (entries.size <= maximumEntryCount) {
        return;
    }

    const oldestKey = entries.keys().next().value;

    if (oldestKey !== undefined) {
        entries.delete(oldestKey);
    }
}

export function deleteCachedData(key: string): void {
    entries.delete(key);
}

export function clearDataCache(): void {
    entries.clear();
}
