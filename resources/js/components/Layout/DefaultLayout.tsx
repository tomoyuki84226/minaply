import { useEffect, useState } from 'react';
import { Outlet, Link, useLocation } from 'react-router-dom';
import { responseMessage } from '../../lib/response';
import type { CurrentUser } from '../../types/user';
import CardSearch from '../CardSearch';
import CurrentUserPanel from '../CurrentUserPanel';

export type DefaultLayoutContext = {
    currentUser: CurrentUser | null;
    updateCurrentUser: (user: Partial<CurrentUser>) => void;
};

export default function DefaultLayout() {
    const location = useLocation();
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
                <header className="site-header">
                    <h1><Link to="/">minaply</Link></h1>
                    <CardSearch key={location.key} historyKey={location.key} canRegister={user !== null} />
                </header>
                <div>
                    <Outlet context={{ currentUser: user, updateCurrentUser }} />
                </div>
                <CurrentUserPanel user={user} />
            </div>
        </>
    );
}
