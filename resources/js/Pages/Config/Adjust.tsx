import ChatPanel from '@/Components/Onboarding/ChatPanel';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import type { OnboardingMessage } from '@/types/onboarding';

interface Props {
    /** Stored adjustment transcript (oldest first) from `ConfigAdjustmentService::messagesFor`. */
    messages: OnboardingMessage[];
    /** True while a queued chat turn is running — drives the polling state. */
    chat_pending: boolean;
    adjustment_conversation_id: string | null;
}

/**
 * Conversational config adjustment (CONF-04): a chat that tweaks the
 * learned agent identity one request at a time. The page is only
 * reachable with a complete config — pending users are redirected to
 * the onboarding chat — and the transcript resumes where the user left
 * off, separate from the onboarding one.
 */
export default function ConfigAdjust({
    messages,
    chat_pending,
    adjustment_conversation_id,
}: Props) {
    return (
        <AuthenticatedLayout>
            <div className="space-y-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Ajustar configurações
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Converse com o assistente para ajustar os dados do seu
                        agente — o que você pedir para mudar, muda; o resto fica
                        exatamente como está.
                    </p>
                </div>

                <ChatPanel
                    messages={messages}
                    chatPending={chat_pending}
                    hasConversation={adjustment_conversation_id !== null}
                    startUrl={route('config-adjust.start')}
                    messageUrl={route('config-adjust.message')}
                    startButtonCy="start-adjust-button"
                    startLabel="Iniciar ajuste"
                    startHint="Uma conversa curta para ajustar o que quiser na sua configuração."
                    emptyHint="O assistente ajusta só o que você pedir — descrição do serviço, nichos, tom de conversa ou exemplos de estilo."
                    inputId="adjust-message"
                    inputCy="adjust-message-input"
                    messagesCy="adjust-messages"
                />
            </div>
        </AuthenticatedLayout>
    );
}
