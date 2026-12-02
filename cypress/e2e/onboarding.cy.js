// Onboarding E2E (ONB-01/02 — specs O1–O4). The served app runs
// with AI_ONBOARDING_FAKE=true, so every assistant turn comes from the
// deterministic ScriptedOnboardingAgent — zero LLM calls, replies stable
// across runs and across HTTP requests (each request re-resolves the
// state from the persisted config).
//
// Each test registers its own user with a unique e-mail — no shared
// state between tests. T8: the verify redirect now AUTO-LANDS a
// pending-config user on /onboarding — exactly the state these specs
// build on (O2/O3 assert the landing itself).

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

/**
 * Register a user, consume the verification e-mail from Mailpit and end
 * up logged in on the onboarding chat (T8: the signed verify link
 * lands a pending-config user there).
 */
const registerVerified = (email) => {
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link, { failOnStatusCode: false });
        cy.url().should('match', /\/onboarding/);
    });
};

describe('Onboarding — smoke (ONB-01, spec O1)', () => {
    it('renders the chat page without crashing', () => {
        const email = uniqueEmail();
        registerVerified(email);

        cy.visit('/onboarding');
        cy.url().should('match', /\/onboarding/);

        cy.get('main').should('exist');
        cy.contains('h1', 'Onboarding').should('be.visible');
        // Fresh chat (no transcript yet): the start CTA replaces the
        // composer — the message input only appears after the first turn.
        cy.get('[data-cy="start-onboarding-button"]').should('be.visible');
        // Pulável: the skip link to the app is part of the landmark set.
        cy.get('[data-cy="onboarding-skip"]')
            .should('be.visible')
            .and('contain', 'Explorar o sistema primeiro');
    });
});

describe('Onboarding — pula + read-only (ONB-01.1, spec O2)', () => {
    it('auto-lands on the chat after the verify and skipping keeps the app read-only', () => {
        const email = uniqueEmail();
        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            // T8: the verify redirect OPENS the chat for pending users.
            cy.visit(link, { failOnStatusCode: false });
            cy.url().should('match', /\/onboarding/);
        });

        // Pulável (ONB-01): the skip link leaves the chat any time —
        // navigation is free, nobody is locked in the flow.
        cy.get('[data-cy="onboarding-skip"]')
            .should('be.visible')
            .and('contain', 'Explorar o sistema primeiro')
            .click();
        cy.url().should('match', /\/funnel/);

        // Read-only landing (CONF-03): the alert explains the gate and
        // the business actions stay disabled — free navigation,
        // blocked writing.
        cy.get('[data-cy="agent-config-alert"]').should('be.visible');
        cy.get('[data-cy="new-opportunity-button"]').should('be.disabled');
    });
});

describe('Onboarding — fluxo completo (ONB-01/02, spec O3)', () => {
    it('drives the scripted conversation to completion and unlocks the funnel', () => {
        const email = uniqueEmail();
        registerVerified(email);

        // Empty state (ONB-01): the start CTA replaces the composer.
        // It opens the conversation with the fixed start message and
        // the scripted agent answers with the opening question. The
        // turn runs in a queued job — the polling lands the reply, so
        // every agent-answer wait carries a generous timeout instead
        // of the default 4s.
        cy.get('[data-cy="start-onboarding-button"]')
            .should('be.visible')
            .and('contain', 'Iniciar onboarding')
            .click();
        cy.contains('[data-cy="chat-message-assistant"]', 'profissão', {
            timeout: 15000,
        }).should('be.visible');
        cy.get('[data-cy="onboarding-message-input"]').should('be.visible');

        // Turn 1 (state 5): the multi-line service answer IS the
        // service. Enter inserts a newline, Ctrl+Enter submits — both
        // lines must survive the round-trip into the transcript
        // (whitespace-pre-line renders them as two lines).
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Sou consultora de marketing digital{enter}atendo pequenos negócios',
        );
        cy.get('[data-cy="onboarding-message-input"]').type('{ctrl+enter}');
        // The optimistic bubble renders the sent text immediately —
        // the queued job reconciles it with the stored transcript.
        cy.contains(
            '[data-cy="chat-message-user"]',
            'atendo pequenos negócios',
        )
            .invoke('text')
            .should(
                'include',
                'Sou consultora de marketing digital\natendo pequenos negócios',
            );
        cy.contains('[data-cy="chat-message-assistant"]', 'quais nichos você atende', {
            timeout: 15000,
        }).should('be.visible');

        // Turn 2 (state 3): the niches answer — the three-cycle persona
        // simulation opens with Marina (ONB-02 now requires three style
        // examples, one per scenario).
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Atendo clínicas e restaurantes, não atendo política',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Marina, dona de uma floricultura',
            { timeout: 15000 },
        ).should('be.visible');

        // Turn 3 (cycle 1 of 3): the Marina reply is recorded as style
        // example #1; the skeptical persona follows.
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Oi Marina! Sim, entrego buquês semanais para escritórios com contrato mensal.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Rafael, dono de uma academia',
            { timeout: 15000 },
        ).should('be.visible');

        // Turn 4 (cycle 2 of 3): the Rafael reply — style example #2;
        // the price-objection persona closes the rehearsal.
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Entendo, Rafael! Te mostro os resultados do primeiro mês e você decide se vale a pena seguir.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Camila, dona de uma loja de roupas',
            { timeout: 15000 },
        ).should('be.visible');

        // Turn 5 (cycle 3 of 3): the Camila reply — style example #3;
        // the config completes and the banner appears (the success
        // reload refreshes the shared completion state).
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Camila, o valor já inclui a entrega e a revisão — posso parcelar em duas vezes, ajuda?',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.get('[data-cy="onboarding-complete"]', { timeout: 15000 })
            .should('be.visible')
            .and('contain', 'Onboarding concluído!');

        // CTA "Ir para o funil": the gate is open — no alert, the
        // actions are enabled.
        cy.get('[data-cy="onboarding-complete-cta"]')
            .should('be.visible')
            .and('contain', 'Ir para o funil')
            .click();
        cy.url().should('match', /\/funnel/);
        cy.get('[data-cy="agent-config-alert"]').should('not.exist');
        cy.get('[data-cy="new-opportunity-button"]').should('be.enabled');
    });
});

describe('Onboarding — retomada (ONB-01.5, spec O4)', () => {
    it('keeps the transcript across logout and login', () => {
        const email = uniqueEmail();
        registerVerified(email);

        // First visit: the start CTA opens the conversation with the
        // fixed start message and the scripted reply lands in the
        // stored transcript — through the queued job + polling now.
        cy.visit('/onboarding');
        cy.get('[data-cy="start-onboarding-button"]')
            .should('be.visible')
            .click();
        cy.get('[data-cy="chat-message-assistant"]', { timeout: 15000 }).should(
            'contain',
            'profissão',
        );
        cy.get('[data-cy="chat-message-user"]').should(
            'contain',
            'Vamos começar',
        );

        // Interrupt mid-chat: logout, login again, come back directly.
        cy.get('[data-cy="logout-button"]').click();
        cy.url().should('match', /\/login$/);

        cy.login(email);
        cy.visit('/onboarding');

        // The transcript survived: same bubbles, nothing lost. With a
        // transcript the start CTA is gone and the composer is back.
        cy.get('[data-cy="chat-message-user"]').should(
            'contain',
            'Vamos começar',
        );
        cy.get('[data-cy="chat-message-assistant"]').should(
            'contain',
            'profissão',
        );
        cy.get('[data-cy="start-onboarding-button"]').should('not.exist');
        cy.get('[data-cy="onboarding-message-input"]').should('be.visible');
    });
});
