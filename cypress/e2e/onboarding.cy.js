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
        // service. Shift+Enter inserts a newline, Enter submits — both
        // lines must survive the round-trip into the transcript
        // (whitespace-pre-line renders them as two lines).
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Sou consultora de marketing digital{shift+enter}atendo pequenos negócios',
        );
        cy.get('[data-cy="onboarding-message-input"]').type('{enter}');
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

        // Turn 2 (state 3): the niches answer — the four-cycle persona
        // simulation opens with Bruno (ONB-02 scope: every scenario is
        // framed as the lead answering the initial template message —
        // the user's reply is the agent's first FREE message).
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Atendo clínicas e restaurantes, não atendo política',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Bruno, dono de uma confeitaria',
            { timeout: 15000 },
        ).should('be.visible');

        // Turn 3 (cycle 1 of 4): the Bruno reply — archetype 1 (curious,
        // no clear interest): contextual introduction, no proposal,
        // light CTA. Recorded as style example #1; the doubting lead
        // follows.
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Oi Bruno! Te explico rapidamente: eu crio as campanhas das redes sociais do seu negócio — quer que eu te conte como funciona?',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Marina, dona de uma floricultura',
            { timeout: 15000 },
        ).should('be.visible');

        // Turn 4 (cycle 2 of 4): the Marina reply — archetype 2 (doubts,
        // no declared interest, the price question included): the agent
        // acknowledges and refers the details to the human, never
        // negotiating. Style example #2; the skeptic follows.
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Oi Marina! O valor depende do escopo — se fizer sentido, quem cuida do atendimento detalha tudo com você.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Rafael, dono de uma academia',
            { timeout: 15000 },
        ).should('be.visible');

        // Turn 5 (cycle 3 of 4): the Rafael reply — archetype 3 (no
        // interest, skeptic): polite handling, no pressure, door open.
        // Style example #3; the interested lead closes the rehearsal.
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Entendo, Rafael! Te mostro os resultados do primeiro mês e você decide se vale a pena seguir.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Camila, dona de uma loja de roupas',
            { timeout: 15000 },
        ).should('be.visible');

        // Turn 6 (cycle 4 of 4): the Camila reply — archetype 4 (lead
        // showed interest): the escalation message, the most important
        // one the agent writes. Style example #4; the config completes
        // and the banner appears (the success reload refreshes the
        // shared completion state).
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Camila, que ótimo! Vou passar seus dados para quem cuida do atendimento — ela te chama por aqui para seguir com os detalhes.',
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
