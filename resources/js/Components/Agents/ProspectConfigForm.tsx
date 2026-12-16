import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { ProspectConfigData } from '@/types/prospect';

interface FormState {
    city: string;
    keywords_text: string;
    depth: string;
    email: boolean;
    fast_mode: boolean;
    extra_reviews: boolean;
    max_time: string;
}

interface Props {
    config: ProspectConfigData;
    /** CONF-03 UI gate: writes are blocked while the agent config is pending. */
    enabled: boolean;
}

/**
 * Manual edit of the prospecting configuration (Agents screen): the city,
 * niches and scraper params a prospecting run uses by default. Niches are
 * edited one per line and sent as a list.
 */
export default function ProspectConfigForm({ config, enabled }: Props) {
    const form = useForm<FormState>({
        city: config.city,
        keywords_text: config.keywords.join('\n'),
        depth: String(config.params.depth),
        email: config.params.email,
        fast_mode: config.params.fast_mode,
        extra_reviews: config.params.extra_reviews,
        max_time: String(config.params.max_time),
    });

    form.transform((data) => ({
        city: data.city,
        keywords: data.keywords_text
            .split('\n')
            .map((term) => term.trim())
            .filter((term) => term !== ''),
        params: {
            depth: Number(data.depth),
            email: data.email,
            fast_mode: data.fast_mode,
            extra_reviews: data.extra_reviews,
            max_time: Number(data.max_time),
            lang: 'pt',
        },
    }));

    function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.put(route('agent.prospect-config'), { preserveScroll: true });
    }

    return (
        <form onSubmit={handleSubmit} className="space-y-4" noValidate>
            <div className="space-y-2">
                <Label htmlFor="prospect-city">Cidade</Label>
                <Input
                    id="prospect-city"
                    value={form.data.city}
                    onChange={(e) => form.setData('city', e.target.value)}
                    placeholder="Ex.: Blumenau, SC"
                    disabled={!enabled}
                    data-cy="agents-city-input"
                />
                {form.errors.city && (
                    <p className="text-sm font-medium text-destructive">
                        {form.errors.city}
                    </p>
                )}
            </div>

            <div className="space-y-2">
                <Label htmlFor="prospect-keywords">Nichos</Label>
                <Textarea
                    id="prospect-keywords"
                    rows={4}
                    value={form.data.keywords_text}
                    onChange={(e) =>
                        form.setData('keywords_text', e.target.value)
                    }
                    placeholder={
                        'Um nicho por linha.\nEx.:\nclínicas\nrestaurantes'
                    }
                    disabled={!enabled}
                    data-cy="agents-keywords-input"
                />
                {form.errors.keywords && (
                    <p className="text-sm font-medium text-destructive">
                        {form.errors.keywords}
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    Os nichos são somados à cidade na busca do Google Maps.
                </p>
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <div className="space-y-2">
                    <Label htmlFor="prospect-depth">Profundidade (1-50)</Label>
                    <Input
                        id="prospect-depth"
                        type="number"
                        min={1}
                        max={50}
                        value={form.data.depth}
                        onChange={(e) => form.setData('depth', e.target.value)}
                        disabled={!enabled}
                        data-cy="agents-depth-input"
                    />
                    {form.errors['params.depth'] && (
                        <p className="text-sm font-medium text-destructive">
                            {form.errors['params.depth']}
                        </p>
                    )}
                </div>

                <div className="space-y-2">
                    <Label htmlFor="prospect-max-time">
                        Tempo máx. do job (s)
                    </Label>
                    <Input
                        id="prospect-max-time"
                        type="number"
                        min={30}
                        max={3600}
                        value={form.data.max_time}
                        onChange={(e) =>
                            form.setData('max_time', e.target.value)
                        }
                        disabled={!enabled}
                        data-cy="agents-max-time-input"
                    />
                    {form.errors['params.max_time'] && (
                        <p className="text-sm font-medium text-destructive">
                            {form.errors['params.max_time']}
                        </p>
                    )}
                </div>
            </div>

            <div className="flex flex-wrap gap-x-6 gap-y-3">
                <CheckboxOption
                    id="prospect-email"
                    label="Extrair e-mails dos sites"
                    checked={form.data.email}
                    disabled={!enabled}
                    testId="agents-email-checkbox"
                    onChange={(checked) =>
                        form.setData('email', checked === true)
                    }
                />
                <CheckboxOption
                    id="prospect-fast-mode"
                    label="Modo rápido"
                    checked={form.data.fast_mode}
                    disabled={!enabled}
                    testId="agents-fast-mode-checkbox"
                    onChange={(checked) =>
                        form.setData('fast_mode', checked === true)
                    }
                />
                <CheckboxOption
                    id="prospect-extra-reviews"
                    label="Reviews anônimos"
                    checked={form.data.extra_reviews}
                    disabled={!enabled || form.data.fast_mode}
                    testId="agents-extra-reviews-checkbox"
                    onChange={(checked) =>
                        form.setData('extra_reviews', checked === true)
                    }
                />
            </div>

            <Button
                type="submit"
                disabled={form.processing || !enabled}
                data-cy="agents-save-config-button"
            >
                {form.processing ? 'Salvando...' : 'Salvar configuração'}
            </Button>
        </form>
    );
}

function CheckboxOption({
    id,
    label,
    checked,
    disabled,
    testId,
    onChange,
}: {
    id: string;
    label: string;
    checked: boolean;
    disabled: boolean;
    testId: string;
    onChange: (checked: boolean) => void;
}) {
    return (
        <div className="flex items-center gap-2">
            <Checkbox
                id={id}
                checked={checked}
                disabled={disabled}
                onCheckedChange={onChange}
                data-cy={testId}
            />
            <Label htmlFor={id} className="text-sm font-normal">
                {label}
            </Label>
        </div>
    );
}
