// Critical journey E2E (J2) — the Fase 2 reference test.
//
// A single self-contained scenario: a brand-new user registers through the
// UI, verifies the e-mail via Mailpit, drives the scripted onboarding
// (AI_ONBOARDING_FAKE=true — deterministic turns, no LLM, zero cost) to a
// complete agent config, creates their first contact with the
// send-to-agents checkbox, qualifies the pre-born lead on the Leads board,
// follows the promoted card into the funnel, flags it as "Potencial" and
// ends with the in-app notification.
//
// Everything is created in this test with unique per-run data
// (`e2e-${Date.now()}@example.com`) — no dependency on any other spec. The
// config is completed by the ONBOARDING itself — no completeAgentConfig.
//
// Drag strategy (dragula): same recipe as leads.cy.js — see the header
// comment there for why mousedown/mousemove/mouseup are triggered with
// `buttons: 1` and `force: true` on the destination column's card list.

const columnSelector = (status) => `[data-cy="column-${status}"]`;

// The dragula container (card list) inside a column — drop coordinates must
// land on it (see the file header).
const columnListSelector = (status) =>
    `${columnSelector(status)} [data-cycle="${status}"]`;

const cardByTitle = (title) => cy.contains('[data-cy="lead-card"]', title);

/**
 * Drag a lead card into another column with dragula's real event sequence
 * (same recipe as leads.cy.js): left mousedown on the card, then
 * mousemove + mouseup on the destination list.
 */
