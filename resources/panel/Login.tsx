import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { FormEvent } from 'react';
import { useNavigate } from 'react-router';
import { api } from './api';
import { Mark } from './Mark';

export function Login() {
    const navigate = useNavigate();
    const queryClient = useQueryClient();
    const login = useMutation({
        mutationFn: (credentials: { email: string; password: string }) => api('POST', '/session', credentials),
        onSuccess: () => {
            queryClient.clear();
            navigate('/orders', { replace: true });
        },
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        login.mutate({ email: String(form.get('email')), password: String(form.get('password')) });
    }

    return (
        <main className="login">
            <div className="login-field">
                <Mark />
                <p>See where each order stopped.</p>
            </div>
            <form className="login-form" onSubmit={submit}>
                <h1>Sign in</h1>
                <label>
                    Email
                    <input name="email" type="email" autoComplete="username" required autoFocus />
                </label>
                <label>
                    Password
                    <input name="password" type="password" autoComplete="current-password" required />
                </label>
                {login.error && (
                    <p className="form-error" role="alert">
                        {login.error.message}
                    </p>
                )}
                <button className="button primary" disabled={login.isPending}>
                    {login.isPending ? 'Signing in…' : 'Sign in'}
                </button>
            </form>
        </main>
    );
}
