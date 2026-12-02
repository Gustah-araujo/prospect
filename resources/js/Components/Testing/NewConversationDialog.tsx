import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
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
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';

const OTHER_NICHE_VALUE = 'other';

interface NewConversationFormData {
    /** Selected configured niche, or `other` for a free-form niche. */
    niche: string;
    otherNiche: string;
}

interface Props {
    nicheOptions: string[];
    onClose: () => void;
}

/** Choose the lead's niche before creating and generating a simulation. */
export default function NewConversationDialog({
    nicheOptions,
    onClose,
}: Props) {
    const form = useForm<NewConversationFormData>({
        niche: nicheOptions.length === 0 ? OTHER_NICHE_VALUE : '',
        otherNiche: '',
    });

    const showOtherInput =
        nicheOptions.length === 0 || form.data.niche === OTHER_NICHE_VALUE;

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        const niche =
            form.data.niche === OTHER_NICHE_VALUE
                ? form.data.otherNiche.trim()
                : form.data.niche.trim();

        // The backend accepts an omitted niche and generates an unconstrained
        // persona, so avoid sending an empty or sentinel value.
        form.transform(() => (niche === '' ? {} : { niche }));
        form.post(route('testing.lead-sim.store'), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <DialogContent
                className="sm:max-w-md"
                data-cy="sim-new-modal"
                showCloseButton={!form.processing}
            >
                <DialogHeader>
                    <DialogTitle>Nova conversa de simulação</DialogTitle>
                    <DialogDescription>
                        Escolha o nicho do lead a ser gerado: um dos nichos que
                        você atende ou outro qualquer para testar o agente fora
                        do nicho.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-5" noValidate>
                    {nicheOptions.length > 0 ? (
                        <fieldset
                            className="space-y-3"
                            disabled={form.processing}
                        >
                            <legend className="text-sm font-medium">
                                Nicho do lead
                            </legend>
                            <RadioGroup
                                value={form.data.niche}
                                onValueChange={(value) => {
                                    form.setData('niche', value);
                                    form.clearErrors('niche');
                                }}
                                aria-describedby={
                                    form.errors.niche
                                        ? 'sim-niche-error'
                                        : undefined
                                }
                                data-cy="sim-niche-options"
                            >
                                {nicheOptions.map((option, index) => (
                                    <div
                                        key={option}
                                        className="flex items-center gap-2"
                                    >
                                        <RadioGroupItem
                                            id={`sim-niche-option-${index}`}
                                            value={option}
                                            data-cy="sim-niche-option"
                                        />
                                        <Label
                                            htmlFor={`sim-niche-option-${index}`}
                                            className="cursor-pointer font-normal"
                                        >
                                            {option}
                                        </Label>
                                    </div>
                                ))}
                                <div className="flex items-center gap-2">
                                    <RadioGroupItem
                                        id="sim-niche-other-option"
                                        value={OTHER_NICHE_VALUE}
                                        data-cy="sim-niche-other-option"
                                    />
                                    <Label
                                        htmlFor="sim-niche-other-option"
                                        className="cursor-pointer font-normal"
                                    >
                                        Outro nicho
                                    </Label>
                                </div>
                            </RadioGroup>
                        </fieldset>
                    ) : null}

                    {showOtherInput && (
                        <div className="space-y-2">
                            <Label htmlFor="sim-niche-other">
                                {nicheOptions.length > 0
                                    ? 'Descreva o outro nicho'
                                    : 'Nicho do lead'}
                            </Label>
                            <Input
                                id="sim-niche-other"
                                value={form.data.otherNiche}
                                onChange={(event) => {
                                    form.setData(
                                        'otherNiche',
                                        event.target.value,
                                    );
                                    form.clearErrors('niche');
                                }}
                                placeholder="Ex.: mecânica de moto — fora dos meus nichos"
                                autoFocus
                                disabled={form.processing}
                                aria-invalid={Boolean(form.errors.niche)}
                                aria-describedby={
                                    form.errors.niche
                                        ? 'sim-niche-error'
                                        : undefined
                                }
                                data-cy="sim-niche-other-input"
                            />
                        </div>
                    )}

                    {form.errors.niche && (
                        <p
                            id="sim-niche-error"
                            role="alert"
                            className="text-sm font-medium text-destructive"
                            data-cy="sim-niche-error"
                        >
                            {form.errors.niche}
                        </p>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            disabled={form.processing}
                            data-cy="sim-niche-cancel-button"
                        >
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing}
                            data-cy="sim-niche-submit-button"
                        >
                            {form.processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            {form.processing
                                ? 'Gerando persona…'
                                : 'Gerar persona'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
