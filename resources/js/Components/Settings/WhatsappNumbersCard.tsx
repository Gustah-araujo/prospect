import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useEffect, useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { WhatsappNumberData, WhatsappQr } from '@/types/whatsapp';

interface Props {
    numbers: WhatsappNumberData[];
    qr: WhatsappQr | null;
}

// O QR code da Evolution expira (QRCODE_LIMIT=30s): enquanto houver um
// número pendente, a seção recarrega só as props de WhatsApp até o estado
// virar "connected".
const POLL_INTERVAL_MS = 2000;

/**
 * Seção WhatsApp da tela de configurações: os números do usuário e o QR
 * code do número pendente. Só setup — o envio de mensagens vem depois.
 */
export default function WhatsappNumbersCard({ numbers, qr }: Props) {
    const [addOpen, setAddOpen] = useState(false);
    const addForm = useForm({ label: '' });
    const removeForm = useForm();

    const pendingId = qr?.number_id ?? null;

    useEffect(() => {
        if (!pendingId) {
            return;
        }

        const id = window.setInterval(() => {
            router.reload({
                only: ['whatsapp_numbers', 'whatsapp_qr'],
                preserveScroll: true,
            });
        }, POLL_INTERVAL_MS);

        return () => window.clearInterval(id);
    }, [pendingId]);

    function handleAddSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        addForm.post(route('whatsapp-numbers.store'), {
            onSuccess: () => {
                setAddOpen(false);
                addForm.reset();
            },
        });
    }

    function handleRemove(id: string) {
        if (
            !window.confirm(
                'Remover este número? A conexão com a Evolution será apagada.',
            )
        ) {
            return;
        }

        removeForm.delete(route('whatsapp-numbers.destroy', id));
    }

    return (
        <Card data-cy="whatsapp-card">
            <CardHeader className="pb-2">
                <CardTitle className="text-lg font-semibold">
                    WhatsApp
                </CardTitle>
                <CardDescription>
                    Conecte seus números para os agentes agirem. Adicione um
                    número, escaneie o QR code com o WhatsApp dele e pronto.
                </CardDescription>
            </CardHeader>

            <CardContent className="space-y-4">
                {qr && (
                    <div
                        className="rounded-md border p-4 text-center space-y-2"
                        data-cy="whatsapp-qr"
                    >
                        <p className="text-sm font-medium">
                            Escaneie o QR code com o WhatsApp de{' '}
                            <span data-cy="whatsapp-qr-label">{qr.label}</span>
                        </p>
                        {/* A Evolution devolve o PNG como data URI completo. */}
                        <img
                            src={qr.base64}
                            alt="QR code para conectar o WhatsApp"
                            className="mx-auto h-48 w-48"
                            data-cy="whatsapp-qr-image"
                        />
                        <p className="text-xs text-muted-foreground">
                            No celular: WhatsApp &gt; Aparelhos conectados &gt;
                            Conectar aparelho.
                        </p>
                    </div>
                )}

                {numbers.length === 0 ? (
                    <p
                        className="text-sm text-muted-foreground"
                        data-cy="whatsapp-empty"
                    >
                        Nenhum número conectado ainda.
                    </p>
                ) : (
                    <ul className="space-y-2" data-cy="whatsapp-number-list">
                        {numbers.map((number) => (
                            <li
                                key={number.id}
                                className="flex items-center justify-between gap-3 rounded-md border p-3"
                                data-cy="whatsapp-number"
                            >
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium">
                                        {number.label}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {number.remote_number ??
                                            number.instance_name}
                                    </p>
                                </div>
                                <div className="flex shrink-0 items-center gap-2">
                                    <Badge
                                        variant={number.badge_variant}
                                        data-cy="whatsapp-number-status"
                                    >
                                        {number.status_label}
                                    </Badge>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => handleRemove(number.id)}
                                        data-cy="whatsapp-remove-button"
                                    >
                                        Remover
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}

                <Dialog open={addOpen} onOpenChange={setAddOpen}>
                    <DialogTrigger asChild>
                        <Button variant="outline" data-cy="whatsapp-add-button">
                            Adicionar número
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Adicionar número</DialogTitle>
                            <DialogDescription>
                                Dê um nome para o número. Depois de adicionar,
                                escaneie o QR code com o WhatsApp dele.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleAddSubmit} className="space-y-4">
                            <div className="space-y-2">
                                <Label htmlFor="whatsapp-label">
                                    Nome do número
                                </Label>
                                <Input
                                    id="whatsapp-label"
                                    placeholder="Ex.: WhatsApp pessoal"
                                    value={addForm.data.label}
                                    onChange={(event) =>
                                        addForm.setData(
                                            'label',
                                            event.target.value,
                                        )
                                    }
                                    data-cy="whatsapp-label-input"
                                />
                                {addForm.errors.label && (
                                    <p className="text-sm font-medium text-destructive">
                                        {addForm.errors.label}
                                    </p>
                                )}
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={addForm.processing}
                                    data-cy="whatsapp-submit-button"
                                >
                                    {addForm.processing
                                        ? 'Adicionando...'
                                        : 'Adicionar'}
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </CardContent>
        </Card>
    );
}
