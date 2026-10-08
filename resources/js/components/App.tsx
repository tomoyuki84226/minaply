import { Route, Routes } from 'react-router-dom';
import NotFoundPage from '../pages/404';
import HomePage from '../pages/index';
import ProfilePage from '../pages/user/[userId]';
import DefaultLayout from './Layout/DefaultLayout';

export default function App() {
    return (
        <Routes>
            <Route element={<DefaultLayout />}>
                <Route path="/" element={<HomePage />} />
                <Route path="/user/:userId" element={<ProfilePage />} />    
                <Route path="*" element={<NotFoundPage />} />
            </Route>
        </Routes>
    );
}
