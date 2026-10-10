import type { ReactNode } from 'react';

const urlPattern = /https?:\/\/[^\s<>"'、。！？；：）】〉》」』]+/giu;
const trailingPunctuationPattern = /[.,!?;:、。！？；：]+$/u;

export function urlsInText(text: string): string[] {
    const urls = new Set<string>();

    for (const match of text.matchAll(urlPattern)) {
        const url = match[0].replace(trailingPunctuationPattern, '');

        if (url) urls.add(url);
    }

    return [...urls];
}

export default function AutoLinkText({ text }: { text: string }) {
    const nodes: ReactNode[] = [];
    let lastIndex = 0;

    for (const match of text.matchAll(urlPattern)) {
        const matchIndex = match.index;
        const candidate = match[0];
        const url = candidate.replace(trailingPunctuationPattern, '');

        if (!url) continue;

        nodes.push(text.slice(lastIndex, matchIndex));
        nodes.push(
            <a key={`${matchIndex}-${url}`} href={url} target="_blank" rel="noopener noreferrer">
                {url}
            </a>,
        );
        nodes.push(candidate.slice(url.length));
        lastIndex = matchIndex + candidate.length;
    }

    nodes.push(text.slice(lastIndex));

    return <>{nodes}</>;
}
