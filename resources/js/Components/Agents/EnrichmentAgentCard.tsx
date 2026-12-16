import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import EnrichmentRunsList from '@/Components/Agents/EnrichmentRunsList';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { LeadEnrichmentRun } from '@/types/enrichment';

interface Props {
    runs: LeadEnrichmentRun[];
    /** CONF-03 UI gate: dispatch needs a complete agent config. */
    agentConfigComplete: boolean;
}

/**
 * Lead-enrichment agent card: dispatches the user's next cold lead and
 * lists the enrichment runs with their dossier summary.
 */
export default function EnrichmentAgentCard({
    runs,
    agentConfigComplete,
}: Props) {
    const dispatch = useForm();

    function handleDispatch(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        dispatch.post(route('agent.enrichment-run'));
    }

    return (
        <Card data-cy="enrichment-agent-card">
            <CardHeader className="pb-3">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <CardTitle className="text-lg font-semibold">
                            Agente de enriquecimento
                        </CardTitle>
                        <CardDescription>
                            Dispare o agente que investiga os leads frios e
                            decide se fazem sentido para você.
                        </CardDescription>
                    </div>

                    <Button
                        onClick={handleDispatch}
                        disabled={dispatch.processing || !agentConfigComplete}
                        data-cy="agents-dispatch-enrichment-button"
                    >
                        {dispatch.processing
                            ? 'Disparando...'
                            : 'Disparar enriquecimento'}
                    </Button>
                </div>
            </CardHeader>

            <CardContent>
                <EnrichmentRunsList runs={runs} />
            </CardContent>
        </Card>
    );
}
