export type LinkCard = {
    id: string;
    url: string;
    domain: string;
    description: string | null;
    image_url: string | null;
    created_at: string;
};

export type Ply = {
    id: string;
    body: string;
    rating: number;
    created_at: string;
    user: {
        user_id: string;
        display_name: string | null;
        avatar_url: string | null;
    };
    attachments: Array<{
        id: number;
        media_type: 'image' | 'video';
        url: string;
        mime_type: string;
        size: number;
    }>;
};

export type PlyComment = {
    id: string;
    body: string;
    created_at: string;
    user: {
        user_id: string;
        display_name: string | null;
        avatar_url: string | null;
    };
};

export type FeedItem = {
    card: LinkCard;
    ply: Ply;
};
