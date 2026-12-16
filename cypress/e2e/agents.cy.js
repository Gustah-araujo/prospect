// Agents E2E: smoke of the Agents screen (both agent cards), saving the
// prospecting configuration (city + niches), dispatching a prospecting run
// from the saved config, and dispatching/blocking the enrichment run.
//
// Each test registers its own user with a unique e-mail — no shared state
// between tests. Specs that mutate call `cy.completeAgentConfig()` to open
// the CONF-03 read-only gate.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

const openAgents = () => {
    cy.get('[data-cy="nav-agents"]').click();
    cy.url().should('match', /\/agentes/);
};

/**
 * Register a user, consume the verification e-mail from Mailpit and land on
 * /agentes with a completed agent config (the gate is open).
 */
const setupAgents = () => {
    const email = uniqueEmail();
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link, { failOnStatusCode: false });
        cy.url().should('match', /\/onboarding/);
        cy.completeAgentConfig();
        openAgents();
    });
};

/** Save the prospecting config through the Agents screen form. */
const saveProspectConfig = (city, niches) => {
    cy.get('[data-cy="agents-city-input"]').clear().type(city);
    cy.get('[data-cy="agents-keywords-input"]').clear().type(niches);
    cy.get('[data-cy="agents-save-config-button"]').click();
    cy.assertToast('success', 'Configuração de prospecção salva!');
};

/** Create a contact with `send_to_agents` ON (births a cold lead). */
const seedContactWithLead = (fields) => {
    cy.get('meta[name="csrf-token"]').then((meta) => {
        cy.request({
            method: 'POST',
            url: '/contacts',
            followRedirect: false,
            headers: { 'X-CSRF-TOKEN': meta.attr('content') },
            form: true,
            body: {
                email: '',
                phone: '',
                company: '',
                notes: '',
                send_to_agents: '1',
                ...fields,
            },
        });
    });
};

describe('Agents — smoke', () => {
    it('renders both agent cards', () => {
        setupAgents();

        cy.get('[data-cy="agents-page"]').should('exist');
        cy.get('[data-cy="prospect-agent-card"]').should('be.visible');
        cy.get('[data-cy="enrichment-agent-card"]').should('be.visible');
        cy.contains('h1', 'Agentes').should('be.visible');
    });
});

describe('Agents — prospecting config', () => {
    it('saves the city and niches and keeps them after a reload', () => {
        setupAgents();

        saveProspectConfig('Blumenau, SC', 'clínicas\nrestaurantes');

        cy.reload();
        cy.get('[data-cy="agents-city-input"]').should(
            'have.value',
            'Blumenau, SC',
        );
        cy.get('[data-cy="agents-keywords-input"]').should(
            'have.value',
            'clínicas\nrestaurantes',
        );
    });
});

describe('Agents — dispatch prospecting', () => {
    it('dispatches a run from the saved config and lists it', () => {
        setupAgents();
        saveProspectConfig('Blumenau, SC', 'clínicas');

        cy.get('[data-cy="agents-dispatch-prospect-button"]').click();
        cy.assertToast('success', 'Prospecção iniciada!');

        cy.get('[data-cy="prospect-run-item"]')
            .should('have.length', 1)
            .and('contain', 'Blumenau, SC')
            .and('contain', 'clínicas');
    });
});

describe('Agents — dispatch enrichment', () => {
    it('reports when no lead is eligible', () => {
        setupAgents();

        cy.get('[data-cy="agents-dispatch-enrichment-button"]').click();
        cy.assertToast('error', 'Nenhum lead elegível');
    });

    it('dispatches a run for a cold lead and lists it', () => {
        setupAgents();
        seedContactWithLead({
            name: 'Lead Agentes',
            email: `agentes-${Date.now()}@example.com`,
        });
        cy.reload();

        cy.get('[data-cy="agents-dispatch-enrichment-button"]').click();
        cy.assertToast('success', 'Enriquecimento disparado!');

        cy.get('[data-cy="enrichment-run-item"]')
            .should('have.length', 1)
            .and('contain', 'Lead Agentes');
    });
});
