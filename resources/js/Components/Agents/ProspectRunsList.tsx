import { LoaderCircle } from 'lucide-react';

import { Badge } from '@/components/ui/badge';
import {
    PROSPECT_STATUS_LABELS,
    isActiveProspectStatus,
} from '@/types/prospect';
import type { ProspectRun, ProspectRunStatus } from '@/types/prospect';

interface Props {
    runs: ProspectRun[];
}

function formatDate(value: string | null): string {
    if (!value) return '—';

    return new Date(value).toLocaleString('pt-BR');
}

function statusVariant(status: ProspectRunStatus) {
    switch (status) {
        case 'running':
            return 'default' as const;
        case 'awaiting_scrape':
            return 'secondary' as const;
        case 'failed':
            return 'destructive' as const;
        default:
            return 'outline' as const;
    }
}

/** History of the user's prospecting runs, active ones first (backend order). */
export default function ProspectRunsList({ runs }: Props) {
    return (
        <section className="space-y-2" data-cy="prospect-runs-list">
            <h3 className="text-sm font-medium text-muted-foreground">
                Jobs de prospecção
            </h3>

            {runs.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Nenhuma prospecção disparada ainda.
                </p>
            ) : (
                <ul className="space-y-2">
                    {runs.map((run) => (
                        <li
                            key={run.id}
                            data-cy="prospect-run-item"
                            className="space-y-1 rounded-md border p-3"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-sm font-medium">
                                    {run.city}
                                </p>
                                <Badge
                                    variant={statusVariant(run.status)}
                                    data-cy="prospect-run-status"
                                >
                                    {isActiveProspectStatus(run.status) && (
                                        <LoaderCircle
                                            className="animate-spin"
                                            aria-hidden="true"
                                        />
                                    )}
                                    {PROSPECT_STATUS_LABELS[run.status] ??
                                        run.status_label}
                                </Badge>
                            </div>

                            <p className="text-xs text-muted-foreground">
                                {run.keywords.join(', ')}
                            </p>

                            {run.status === 'completed' && (
                                <p
                                    className="text-xs"
                                    data-cy="prospect-run-counters"
                                >
                                    <span className="font-semibold text-emerald-600">
                                        {run.imported_count} importados
                                    </span>
                                    {' · '}
                                    <span className="text-muted-foreground">
                                        {run.skipped_count} ignorados
                                    </span>
                                </p>
                            )}

                            {run.error && (
                                <p className="text-xs text-rose-600">
                                    {run.error}
                                </p>
                            )}

                            <p className="text-xs text-muted-foreground">
                                {formatDate(run.created_at)}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
