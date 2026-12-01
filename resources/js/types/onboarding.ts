/**
 * One message of the onboarding transcript, delivered by
 * `OnboardingService::messagesFor` as the `messages` prop of the
 * Onboarding/Index page.
 */
export interface OnboardingMessage {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    created_at: string | null;
}
