import { useForm } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import GuestLayout from '@/Layouts/GuestLayout';

interface ResetPasswordProps {
    token: string;
    email?: string;
}

interface ResetPasswordFormData {
    token: string;
    email: string;
    password: string;
    password_confirmation: string;
}

export default function ResetPassword({ token, email }: ResetPasswordProps) {
    const form = useForm<ResetPasswordFormData>({
        token,
        email: email ?? '',
        password: '',
        password_confirmation: '',
    });

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        form.post(route('password.update'));
    }

    return (
        <GuestLayout>
            <div className="space-y-6">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Redefinir senha
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Escolha uma nova senha para sua conta.
                    </p>
                </div>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <input type="hidden" name="token" value={form.data.token} />

                    <div className="space-y-2">
                        <Label htmlFor="email">E-mail</Label>
                        <Input
                            id="email"
                            type="email"
                            autoComplete="email"
                            required
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                            aria-invalid={!!form.errors.email}
                            disabled={form.processing}
                            data-cy="email-input"
                        />
                        {form.errors.email && (
                            <p
                                className="text-sm text-destructive"
                                data-cy="email-error"
                            >
                                {form.errors.email}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="password">Nova senha</Label>
                        <Input
                            id="password"
                            type="password"
                            autoComplete="new-password"
                            autoFocus
                            required
                            value={form.data.password}
                            onChange={(e) =>
                                form.setData('password', e.target.value)
                            }
                            aria-invalid={!!form.errors.password}
                            disabled={form.processing}
                            data-cy="password-input"
                        />
                        {form.errors.password && (
                            <p
                                className="text-sm text-destructive"
                                data-cy="password-error"
                            >
                                {form.errors.password}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="password_confirmation">
                            Confirmar nova senha
                        </Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            required
                            value={form.data.password_confirmation}
                            onChange={(e) =>
                                form.setData(
                                    'password_confirmation',
                                    e.target.value,
                                )
                            }
                            aria-invalid={!!form.errors.password_confirmation}
                            disabled={form.processing}
                            data-cy="password-confirmation-input"
                        />
                        {form.errors.password_confirmation && (
                            <p
                                className="text-sm text-destructive"
                                data-cy="password-confirmation-error"
                            >
                                {form.errors.password_confirmation}
                            </p>
                        )}
                    </div>

                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                        data-cy="submit-button"
                    >
                        {form.processing ? 'Redefinindo...' : 'Redefinir senha'}
                    </Button>
                </form>

                <p className="text-sm text-muted-foreground">
                    Lembrou da senha?{' '}
                    <a
                        href={route('login')}
                        data-cy="to-login-link"
                        className="font-medium text-primary underline-offset-4 hover:underline"
                    >
                        Voltar ao login
                    </a>
                </p>
            </div>
        </GuestLayout>
    );
}
