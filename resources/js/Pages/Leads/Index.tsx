import { usePage } from '@inertiajs/react';

import LeadsBoard from '@/Components/Leads/LeadsBoard';
import AgentConfigPendingAlert from '@/Components/Shared/AgentConfigPendingAlert';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import type { Opportunity } from '@/types/opportunity';

interface Props {
    /** FLAT list of the user's leads ordered by cycle status + position. */
    leads: Opportunity[];
}

/**
 * Leads board (LEAD-02): kanban por estado do ciclo de pré-qualificação.
 * Read-only view by design — leads are CREATED from the contact checkbox
 * (LEAD-01) and, once qualified, live (and are edited) in the funnel, so
 * there are no create/edit dialogs here.
 */
export default function LeadsIndex({ leads }: Props) {
    // CONF-03 UI: while the agent config is pending the board is
    // read-only — drags are disabled and the pending banner (CONF-02)
    // links to the settings page.
    const configComplete = usePage().props.agent_config.complete;

    return (
        <AuthenticatedLayout>
            {/* Full-height board: the wrapper is capped at the viewport minus
                the header (h-14) and the main padding (p-6), so a column with
                many cards scrolls internally instead of growing the page. */}
            <div className="flex h-[calc(100dvh_-_3.5rem_-_3rem)] flex-col gap-6">
                {!configComplete && <AgentConfigPendingAlert />}

                <h1 className="text-3xl font-bold tracking-tight">Leads</h1>

                <LeadsBoard
                    leads={leads}
                    agentConfigComplete={configComplete}
                />
            </div>
        </AuthenticatedLayout>
    );
}
