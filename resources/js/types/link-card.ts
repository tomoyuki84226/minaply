export type RatingSummary = {
    count: number;
    average: number | null;
    average_without_zero: number | null;
    counts: number[];
};

export type LinkCard = {
    id: string;
    url: string;
    domain: string;
    title: string | null;
    description: string | null;
    image_url: string | null;
    created_at: string;
};

export type Attachment = {
    id: string;
    media_type: 'image' | 'video';
    url: string;
    thumbnail_url: string | null;
    mime_type: string;
    size: number;
    width: number | null;
    height: number | null;
    duration_ms: number | null;
    status: 'pending' | 'processing' | 'ready' | 'failed';
};

export type ReactionValue = 'good' | 'bad';

export type ReactionSummary = {
    good: number;
    bad: number;
    current: ReactionValue | null;
};

export type Ply = {
    id: string;
    body: string;
    rating: number | null;
    comment_count: number;
    reactions: ReactionSummary;
    created_at: string;
    deleted: boolean;
    is_owner: boolean;
    user: {
        user_id: string;
        display_name: string | null;
        avatar_url: string | null;
    };
    attachments: Attachment[];
};

export type PlyComment = {
    id: string;
    body: string;
    reactions: ReactionSummary;
    created_at: string;
    deleted: boolean;
    is_owner: boolean;
    user: {
        user_id: string;
        display_name: string | null;
        avatar_url: string | null;
    };
    attachments: Attachment[];
};

export type FeedItem = {
    card: LinkCard;
    ply: Ply;
};

export type CursorPage = {
    next_cursor: string | null;
    has_more: boolean;
};
