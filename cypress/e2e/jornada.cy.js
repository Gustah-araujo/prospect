// Critical journey E2E (J1) — the MVP reference test.
//
// A single self-contained scenario: a brand-new user registers through the
// UI, verifies the e-mail via Mailpit, creates their first contact through
// the UI, creates an opportunity and drags it through the realistic pipeline
// (Novo → Contatado → Proposta → Ganho) until it is closed as "Ganho".
//
// Everything is created in this test with unique per-run data
// (`e2e-${Date.now()}@example.com`) — no dependency on any other spec.
//
// Drag strategy (dragula): real DOM mouse events, identical to funnel.cy.js —
// see the header comment there for why mousedown/mousemove/mouseup are
// triggered with `buttons: 1` and `force: true` on the destination card list.

const STAGES = ['new', 'contacted', 'proposal', 'won', 'lost'];

const columnSelector = (stage) => `[data-cy="column-${stage}"]`;

// The dragula container (card list) inside a column — drop coordinates must
// land on it (see file header).
const columnListSelector = (stage) =>
    `${columnSelector(stage)} [data-stage="${stage}"]`;

const cardByTitle = (title) =>
    cy.contains('[data-cy="opportunity-card"]', title);

/**
 * Drag a card into another column with dragula's real event sequence: left
 * mousedown on the card, then mousemove + mouseup on the destination list.
 * The destination is scrolled into view first (the board scrolls
 * horizontally); `buttons: 1` keeps dragula's `whichMouseButton` happy.
 */
const dragCardToColumn = (title, targetStage) => {
    cy.get(columnListSelector(targetStage)).scrollIntoView();
    cardByTitle(title).trigger('mousedown', {
        which: 1,
        button: 0,
        buttons: 1,
        force: true,
    });
    cy.get(columnListSelector(targetStage))
        .trigger('mousemove', {
            which: 1,
            button: 0,
            buttons: 1,
            force: true,
        })
        .trigger('mouseup', {
            which: 1,
            button: 0,
            buttons: 1,
            force: true,
        });
};

describe('Jornada crítica (J1) — MVP reference journey', () => {
    it('registers, verifies via Mailpit, creates contact and opportunity and closes it as "Ganho"', () => {
        const ts = Date.now();
        const email = `e2e-${ts}@example.com`;
        const contactName = `Maria Souza ${ts}`;
        const opportunityTitle = `Site institucional ${ts}`;

        // 1. Register through the UI and consume the queued verification
        //    e-mail from Mailpit. The signed link verifies, logs the
        //    user in and — T8 — lands the pending config on /onboarding.
        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            cy.visit(link);
            cy.url().should('match', /\/onboarding/);
        });

        // 1.5 T8 setup: the agent-config gate (CONF-03) blocks business
        //     mutations while the config is pending — and the funnel
        //     landing below needs a complete config. Complete it through
        //     the testing route (T4) right after the auto-landing, then
        //     open the board explicitly.
        cy.completeAgentConfig();
        cy.visit('/funnel');

        // The verified user lands on the funnel board with its 5 columns.
        cy.url().should('match', /\/funnel/);
        cy.get('[data-cy="funnel-board"]').should('exist');
        for (const stage of STAGES) {
            cy.get(columnSelector(stage)).should('exist');
        }

        // 2. First contact through the UI: sidebar → contacts → dialog.
        cy.get('[data-cy="nav-contacts"]').click();
        cy.url().should('match', /\/contacts/);
        cy.get('[data-cy="new-contact-button"]').click();
        cy.get('[data-cy="contact-dialog"]').should('be.visible');
        cy.get('[data-cy="contact-name-input"]').type(contactName);
        cy.get('[data-cy="contact-email-input"]').type(
            `maria-${ts}@example.com`,
        );
        cy.get('[data-cy="contact-phone-input"]').type('11988887777');
        cy.get('[data-cy="contact-company-input"]').type('Acme Ltda');
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Contato criado');
        cy.get('[data-cy="contact-dialog"]').should('not.exist');
        cy.get('[data-cy="contact-table"]').should('contain', contactName);

        // 3. Back to the funnel: create the first opportunity via the
        //    dialog, picking the just-created contact in the Radix combobox.
        cy.get('[data-cy="nav-funnel"]').click();
        cy.url().should('match', /\/funnel/);
        cy.get('[data-cy="new-opportunity-button"]').click();
        cy.get('[data-cy="opportunity-dialog"]').should('be.visible');
        cy.get('[data-cy="opportunity-title-input"]').type(opportunityTitle);
        cy.selectCombobox(
            '[data-cy="opportunity-contact-select"]',
            contactName,
        );
        cy.get('[data-cy="opportunity-value-input"]').type('2500.50');
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Oportunidade criada');
        cy.get('[data-cy="opportunity-dialog"]').should('not.exist');
        // A new opportunity is born in "Novo".
        cy.get(columnSelector('new')).should('contain', opportunityTitle);

        // 4. Drag through the realistic pipeline: new → contacted →
        //    proposal → won. Each move awaits the persist PATCH (Laravel
        //    answers 303; Inertia follows the redirect and re-delivers the
        //    board) and is verified after a reload.
        cy.intercept('PATCH', '**/opportunities/*/move').as('moveRequest');

        dragCardToColumn(opportunityTitle, 'contacted');
        cy.wait('@moveRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);
        cy.get(columnSelector('contacted')).should('contain', opportunityTitle);
        cy.reload();
        cy.get(columnSelector('contacted')).should('contain', opportunityTitle);

        dragCardToColumn(opportunityTitle, 'proposal');
        cy.wait('@moveRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);
        cy.get(columnSelector('proposal')).should('contain', opportunityTitle);
        cy.reload();
        cy.get(columnSelector('proposal')).should('contain', opportunityTitle);

        // The final drag enters the terminal "Ganho" column.
        dragCardToColumn(opportunityTitle, 'won');
        cy.wait('@moveRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);
        cy.get(columnSelector('won')).should('contain', opportunityTitle);
        // Terminal-stage timestamp is stamped server-side on the move.
        cy.get(columnSelector('won'))
            .contains('Fechado em')
            .should('be.visible');

        // 5. Final state after a reload: the card is still in "Ganho", the
        //    closing timestamp survives and the BRL value is visible on the
        //    card (Intl's pt-BR currency inserts a non-breaking space after
        //    "R$", so only the number is asserted).
        cy.reload();
        cy.get(columnSelector('won')).should('contain', opportunityTitle);
        cy.get(columnSelector('won'))
            .contains('Fechado em')
            .should('be.visible');
        cy.get('[data-cy="funnel-board"]').should('contain', '2.500,50');
    });
});
