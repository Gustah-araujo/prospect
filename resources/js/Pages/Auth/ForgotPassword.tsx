import { Link, useForm, usePage } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import GuestLayout from '@/Layouts/GuestLayout';

interface ForgotPasswordFormData {
    email: string;
}

export default function ForgotPassword() {
    const { status } = usePage().props;
    const form = useForm<ForgotPasswordFormData>({
        email: '',
    });

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        form.post(route('password.email'));
    }

    return (
        <GuestLayout>
            <div className="space-y-6">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Esqueceu a senha?
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Informe seu e-mail e enviaremos um link de redefinição.
                    </p>
                </div>

                {status && (
                    <div
                        role="status"
                        className="rounded-md bg-emerald-50 p-3 text-sm font-medium text-emerald-700 dark:bg-emerald-900/20 dark:text-emerald-400"
                        data-cy="status-message"
                    >
                        {status}
                    </div>
                )}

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

                    <Button
                        type="submit"
                        className="w-full"
                        disabled={form.processing}
                        data-cy="submit-button"
                    >
                        {form.processing
                            ? 'Enviando...'
                            : 'Enviar link de redefinição'}
                    </Button>
                </form>

                <p className="text-sm text-muted-foreground">
                    Lembrou a senha?{' '}
                    <Link
                        href={route('login')}
                        data-cy="to-login-link"
                        className="font-medium text-primary underline-offset-4 hover:underline"
                    >
                        Voltar ao login
                    </Link>
                </p>
            </div>
        </GuestLayout>
    );
}
