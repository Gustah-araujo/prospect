import { Button } from '@/components/ui/button';
import FunnelBoard from '@/Components/Funnel/FunnelBoard';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import type { Opportunity } from '@/types/opportunity';

interface Props {
    opportunities: Opportunity[];
}

export default function FunnelIndex({ opportunities }: Props) {
    // TODO(T16): opens the OpportunityForm dialog (PIPE-01/PIPE-04). The
    // button ships intentionally inert so the E2E F2 scene (written in T16)
    // can bind to `new-opportunity-button` with no further changes here.
    function openCreateDialog(): void {
        // No-op until T16 wires the dialog.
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

                <FunnelBoard opportunities={opportunities} />
            </div>
        </AuthenticatedLayout>
    );
}
