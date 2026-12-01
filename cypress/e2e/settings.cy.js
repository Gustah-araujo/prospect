// Settings E2E (CONF-01/02/03 UI — spec S1–S3): smoke, edit with
// persistence, and the manual unlock path — a pending user goes from the
// read-only funnel (alert + disabled actions) to completing the config
// through the Settings page, which removes the alert and re-enables the
// actions.
//
// Each test registers its own user with a unique e-mail — no shared state
// between tests. S3 deliberately does NOT use `cy.completeAgentConfig()`:
// the manual form IS the subject of the spec.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

/**
 * Register a user, consume the verification e-mail from Mailpit and land
 * on the funnel. T8: the signed link lands a pending-config user on
 * /onboarding — S3 (manual unlock) depends on the config STAYING
 * pending, so the funnel is opened explicitly and nothing is completed
 * here (specs that need it call `cy.completeAgentConfig()` themselves).
 */
const registerVerifiedAndOpenFunnel = (email) => {
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link, { failOnStatusCode: false });
        cy.url().should('match', /\/onboarding/);
        cy.visit('/funnel');
        cy.url().should('match', /\/funnel/);
    });
};

describe('Settings — smoke (CONF-01)', () => {
    it('renders the settings page without crashing', () => {
        const email = uniqueEmail();
        registerVerifiedAndOpenFunnel(email);

        // The sidebar "Geral" section exposes the settings page.
        cy.get('[data-cy="nav-settings"]').click();
        cy.url().should('match', /\/configuracoes/);

        cy.get('main').should('exist');
        cy.contains('h1', 'Configurações do agente').should('be.visible');
        cy.get('[data-cy="config-service-input"]').should('be.visible');
        cy.get('[data-cy="config-niches-input"]').should('be.visible');
        cy.get('[data-cy="config-tone-input"]').should('be.visible');
        cy.get('[data-cy="submit-button"]').should('be.visible');
    });
});

describe('Settings — edit (CONF-01)', () => {
    it('edits the service description and the value persists after a reload', () => {
        const email = uniqueEmail();
        registerVerifiedAndOpenFunnel(email);
        // A completed config lets the page be exercised as an EDIT form —
        // the save must keep it complete (monotonic).
        cy.completeAgentConfig();
        cy.reload(); // cy.request does not refresh the page props

        cy.get('[data-cy="nav-settings"]').click();
        cy.url().should('match', /\/configuracoes/);
        cy.get('[data-cy="config-service-input"]').should(
            'have.value',
            'Serviço de teste',
        );

        const description = `Descrição editada ${Date.now()}`;
        cy.get('[data-cy="config-service-input"]')
            .clear()
            .type(description);
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Configurações salvas');
        cy.url().should('match', /\/configuracoes/);

        // Persistence check: a full reload re-fetches the server truth.
        cy.reload();
        cy.get('[data-cy="config-service-input"]').should(
            'have.value',
            description,
        );
    });
});

describe('Settings — manual unlock path (CONF-02/CONF-03)', () => {
    it('funnel is read-only with the pending alert until the user completes the config manually', () => {
        const email = uniqueEmail();
        const ts = Date.now();
        registerVerifiedAndOpenFunnel(email);

        // Pending config: the alert is mounted over the board and the
        // mutation actions are disabled (CONF-02 + CONF-03 UI).
        cy.get('[data-cy="agent-config-alert"]')
            .should('be.visible')
            .and(
                'contain',
                'Configure o agente para liberar as ações do sistema.',
            );
        cy.get('[data-cy="new-opportunity-button"]').should('be.disabled');

        // The alert CTA is the manual unlock path to the settings page.
        cy.get('[data-cy="alert-config-button"]').click();
        cy.url().should('match', /\/configuracoes/);

        // Fill the three mandatory fields and save — no testing route
        // involved: this is the manual path under test.
        cy.get('[data-cy="config-service-input"]').type(
            `Criação de sites ${ts}`,
        );
        cy.get('[data-cy="config-niches-input"]').type(
            `Clínicas e restaurantes ${ts}`,
        );
        cy.get('[data-cy="config-tone-input"]').type('Consultivo e direto');
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Configurações salvas');

        // Back on the funnel: the alert is gone and the actions are
        // re-enabled (the shared prop flipped to complete).
        cy.get('[data-cy="nav-funnel"]').click();
        cy.url().should('match', /\/funnel/);
        cy.get('[data-cy="agent-config-alert"]').should('not.exist');
        cy.get('[data-cy="new-opportunity-button"]').should('be.enabled');
    });
});
