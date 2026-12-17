// Critical journey E2E (J3) — Fase 3 WhatsApp.
//
// A single self-contained scenario: a brand-new user registers through the
// UI, verifies the e-mail via Mailpit, completes the agent config, connects
// a WhatsApp number (testing route), creates a contact with a phone and the
// "enviar para os agentes" checkbox, qualifies the pre-born lead on the
// Leads board, follows the promoted card into the funnel, clicks
// "Contactar", and injects the lead's interest reply through the testing-only
// webhook route — ending with the "Potencial" badge and the in-app
// notification.
//
// Everything is created with unique per-run data (`e2e-${Date.now()}`) — no
// dependency on any other spec. The served app runs with EVOLUTION_FAKE=true
// and AI_WHATSAPP_FAKE=true (zero LLM, zero Evolution HTTP) and the queue
// worker must be running for the background turns.
//
// Drag strategy (dragula): same recipe as leads.cy.js — real DOM mouse
// events with `buttons: 1` and `force: true` on the destination column's
// card list.

const columnSelector = (status) => `[data-cy="column-${status}"]`;

const columnListSelector = (status) =>
    `${columnSelector(status)} [data-cycle="${status}"]`;

const leadCardByTitle = (title) => cy.contains('[data-cy="lead-card"]', title);

const opportunityCardByTitle = (title) =>
    cy.contains('[data-cy="opportunity-card"]', title);

const dragLeadToColumn = (title, targetStatus) => {
    cy.get(columnListSelector(targetStatus)).scrollIntoView();
    leadCardByTitle(title).trigger('mousedown', {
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

/**
 * Poll the funnel card's WhatsApp badge until it shows `expected`, reloading
 * each round (the conversation status changes in the queue worker).
 */
const pollCardStatus = (title, expected, timeoutMs = 30000) => {
    const start = Date.now();

    const attempt = () => {
        if (Date.now() - start > timeoutMs) {
            throw new Error(
                `Badge "${expected}" not shown for "${title}" within ${timeoutMs}ms`,
            );
        }

        cy.reload();

        return cy.get('body').then(($body) => {
            const $badge = $body
                .find('[data-cy="opportunity-card"]')
                .filter((_, element) => element.textContent.includes(title))
                .find('[data-cy="card-whatsapp-status"]');

            if ($badge.length > 0 && $badge.text().includes(expected)) {
                return;
            }

            return cy.wait(1000).then(() => attempt());
        });
    };

    return attempt();
};

describe('Jornada crítica (J3) — contato WhatsApp', () => {
    it('registers, verifies, configures, contacts a qualified lead and gets the interest escalation', () => {
        const ts = Date.now();
        const email = `e2e-${ts}@example.com`;
        const contactName = `J3 Lead ${ts}`;
        const phone = '5511977776666';
        const ctx = {};

        // 1. Register through the UI and consume the queued verification
        //    e-mail from Mailpit. The signed link verifies, logs the user in
        //    and lands the pending config on /onboarding.
        cy.register(email);
        cy.waitForVerificationLink(email).then((link) => {
            cy.visit(link, { failOnStatusCode: false });
            cy.url().should('match', /\/onboarding/);
        });

        // 2. Complete the agent config (testing route) and connect a WhatsApp
        //    number — the two preconditions for the "Contactar" action.
        cy.completeAgentConfig();
        cy.connectWhatsappNumber().then((number) => {
            ctx.instance = number.instance;
            // The conversation's target_jid is the global override when set,
            // otherwise the contact phone: the webhook must use the same JID.
            ctx.target = number.override || phone;
        });

        // 3. Create the contact through the UI with a phone and the
        //    "enviar para os agentes" checkbox checked (LEAD-01): the lead is
        //    born in "Não enriquecido".
        cy.get('[data-cy="nav-contacts"]').click();
        cy.url().should('match', /\/contacts/);
        cy.get('[data-cy="new-contact-button"]').click();
        cy.get('[data-cy="contact-dialog"]').should('be.visible');
        cy.get('[data-cy="contact-name-input"]').type(contactName);
        cy.get('[data-cy="contact-email-input"]').type(`j3-${ts}@example.com`);
        cy.get('[data-cy="contact-phone-input"]').type(phone);
        cy.get('[data-cy="send-to-agents-checkbox"]').should(
            'have.attr',
            'aria-checked',
            'true',
        );
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Contato criado');
        cy.get('[data-cy="contact-dialog"]').should('not.exist');

        // 4. Qualify the lead (LEAD-03): the promotion keeps a read-only
        //    qualificado record on the Leads board and joins the funnel.
        cy.get('[data-cy="nav-leads"]').click();
        cy.url().should('match', /\/leads/);
        cy.get(columnSelector('nao_enriquecido')).should(
            'contain',
            contactName,
        );

        cy.intercept('PATCH', '**/leads/*/transition').as('transitionRequest');
        dragLeadToColumn(contactName, 'qualificado');
        cy.wait('@transitionRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);
        cy.get(columnSelector('qualificado')).should('contain', contactName);

        // 5. The promoted card lands in the funnel's "Novo" column carrying
        //    the "Qualificado" badge and the "Contactar" action.
        cy.visit('/funnel');
        cy.get('[data-cy="column-new"]').should('contain', contactName);
        opportunityCardByTitle(contactName)
            .find('[data-cy="qualified-badge"]')
            .should('be.visible');
        opportunityCardByTitle(contactName)
            .find('[data-cy="card-contact-button"]')
            .should('be.visible')
            .click();

        cy.assertToast('success', 'Contato iniciado');

        // 6. The opening turn runs in the queue worker: poll until the card
        //    shows "Em conversa".
        pollCardStatus(contactName, 'Em conversa');

        // 7. The lead replies with interest through the testing-only webhook
        //    route (a real Evolution `messages.upsert` played through the
        //    production service). The instance is read inside cy.then: the
        //    object literal would otherwise capture `ctx.instance` while it
        //    is still undefined (commands are enqueued synchronously).
        cy.then(() => {
            cy.seedWhatsappWebhook({
                instance: ctx.instance,
                remote_jid: `${ctx.target}@s.whatsapp.net`,
                text: 'Tenho interesse!',
                message_key: `3EB0-${ts}-J3`,
            });
        });

        // 8. The agent escalates: the card shows "Potencial" and the owner's
        //    notification badge increments (the database channel is sync).
        pollCardStatus(contactName, 'Potencial');
        cy.get('[data-cy="notifications-bell"]')
            .find('[data-cy="notifications-badge"]')
            .should('contain', '1');
    });
});
