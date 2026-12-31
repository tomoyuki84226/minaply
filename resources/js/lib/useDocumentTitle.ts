import { useEffect } from 'react';

export default function useDocumentTitle(title: string) {
    useEffect(() => {
        const previousTitle = document.title;
        document.title = `${title} - minaply`;
        return () => {
            document.title = previousTitle;
        };
    }, [title]);
}
