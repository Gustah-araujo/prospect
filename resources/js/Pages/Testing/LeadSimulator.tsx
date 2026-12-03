import ChatPanel from '@/Components/Onboarding/ChatPanel';
import NewConversationDialog from '@/Components/Testing/NewConversationDialog';
import PersonaCard from '@/Components/Testing/PersonaCard';
import SkillLoadPanel from '@/Components/Testing/SkillLoadPanel';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { cn } from '@/lib/utils';
import type {
    LeadSignal,
    LeadSimulation,
    LeadSimulationMessage,
    LeadSimulationSignal,
    LeadSimulationSummary,
    LeadSkillLoad,
} from '@/types/testing';
import { router } from '@inertiajs/react';
import { Download, MessageSquare, Plus, Trash2, UserRound } from 'lucide-react';
import { useState } from 'react';

interface Props {
    /** Sidebar conversations, newest first. */
    simulations: LeadSimulationSummary[];
    /** The selected conversation, or null when none exists yet. */
    simulation: LeadSimulation | null;
    /** Selected simulation transcript, oldest first. */
    messages: LeadSimulationMessage[];
    /** True while a queued turn is running for the selected simulation. */
    chatPending: boolean;
    /** Qualification signals from the selected simulation, newest first. */
    signals: LeadSimulationSignal[];
    /** Sales skills loaded by the agent in the selected simulation, newest first. */
    skills: LeadSkillLoad[];
    /** Configured business niches available for generated personas. */
    nicheOptions: string[];
}

const CHAT_EXTRA_KEYS = [
    'chatPending',
    'signals',
    'skills',
    'simulation',
    'simulations',
];
const TIME_FORMATTER = new Intl.DateTimeFormat('pt-BR', {
    hour: '2-digit',
    minute: '2-digit',
});
const SHORT_DATE_FORMATTER = new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
});
const SIGNAL_LABELS: Record<LeadSignal, string> = {
    interesse: 'Interesse',
    qualificado: 'Qualificado',
    nao_interessado: 'Não interessado',
};

function formatShortDate(isoDate: string): string {
    const date = new Date(isoDate);
    const isToday = date.toDateString() === new Date().toDateString();

    return isToday
        ? TIME_FORMATTER.format(date)
        : SHORT_DATE_FORMATTER.format(date);
}

function conversationTitle(simulation: LeadSimulationSummary): string {
    return simulation.title ?? 'Conversa sem persona';
}

interface SimulationSidebarProps {
    simulations: LeadSimulationSummary[];
    activeId: string | null;
    onCreate: () => void;
}

