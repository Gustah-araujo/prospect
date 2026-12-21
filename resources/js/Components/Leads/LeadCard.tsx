import { Info, LoaderCircle, Sparkles } from 'lucide-react';
import { router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { formatCurrency } from '@/lib/format-currency';
import { dispatchToast } from '@/lib/toast';
import { cn } from '@/lib/utils';
import { isTerminalLeadStatus } from '@/types/lead';
import type { Opportunity } from '@/types/opportunity';

interface Props {
    lead: Opportunity;
    /** Opens the read-only details dialog for this lead. */
    onShowDetails: () => void;
}

/**
 * Draggable leads-board card. `data-id`/`data-cycle` feed dragula's
 * moves/drop logic; the root carries the E2E selector `lead-card-{uuid}`.
 *
 * A card ainda não enriquecido ganha a ação "Enriquecer", que enfileira
 * UMA run para o lead (router POST `leads.enrich`). Com o slot livre ela
 * inicia na hora; com outra run ativa fica pendente — o próprio card
 * reflete o estado ("Na fila"/"Enriquecendo") a partir do run mais recente.
 *
 * Read-only by design (LEAD-02): leads are created from the contact
 * checkbox and edited in the funnel after promotion. The contact name
 * keeps showing even for soft-deleted contacts (it arrives nested in the
 * resource).
 *
 * While the agent config is pending (CONF-03 UI) the cursor stops
 * advertising a drag the board would refuse anyway; terminal cards
 * (reprovado) are anchored.
 */
export default function LeadCard({ lead, onShowDetails }: Props) {
    const { id, title, lead_status, value, contact, latest_enrichment_run } =
        lead;
    const terminal = lead_status !== null && isTerminalLeadStatus(lead_status);
    const configComplete = usePage().props.agent_config.complete;
    const [enqueuing, setEnqueuing] = useState(false);

    const enrichmentPending = latest_enrichment_run?.status === 'pending';
    const enrichmentRunning = latest_enrichment_run?.status === 'running';
    const canEnrich = lead_status === 'nao_enriquecido' && configComplete;

    function handleEnrich(): void {
        setEnqueuing(true);

        router.post(
            route('leads.enrich', { opportunity: id }),
            {},
            {
                preserveScroll: true,
                onFinish: () => setEnqueuing(false),
                onError: () => {
                    // 403 (config pending) / 404 / rede: o backend só
                    // flasha no sucesso, então o erro sai daqui.
                    const message =
                        'Não foi possível enfileirar o enriquecimento.';
                    toast.error(message);
                    dispatchToast('error', message);
                },
            },
        );
    }

    return (
        <div
            data-cy={`lead-card-${id}`}
            data-id={id}
            data-cycle={lead_status}
            className={cn(
                'rounded-md border bg-card p-3 shadow-sm',
                terminal || !configComplete
                    ? 'cursor-default'
                    : 'cursor-grab active:cursor-grabbing',
            )}
        >
            <div data-cy="lead-card" className="flex items-start gap-1">
                <p className="min-w-0 flex-1 truncate text-sm font-medium">
                    {title}
                </p>
                <button
                    type="button"
                    onClick={(event) => {
                        // The kanban card is draggable; the details button is
                        // a click target and must never start a drag.
                        event.stopPropagation();
                        onShowDetails();
                    }}
                    title="Ver detalhes do lead"
                    aria-label={`Ver detalhes de ${title}`}
                    data-no-drag=""
                    data-cy={`lead-card-details-button-${id}`}
                    className="-mr-1 -mt-1 shrink-0 rounded p-1 text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                >
                    <Info className="h-4 w-4" />
                </button>
            </div>
            <div className="mt-1 flex items-baseline justify-between gap-2">
                <span className="text-xs text-muted-foreground">
                    {contact.name}
                </span>
                {value !== null && (
                    <span className="text-sm font-semibold">
                        {formatCurrency(value)}
                    </span>
                )}
            </div>
            {canEnrich && (
                <Button
                    variant="outline"
                    size="sm"
                    className="mt-2 w-full"
                    onClick={handleEnrich}
                    disabled={
                        enqueuing || enrichmentPending || enrichmentRunning
                    }
                    data-no-drag=""
                    data-cy={`lead-card-enrich-button-${id}`}
                >
                    {enrichmentPending ? (
                        'Na fila'
                    ) : enrichmentRunning ? (
                        'Enriquecendo...'
                    ) : enqueuing ? (
                        <>
                            <LoaderCircle className="size-3.5 animate-spin" />
                            Enfileirando...
                        </>
                    ) : (
                        <>
                            <Sparkles className="size-3.5" />
                            Enriquecer
                        </>
                    )}
                </Button>
            )}
        </div>
    );
}
