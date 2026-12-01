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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Contact } from '@/types/contact';
import type { Opportunity } from '@/types/opportunity';

interface OpportunityFormData {
    title: string;
    contact_id: string;
    /** Sent as a plain decimal string ("1500.50") — the backend expects numeric. */
    value: string;
}

interface Props {
    /** Full contact list of the user (delivered by `funnel.index` props). */
    contacts: Contact[];
    /** `null` opens the dialog in create mode. */
    opportunity: Opportunity | null;
    /** Called when the dialog should close (cancel or successful submit). */
    onClose: () => void;
}

/**
 * Create/edit opportunity dialog (PIPE-01/PIPE-04). The parent mounts this
 * component only while it is open, so the form always starts fresh from
 * `opportunity`. The contact picker is the shadcn Popover+Command combobox —
 * the same primitive the E2E `selectCombobox` command expects (clickable
 * trigger + `[role="option"]` items).
 *
 * Defense in depth (CONF-03 UI): the submit stays disabled while the
 * agent config is pending even if the dialog somehow opens — the page
 * buttons and the backend gate are the first two layers.
 */
export default function OpportunityForm({
    contacts,
    opportunity,
    onClose,
}: Props) {
    const form = useForm<OpportunityFormData>({
        title: opportunity?.title ?? '',
        contact_id: opportunity?.contact.id ?? '',
        value:
            opportunity?.value !== null && opportunity?.value !== undefined
                ? String(opportunity.value)
                : '',
    });

    const configPending = !usePage().props.agent_config.complete;

    function handleSubmit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();

        const options = { onSuccess: onClose };
        if (opportunity) {
            form.put(
                route('opportunities.update', { opportunity: opportunity.id }),
                options,
            );
        } else {
            form.post(route('opportunities.store'), options);
        }
    }

    return (
        <Dialog
            open
            onOpenChange={(next) => {
                if (!next) onClose();
            }}
        >
            <DialogContent className="sm:max-w-md" data-cy="opportunity-dialog">
                <DialogHeader>
                    <DialogTitle>
                        {opportunity
                            ? 'Editar oportunidade'
                            : 'Nova oportunidade'}
                    </DialogTitle>
                    <DialogDescription>
                        {opportunity
                            ? 'Atualize as informações da oportunidade e salve.'
                            : 'Registre um negócio da sua carteira no funil.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <div className="space-y-2">
                        <Label htmlFor="opportunity-title">Título</Label>
                        <Input
                            id="opportunity-title"
                            value={form.data.title}
                            onChange={(e) =>
                                form.setData('title', e.target.value)
                            }
                            autoFocus
                            data-cy="opportunity-title-input"
                        />
                        {form.errors.title && (
                            <p className="text-sm font-medium text-destructive">
                                {form.errors.title}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="opportunity-contact">Contato</Label>
                        <Select
                            value={form.data.contact_id}
                            onValueChange={(contactId) =>
                                form.setData('contact_id', contactId)
                            }
                        >
                            <SelectTrigger
                                id="opportunity-contact"
                                data-cy="opportunity-contact-select"
                            >
                                <SelectValue placeholder="Selecione um contato" />
                            </SelectTrigger>
                            <SelectContent>
                                {contacts.map((contact) => (
                                    <SelectItem
                                        key={contact.id}
                                        value={contact.id}
                                    >
                                        {contact.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {form.errors.contact_id && (
                            <p className="text-sm font-medium text-destructive">
                                {form.errors.contact_id}
                            </p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="opportunity-value">Valor</Label>
                        <Input
                            id="opportunity-value"
                            type="number"
                            step="0.01"
                            min="0"
                            placeholder="R$ 0,00"
                            value={form.data.value}
                            onChange={(e) =>
                                form.setData('value', e.target.value)
                            }
                            data-cy="opportunity-value-input"
                        />
                        {form.errors.value && (
                            <p className="text-sm font-medium text-destructive">
                                {form.errors.value}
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