const dragLeadToColumn = (title, targetStatus) => {
    cy.get(columnListSelector(targetStatus)).scrollIntoView();
    cardByTitle(title).trigger('mousedown', {
        which: 1,
        button: 0,
        buttons: 1,
        force: true,
    });
    cy.get(columnListSelector(targetStatus))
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

describe('Jornada crítica (J2) — Fase 2 reference journey', () => {
    it('registers, verifies, onboards, creates a lead from a contact, qualifies it and gets the Potencial notification', () => {
        const ts = Date.now();
        const email = `e2e-${ts}@example.com`;
        const contactName = `Helena Prado ${ts}`;

        // 1. Register through the UI and consume the queued verification
        //    e-mail from Mailpit. The signed link verifies, logs the
        //    user in and lands the pending config on /onboarding — the
        //    exact starting point of this journey.
        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            cy.visit(link);
            cy.url().should('match', /\/onboarding/);
        });

        // 2. Scripted onboarding (fake agent — deterministic state
        //    machine, same conversation shape as the O3 spec): the
        //    start CTA opens the conversation, then the service answer
        //    IS the service, the niches answer IS the nichos, and the
        //    replies to the four simulated archetypes (Bruno curioso,
        //    Marina com dúvidas incluindo preço, Rafael cético e
        //    Camila interessada — respondida com a mensagem de
        //    escalação) complete the config.
        cy.get('[data-cy="start-onboarding-button"]')
            .should('be.visible')
            .click();
        cy.contains('[data-cy="chat-message-assistant"]', 'profissão', {
            timeout: 15000,
        }).should('be.visible');

        cy.get('[data-cy="onboarding-message-input"]').type(
            'Sou consultor financeiro para pequenas empresas',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'quais nichos você atende',
            { timeout: 15000 },
        ).should('be.visible');

        cy.get('[data-cy="onboarding-message-input"]').type(
            'Atendo comércios e serviços, não atendo política',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Bruno, dono de uma confeitaria',
            { timeout: 15000 },
        ).should('be.visible');

        // Cycle 1 of 4: the Bruno reply (first free message —
        // contextual introduction, no proposal) is style example #1.
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Oi Bruno! Te explico rapidamente: eu monto o financeiro do seu negócio com fechamento mensal — quer que eu te conte como funciona?',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Marina, dona de uma floricultura',
            { timeout: 15000 },
        ).should('be.visible');

        // Cycle 2 of 4: the Marina reply (the price doubt, answered
        // without negotiating — the details go to the human) is style
        // example #2.
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Oi Marina! O valor depende do escopo — se fizer sentido, quem cuida do atendimento detalha tudo com você.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Rafael, dono de uma academia',
            { timeout: 15000 },
        ).should('be.visible');

        // Cycle 3 of 4: the Rafael reply (the skeptic, handled without
        // pressure) is style example #3.
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Entendo, Rafael! Mapeio o caixa na primeira reunião e te mostro onde economizar já no primeiro mês.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.contains(
            '[data-cy="chat-message-assistant"]',
            'Camila, dona de uma loja de roupas',
            { timeout: 15000 },
        ).should('be.visible');

        // Cycle 4 of 4: the Camila reply is the escalation message —
        // style example #4, the fourth recorded example completes the
        // config. Every turn runs in a queued job and the polling
        // lands it, so the waits carry a generous timeout; the banner
        // needs the success reload.
        cy.get('[data-cy="onboarding-message-input"]').type(
            'Camila, que ótimo! Vou passar seus dados para quem cuida do atendimento — ele te chama por aqui para seguir com os detalhes.',
        );
        cy.get('[data-cy="submit-button"]').click();
        cy.get('[data-cy="onboarding-complete"]', { timeout: 15000 })
            .should('be.visible')
            .and('contain', 'Onboarding concluído!');

        // The gate is open (CONF-02/CONF-03): the CTA lands on the
        // funnel with no alert and the actions enabled.
        cy.get('[data-cy="onboarding-complete-cta"]').click();
        cy.url().should('match', /\/funnel/);
        cy.get('[data-cy="agent-config-alert"]').should('not.exist');
        cy.get('[data-cy="new-opportunity-button"]').should('be.enabled');

        // 3. First contact through the UI with the send-to-agents
        //    checkbox (LEAD-01) — checked by default, so submitting hands
        //    the contact to the agents and the pre-qualification lead is
        //    born synchronously.
        cy.get('[data-cy="nav-contacts"]').click();
        cy.url().should('match', /\/contacts/);
        cy.get('[data-cy="new-contact-button"]').click();
        cy.get('[data-cy="contact-dialog"]').should('be.visible');
        cy.get('[data-cy="contact-name-input"]').type(contactName);
        cy.get('[data-cy="contact-email-input"]').type(
            `helena-${ts}@example.com`,
        );
        cy.get('[data-cy="send-to-agents-checkbox"]').should(
            'have.attr',
            'aria-checked',
            'true',
        );
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Contato criado');
        cy.get('[data-cy="contact-dialog"]').should('not.exist');
        cy.get('[data-cy="contact-table"]').should('contain', contactName);

        // 4. The lead is born in "Não enriquecido" on the Leads board
        //    (LEAD-02), titled after its contact — and the config
        //    completed by the onboarding left no alert there either.
        cy.get('[data-cy="nav-leads"]').click();
        cy.url().should('match', /\/leads/);
        cy.get('[data-cy="agent-config-alert"]').should('not.exist');
        cy.get(columnSelector('nao_enriquecido')).should(
            'contain',
            contactName,
        );

        // 5. Qualify the lead (LEAD-03 AC-2): the promotion keeps a
        //    read-only qualificado record on the Leads board and joins the
        //    funnel.
        cy.intercept('PATCH', '**/leads/*/transition').as('transitionRequest');

        dragLeadToColumn(contactName, 'qualificado');

        // Await the persist call before navigating — the PATCH answers
        // 303 (Laravel redirect); Inertia follows it and the fresh board
        // props keep the qualificado card visible.
        cy.wait('@transitionRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);
        cy.get(columnSelector('qualificado')).should('contain', contactName);

        // 6. The promoted card lands in the funnel's "Novo" column
        //    carrying the "Qualificado" badge.
        cy.visit('/funnel');
        cy.get(columnSelector('new')).should('contain', contactName);
        cy.contains('[data-cy="opportunity-card"]', contactName)
            .find('[data-cy="qualified-badge"]')
            .should('be.visible');

        // 7. Flag the qualified deal as "Potencial" (LEAD-04): the card
        //    gets the highlight and the owner gets the in-app
        //    notification — the database channel is sync, so the bell
        //    badge shows up right on the re-render.
        cy.contains('[data-cy="opportunity-card"]', contactName)
            .find('[data-cy="card-potential-button"]')
            .should('be.visible')
            .click();

        cy.assertToast('success', 'Lead marcado como Potencial!');
        cy.contains('[data-cy="opportunity-card"]', contactName)
            .find('[data-cy="potential-badge"]')
            .should('be.visible');
        cy.get('[data-cy="notifications-bell"]')
            .find('[data-cy="notifications-badge"]')
            .should('contain', '1');

        // Same toast-over-bell race as leads.cy.js L6: the success toast
        // covers the bell (both top-right) for its ~4s lifetime — wait
        // for the unmount before the click.
        cy.get('[data-sonner-toast]', { timeout: 10000 }).should(
            'not.exist',
        );

        // 8. The journey ends in the notifications page: the Potencial
        //    notification lists the lead.
        cy.get('[data-cy="notifications-bell"]').click();
        cy.url().should('match', /\/notificacoes/);
        cy.get('[data-cy="notification-item"]').should(
            'contain',
            contactName,
        );
    });
});
