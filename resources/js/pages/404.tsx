import { Link } from 'react-router-dom';

export default function NotFoundPage() {
    return (
        <main className="profile-page">
            <section className="guest">
                <h1>ページが見つかりません</h1>
                <Link to="/">トップへ戻る</Link>
            </section>
        </main>
    );
}
