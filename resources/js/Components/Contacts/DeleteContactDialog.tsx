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
import type { Contact } from '@/types/contact';

interface Props {
    contact: Contact | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

/**
 * Soft-delete confirmation for a contact. The backend redirects back to
 * `contacts.index`, which reloads the list; the flash toast is dispatched by
 * the global `useFlashToasts` hook.
 */
export default function DeleteContactDialog({
    contact,
    open,
    onOpenChange,
}: Props) {
    function handleDelete() {
        if (!contact) return;

        router.delete(route('contacts.destroy', { contact: contact.id }), {
            onSuccess: () => onOpenChange(false),
        });
    }

    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent data-cy="delete-contact-dialog">
                <AlertDialogHeader>
                    <AlertDialogTitle>Excluir contato</AlertDialogTitle>
                    <AlertDialogDescription>
                        {contact
                            ? `Tem certeza que deseja excluir "${contact.name}"? O contato sairá da sua lista.`
                            : 'Tem certeza que deseja excluir este contato?'}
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
