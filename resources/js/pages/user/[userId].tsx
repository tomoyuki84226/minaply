import { useEffect, useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { Link, useNavigationType, useOutletContext, useParams } from 'react-router-dom';
import LoginProviderModal from '../../components/LoginProviderModal';
import type { DefaultLayoutContext } from '../../components/Layout/DefaultLayout';
import Modal from '../../components/Modal';
import UserAvatar from '../../components/UserAvatar';
import { cacheData, getCachedData } from '../../lib/dataCache';
import { responseMessage } from '../../lib/response';
import useDocumentTitle from '../../lib/useDocumentTitle';
import type { CurrentUser, OAuthAccount, Provider, UserProfile, UserStatus } from '../../types/user';
import LoadingSpinner from '../../components/LoadingSpinner';

type ProfileFormErrors = Partial<Record<'display_name' | 'bio' | 'avatar', string[]>>;

const providerDetails: Record<Provider, { label: string; icon: string }> = {
    x: { label: 'X', icon: '/static/x.svg' },
    discord: { label: 'Discord', icon: '/static/discord.svg' },
    google: { label: 'Google', icon: '/static/google.png' },
};

const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

function linkifyBio(bio: string): ReactNode[] {
    const nodes: ReactNode[] = [];
    const urlPattern = /https?:\/\/[^\s<>"'、。！？；：]+/giu;
    let lastIndex = 0;

    for (const match of bio.matchAll(urlPattern)) {
        const matchIndex = match.index;
        const url = match[0].replace(/[.,!?;:]+$/u, '');

        if (!url) {
            continue;
        }

        nodes.push(bio.slice(lastIndex, matchIndex));
        const urlCharacters = Array.from(url);
        const label = urlCharacters.length > 40
            ? `${urlCharacters.slice(0, 40).join('')}...`
            : url;

        nodes.push(<a key={`${matchIndex}-${url}`} href={url} title={url}>{label}</a>);
        lastIndex = matchIndex + url.length;
    }

    nodes.push(bio.slice(lastIndex));

    return nodes;
}

export default function ProfilePage() {
    const { userId } = useParams<{ userId: string }>();
    const { currentUser, updateCurrentUser } = useOutletContext<DefaultLayoutContext>();
    const navigationType = useNavigationType();
    const shouldRestoreCache = navigationType === 'POP';
    const profileCacheKey = userId ? `user-profile:${userId}` : null;
    const [user, setUser] = useState<UserProfile | null>(() => shouldRestoreCache && profileCacheKey ? getCachedData<UserProfile>(profileCacheKey) ?? null : null);
    const [isLoading, setIsLoading] = useState(userId !== undefined && user === null);
    const [notFound, setNotFound] = useState(false);
    const [isAvatarOpen, setAvatarOpen] = useState(false);
    const [isProfileOpen, setProfileOpen] = useState(false);
    const [isLoginOpen, setLoginOpen] = useState(false);
    const [selectedAccount, setSelectedAccount] = useState<OAuthAccount | null>(null);
    const [displayName, setDisplayName] = useState('');
    const [bio, setBio] = useState('');
    const [avatar, setAvatar] = useState<File | null>(null);
    const [errors, setErrors] = useState<ProfileFormErrors>({});
    const [isSaving, setIsSaving] = useState(false);
    const [isUnlinking, setIsUnlinking] = useState(false);
    const [isUpdatingStatus, setIsUpdatingStatus] = useState(false);
    const avatarPreview = useMemo(() => (avatar ? URL.createObjectURL(avatar) : null), [avatar]);

    useEffect(() => {
        return () => {
            if (avatarPreview) {
                URL.revokeObjectURL(avatarPreview);
            }
        };
    }, [avatarPreview]);

    useEffect(() => {
        if (!userId) {
            setUser(null);
            setNotFound(true);
            setIsLoading(false);
            return;
        }

        const cacheKey = `user-profile:${userId}`;
        const cachedProfile = shouldRestoreCache ? getCachedData<UserProfile>(cacheKey) : undefined;

        if (cachedProfile !== undefined) {
            setUser(cachedProfile);
            setNotFound(false);
            setIsLoading(false);
            return;
        }

        setUser(null);
        setNotFound(false);
        setIsLoading(true);
        const controller = new AbortController();

        fetch(`/api/users/${encodeURIComponent(userId)}`, { headers: { Accept: 'application/json' }, signal: controller.signal })
            .then(async (response) => {
                if (response.status === 404) {
                    setNotFound(true);
                    return null;
                }
                if (!response.ok) {
                    throw new Error(await responseMessage(response));
                }
                return (await response.json()) as UserProfile;
            })
            .then((profile) => {
                setUser(profile);
                if (profile) {
                    cacheData(cacheKey, profile);
                }
            })
            .catch((error: unknown) => {
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    alert(error instanceof Error ? error.message : 'プロフィールを読み込めませんでした。');
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setIsLoading(false);
                }
            });

        return () => controller.abort();
    }, [shouldRestoreCache, userId]);

    const openProfile = () => {
        if (!user?.is_current_user) {
            return;
        }
        setDisplayName(user.display_name ?? '');
        setBio(user.bio ?? '');
        setAvatar(null);
        setErrors({});
        setProfileOpen(true);
    };

    const saveProfile = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const currentUser = user;
        const currentUserId = userId;

        if (!currentUser || !currentUserId) {
            return;
        }

        const formData = new FormData();
        formData.set('display_name', displayName);
        formData.set('bio', bio);
        if (avatar) {
            formData.set('avatar', avatar);
        }
        setIsSaving(true);
        setErrors({});

        try {
            const response = await fetch('/api/me', {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: formData,
            });
            if (response.status === 422) {
                const body = (await response.json()) as { errors?: ProfileFormErrors };
                setErrors(body.errors ?? {});
                return;
            }
            if (!response.ok) {
                alert(await responseMessage(response));
                return;
            }
            const profile = (await response.json()) as Pick<CurrentUser, 'display_name' | 'avatar_url' | 'bio'>;
            const updatedUser = { ...currentUser, ...profile };
            setUser(updatedUser);
            cacheData(`user-profile:${currentUserId}`, updatedUser);
            updateCurrentUser(updatedUser);
            setProfileOpen(false);
        } catch {
            alert('プロフィールを保存できませんでした。通信状態を確認してください。');
        } finally {
            setIsSaving(false);
        }
    };

    const unlinkAccount = async () => {
        if (!selectedAccount || !user?.is_current_user || user.oauth_accounts.length <= 1) {
            return;
        }
        const provider = providerDetails[selectedAccount.provider];
        if (!confirm(`${provider.label}との連携を解除しますか？`)) {
            return;
        }
        setIsUnlinking(true);

        try {
            const response = await fetch(`/api/oauth/accounts/${selectedAccount.provider}`, {
                method: 'DELETE',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            });
            if (!response.ok) {
                alert(await responseMessage(response));
                return;
            }
            setUser((current) => {
                if (!current || !userId) {
                    return current;
                }

                const updatedUser = {
                    ...current,
                    oauth_accounts: current.oauth_accounts.filter((account) => account.provider !== selectedAccount.provider),
                };
                cacheData(`user-profile:${userId}`, updatedUser);

                return updatedUser;
            });
            setSelectedAccount(null);
        } catch {
            alert('連携を解除できませんでした。通信状態を確認してください。');
        } finally {
            setIsUnlinking(false);
        }
    };

    const updateStatus = async () => {
        if (!userId || !user || !currentUser?.is_moderator) {
            return;
        }

        const nextStatus: UserStatus = user.status === 'active' ? 'suspended' : 'active';
        const confirmation = nextStatus === 'suspended'
            ? 'このユーザーの利用を停止しますか？'
            : 'このユーザーの利用を再開しますか？';

        if (!confirm(confirmation)) {
            return;
        }

        setIsUpdatingStatus(true);

        try {
            const response = await fetch(`/api/users/${encodeURIComponent(userId)}/status`, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ status: nextStatus }),
            });
            if (!response.ok) {
                alert(await responseMessage(response));
                return;
            }

            const result = (await response.json()) as { status: UserStatus };
            const updatedUser = { ...user, status: result.status };
            setUser(updatedUser);
            cacheData(`user-profile:${userId}`, updatedUser);

            if (user.is_current_user) {
                updateCurrentUser({
                    status: result.status,
                    is_moderator: result.status === 'active' && currentUser.is_moderator,
                });
            }
        } catch {
            alert('利用状態を変更できませんでした。通信状態を確認してください。');
        } finally {
            setIsUpdatingStatus(false);
        }
    };

    const name = user?.display_name?.trim() || user?.user_id || 'プロフィール';
    useDocumentTitle(notFound ? 'プロフィールが見つかりません' : name);

    if (isLoading) {
        return (
            <main className="profile-page is-loading" aria-busy="true">
                <LoadingSpinner aliaLabel="読み込んでいます" display="block" size={2.5} />
            </main>
        );
    }

    if (notFound || !user) {
        return <main className="profile-page"><section className="guest"><h1>プロフィールが見つかりません</h1><Link to="/">トップへ戻る</Link></section></main>;
    }

    return (<>
        {user.avatar_url && (
            <Modal isOpen={isAvatarOpen} onClose={() => setAvatarOpen(false)} title={`${name}`}>
                <div className="profile-avatar-detail">
                    <UserAvatar user={user} className="avatar" />
                </div>
            </Modal>
        )}

        {user.is_current_user && (
            <>
                <LoginProviderModal
                    isOpen={isLoginOpen}
                    onClose={() => setLoginOpen(false)}
                    linkedProviders={user.oauth_accounts.map((account) => account.provider)}
                />
                <Modal isOpen={isProfileOpen} onClose={() => !isSaving && setProfileOpen(false)} title="プロフィールを変更" closeOnBackdrop={!isSaving}>
                    <form className="profile-form" onSubmit={saveProfile}>
                        <div className="avatar-preview">
                            {avatarPreview
                                ? <img className="user-avatar" src={avatarPreview} alt="変更後のアバタープレビュー" />
                                : <UserAvatar user={user} className="avatar" />}
                        </div>
                        <div className="field">
                            <label htmlFor="avatar">アバター</label>
                            <div>
                                <input id="avatar" name="avatar" type="file" accept="image/jpeg,image/png,image/webp" onChange={(event) => setAvatar(event.target.files?.[0] ?? null)} />
                                <p className="hint">JPEG、PNG、WebP (2MBまで)</p>
                                {errors.avatar?.[0] && <p className="field-error">{errors.avatar[0]}</p>}
                            </div>
                        </div>
                        <div className="field">
                            <label htmlFor="display-name">表示名</label>
                            <div>
                                <input id="display-name" name="display_name" type="text" required maxLength={255} value={displayName} onChange={(event) => setDisplayName(event.target.value)} />
                                {errors.display_name?.[0] && <p className="field-error">{errors.display_name[0]}</p>}
                            </div>
                        </div>
                        <div className="field">
                            <label htmlFor="bio">自己紹介</label>
                            <div>
                                <textarea id="bio" name="bio" rows={7} maxLength={500} value={bio} onChange={(event) => setBio(event.target.value)} />
                                <p className="count">{bio.length} / 500</p>
                                {errors.bio?.[0] && <p className="field-error">{errors.bio[0]}</p>}
                            </div>
                        </div>
                        <div className="actions">
                            <button type="submit" className="save" disabled={isSaving}>{isSaving ? '保存中…' : '保存'}</button>
                        </div>
                    </form>
                </Modal>

                <Modal className="provider-modal" isOpen={selectedAccount !== null} onClose={() => !isUnlinking && setSelectedAccount(null)} title="連携アカウント" closeOnBackdrop={!isUnlinking}>
                    {selectedAccount && (
                        <section className="account-detail">
                            <span className={`provider-icon ${selectedAccount.provider}`}><img src={providerDetails[selectedAccount.provider].icon} alt="" /></span>
                            <div className="content">
                                <dl><div><dt>アカウントID</dt><dd>{selectedAccount.provider_user_id}</dd></div><div><dt>状態</dt><dd>連携中</dd></div></dl>
                                {user.oauth_accounts.length > 1 ? (
                                    <button type="button" className="unlink" onClick={unlinkAccount} disabled={isUnlinking}>{isUnlinking ? '解除中…' : '連携を解除'}</button>
                                ) : (
                                    <p className="notice">ログインに必要な最後のアカウントのため解除できません。</p>
                                )}
                            </div>
                        </section>
                    )}
                </Modal>
            </>
        )}        
            
        <main className="profile-page">
            <article className="profile-card">
                <header className="header">
                    {user.avatar_url ? (
                        <button
                            type="button"
                            className="avatar-button button-reset"
                            aria-label={`${name}のアバターを拡大表示`}
                            onClick={() => setAvatarOpen(true)}
                        >
                            <UserAvatar user={user} className="avatar" />
                        </button>
                    ) : (
                        <UserAvatar user={user} className="avatar" />
                    )}
                    <div className="identity">
                        <h1>{name}</h1>
                        <p className="user-id">@{user.user_id}</p>
                    </div>
                    {user.is_current_user && <button type="button" className="edit" onClick={openProfile}>変更</button>}
                </header>

                <section className="bio">
                    <p className="unconfirmet">{user.bio ? linkifyBio(user.bio) : '自己紹介はまだありません。'}</p>
                </section>

                {(user.status === 'suspended' || currentUser?.is_moderator) && (
                    <section className={`user-status is-${user.status}`} aria-label="利用状態">
                        <p>{user.status === 'suspended' ? 'このプロフィールは利用を停止されています。' : 'このプロフィールは利用中です。'}</p>
                        {currentUser?.is_moderator && (
                            <button type="button" onClick={updateStatus} disabled={isUpdatingStatus}>
                                {isUpdatingStatus
                                    ? '変更中…'
                                    : user.status === 'active' ? '利用を停止' : '利用を再開'}
                            </button>
                        )}
                    </section>
                )}

                {(user.is_current_user || currentUser?.is_moderator) && (
                    <section className="linked-accounts" aria-labelledby="accounts-heading">
                        <header className="header">
                            <h2 id="accounts-heading">連携中のアカウント</h2>
                            {user.is_current_user && user.oauth_accounts.length < Object.keys(providerDetails).length && (
                                <button type="button" onClick={() => setLoginOpen(true)}>連携を追加</button>
                            )}
                        </header>
                        <ul className="list">
                            {user.oauth_accounts.map((account) => {
                                const provider = providerDetails[account.provider];
                                const icon = <span className={`provider-icon ${account.provider}`}><img src={provider.icon} alt="" /></span>;
                                return (
                                    <li key={account.provider}>
                                        {user.is_current_user ? (
                                            <button className="button-reset" type="button" aria-label={`${provider.label}の連携情報`} onClick={() => setSelectedAccount(account)}>{icon}</button>
                                        ) : (
                                            <span className="provider" aria-label={provider.label}>{icon}</span>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )}
            </article>
        </main>
    </>);
}
