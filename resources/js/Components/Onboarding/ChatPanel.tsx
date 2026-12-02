import { router, useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';

import AgentMessage from '@/Components/Onboarding/AgentMessage';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useChatTurn } from '@/hooks/use-chat-turn';
import { cn } from '@/lib/utils';
import type { OnboardingMessage } from '@/types/onboarding';

interface Props {
    messages: OnboardingMessage[];
    /** True while a queued turn is running for this user (either chat). */
    chatPending: boolean;
    /** Distinguishes a fresh chat (no conversation yet) from a resumed one. */
    hasConversation: boolean;
    /** POST target that opens the conversation with the fixed start message. */
    startUrl: string;
    /** POST target of one composer turn. */
    messageUrl: string;
    /** The start CTA (fresh chat only): selector, label and side copy. */
    startButtonCy: string;
    startLabel: string;
    startHint: string;
    /** Fresh-chat copy rendered in the empty transcript. */
    emptyHint: string;
    /** Composer textarea identity (id + data-cy). */
    inputId: string;
    inputCy: string;
    /** Transcript container selector. */
    messagesCy: string;
    /** Additional props to refresh during polling (testing simulator only). */
    extraKeys?: string[];
    /**
     * Keep the window scroll position across the POST + redirect visit.
     * Long pages (multi-conversation simulator) would otherwise jump to
     * the top on every sent message; short chat pages can omit it.
     */
    preserveScroll?: boolean;
}

interface ChatFormData {
    message: string;
}

/**
 * The assistant chat panel, shared by the onboarding (ONB-01) and the
 * config-adjustment (CONF-04) pages: renders the stored transcript —
 * assistant on the left, user on the right — and queues one turn per
 * POST through the throttled endpoint the parent page passes in. The
 * model call runs in a queued job, so the panel's own state carries
 * the turn until the polling reconciles it ({@see useChatTurn}): the
 * sent message shows immediately as an optimistic user bubble with a
 * thinking indicator, the composer stays locked while the window is
 * open, and the failure (window closed without a reply) frees the
 * composer and tells the user. Assistant bubbles render markdown
 * (AgentMessage); user bubbles stay plain text with
 * whitespace-pre-line — only the model's side writes markdown.
 *
 * The fresh chat (no transcript, no stored conversation) shows the
 * start CTA instead of the composer: it opens the conversation with
 * the fixed start message chosen server-side, and a second click is a
 * no-op (guard in the controller + the service).
 *
 * Composer keyboard (multi-line friendly): Enter inserts a newline,
 * Ctrl/Cmd+Enter submits — the "Enviar" button stays alongside.
 *
 * A validation 422 keeps the typed message in the form for an
 * immediate retry: the pending guard answers "Aguarde o agente
 * responder." and Inertia preserves the input on validation errors.
 */
