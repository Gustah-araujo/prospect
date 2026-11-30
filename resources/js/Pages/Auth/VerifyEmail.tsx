import { router, useForm, usePage } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import GuestLayout from '@/Layouts/GuestLayout';

export default function VerifyEmail() {
    const { status, auth } = usePage().props;
    const form = useForm({});

    function handleResend() {
        form.post(route('verification.send'));
    }

    function handleLogout() {
        router.post(route('logout'));
    }

    return (
        <GuestLayout>
            <div className="space-y-6">
                <div className="space-y-1">
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Verifique seu e-mail
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Enviamos um link de verificação para o seu e-mail.
                        Clique no link para ativar sua conta.
                    </p>
                    {auth.user && (
                        <p className="text-sm text-muted-foreground">
                            Enviamos o link para{' '}
                            <span className="font-medium text-foreground">
                                {auth.user.email}
                            </span>
                            .
                        </p>
                    )}
                </div>

                {status && (
                    <div
                        role="status"
                        className="rounded-md bg-emerald-50 p-3 text-sm font-medium text-emerald-700"
                        data-cy="status-message"
                    >
                        {status}
                    </div>
                )}

                <div className="space-y-3">
                    <Button
                        type="button"
                        className="w-full"
                        onClick={handleResend}
                        disabled={form.processing}
                        data-cy="resend-verification-button"
                    >
                        {form.processing
                            ? 'Enviando...'
                            : 'Reenviar link de verificação'}
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        className="w-full"
                        onClick={handleLogout}
                        data-cy="logout-button"
                    >
                        Sair
                    </Button>
                </div>
            </div>
        </GuestLayout>
    );
}
