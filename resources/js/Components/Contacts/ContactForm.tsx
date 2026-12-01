import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { Contact } from '@/types/contact';

interface ContactFormData {
    name: string;
    email: string;
    phone: string;
    company: string;
    notes: string;
}

interface Props {
    /** `null` opens the dialog in create mode. */
    contact: Contact | null;
    /** Called when the dialog should close (cancel or successful submit). */
    onClose: () => void;
}

/**
 * Create/edit contact dialog (TD2). The parent mounts this component only
 * while it is open, so the form always starts fresh from `contact`.
 *
 * Defense in depth (CONF-03 UI): the submit stays disabled while the
 * agent config is pending even if the dialog somehow opens — the page
 * buttons and the backend gate are the first two layers.
 */
export default function ContactForm({ contact, onClose }: Props) {
    const form = useForm<ContactFormData>({
        name: contact?.name ?? '',
        email: contact?.email ?? '',
        phone: contact?.phone ?? '',
        company: contact?.company ?? '',
        notes: contact?.notes ?? '',
    });

    const configPending = !usePage().props.agent_config.complete;

    function handleSubmit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();

        const options = { onSuccess: onClose };
        if (contact) {
            form.put(
                route('contacts.update', { contact: contact.id }),
                options,
            );
        } else {
            form.post(route('contacts.store'), options);
        }
    }

    return (
        <Dialog
            open
            onOpenChange={(next) => {
                if (!next) onClose();
            }}
        >
            <DialogContent className="sm:max-w-md" data-cy="contact-dialog">
                <DialogHeader>
                    <DialogTitle>
                        {contact ? 'Editar contato' : 'Novo contato'}
                    </DialogTitle>
                    <DialogDescription>
                        {contact
                            ? 'Atualize as informações do contato e salve.'
                            : 'Registre um cliente ou lead da sua carteira.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <div className="space-y-2">
                        <Label htmlFor="contact-name">Nome</Label>
                        <Input
                            id="contact-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            autoFocus
                            data-cy="contact-name-input"
                        />
                        {form.errors.name && (
                            <p className="text-sm font-medium text-destructive">
                                {form.errors.name}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="contact-email">E-mail</Label>
                        <Input
                            id="contact-email"
                            type="email"
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                            data-cy="contact-email-input"
                        />
                        {form.errors.email && (
                            <p className="text-sm font-medium text-destructive">
                                {form.errors.email}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="contact-phone">Telefone</Label>
                        <Input
                            id="contact-phone"
                            value={form.data.phone}
                            onChange={(e) =>
                                form.setData('phone', e.target.value)
                            }
                            data-cy="contact-phone-input"
                        />
                        {form.errors.phone && (
                            <p className="text-sm font-medium text-destructive">
                                {form.errors.phone}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="contact-company">Empresa</Label>
                        <Input
                            id="contact-company"
                            value={form.data.company}
                            onChange={(e) =>
                                form.setData('company', e.target.value)
                            }
                            data-cy="contact-company-input"
                        />
                        {form.errors.company && (
                            <p className="text-sm font-medium text-destructive">
                                {form.errors.company}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="contact-notes">Notas</Label>
                        <Textarea
                            id="contact-notes"
                            rows={3}
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            data-cy="contact-notes-input"
                        />
                        {form.errors.notes && (
                            <p className="text-sm font-medium text-destructive">
                                {form.errors.notes}
                            </p>
                        )}
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            data-cy="cancel-button"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing || configPending}
                            data-cy="submit-button"
                        >
                            {form.processing ? 'Salvando...' : 'Salvar'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
