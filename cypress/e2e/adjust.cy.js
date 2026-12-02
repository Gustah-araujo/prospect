// Config adjustment E2E (CONF-04 — spec A5). The served app runs with
// AI_ONBOARDING_FAKE=true, so every assistant turn comes from the
// deterministic ScriptedAdjustmentAgent — zero LLM calls, replies
// stable across runs and across HTTP requests (each request re-resolves
// the state from the persisted config).
//
// Two flows in this spec:
//   1. tone: Settings → "Ajustar configurações" → chat → scripted turn
//      saves the new tone → back to Settings, the new value persisted;
//   2. style example: the scripted onboarding records four examples,
//      then the adjustment chat removes the first one → Settings
//      reflects the removal.
//
// Each test registers its own user with a unique e-mail — no shared
// state between tests.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

/**
 * Register a user, consume the verification e-mail from Mailpit and end
 * up logged in on the onboarding chat (T8: the signed verify link lands
 * a pending-config user there).
 */
const registerVerified = (email) => {
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link, { failOnStatusCode: false });
        cy.url().should('match', /\/onboarding/);
    });
};

describe('Config adjustment — tone (CONF-04, spec A5)', () => {
    it('adjusts the tone from Settings through the chat and persists the new value', () => {
        const email = uniqueEmail();
        registerVerified(email);

        // A completed config (simulating a finished onboarding) — the
        // adjustment chat is only reachable with one.
        cy.completeAgentConfig();

        // Settings → the new "Ajustar configurações" CTA: a plain
        // link, nothing blocking.
        cy.get('[data-cy="nav-settings"]').click();
        cy.url().should('match', /\/configuracoes$/);
        cy.get('[data-cy="adjust-config-button"]')
            .should('be.visible')
            .and('contain', 'Ajustar configurações')
            .click();

        // The adjustment chat page: landmarks, fresh transcript and
        // its own start CTA (distinct from the onboarding one).
        cy.url().should('match', /\/configuracoes\/ajustar/);
        cy.get('main').should('exist');
        cy.contains('h1', 'Ajustar configurações').should('be.visible');
        cy.get('[data-cy="start-adjust-button"]')
            .should('be.visible')
            .and('contain', 'Iniciar ajuste')
            .click();

        // The scripted agent answers the start message with the
        // adjustment opener — the dialogue asks WHAT to change. The
        // turn runs in a queued job, so the waits carry a generous
        // timeout while the polling lands the replies.
        cy.contains('[data-cy="chat-message-assistant"]', 'O que você quer', {
            timeout: 15000,
        }).should('be.visible');
        cy.get('[data-cy="adjust-message-input"]').should('be.visible');

        // Scripted turn: the user asks for a tone change and the reply
        // confirms what was updated.
        const toneRequest = 'Quero um tom mais formal e direto ao ponto';
        cy.get('[data-cy="adjust-message-input"]').type(toneRequest);
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Atualizei o seu tom de conversa',
            { timeout: 15000 },
        ).should('be.visible');

        // Back to Settings: the new tone is persisted (the navigation
        // re-fetches the server truth).
        cy.get('[data-cy="nav-settings"]').click();
        cy.url().should('match', /\/configuracoes$/);
        cy.get('[data-cy="config-tone-input"]').should(
            'have.value',
            `Tom ajustado na conversa: ${toneRequest}`,
        );
    });
});

describe('Config adjustment — style example (CONF-04, spec A5)', () => {
    it('removes a recorded style example and Settings reflects the removal', () => {
        const email = uniqueEmail();
        registerVerified(email);

        // Drive the scripted onboarding to completion (same turns as
        // the O3 spec) — the config ends complete with the four
        // recorded style examples (Bruno, Marina, Rafael, Camila),
        // the state the removal flow needs.
        cy.get('[data-cy="start-onboarding-button"]')
            .should('be.visible')
            .click();
        cy.contains('[data-cy="chat-message-assistant"]', 'profissão')
            .should('be.visible');

        cy.get('[data-cy="onboarding-message-input"]').type(
            'Sou consultor financeiro para pequenas empresas',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'quais nichos você atende',
        ).should('be.visible');

        cy.get('[data-cy="onboarding-message-input"]').type(
            'Atendo comércios e serviços, não atendo política',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Bruno, dono de uma confeitaria',
        ).should('be.visible');

        cy.get('[data-cy="onboarding-message-input"]').type(
            'Oi Bruno! Te explico rapidamente: eu monto o financeiro do seu negócio com fechamento mensal — quer que eu te conte como funciona?',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Marina, dona de uma floricultura',
        ).should('be.visible');

        cy.get('[data-cy="onboarding-message-input"]').type(
            'Oi Marina! O valor depende do escopo — se fizer sentido, quem cuida do atendimento detalha tudo com você.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Rafael, dono de uma academia',
        ).should('be.visible');

        cy.get('[data-cy="onboarding-message-input"]').type(
            'Entendo, Rafael! Mapeio o caixa na primeira reunião e te mostro onde economizar.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Camila, dona de uma loja de roupas',
        ).should('be.visible');

        cy.get('[data-cy="onboarding-message-input"]').type(
            'Camila, que ótimo! Vou passar seus dados para quem cuida do atendimento — ele te chama por aqui para seguir com os detalhes.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.get('[data-cy="onboarding-complete"]')
            .should('be.visible')
            .and('contain', 'Onboarding concluído!');

        // Settings shows the four recorded examples before the
        // adjustment.
        cy.get('[data-cy="nav-settings"]').click();
        cy.url().should('match', /\/configuracoes$/);
        cy.get('[data-cy="style-example"]').should('have.length', 4);

        // The adjustment chat: ask to remove one example. The start
        // turn is queued — the composer only appears when the polling
        // lands the opener, hence the timeout on the input itself.
        cy.get('[data-cy="adjust-config-button"]').click();
        cy.url().should('match', /\/configuracoes\/ajustar/);
        cy.get('[data-cy="start-adjust-button"]')
            .should('be.visible')
            .click();
        cy.get('[data-cy="adjust-message-input"]', { timeout: 15000 }).type(
            'Quero remover um exemplo de estilo',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Removi o exemplo de estilo',
            { timeout: 15000 },
        ).should('be.visible');

        // Back to Settings: the removal persisted — three examples left
        // and the first recorded one (Bruno) is the one that went.
        cy.get('[data-cy="nav-settings"]').click();
        cy.url().should('match', /\/configuracoes$/);
        cy.get('[data-cy="style-example"]').should('have.length', 3);
        cy.get('[data-cy="style-examples"]').should('not.contain', 'Bruno');
        cy.get('[data-cy="style-examples"]').should('contain', 'Marina');
        cy.get('[data-cy="style-examples"]').should('contain', 'Rafael');
        cy.get('[data-cy="style-examples"]').should('contain', 'Camila');
    });
});
