import { formatCurrency } from '@/lib/format-currency';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { LEAD_STATUS_LABELS } from '@/types/lead';
import type { Contact } from '@/types/contact';
import type { LeadEnrichmentRun } from '@/types/enrichment';
import type { Opportunity, OpportunityNote } from '@/types/opportunity';

interface Props {
    lead: Opportunity | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}

const VERDICT_LABELS: Record<string, string> = {
    faz_sentido: 'Faz sentido',
    nao_faz_sentido: 'Não faz sentido',
};

function formatDate(value: string | null): string {
    if (!value) return '—';

    return new Date(value).toLocaleString('pt-BR');
}

function ReasonSection({ reason }: { reason: string | null }) {
    return (
        <section className="space-y-1">
            <h3 className="text-sm font-medium text-muted-foreground">
                Motivo da decisão
            </h3>
            {reason ? (
                <p
                    data-cy="lead-details-reason"
                    className="whitespace-pre-wrap text-sm"
                >
                    {reason}
                </p>
            ) : (
                <p className="text-sm text-muted-foreground">
                    Nenhum motivo registrado até agora.
                </p>
            )}
        </section>
    );
}

function DossierSection({ run }: { run: LeadEnrichmentRun }) {
    return (
        <section
            data-cy="lead-details-dossier"
            className="space-y-3 rounded-md border bg-muted/30 p-3"
        >
            <div className="flex items-center justify-between gap-2">
                <h3 className="text-sm font-medium text-muted-foreground">
                    Dossiê do agente
                </h3>
                {run.fit_score !== null && (
                    <span className="text-xs font-semibold">
                        Fit {run.fit_score}/100
                    </span>
                )}
            </div>

            {run.verdict && (
                <p className="text-sm">
                    <span className="font-medium">Veredito:</span>{' '}
                    {VERDICT_LABELS[run.verdict] ?? run.verdict}
                </p>
            )}

            {run.summary && (
                <p className="whitespace-pre-wrap text-sm">{run.summary}</p>
            )}

            {run.company_size && (
                <p className="text-sm">
                    <span className="font-medium">Porte:</span>{' '}
                    {run.company_size}
                </p>
            )}

            <BulletList title="Dores" items={run.pains} />
            <BulletList title="Sinais" items={run.signals} />

            {run.sources.length > 0 && (
                <div className="space-y-1">
                    <p className="text-sm font-medium">Fontes</p>
                    <ul className="space-y-1 text-sm">
                        {run.sources.map((source, index) => (
                            <li key={`${source}-${index}`}>
                                {source.startsWith('http') ? (
                                    <a
                                        href={source}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="break-all text-primary underline-offset-2 hover:underline"
                                    >
                                        {source}
                                    </a>
                                ) : (
                                    <span className="text-muted-foreground">
                                        {source}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            <p className="text-xs text-muted-foreground">
                Tentativa {run.attempts} · concluído em{' '}
                {formatDate(run.finished_at)}
            </p>
        </section>
    );
}

function BulletList({ title, items }: { title: string; items: string[] }) {
    if (items.length === 0) return null;

    return (
        <div className="space-y-1">
            <p className="text-sm font-medium">{title}</p>
            <ul className="list-inside list-disc text-sm text-muted-foreground">
                {items.map((item, index) => (
                    <li key={`${item}-${index}`}>{item}</li>
                ))}
            </ul>
        </div>
    );
}

function NotesSection({ notes }: { notes: OpportunityNote[] }) {
    return (
        <section data-cy="lead-details-notes" className="space-y-2">
            <h3 className="text-sm font-medium text-muted-foreground">
                Notas do agente
            </h3>
            {notes.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Nenhuma anotação ainda.
                </p>
            ) : (
                <ul className="space-y-2">
                    {notes.map((note) => (
                        <li
                            key={note.id}
                            className="rounded-md border bg-muted/30 p-2"
                        >
                            <p className="whitespace-pre-wrap text-sm">
                                {note.body}
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                {note.author === 'agent'
                                    ? 'Agente'
                                    : note.author === 'user'
                                      ? 'Você'
                                      : 'Sistema'}{' '}
                                ·{' '}
                                {new Date(note.created_at).toLocaleString(
                                    'pt-BR',
                                )}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function ContactSection({ contact }: { contact: Contact }) {
    return (
        <section data-cy="lead-details-contact" className="space-y-1">
            <h3 className="text-sm font-medium text-muted-foreground">
                Contato
            </h3>
            <dl className="space-y-1 text-sm">
                <Row label="Nome">
                    <span className="font-medium">{contact.name}</span>
                </Row>
                {contact.company && (
                    <Row label="Empresa">{contact.company}</Row>
                )}
                {contact.email && (
                    <Row label="E-mail">
                        <a
                            href={`mailto:${contact.email}`}
                            className="text-primary underline-offset-2 hover:underline"
                        >
                            {contact.email}
                        </a>
                    </Row>
                )}
                {contact.phone && <Row label="Telefone">{contact.phone}</Row>}
            </dl>
            {contact.notes && (
                <p className="whitespace-pre-wrap pt-1 text-xs text-muted-foreground">
                    {contact.notes}
                </p>
            )}
        </section>
    );
}

function Row({
    label,
    children,
}: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex justify-between gap-4">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right">{children}</dd>
        </div>
    );
}

/**
 * Read-only details dialog for a leads-board card: contact data, the agent's
 * enrichment dossier and — above all — the recorded reason why the lead was
 * qualified or rejected. Nothing here is editable: the reason belongs to the
 * agent and must not be rewritten by hand.
 */
export default function LeadDetailsDialog({ lead, open, onOpenChange }: Props) {
    const reason = lead?.lead_reason ?? null;
    const run = lead?.latest_enrichment_run ?? null;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                data-cy="lead-details-dialog"
                className="max-h-[85vh] w-[92vw] overflow-y-auto break-words sm:w-[80vw] sm:max-w-none lg:w-[70vw]"
            >
                <DialogHeader>
                    <DialogTitle className="truncate">
                        {lead?.title ?? 'Detalhes do lead'}
                    </DialogTitle>
                    <DialogDescription className="flex flex-wrap items-center gap-2">
                        {lead?.lead_status && (
                            <span className="text-sm font-medium text-muted-foreground">
                                {LEAD_STATUS_LABELS[lead.lead_status]}
                            </span>
                        )}
                        {lead?.value !== null && lead?.value !== undefined && (
                            <span className="font-semibold">
                                {formatCurrency(lead.value)}
                            </span>
                        )}
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-5">
                    <ReasonSection reason={reason} />
                    {run && <DossierSection run={run} />}
                    {lead?.notes && <NotesSection notes={lead.notes} />}
                    {lead?.contact && <ContactSection contact={lead.contact} />}
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                        data-cy="lead-details-close-button"
                    >
                        Fechar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
