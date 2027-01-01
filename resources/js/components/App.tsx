import { Route, Routes } from 'react-router-dom';
import NotFoundPage from '../pages/404';
import CardPage from '../pages/card/[cardId]';
import HomePage from '../pages/index';
import SearchPage from '../pages/search';
import PlyPage from '../pages/ply/[plyId]';
import ProfilePage from '../pages/user/[userId]';
import DefaultLayout from './Layout/DefaultLayout';

export default function App() {
    return (
        <Routes>
            <Route element={<DefaultLayout />}>
                <Route path="/" element={<HomePage />} />
                <Route path="/search" element={<SearchPage />} />
                <Route path="/card/:cardId" element={<CardPage />} />
                <Route path="/ply/:plyId" element={<PlyPage />} />
                <Route path="/user/:userId" element={<ProfilePage />} />    
                <Route path="*" element={<NotFoundPage />} />
            </Route>
        </Routes>
    );
}
