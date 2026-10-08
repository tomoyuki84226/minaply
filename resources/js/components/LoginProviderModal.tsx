import { useState } from 'react';
import Modal from './Modal';

type Provider = 'x' | 'discord' | 'google';

type LoginProviderModalProps = {
    isOpen: boolean;
    onClose: () => void;
    linkedProviders?: Provider[];
};

const providers: Record<Provider, { label: string; icon: string; authorizationUrl: string }> = {
    x: { label: 'X', icon: '/static/x.svg', authorizationUrl: '/api/oauth/x/authorization-url' },
    discord: { label: 'Discord', icon: '/static/discord.svg', authorizationUrl: '/api/oauth/discord/authorization-url' },
    google: { label: 'Google', icon: '/static/google.png', authorizationUrl: '/api/oauth/google/authorization-url' },
};

const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export default function LoginProviderModal({ isOpen, onClose, linkedProviders = [] }: LoginProviderModalProps) {
    const [redirectingProvider, setRedirectingProvider] = useState<Provider | null>(null);
    const isLinking = linkedProviders.length > 0;

    const login = async (provider: Provider) => {
        if (!csrfToken) {
            alert('ログインを開始できませんでした。');
            return;
        }

        setRedirectingProvider(provider);

        try {
            const response = await fetch(providers[provider].authorizationUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ return_url: window.location.href }),
            });
            const body = (await response.json().catch(() => null)) as { redirect_url?: unknown; message?: unknown } | null;

            if (!response.ok || typeof body?.redirect_url !== 'string') {
                throw new Error(typeof body?.message === 'string' ? body.message : 'ログインを開始できませんでした。');
            }

            window.location.assign(body.redirect_url);
        } catch (error) {
            alert(error instanceof Error ? error.message : 'ログインを開始できませんでした。');
            setRedirectingProvider(null);
        }
    };

    return (
        <Modal
            isOpen={isOpen}
            onClose={() => redirectingProvider === null && onClose()}
            title={isLinking ? '追加するサービスを選択' : 'ログインサービスを選択'}
            closeOnBackdrop={redirectingProvider === null}
        >
            <section className="login-provider-modal">
                <ul>
                    {(Object.entries(providers) as [Provider, (typeof providers)[Provider]][])
                        .filter(([provider]) => !linkedProviders.includes(provider))
                        .map(([provider, details]) => (
                        <li key={provider}>
                            <button
                                type="button"
                                className={`button-reset provider-button ${provider}`}
                                disabled={redirectingProvider !== null}
                                aria-busy={redirectingProvider === provider}
                                onClick={() => login(provider)}
                            >
                                <img src={details.icon} alt="" />
                                <span>{`${details.label}で${isLinking ? '追加' : 'ログイン'}`}</span>
                            </button>
                        </li>
                    ))}
                </ul>
                {<p className="status" style={{visibility: redirectingProvider ? 'visible': 'hidden'}}>{`${isLinking ? '連携' : 'ログイン'}処理を開始しています…`}</p>}
            </section>
        </Modal>
    );
}
