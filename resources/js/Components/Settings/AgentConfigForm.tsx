import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { AgentConfigData } from '@/types/agent-config';

interface AgentConfigFormData {
    service_description: string;
    niches: string;
    tone_summary: string;
}

interface Props {
    /** Prefill source — the settings page `config` prop (empty while pending). */
    config: AgentConfigData;
}

/**
 * Manual edit of the agent identity (CONF-01): the three mandatory fields
 * the agent needs before it can act on behalf of the user. Saving them is
 * the manual unlock path for the CONF-03 read-only gate.
 */
export default function AgentConfigForm({ config }: Props) {
    const form = useForm<AgentConfigFormData>({
        service_description: config.service_description ?? '',
        niches: config.niches ?? '',
        tone_summary: config.tone_summary ?? '',
    });

    // Completion is redirect-driven (Register page mold): the update
    // redirects back to `agent-config.edit`, which re-renders the page —
    // the typed values ARE the persisted truth, so there is nothing to
    // close or reset on success.
    function handleSubmit(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        form.put(route('agent-config.update'));
    }

    return (
        <form onSubmit={handleSubmit} className="space-y-4" noValidate>
            <div className="space-y-2">
                <Label htmlFor="config-service">Descrição do serviço</Label>
                <Textarea
                    id="config-service"
                    rows={4}
                    placeholder="O que você faz e quais são os seus diferenciais."
                    value={form.data.service_description}
                    onChange={(e) =>
                        form.setData('service_description', e.target.value)
                    }
                    data-cy="config-service-input"
                />
                {form.errors.service_description && (
                    <p className="text-sm font-medium text-destructive">
                        {form.errors.service_description}
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    O que você faz e quais são os seus diferenciais.
                </p>
            </div>

            <div className="space-y-2">
                <Label htmlFor="config-niches">Nichos</Label>
                <Textarea
                    id="config-niches"
                    rows={4}
                    placeholder="Quem você atende — e quem você não atende."
                    value={form.data.niches}
                    onChange={(e) => form.setData('niches', e.target.value)}
                    data-cy="config-niches-input"
                />
                {form.errors.niches && (
                    <p className="text-sm font-medium text-destructive">
                        {form.errors.niches}
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    Limites de atuação: quem você atende e quem você não atende.
                </p>
            </div>

            <div className="space-y-2">
                <Label htmlFor="config-tone">Tom de conversa</Label>
                <Textarea
                    id="config-tone"
                    rows={4}
                    placeholder="Como o agente deve conversar com os seus leads."
                    value={form.data.tone_summary}
                    onChange={(e) =>
                        form.setData('tone_summary', e.target.value)
                    }
                    data-cy="config-tone-input"
                />
                {form.errors.tone_summary && (
                    <p className="text-sm font-medium text-destructive">
                        {form.errors.tone_summary}
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    Resumo do tom aprendido no onboarding, aplicado a cada
                    conversa.
                </p>
            </div>

            <Button
                type="submit"
                disabled={form.processing}
                data-cy="submit-button"
            >
                {form.processing ? 'Salvando...' : 'Salvar'}
            </Button>
        </form>
    );
}
