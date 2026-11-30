import { useForm, usePage, Link } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import GuestLayout from '@/Layouts/GuestLayout';

interface LoginForm {
    email: string;
    password: string;
    remember: boolean;
}

export default function Login() {
    const { status } = usePage().props;
    const form = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    function handleSubmit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        form.post(route('login'));
    }

    return (
        <GuestLayout status={status ?? undefined}>
            <div className="space-y-6">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Entrar
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Acesse sua conta para gerenciar seus contatos e
                        oportunidades.
                    </p>
                </div>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <div className="space-y-2">
                        <Label htmlFor="email">E-mail</Label>
                        <Input
                            id="email"
                            type="email"
                            autoComplete="email"
                            autoFocus
                            required
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                            data-cy="email-input"
                        />
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="password">Senha</Label>
                        <Input
                            id="password"
                            type="password"
                            autoComplete="current-password"
                            required
                            value={form.data.password}
                            onChange={(e) =>
                                form.setData('password', e.target.value)
                            }
                            data-cy="password-input"
                        />
                    </div>

                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="remember"
                            checked={form.data.remember}
                            onCheckedChange={(checked) =>
                                form.setData('remember', checked === true)
                            }
                            data-cy="remember-checkbox"
                        />
                        <Label
                            htmlFor="remember"
                            className="text-sm font-normal"
                        >
                            Lembrar-me
                        </Label>
                    </div>

                    {form.errors.email && (
                        <p
                            role="alert"
                            className="text-sm font-medium text-destructive"
                            data-cy="login-error"
                        >
                            {form.errors.email}
                        </p>
                    )}

                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                        data-cy="submit-button"
                    >
                        Entrar
                    </Button>
                </form>

                <div className="flex items-center justify-between text-sm">
                    <Link
                        href={route('password.request')}
                        className="text-primary underline-offset-4 hover:underline"
                        data-cy="to-forgot-password-link"
                    >
                        Esqueceu a senha?
                    </Link>
                    <Link
                        href={route('register')}
                        className="text-primary underline-offset-4 hover:underline"
                        data-cy="to-register-link"
                    >
                        Criar conta
                    </Link>
                </div>
            </div>
        </GuestLayout>
    );
}
