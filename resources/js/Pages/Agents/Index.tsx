import { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';

import EnrichmentAgentCard from '@/Components/Agents/EnrichmentAgentCard';
import ProspectAgentCard from '@/Components/Agents/ProspectAgentCard';
import AgentConfigPendingAlert from '@/Components/Shared/AgentConfigPendingAlert';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Button } from '@/components/ui/button';
import type { LeadEnrichmentRun } from '@/types/enrichment';
import type { ProspectConfigData, ProspectRun } from '@/types/prospect';
import { isActiveProspectStatus } from '@/types/prospect';

interface Props {
    /** Reusable prospecting configuration (empty while never saved). */
    config: ProspectConfigData;
    /** The user's prospecting runs, active first. */
    prospectRuns: ProspectRun[];
    /** The user's enrichment runs, active first. */
    enrichmentRuns: LeadEnrichmentRun[];
}

const POLL_INTERVAL_MS = 5000;

const PARTIAL_RELOAD_ONLY = ['prospectRuns', 'enrichmentRuns'];

/**
 * Agents screen: one page for the prospecting agent (config + dispatch +
 * history) and the lead-enrichment agent (dispatch + history). While any
 * run is active the lists poll lightly; the refresh button forces a reload.
 */
export default function AgentsIndex({
    config,
    prospectRuns,
    enrichmentRuns,
}: Props) {
    // CONF-03 UI: the banner guides the user to complete the agent config;
    // the dispatch buttons stay disabled until then.
    const configComplete = usePage().props.agent_config.complete;
    const [refreshing, setRefreshing] = useState(false);

    const hasActiveRun =
        prospectRuns.some((run) => isActiveProspectStatus(run.status)) ||
        enrichmentRuns.some((run) => run.status === 'running');

    useEffect(() => {
        if (!hasActiveRun) return;

        const interval = setInterval(() => {
            router.reload({
                only: PARTIAL_RELOAD_ONLY,
                preserveScroll: true,
            });
        }, POLL_INTERVAL_MS);

        return () => clearInterval(interval);
    }, [hasActiveRun]);

    function refresh() {
        setRefreshing(true);

        router.reload({
            only: PARTIAL_RELOAD_ONLY,
            preserveScroll: true,
            onFinish: () => setRefreshing(false),
        });
    }

    return (
        <AuthenticatedLayout>
            <div className="space-y-6" data-cy="agents-page">
                {!configComplete && <AgentConfigPendingAlert />}

                <div className="flex items-start justify-between gap-3">
                    <div className="space-y-1">
                        <h1 className="text-3xl font-bold tracking-tight">
                            Agentes
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Acompanhe e dispare os jobs do agente de prospecção
                            e do agente de enriquecimento de leads.
                        </p>
                    </div>

                    <Button
                        variant="outline"
                        onClick={refresh}
                        disabled={refreshing}
                        data-cy="agents-refresh-button"
                    >
                        {refreshing ? 'Atualizando...' : 'Atualizar'}
                    </Button>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <ProspectAgentCard
                        config={config}
                        runs={prospectRuns}
                        agentConfigComplete={configComplete}
                    />
                    <EnrichmentAgentCard
                        runs={enrichmentRuns}
                        agentConfigComplete={configComplete}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
