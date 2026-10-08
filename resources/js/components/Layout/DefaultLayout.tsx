import { useEffect, useState } from 'react';
import { Outlet, Link } from 'react-router-dom';
import { responseMessage } from '../../lib/response';
import type { CurrentUser } from '../../types/user';
import CurrentUserPanel from '../CurrentUserPanel';

export type DefaultLayoutContext = {
    currentUser: CurrentUser | null;
    updateCurrentUser: (user: Partial<CurrentUser>) => void;
};

export default function DefaultLayout() {
    const [user, setUser] = useState<CurrentUser | null>(null);
    const updateCurrentUser = (updatedUser: Partial<CurrentUser>) => {
        setUser((currentUser) => currentUser ? { ...currentUser, ...updatedUser } : currentUser);
    };

    useEffect(() => {
        const controller = new AbortController();

        fetch('/api/me', { headers: { Accept: 'application/json' }, signal: controller.signal })
            .then(async (response) => {
                if (response.status === 401) {
                    return null;
                }
                if (!response.ok) {
                    throw new Error(await responseMessage(response));
                }
                return (await response.json()) as CurrentUser;
            })
            .then(setUser)
            .catch((error: unknown) => {
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    alert(error instanceof Error ? error.message : 'ユーザー情報を読み込めませんでした。');
                }
            });
        return () => controller.abort();
    }, []);

    return (
        <>
            <div className="default-layout">
                <h1><Link to="/">minaply</Link></h1>
                <div>
                    <Outlet context={{ currentUser: user, updateCurrentUser }} />
                </div>
                <CurrentUserPanel user={user} />
            </div>
        </>
    );
}