function SimulationSidebar({
    simulations,
    activeId,
    onCreate,
}: SimulationSidebarProps) {
    const canExport = simulations.length > 0;
    function handleDelete(simulationId: string): void {
        router.delete(
            route('testing.lead-sim.destroy', {
                simulation: simulationId,
            }),
            {
                preserveScroll: true,
                onBefore: () =>
                    window.confirm(
                        'Excluir esta conversa? As mensagens e os sinais serão removidos.',
                    ),
                onSuccess: () => router.reload(),
            },
        );
    }

    return (
        <aside
            data-cy="sim-sidebar"
            className="overflow-hidden rounded-lg border bg-card"
        >
            <div className="space-y-3 border-b p-4">
                <div className="flex items-center justify-between gap-2">
                    <h2 className="text-sm font-medium">Conversas</h2>
                    <Badge variant="outline">{simulations.length}</Badge>
                </div>
                <Button
                    type="button"
                    className="w-full"
                    onClick={onCreate}
                    data-cy="sim-new-button"
                >
                    <Plus />
                    Nova conversa
                </Button>
                <Button
                    asChild
                    variant="outline"
                    className={cn(
                        'w-full',
                        !canExport && 'pointer-events-none opacity-50',
                    )}
                >
                    <a
                        href={
                            canExport
                                ? route('testing.lead-sim.export')
                                : undefined
                        }
                        aria-disabled={!canExport}
                        tabIndex={canExport ? undefined : -1}
                        title={
                            canExport
                                ? 'Baixar as conversas em CSV'
                                : 'Crie uma conversa para exportar'
                        }
                        onClick={(event) => {
                            if (!canExport) event.preventDefault();
                        }}
                        data-cy="sim-export-button"
                    >
                        <Download />
                        Exportar CSVs
                    </a>
                </Button>
            </div>

            {simulations.length === 0 ? (
                <p className="p-4 text-xs text-muted-foreground">
                    Nenhuma conversa criada ainda.
                </p>
            ) : (
                <ul className="max-h-[65vh] divide-y divide-border overflow-y-auto">
                    {simulations.map((item) => {
                        const active = item.id === activeId;
                        const title = conversationTitle(item);

                        return (
                            <li
                                key={item.id}
                                data-cy="sim-item"
                                className={cn(
                                    'flex items-center gap-1 p-2',
                                    active && 'bg-accent',
                                )}
                            >
                                <button
                                    type="button"
                                    data-cy={
                                        active ? 'sim-item-active' : undefined
                                    }
                                    aria-current={active ? 'page' : undefined}
                                    className="flex min-w-0 flex-1 items-center gap-3 rounded-md p-2 text-left outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                    onClick={() =>
                                        router.visit(
                                            route('testing.lead-sim.show', {
                                                simulation: item.id,
                                            }),
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                        <UserRound className="size-4" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-medium">
                                            {title}
                                        </span>
                                        <time
                                            dateTime={item.created_at}
                                            className="mt-0.5 block text-xs text-muted-foreground"
                                        >
                                            {formatShortDate(item.created_at)}
                                        </time>
                                    </span>
                                </button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon-sm"
                                    className="shrink-0 text-muted-foreground hover:text-destructive"
                                    aria-label={`Excluir conversa ${title}`}
                                    title="Excluir conversa"
                                    data-cy="sim-delete-button"
                                    onClick={() => handleDelete(item.id)}
                                >
                                    <Trash2 />
                                </Button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </aside>
    );
}

function SignalPanel({ signals }: { signals: LeadSimulationSignal[] }) {
    const latestSignal = signals[0];

    return (
        <section
            aria-labelledby="lead-signals-title"
            className="space-y-4 rounded-lg border bg-card p-4"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="lead-signals-title" className="text-sm font-medium">
                    Sinais de qualificação
                </h2>
                <Badge
                    data-cy="lead-signal-badge"
                    variant={latestSignal ? 'secondary' : 'outline'}
                >
                    {latestSignal
                        ? SIGNAL_LABELS[latestSignal.signal]
                        : 'Nenhum sinal ainda'}
                </Badge>
            </div>

            <div data-cy="lead-signal-history">
                {signals.length === 0 ? (
                    <p className="text-xs text-muted-foreground">
                        Nenhum sinal registrado.
                    </p>
                ) : (
                    <ul className="divide-y divide-border">
                        {signals.map((signal) => (
                            <li
                                key={signal.id}
                                className="space-y-1 py-3 first:pt-0 last:pb-0"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-xs font-medium">
                                        {SIGNAL_LABELS[signal.signal]}
                                    </span>
                                    <time
                                        dateTime={signal.created_at}
                                        className="text-xs text-muted-foreground"
                                    >
                                        {TIME_FORMATTER.format(
                                            new Date(signal.created_at),
                                        )}
                                    </time>
                                </div>
                                {signal.excerpt && (
                                    <p className="text-sm text-muted-foreground">
                                        “{signal.excerpt}”
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}

/**
 * Testing-only multi-conversation lead simulator. The user creates a generated
 * lead persona, answers the commercial agent as that lead and inspects the
 * qualification signals recorded independently for each conversation.
 */
export default function LeadSimulator({
    simulations,
    simulation,
    messages,
    chatPending,
    signals,
    skills,
    nicheOptions,
}: Props) {
    const [newConversationOpen, setNewConversationOpen] = useState(false);

    function openNewConversation(): void {
        setNewConversationOpen(true);
    }

    function closeNewConversation(): void {
        setNewConversationOpen(false);
    }

    return (
        <AuthenticatedLayout>
            <div className="space-y-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Simulador de Lead
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Crie personas, converse com o seu agente como se fosse
                        um lead e acompanhe os sinais de qualificação.
                    </p>
                </div>

                <div className="grid items-start gap-6 lg:grid-cols-[280px_minmax(0,1fr)]">
                    <SimulationSidebar
                        simulations={simulations}
                        activeId={simulation?.id ?? null}
                        onCreate={openNewConversation}
                    />

                    {simulation === null ? (
                        <Card data-cy="sim-empty" className="py-12 text-center">
                            <CardContent className="mx-auto max-w-md space-y-4">
                                <MessageSquare className="mx-auto size-10 text-muted-foreground" />
                                <div className="space-y-2">
                                    <h2 className="text-lg font-semibold">
                                        Comece uma nova simulação
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        Crie a primeira conversa para gerar uma
                                        persona e receber a mensagem inicial do
                                        seu agente.
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    onClick={openNewConversation}
                                    data-cy="sim-empty-new-button"
                                >
                                    <Plus />
                                    Criar primeira conversa
                                </Button>
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="min-w-0 space-y-6">
                            <PersonaCard
                                persona={simulation.persona}
                                pending={chatPending}
                            />
                            <ChatPanel
                                key={simulation.id}
                                messages={messages}
                                chatPending={chatPending}
                                hasConversation
                                startUrl={route('testing.lead-sim.store')}
                                messageUrl={route('testing.lead-sim.message', {
                                    simulation: simulation.id,
                                })}
                                startButtonCy="lead-sim-start-button"
                                startLabel="Iniciar simulação"
                                startHint="A conversa já foi iniciada."
                                emptyHint="A primeira mensagem está sendo preparada."
                                inputId="lead-sim-message"
                                inputCy="lead-sim-message-input"
                                messagesCy="lead-sim-messages"
                                extraKeys={CHAT_EXTRA_KEYS}
                                preserveScroll
                            />
                            <SkillLoadPanel skills={skills} />
                            <SignalPanel signals={signals} />
                        </div>
                    )}
                </div>
            </div>

            {newConversationOpen && (
                <NewConversationDialog
                    nicheOptions={nicheOptions}
                    onClose={closeNewConversation}
                />
            )}
        </AuthenticatedLayout>
    );
}
