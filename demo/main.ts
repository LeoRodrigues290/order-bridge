import './demo.css';
import { startServer } from './server';

startServer();

// A reload starts the demo again, already signed in.
if (window.location.pathname.endsWith('/login')) {
    window.history.replaceState(null, '', import.meta.env.BASE_URL);
}

await import('../resources/panel/main');
