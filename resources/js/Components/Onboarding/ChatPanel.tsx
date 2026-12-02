import { router, useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';

import AgentMessage from '@/Components/Onboarding/AgentMessage';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import type { OnboardingMessage } from '@/types/onboarding';

interface Props {
    messages: OnboardingMessage[];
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
}

interface ChatFormData {
    message: string;
}

/**
 * The assistant chat panel, shared by the onboarding (ONB-01) and the
 * config-adjustment (CONF-04) pages: renders the stored transcript —
 * assistant on the left, user on the right — and sends one message per
 * turn through the throttled POST endpoint the parent page passes in.
 * Assistant bubbles render markdown (AgentMessage); user bubbles stay
 * plain text with whitespace-pre-line — only the model's side writes
 * markdown.
 *
 * The fresh chat (no transcript, no stored conversation) shows the
 * start CTA instead of the composer: it opens the conversation with the
 * fixed start message chosen server-side, and a second click is a no-op
 * (guard in the page's service).
 *
 * Composer keyboard (multi-line friendly): Enter inserts a newline,
 * Ctrl/Cmd+Enter submits — the "Enviar" button stays alongside.
 *
 * A failed turn only clears the input on success: the failure redirects
 * with a flash error and no validation error, so Inertia keeps the
 * typed message in the form for an immediate retry.
 */
export default function ChatPanel({
    messages,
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
}: Props) {
    const form = useForm<ChatFormData>({ message: '' });
    const scrollRef = useRef<HTMLDivElement>(null);

    const isFreshChat = messages.length === 0 && !hasConversation;

    // Keep the newest turn in view as the transcript grows.
    useEffect(() => {
        const node = scrollRef.current;
        if (node) {
            node.scrollTop = node.scrollHeight;
        }
    }, [messages.length]);

    function submitMessage(): void {
        form.post(messageUrl, {
            onSuccess: (page) => {
                if (!page.props.flash?.error) {
                    form.reset('message');
                }
            },
        });
    }

    function handleSubmit(e: FormEvent<HTMLFormElement>): void {
        e.preventDefault();
        submitMessage();
    }

    // Enter inserts a newline (textarea default); Ctrl/Cmd+Enter submits.
    function handleKeyDown(e: KeyboardEvent<HTMLTextAreaElement>): void {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !form.processing) {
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
                {messages.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {hasConversation
                            ? 'Nenhuma mensagem nesta conversa ainda.'
                            : emptyHint}
                    </p>
                ) : (
                    messages.map((message) => (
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
                                    <AgentMessage content={message.content} />
                                ) : (
                                    message.content
                                )}
                            </div>
                        </div>
                    ))
                )}
            </div>

            {isFreshChat ? (
                <div className="flex flex-wrap items-center justify-between gap-3 border-t p-4">
                    <p className="text-sm text-muted-foreground">{startHint}</p>
                    <Button onClick={handleStart} data-cy={startButtonCy}>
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
                            data-cy={inputCy}
                        />
                        <Button
                            type="submit"
                            disabled={form.processing}
                            data-cy="submit-button"
                        >
                            {form.processing ? 'Enviando...' : 'Enviar'}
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
