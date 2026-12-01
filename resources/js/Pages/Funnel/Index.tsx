import { useState } from 'react';

import DeleteOpportunityDialog from '@/Components/Funnel/DeleteOpportunityDialog';
import FunnelBoard from '@/Components/Funnel/FunnelBoard';
import OpportunityForm from '@/Components/Funnel/OpportunityForm';
import { Button } from '@/components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import type { Contact } from '@/types/contact';
import type { Opportunity } from '@/types/opportunity';

interface Props {
    opportunities: Opportunity[];
    /** Full contact list for the form combobox (name-ordered). */
    contacts: Contact[];
}

export default function FunnelIndex({ opportunities, contacts }: Props) {
    const [formOpen, setFormOpen] = useState(false);
    const [editingOpportunity, setEditingOpportunity] =
        useState<Opportunity | null>(null);
    const [deletingOpportunity, setDeletingOpportunity] =
        useState<Opportunity | null>(null);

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
            <div className="space-y-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-3xl font-bold tracking-tight">
                        Funil de vendas
                    </h1>
                    <Button
                        onClick={openCreateDialog}
                        data-cy="new-opportunity-button"
                    >
                        Nova oportunidade
                    </Button>
                </div>

                <FunnelBoard
                    opportunities={opportunities}
                    onEdit={openEditDialog}
                    onDelete={openDeleteDialog}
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
