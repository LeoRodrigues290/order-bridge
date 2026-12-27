import '@fontsource-variable/hanken-grotesk';
import { QueryClient, QueryClientProvider, useQuery } from '@tanstack/react-query';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router';
import { api, ApiError, BASE_PATH, type User } from './api';
import { Login } from './Login';
import { Orders } from './Orders';
import './panel.css';

const queryClient = new QueryClient({
    defaultOptions: {
        queries: {
            // A wrong login or a missing order does not get better with a retry.
            retry: (count, error) => count < 2 && !(error instanceof ApiError && error.status >= 400 && error.status < 500),
        },
    },
});

function Panel() {
    const session = useQuery({ queryKey: ['session'], queryFn: () => api<User>('GET', '/session'), staleTime: 60_000 });

    if (session.isPending) return null;

    if (session.error) {
        const signedOut = session.error instanceof ApiError && session.error.status === 401;
        return signedOut ? <Navigate to="/login" replace /> : <p className="page-error">{session.error.message}</p>;
    }

    return <Orders user={session.data} />;
}

createRoot(document.getElementById('panel')!).render(
    <StrictMode>
        <QueryClientProvider client={queryClient}>
            <BrowserRouter basename={BASE_PATH}>
                <Routes>
                    <Route path="/login" element={<Login />} />
                    <Route path="/orders/:number?" element={<Panel />} />
                    <Route path="*" element={<Navigate to="/orders" replace />} />
                </Routes>
            </BrowserRouter>
        </QueryClientProvider>
    </StrictMode>,
);