export default function ChatPanel({
    messages,
    chatPending,
    hasConversation,
    startUrl,
    messageUrl,
    startButtonCy,
    startLabel,
    startHint,
    emptyHint,
    inputId,
    inputCy,
    messagesCy,
    extraKeys,
    preserveScroll = false,
}: Props) {
    const form = useForm<ChatFormData>({ message: '' });
    const scrollRef = useRef<HTMLDivElement>(null);
    const { optimisticMessage, busy, handleSend, handleSendFailed } =
        useChatTurn(messages, chatPending, extraKeys);

    const isFreshChat = messages.length === 0 && !hasConversation;

    // Keep the newest turn in view as the transcript grows.
    useEffect(() => {
        const node = scrollRef.current;
        if (node) {
            node.scrollTop = node.scrollHeight;
        }
    }, [messages.length, optimisticMessage, busy]);

    function submitMessage(): void {
        // The optimistic bubble carries the message while the job
        // answers — an empty submit stays server-validated.
        if (form.data.message.trim() !== '') {
            handleSend(form.data.message);
        }
        form.post(messageUrl, {
            // The turn is queued: the composer clears right away and
            // the thinking state takes over until the polling lands.
            onSuccess: () => form.reset('message'),
            // The redirect back to the page is a fresh Inertia visit:
            // on long pages it must not yank the window to the top
            // (the transcript effect keeps the bubbles in view).
            preserveScroll,
            // A validation 422 (empty/too long, or the pending guard
            // "Aguarde o agente responder.") means no turn was queued:
            // drop the optimistic bubble and keep the typed text.
            onError: () => handleSendFailed(),
        });
    }

    function handleSubmit(e: FormEvent<HTMLFormElement>): void {
        e.preventDefault();
        submitMessage();
    }

    // Enter inserts a newline (textarea default); Ctrl/Cmd+Enter submits.
    function handleKeyDown(e: KeyboardEvent<HTMLTextAreaElement>): void {
        if (
            e.key === 'Enter' &&
            (e.ctrlKey || e.metaKey) &&
            !form.processing &&
            !busy
        ) {
            e.preventDefault();
            submitMessage();
        }
    }

    // The start CTA: same Inertia POST + redirect flow as the composer.
    function handleStart(): void {
        router.post(startUrl);
    }

    return (
        <div className="flex flex-col rounded-lg border bg-card">
            <div
                ref={scrollRef}
                data-cy={messagesCy}
                className="h-[55vh] space-y-4 overflow-y-auto p-4"
            >
                {messages.length === 0 &&
                optimisticMessage === null &&
                !busy ? (
                    <p className="text-sm text-muted-foreground">
                        {hasConversation
                            ? 'Nenhuma mensagem nesta conversa ainda.'
                            : emptyHint}
                    </p>
                ) : (
                    <>
                        {messages.map((message) => (
                            <div
                                key={message.id}
                                data-cy={`chat-message-${message.role}`}
                                className={cn(
                                    'flex',
                                    message.role === 'user'
                                        ? 'justify-end'
                                        : 'justify-start',
                                )}
                            >
                                <div
                                    className={cn(
                                        'max-w-[80%] rounded-lg px-3 py-2 text-sm',
                                        message.role === 'user'
                                            ? 'bg-primary text-primary-foreground whitespace-pre-line'
                                            : 'bg-muted text-foreground',
                                    )}
                                >
                                    {message.role === 'assistant' ? (
                                        <AgentMessage
                                            content={message.content}
                                        />
                                    ) : (
                                        message.content
                                    )}
                                </div>
                            </div>
                        ))}

                        {/* Optimistic bubble: the sent message, rendered
                            locally until the stored transcript replaces
                            it (the job persists it with the reply). */}
                        {optimisticMessage !== null && (
                            <div
                                data-cy="chat-message-user"
                                className="flex justify-end"
                            >
                                <div className="max-w-[80%] whitespace-pre-line rounded-lg bg-primary px-3 py-2 text-sm text-primary-foreground">
                                    {optimisticMessage}
                                </div>
                            </div>
                        )}

                        {/* The queued turn is running: the reply arrives
                            through the polling. */}
                        {busy && (
                            <div
                                data-cy="agent-thinking"
                                className="flex justify-start"
                            >
                                <div className="max-w-[80%] animate-pulse rounded-lg bg-muted px-3 py-2 text-sm text-muted-foreground">
                                    Pensando…
                                </div>
                            </div>
                        )}
                    </>
                )}
            </div>

            {isFreshChat ? (
                <div className="flex flex-wrap items-center justify-between gap-3 border-t p-4">
                    <p className="text-sm text-muted-foreground">{startHint}</p>
                    <Button
                        onClick={handleStart}
                        disabled={busy}
                        data-cy={startButtonCy}
                    >
                        {startLabel}
                    </Button>
                </div>
            ) : (
                <form
                    onSubmit={handleSubmit}
                    className="space-y-2 border-t p-4"
                    noValidate
                >
                    <div className="flex items-end gap-2">
                        <Textarea
                            id={inputId}
                            rows={2}
                            className="max-h-40 resize-none overflow-y-auto"
                            value={form.data.message}
                            onChange={(e) =>
                                form.setData('message', e.target.value)
                            }
                            onKeyDown={handleKeyDown}
                            placeholder="Digite sua mensagem…"
                            disabled={busy}
                            data-cy={inputCy}
                        />
                        <Button
                            type="submit"
                            disabled={busy || form.processing}
                            data-cy="submit-button"
                        >
                            {busy || form.processing ? 'Enviando...' : 'Enviar'}
                        </Button>
                    </div>
                    {form.errors.message && (
                        <p className="text-sm font-medium text-destructive">
                            {form.errors.message}
                        </p>
                    )}
                </form>
            )}
        </div>
    );
}
