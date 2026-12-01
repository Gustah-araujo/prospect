import { Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';

import { Button } from '@/components/ui/button';

/**
 * Pending-config banner (CONF-02 UI): fixed at the top of the board
 * content and NOT dismissible — the user can explore every screen, but
 * the reminder stays until the config is completed (via onboarding or
 * the manual settings form).
 */
export default function AgentConfigPendingAlert() {
    return (
        <div
            data-cy="agent-config-alert"
            className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3"
        >
            <div className="flex items-center gap-3">
                <TriangleAlert
                    className="size-5 shrink-0 text-amber-600"
                    aria-hidden="true"
                />
                <p className="text-sm font-medium text-amber-900">
                    Configure o agente para liberar as ações do sistema.
                </p>
            </div>

            <div className="flex items-center gap-2">
                <Button asChild size="sm" data-cy="alert-config-button">
                    <Link href={route('agent-config.edit')}>
                        Preencher Configurações
                    </Link>
                </Button>

                {/* The conversational unlock path (ONB-01): the chat is
                    pulável, so it opens without blocking anything. */}
                <Button
                    asChild
                    variant="outline"
                    size="sm"
                    data-cy="alert-onboarding-button"
                >
                    <Link href={route('onboarding.show')}>
                        Fazer onboarding
                    </Link>
                </Button>
            </div>
        </div>
    );
}
