import { useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { responseMessage } from '../lib/response';
import type { CurrentUser } from '../types/user';
import UserAvatar from './UserAvatar';
import LoginProviderModal from './LoginProviderModal';

type CurrentUserPanelProps = {
    user: CurrentUser | null;
};

export default function CurrentUserPanel({ user }: CurrentUserPanelProps) {
    const [isLoggingOut, setIsLoggingOut] = useState(false);
    const [isMenuOpen, setIsMenuOpen] = useState(false);
    const popupRef = useRef<HTMLDivElement>(null);
    const menuButtonRef = useRef<HTMLButtonElement>(null);
    const [isLoginOpen, setLoginOpen] = useState(false);

    useEffect(() => {
        if (!isMenuOpen) {
            return;
        }

        const closeMenuOutside = (event: PointerEvent) => {
            if (
                event.target instanceof Node
                && !popupRef.current?.contains(event.target)
                && !menuButtonRef.current?.contains(event.target)
            ) {
                setIsMenuOpen(false);
            }
        };

        document.addEventListener('pointerdown', closeMenuOutside);

        return () => document.removeEventListener('pointerdown', closeMenuOutside);
    }, [isMenuOpen]);

    const logout = async () => {
        const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

        if (!csrfToken) {
            alert('ログアウトできませんでした。ページを再読み込みしてください。');
            return;
        }

        setIsLoggingOut(true);

        try {
            const response = await fetch('/api/logout', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });

            if (!response.ok) {
                throw new Error(await responseMessage(response));
            }

            window.location.assign('/');
        } catch (error: unknown) {
            alert(error instanceof Error ? error.message : 'ログアウトできませんでした。');
            setIsLoggingOut(false);
        }
    };

    return (<>
        <LoginProviderModal isOpen={isLoginOpen} onClose={() => setLoginOpen(false)} />
        <aside className="current-user-panel" aria-label="ログイン中のユーザー">
            {user ? <>
                {isMenuOpen && (
                    <div ref={popupRef} className="popup">
                        <button type="button" className="logout" onClick={logout} disabled={isLoggingOut}>
                            {isLoggingOut ? 'ログアウトしています…' : 'ログアウト'}
                        </button>
                    </div>
                )}
                <div className="user-info">
                    <Link className="profile" to={`/user/${encodeURIComponent(user.user_id)}`}>
                        <UserAvatar user={user} className="avatar" />
                        <span className="name">{user.display_name?.trim() || user.user_id}</span>
                    </Link>
                    <button
                        ref={menuButtonRef}
                        type="button"
                        className="menu"
                        aria-label="ユーザーメニュー"
                        aria-expanded={isMenuOpen}
                        onClick={() => setIsMenuOpen((isOpen) => !isOpen)}
                    >
                        ⋯
                    </button>
                </div>
            </> : <>
                <button type="button" className="login" onClick={() => setLoginOpen(true)}>ログイン</button>
            </>}
        </aside>
    </>
    );
}
