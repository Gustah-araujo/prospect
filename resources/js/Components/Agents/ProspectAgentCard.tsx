import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';

import ProspectConfigForm from '@/Components/Agents/ProspectConfigForm';
import ProspectRunsList from '@/Components/Agents/ProspectRunsList';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import type { ProspectConfigData, ProspectRun } from '@/types/prospect';

interface Props {
    config: ProspectConfigData;
    runs: ProspectRun[];
    /** CONF-03 UI gate: dispatch/config writes need a complete agent config. */
    agentConfigComplete: boolean;
}

/**
 * Prospecting agent card: the reusable config (city + niches + scraper
 * params), the dispatch button and the run history.
 */
export default function ProspectAgentCard({
    config,
    runs,
    agentConfigComplete,
}: Props) {
    const dispatch = useForm();

    function handleDispatch(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        dispatch.post(route('agent.prospect-run'));
    }

    return (
        <Card data-cy="prospect-agent-card">
            <CardHeader className="pb-3">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-1">
                        <CardTitle className="text-lg font-semibold">
                            Agente de prospecção
                        </CardTitle>
                        <CardDescription>
                            Configure cidade e nichos e dispare o job que busca
                            leads no Google Maps.
                        </CardDescription>
                    </div>

                    <Button
                        onClick={handleDispatch}
                        disabled={dispatch.processing || !agentConfigComplete}
                        data-cy="agents-dispatch-prospect-button"
                    >
                        {dispatch.processing
                            ? 'Disparando...'
                            : 'Disparar prospecção'}
                    </Button>
                </div>
            </CardHeader>

            <CardContent className="space-y-6">
                <ProspectConfigForm
                    config={config}
                    enabled={agentConfigComplete}
                />
                <ProspectRunsList runs={runs} />
            </CardContent>
        </Card>
    );
}
