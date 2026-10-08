import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import App from './components/App';
import { startWindowWidthLogger } from './lib/windowWidthLogger';

startWindowWidthLogger();

const root = document.getElementById('app');
const feedbackMessage = document.body.dataset.alert;

if (feedbackMessage) {
    alert(feedbackMessage);
}

if (!root) {
    throw new Error('React root element was not found.');
}

createRoot(root).render(
    <StrictMode>
        <BrowserRouter>
            <App />
        </BrowserRouter>
    </StrictMode>,
);
