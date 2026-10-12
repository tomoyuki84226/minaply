import { useEffect } from 'react';
import type { Attachment } from '../types/link-card';

const POLLING_INTERVAL_MS = 5_000;

export default function useAttachmentThumbnailPolling(
    attachments: Attachment[],
    refresh: (signal?: AbortSignal) => Promise<unknown>,
) {
    const hasProcessingVideo = attachments.some((attachment) => (
        attachment.media_type === 'video'
        && (attachment.status === 'pending' || attachment.status === 'processing')
    ));

    useEffect(() => {
        if (!hasProcessingVideo) return;

        const controller = new AbortController();
        let isRefreshing = false;

        const intervalId = window.setInterval(() => {
            if (isRefreshing) return;

            isRefreshing = true;
            void refresh(controller.signal)
                .catch(() => undefined)
                .finally(() => {
                    isRefreshing = false;
                });
        }, POLLING_INTERVAL_MS);

        return () => {
            window.clearInterval(intervalId);
            controller.abort();
        };
    }, [hasProcessingVideo, refresh]);
}
