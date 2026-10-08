import { startWindowWidthLogger } from '../lib/windowWidthLogger';

startWindowWidthLogger();

type AuthorizationUrlResponse = {
    redirect_url?: unknown;
    message?: unknown;
};

const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
const oauthButtons = document.querySelectorAll<HTMLButtonElement>('[data-oauth-authorization-url]');
const feedbackMessage = document.body.dataset.alert;

if (feedbackMessage) {
    alert(feedbackMessage);
}

oauthButtons.forEach((button) => {
    button.addEventListener('click', async () => {
        const endpoint = button.dataset.oauthAuthorizationUrl;
        const label = button.querySelector<HTMLSpanElement>('span');
        const originalLabel = label?.textContent;

        if (!endpoint || !csrfToken) {
            alert('ログインを開始できませんでした。');
            return;
        }

        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.classList.add('is-loading');

        if (label) {
            label.textContent = 'ログイン処理を開始しています…';
        }

        try {
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const data = (await response.json()) as AuthorizationUrlResponse;

            if (!response.ok) {
                throw new Error(typeof data.message === 'string' ? data.message : undefined);
            }

            if (typeof data.redirect_url !== 'string') {
                throw new Error();
            }

            window.location.assign(data.redirect_url);
        } catch (error) {
            alert(error instanceof Error && error.message
                ? error.message
                : 'ログインを開始できませんでした。');
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.classList.remove('is-loading');

            if (label && originalLabel) {
                label.textContent = originalLabel;
            }
        }
    });
});
