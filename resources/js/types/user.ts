export type Provider = 'x' | 'discord' | 'google';
export type UserStatus = 'active' | 'suspended';

export type OAuthAccount = {
    provider: Provider;
    provider_user_id?: string;
};

export type CurrentUser = {
    user_id: string;
    display_name: string | null;
    avatar_url: string | null;
    bio: string | null;
    status: UserStatus;
    is_moderator: boolean;
    oauth_accounts: OAuthAccount[];
};

export type UserProfile = Omit<CurrentUser, 'is_moderator'> & {
    is_current_user: boolean;
};
