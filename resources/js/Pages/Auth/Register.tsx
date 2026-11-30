import { Link, useForm } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import GuestLayout from '@/Layouts/GuestLayout';

interface RegisterFormData {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
}

export default function Register() {
    const form = useForm<RegisterFormData>({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    function handleSubmit(e: React.FormEvent) {
        e.preventDefault();
        form.post(route('register'));
    }

    return (
        <GuestLayout>
            <div className="space-y-6">
                <div className="space-y-1">
                    <h1 className="text-lg font-semibold">Criar conta</h1>
                    <p className="text-sm text-muted-foreground">
                        Preencha os dados abaixo para criar sua conta.
                    </p>
                </div>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <div className="space-y-2">
                        <Label htmlFor="name">Nome</Label>
                        <Input
                            id="name"
                            data-cy="name-input"
                            type="text"
                            autoComplete="name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            aria-invalid={!!form.errors.name}
                            disabled={form.processing}
                        />
                        {form.errors.name && (
                            <p
                                className="text-sm text-destructive"
                                data-cy="name-error"
                            >
                                {form.errors.name}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="email">E-mail</Label>
                        <Input
                            id="email"
                            data-cy="email-input"
                            type="email"
                            autoComplete="email"
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                            aria-invalid={!!form.errors.email}
                            disabled={form.processing}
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
                        <Label htmlFor="password">Senha</Label>
                        <Input
                            id="password"
                            data-cy="password-input"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(e) =>
                                form.setData('password', e.target.value)
                            }
                            aria-invalid={!!form.errors.password}
                            disabled={form.processing}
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
                            Confirmar senha
                        </Label>
                        <Input
                            id="password_confirmation"
                            data-cy="password-confirmation-input"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password_confirmation}
                            onChange={(e) =>
                                form.setData(
                                    'password_confirmation',
                                    e.target.value,
                                )
                            }
                            aria-invalid={!!form.errors.password_confirmation}
                            disabled={form.processing}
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
                        data-cy="submit-button"
                        disabled={form.processing}
                    >
                        Criar conta
                    </Button>
                </form>

                <p className="text-sm text-muted-foreground">
                    Já tem conta?{' '}
                    <Link
                        href={route('login')}
                        data-cy="to-login-link"
                        className="font-medium text-primary underline-offset-4 hover:underline"
                    >
                        Entrar
                    </Link>
                </p>
            </div>
        </GuestLayout>
    );
}
