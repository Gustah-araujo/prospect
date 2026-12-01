import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

import ContactForm from '@/Components/Contacts/ContactForm';
import DeleteContactDialog from '@/Components/Contacts/DeleteContactDialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import type { Contact, PaginatedContacts } from '@/types/contact';

interface Props {
    contacts: PaginatedContacts;
    search: string;
}

export default function ContactsIndex({ contacts, search }: Props) {
    const [searchTerm, setSearchTerm] = useState(search);
    const [formOpen, setFormOpen] = useState(false);
    const [editingContact, setEditingContact] = useState<Contact | null>(null);
    const [deletingContact, setDeletingContact] = useState<Contact | null>(
        null,
    );

    // CONF-03 UI: while the agent config is pending the list is
    // read-only — create/edit/delete actions are disabled.
    const configPending = !usePage().props.agent_config.complete;

    // Debounced search: after 300ms of idle typing, partially reload the
    // contacts prop. Synced back when the prop matches the local state, so
    // the request fires exactly once per change.
    useEffect(() => {
        if (searchTerm === search) {
            return;
        }

        const timeout = setTimeout(() => {
            router.get(
                route('contacts.index'),
                { search: searchTerm },
                {
                    preserveState: true,
                    preserveScroll: true,
                    only: ['contacts', 'search'],
                },
            );
        }, 300);

        return () => clearTimeout(timeout);
    }, [searchTerm, search]);

    function openCreate() {
        setEditingContact(null);
        setFormOpen(true);
    }

    function openEdit(contact: Contact) {
        setEditingContact(contact);
        setFormOpen(true);
    }

    function goToPage(page: number) {
        router.get(
            route('contacts.index'),
            { search: searchTerm, page },
            {
                preserveState: true,
                preserveScroll: true,
                only: ['contacts', 'search'],
            },
        );
    }

    const isEmpty = contacts.data.length === 0;
    const { current_page: currentPage, last_page: lastPage } = contacts.meta;

    // The header CTA carries the tooltip only while it is disabled —
    // once the config is complete there is nothing to explain.
    const newContactButton = (
        <Button
            onClick={openCreate}
            disabled={configPending}
            data-cy="new-contact-button"
        >
            Novo contato
        </Button>
    );

    return (
        <AuthenticatedLayout>
            <div className="space-y-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-3xl font-bold tracking-tight">
                        Contatos
                    </h1>
                    {configPending ? (
                        <Tooltip>
                            {/* Span wrapper: a disabled button swallows
                                pointer events, which would also swallow
                                the tooltip hover. */}
                            <TooltipTrigger asChild>
                                <span>{newContactButton}</span>
                            </TooltipTrigger>
                            <TooltipContent>
                                Requer configuração do agente
                            </TooltipContent>
                        </Tooltip>
                    ) : (
                        newContactButton
                    )}
                </div>

                <Input
                    placeholder="Buscar por nome ou e-mail..."
                    value={searchTerm}
                    onChange={(e) => setSearchTerm(e.target.value)}
                    className="max-w-sm"
                    data-cy="search-input"
                />

                {isEmpty ? (
                    <div
                        className="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed p-12 text-center"
                        data-cy="empty-state"
                    >
                        <p className="text-lg font-semibold">
                            Nenhum contato ainda.
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {searchTerm
                                ? 'Nada corresponde à sua busca. Ajuste os termos ou crie o primeiro!'
                                : 'Crie o primeiro!'}
                        </p>
                        <Button
                            variant="outline"
                            className="mt-2"
                            onClick={openCreate}
                            data-cy="empty-state-cta"
                        >
                            Criar primeiro contato
                        </Button>
                    </div>
                ) : (
                    <>
                        <Table data-cy="contact-table">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nome</TableHead>
                                    <TableHead>E-mail</TableHead>
                                    <TableHead>Telefone</TableHead>
                                    <TableHead>Empresa</TableHead>
                                    <TableHead className="text-right">
                                        Ações
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {contacts.data.map((contact) => (
                                    <TableRow
                                        key={contact.id}
                                        data-cy="contact-row"
                                    >
                                        <TableCell className="font-medium">
                                            {contact.name}
                                        </TableCell>
                                        <TableCell>{contact.email}</TableCell>
                                        <TableCell>{contact.phone}</TableCell>
                                        <TableCell>{contact.company}</TableCell>
                                        <TableCell className="text-right">
                                            <div className="flex justify-end gap-2">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={configPending}
                                                    onClick={() =>
                                                        openEdit(contact)
                                                    }
                                                    data-cy="edit-contact-button"
                                                >
                                                    Editar
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-destructive hover:text-destructive"
                                                    disabled={configPending}
                                                    onClick={() =>
                                                        setDeletingContact(
                                                            contact,
                                                        )
                                                    }
                                                    data-cy="delete-contact-button"
                                                >
                                                    Excluir
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>

                        {lastPage > 1 && (
                            <div className="flex items-center justify-between">
                                <p className="text-sm text-muted-foreground">
                                    Página {currentPage} de {lastPage}
                                </p>
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={currentPage <= 1}
                                        onClick={() =>
                                            goToPage(currentPage - 1)
                                        }
                                    >
                                        Anterior
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={currentPage >= lastPage}
                                        onClick={() =>
                                            goToPage(currentPage + 1)
                                        }
                                    >
                                        Próxima
                                    </Button>
                                </div>
                            </div>
                        )}
                    </>
                )}

                {formOpen && (
                    <ContactForm
                        contact={editingContact}
                        onClose={() => setFormOpen(false)}
                    />
                )}

                <DeleteContactDialog
                    contact={deletingContact}
                    open={deletingContact !== null}
                    onOpenChange={(open) => {
                        if (!open) setDeletingContact(null);
                    }}
                />
            </div>
        </AuthenticatedLayout>
    );
}
