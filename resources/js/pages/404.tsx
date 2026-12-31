import { Link } from 'react-router-dom';
import useDocumentTitle from '../lib/useDocumentTitle';

export default function NotFoundPage() {
    useDocumentTitle('ページが見つかりません');

    return (
        <main className="profile-page">
            <section className="guest">
                <h1>ページが見つかりません</h1>
                <Link to="/">トップへ戻る</Link>
            </section>
        </main>
    );
}
