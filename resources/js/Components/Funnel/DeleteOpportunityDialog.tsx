import { router } from '@inertiajs/react';

import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import type { Opportunity } from '@/types/opportunity';

interface Props {
    opportunity: Opportunity | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

/**
 * Soft-delete confirmation for an opportunity. The backend redirects back to
 * `funnel.index`, which re-delivers the board without the deleted card; the
 * flash toast is dispatched by the global `useFlashToasts` hook.
 */
export default function DeleteOpportunityDialog({
    opportunity,
    open,
    onOpenChange,
}: Props) {
    function handleDelete() {
        if (!opportunity) return;

        router.delete(
            route('opportunities.destroy', { opportunity: opportunity.id }),
            {
                onSuccess: () => onOpenChange(false),
            },
        );
    }

    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent data-cy="delete-opportunity-dialog">
                <AlertDialogHeader>
                    <AlertDialogTitle>Excluir oportunidade</AlertDialogTitle>
                    <AlertDialogDescription>
                        {opportunity
                            ? `Tem certeza que deseja excluir "${opportunity.title}"? A oportunidade sairá do funil.`
                            : 'Tem certeza que deseja excluir esta oportunidade?'}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel data-cy="cancel-delete-button">
                        Cancelar
                    </AlertDialogCancel>
                    <AlertDialogAction
                        variant="destructive"
                        onClick={handleDelete}
                        data-cy="confirm-delete-button"
                    >
                        Excluir
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
