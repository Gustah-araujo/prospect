import { LoaderCircle } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import type { LeadEnrichmentRun } from '@/types/enrichment';

interface Props {
    runs: LeadEnrichmentRun[];
}

const VERDICT_LABELS: Record<string, string> = {
    faz_sentido: 'Faz sentido',
    nao_faz_sentido: 'Não faz sentido',
};

function formatDate(value: string | null): string {
    if (!value) return '—';

    return new Date(value).toLocaleString('pt-BR');
}

function statusVariant(status: string) {
    switch (status) {
        case 'running':
            return 'default' as const;
        case 'failed':
            return 'destructive' as const;
        default:
            return 'outline' as const;
    }
}

/** History of the user's enrichment runs, active ones first (backend order). */
export default function EnrichmentRunsList({ runs }: Props) {
    return (
        <section className="space-y-2" data-cy="enrichment-runs-list">
            <h3 className="text-sm font-medium text-muted-foreground">
                Jobs de enriquecimento
            </h3>

            {runs.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Nenhum enriquecimento disparado ainda.
                </p>
            ) : (
                <ul className="space-y-2">
                    {runs.map((run) => (
                        <li
                            key={run.id}
                            data-cy="enrichment-run-item"
                            className="space-y-1 rounded-md border p-3"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-sm font-medium">
                                    {run.lead_title ?? 'Lead sem título'}
                                </p>
                                <Badge
                                    variant={statusVariant(run.status)}
                                    data-cy="enrichment-run-status"
                                >
                                    {run.status === 'running' && (
                                        <LoaderCircle
                                            className="animate-spin"
                                            aria-hidden="true"
                                        />
                                    )}
                                    {run.status_label}
                                </Badge>
                            </div>

                            {run.contact_name && (
                                <p className="text-xs text-muted-foreground">
                                    {run.contact_name}
                                </p>
                            )}

                            {run.fit_score !== null && (
                                <p className="text-xs">
                                    <span className="font-semibold">
                                        Fit {run.fit_score}/100
                                    </span>
                                    {run.verdict && (
                                        <span className="text-muted-foreground">
                                            {' · '}
                                            {VERDICT_LABELS[run.verdict] ??
                                                run.verdict}
                                        </span>
                                    )}
                                </p>
                            )}

                            {run.error && (
                                <p className="text-xs text-rose-600">
                                    {run.error}
                                </p>
                            )}

                            <p className="text-xs text-muted-foreground">
                                Tentativa {run.attempts} ·{' '}
                                {formatDate(run.finished_at ?? run.started_at)}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
