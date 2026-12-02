import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

import { dispatchToast } from '@/lib/toast';
import type { OnboardingMessage } from '@/types/onboarding';

/** Poll cadence while a turn is in flight. */
const POLL_INTERVAL_MS = 2000;

/**
 * Safety net for a dead worker: long before the server-side stale
 * window (5 minutes, cleared on the next GET), give the composer back
 * and tell the user the agent did not answer.
 */
const SAFETY_TIMEOUT_MS = 90000;

const FAILURE_MESSAGE = 'O agente não respondeu. Tente novamente.';
const NO_EXTRA_KEYS: string[] = [];

interface UseChatTurnResult {
    /** The sent message rendered as a local user bubble until the server truth replaces it. */
    optimisticMessage: string | null;
    /** True while a turn is in flight: drives the thinking bubble and locks the composer. */
    busy: boolean;
    /** Record a send: the optimistic bubble appears immediately. */
    handleSend: (message: string) => void;
    /** The POST itself failed (validation): no turn was queued, drop the optimistic bubble. */
    handleSendFailed: () => void;
}

/**
 * The client side of a queued chat turn, shared by the onboarding
 * (ONB-01) and adjustment (CONF-04) pages.
 *
 * While the server's `chat_pending` window is open the page polls the
 * transcript (`router.reload` with `only`) until the job closes the
 * window in its `finally`. The sent message renders immediately as an
 * optimistic user bubble; the moment the stored transcript contains
 * it, the server truth takes over. Precise failure detection: the
 * window closing WITHOUT a new assistant message (or staying open past
 * the safety timeout) means the job failed — the composer is freed,
 * the optimistic bubble dropped and the user told the agent did not
 * answer. The single full reload after a success refreshes every
 * derived prop — the onboarding completion banner included.
 */
export function useChatTurn(
    messages: OnboardingMessage[],
    chatPending: boolean,
    extraKeys: string[] = NO_EXTRA_KEYS,
): UseChatTurnResult {
    const [optimisticMessage, setOptimisticMessage] = useState<string | null>(
        null,
    );
    const [failed, setFailed] = useState(false);

    // Success predicate of a resolved window: a NEW assistant message
    // landed after it opened (the SDK persists user + assistant of the
    // same turn together, after the model call).
    const assistantBaselineRef = useRef<number>(countAssistant(messages));
    // One failure per window: the safety timeout and the
    // window-closed transition can both detect it — only the first
    // one talks to the user.
    const failedRef = useRef(false);
    // At most ONE full reload per window: the partial polls converge
    // the transcript, the single full reload converges the rest.
    const successReloadedRef = useRef(false);
    const wasPendingRef = useRef<boolean>(chatPending);

    const markFailed = useCallback((): void => {
        failedRef.current = true;
        setFailed(true);
        setOptimisticMessage(null);
        toast.error(FAILURE_MESSAGE);
        dispatchToast('error', FAILURE_MESSAGE);
    }, []);

    const resolveSuccess = useCallback((): void => {
        if (failedRef.current) {
            failedRef.current = false;
            setFailed(false);
        }
        setOptimisticMessage(null);
        if (successReloadedRef.current) {
            return;
        }
        successReloadedRef.current = true;
        router.reload();
    }, []);

    // Pending transitions resolve the in-flight window.
    useEffect(() => {
        if (chatPending === wasPendingRef.current) {
            return;
        }
        wasPendingRef.current = chatPending;

        if (chatPending) {
            // A new window opened: reset the per-window bookkeeping.
            failedRef.current = false;
            setFailed(false);
            assistantBaselineRef.current = countAssistant(messages);
            successReloadedRef.current = false;
            return;
        }

        // The window closed: a new assistant message means the job
        // answered; anything else means it failed.
        if (countAssistant(messages) > assistantBaselineRef.current) {
            resolveSuccess();
            return;
        }

        if (!failedRef.current) {
            markFailed();
        }
    }, [chatPending, messages, markFailed, resolveSuccess]);

    // Reconcile: the moment the stored transcript contains the sent
    // message, the optimistic bubble gives way to the server truth —
    // a poll may land between the job's user write and its assistant
    // write, so the match is on content, not on counts.
    useEffect(() => {
        if (optimisticMessage === null) {
            return;
        }
        const persisted = messages.some(
            (message) =>
                message.role === 'user' &&
                message.content === optimisticMessage,
        );
        if (!persisted) {
            return;
        }
        if (chatPending) {
            setOptimisticMessage(null);
            return;
        }
        resolveSuccess();
    }, [messages, optimisticMessage, chatPending, resolveSuccess]);

    // Poll while the window is open: the job's `finally` flips
    // `chat_pending` and this reload brings the persisted turn.
    useEffect(() => {
        if (!chatPending) {
            return;
        }
        const id = window.setInterval(() => {
            router.reload({
                only: ['messages', 'chat_pending', ...extraKeys],
            });
        }, POLL_INTERVAL_MS);
        return () => window.clearInterval(id);
    }, [chatPending, extraKeys]);

    // Safety net: a worker that died mid-turn never closes the window
    // and the server only self-heals on the next GET past the stale
    // window — free the composer here.
    useEffect(() => {
        if (!chatPending || failedRef.current) {
            return;
        }
        const id = window.setTimeout(() => {
            markFailed();
        }, SAFETY_TIMEOUT_MS);
        return () => window.clearTimeout(id);
    }, [chatPending, failed, markFailed]);

    const handleSend = useCallback((message: string): void => {
        setOptimisticMessage(message);
    }, []);

    const handleSendFailed = useCallback((): void => {
        setOptimisticMessage(null);
    }, []);

    return {
        optimisticMessage,
        busy: optimisticMessage !== null || (chatPending && !failed),
        handleSend,
        handleSendFailed,
    };
}

function countAssistant(messages: OnboardingMessage[]): number {
    return messages.filter((message) => message.role === 'assistant').length;
}
