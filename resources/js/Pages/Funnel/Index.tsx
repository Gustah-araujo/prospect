import { RefreshCw } from 'lucide-react';
import { useState } from 'react';
import { usePage } from '@inertiajs/react';

import AgentConfigPendingAlert from '@/Components/Shared/AgentConfigPendingAlert';
import DeleteOpportunityDialog from '@/Components/Funnel/DeleteOpportunityDialog';
import FunnelBoard from '@/Components/Funnel/FunnelBoard';
import OpportunityForm from '@/Components/Funnel/OpportunityForm';
import { Button } from '@/components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useRefresh } from '@/hooks/use-refresh';
import { cn } from '@/lib/utils';
import type { Contact } from '@/types/contact';
import type { Opportunity } from '@/types/opportunity';

interface Props {
    opportunities: Opportunity[];
    /** Full contact list for the form combobox (name-ordered). */
    contacts: Contact[];
}

const RELOAD_ONLY = ['opportunities'];
const AUTO_REFRESH_MS = 30000;

export default function FunnelIndex({ opportunities, contacts }: Props) {
    const [formOpen, setFormOpen] = useState(false);
    const [editingOpportunity, setEditingOpportunity] =
        useState<Opportunity | null>(null);
    const [deletingOpportunity, setDeletingOpportunity] =
        useState<Opportunity | null>(null);

    // CONF-03 UI: while the agent config is pending the board is
    // read-only — new/edit/delete actions and drags are disabled, the
    // pending banner (CONF-02) links to the settings page.
    const configComplete = usePage().props.agent_config.complete;
    const { refresh, refreshing } = useRefresh(RELOAD_ONLY, AUTO_REFRESH_MS);

    function openCreateDialog(): void {
        setEditingOpportunity(null);
        setFormOpen(true);
    }

    function openEditDialog(opportunity: Opportunity): void {
        setEditingOpportunity(opportunity);
        setFormOpen(true);
    }

    function openDeleteDialog(opportunity: Opportunity): void {
        setDeletingOpportunity(opportunity);
    }

    return (
        <AuthenticatedLayout>
            {/* Full-height board: the wrapper is capped at the viewport minus
                the header (h-14) and the main padding (p-6), so a column with
                many cards scrolls internally instead of growing the page. */}
            <div className="flex h-[calc(100dvh_-_3.5rem_-_3rem)] flex-col gap-6">
                {!configComplete && <AgentConfigPendingAlert />}

                <div className="flex items-center justify-between">
                    <h1 className="text-3xl font-bold tracking-tight">
                        Funil de vendas
                    </h1>
                    <div className="flex items-center gap-2">
                        {/* Auto-refresh a cada 30s (pulada com a aba inativa)
                            — ver o hook use-refresh. */}
                        <Button
                            variant="outline"
                            onClick={refresh}
                            disabled={refreshing}
                            data-cy="funnel-refresh-button"
                        >
                            <RefreshCw
                                className={cn(
                                    'size-4',
                                    refreshing && 'animate-spin',
                                )}
                            />
                            {refreshing ? 'Atualizando...' : 'Atualizar'}
                        </Button>
                        <Button
                            onClick={openCreateDialog}
                            disabled={!configComplete}
                            data-cy="new-opportunity-button"
                        >
                            Nova oportunidade
                        </Button>
                    </div>
                </div>

                <FunnelBoard
                    opportunities={opportunities}
                    onEdit={openEditDialog}
                    onDelete={openDeleteDialog}
                    agentConfigComplete={configComplete}
                />

                {formOpen && (
                    <OpportunityForm
                        contacts={contacts}
                        opportunity={editingOpportunity}
                        onClose={() => setFormOpen(false)}
                    />
                )}

                <DeleteOpportunityDialog
                    opportunity={deletingOpportunity}
                    open={deletingOpportunity !== null}
                    onOpenChange={(open) => {
                        if (!open) setDeletingOpportunity(null);
                    }}
                />
            </div>
        </AuthenticatedLayout>
    );
}
