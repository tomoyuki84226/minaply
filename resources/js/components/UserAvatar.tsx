import type { CurrentUser } from '../types/user';

type UserAvatarProps = {
    user: Pick<CurrentUser, 'user_id' | 'display_name' | 'avatar_url'>;
    className: string;
};

export default function UserAvatar({ user, className }: UserAvatarProps) {
    const name = user.display_name?.trim() || user.user_id;
    const avatarClassName = `user-avatar ${className}`;

    if (user.avatar_url) {
        return <img className={avatarClassName} src={user.avatar_url} alt={`${name}のアバター`} />;
    }

    return (
        <span className={`${avatarClassName} fallback`} aria-label="アバター未設定">
            <span className="initial" aria-hidden="true">{name.charAt(0).toUpperCase()}</span>
        </span>
    );
}
