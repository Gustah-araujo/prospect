import { Link, usePage } from '@inertiajs/react';

import ChatPanel from '@/Components/Onboarding/ChatPanel';
import { Button } from '@/components/ui/button';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import type { OnboardingMessage } from '@/types/onboarding';

interface Props {
    /** Stored transcript (oldest first) from `OnboardingService::messagesFor`. */
    messages: OnboardingMessage[];
    /** True while a queued chat turn is running — drives the polling state. */
    chat_pending: boolean;
    onboarding_conversation_id: string | null;
}

/**
 * Onboarding chat (ONB-01): pulável — the skip link leaves any time, no
 * route is blocked; the transcript resumes where the user left off.
 * When the agent config is already complete (via onboarding or the
 * manual settings form) the completion state shows and the chat stays
 * viewable — this page doubles as the ONB-03 redo surface.
 */
export default function OnboardingIndex({
    messages,
    chat_pending,
    onboarding_conversation_id,
}: Props) {
    const configComplete = usePage().props.agent_config.complete;

    return (
        <AuthenticatedLayout>
            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold tracking-tight">
                            Onboarding
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Converse com o assistente para configurar o seu
                            agente — poucos minutos e ele sabe quem você é, para
                            quem atende e como conversar.
                        </p>
                    </div>

                    {/* Pulável (ONB-01.4): plain navigation, no backend —
                        the pending alert keeps the reminder alive. */}
                    <Button asChild variant="outline" size="sm">
                        <Link
                            href={route('funnel.index')}
                            data-cy="onboarding-skip"
                        >
                            Explorar o sistema primeiro
                        </Link>
                    </Button>
                </div>

                {configComplete && (
                    <div
                        data-cy="onboarding-complete"
                        className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3"
                    >
                        <p className="text-sm font-medium text-emerald-900">
                            Onboarding concluído! 🎉
                        </p>
                        <Button
                            asChild
                            size="sm"
                            data-cy="onboarding-complete-cta"
                        >
                            <Link href={route('funnel.index')}>
                                Ir para o funil
                            </Link>
                        </Button>
                    </div>
                )}

                <ChatPanel
                    messages={messages}
                    chatPending={chat_pending}
                    hasConversation={onboarding_conversation_id !== null}
                    startUrl={route('onboarding.start')}
                    messageUrl={route('onboarding.message')}
                    startButtonCy="start-onboarding-button"
                    startLabel="Iniciar onboarding"
                    startHint="Uma conversa curta para o assistente conhecer o seu negócio."
                    emptyHint="O assistente conduz no seu ritmo, uma pergunta por vez — comece quando quiser."
                    inputId="onboarding-message"
                    inputCy="onboarding-message-input"
                    messagesCy="onboarding-messages"
                />
            </div>
        </AuthenticatedLayout>
    );
}
