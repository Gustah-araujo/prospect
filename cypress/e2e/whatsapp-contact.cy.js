// WhatsApp contact E2E (spec W1–W6). The served app runs with
// EVOLUTION_FAKE=true and AI_WHATSAPP_FAKE=true, so the Evolution API is
// simulated in-process and the agent is the deterministic scripted stand-in
// (interest keywords escalate, disinterest keywords reject). Lead replies are
// injected through the testing-only webhook route, which plays a real
// Evolution `messages.upsert` payload through the production webhook service.
//
// The queue worker must be running: the opening turn and every reply turn run
// in background jobs, so the card state is polled by reloading (recursive
// cy.then chaining, never a bare cy.wait).
//
// Each test registers its own user and creates its own data — unique
// e-mails/names per run, no shared state between specs.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

const columnSelector = (status) => `[data-cy="column-${status}"]`;

// The dragula container (card list) inside a column — drop coordinates must
// land on it (same recipe as leads.cy.js).
const columnListSelector = (status) =>
    `${columnSelector(status)} [data-cycle="${status}"]`;

const leadCardByTitle = (title) => cy.contains('[data-cy="lead-card"]', title);

const opportunityCardByTitle = (title) =>
    cy.contains('[data-cy="opportunity-card"]', title);

/**
 * Register a user and consume the verification e-mail from Mailpit. T8: the
 * signed link verifies, logs the user in and lands a pending-config user on
 * /onboarding.
 */
const registerVerified = (email) => {
    cy.register(email);
    cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link, { failOnStatusCode: false });
        cy.url().should('match', /\/onboarding/);
    });
};

/**
 * Drag a lead card into another column with dragula's real event sequence
 * (same recipe as leads.cy.js): left mousedown on the card, then
 * mousemove + mouseup on the destination list.
 */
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
 * Create a contact with a phone through the UI with "enviar para os agentes"
 * checked (LEAD-01): the pre-qualification lead is born synchronously.
 */
const createContactWithPhone = (name, phone) => {
    cy.get('[data-cy="nav-contacts"]').click();
    cy.url().should('match', /\/contacts/);
    cy.get('[data-cy="new-contact-button"]').click();
    cy.get('[data-cy="contact-dialog"]').should('be.visible');
    cy.get('[data-cy="contact-name-input"]').type(name);
    cy.get('[data-cy="contact-email-input"]').type(
        `wa-${Date.now()}@example.com`,
    );
    cy.get('[data-cy="contact-phone-input"]').type(phone);
    cy.get('[data-cy="send-to-agents-checkbox"]').should(
        'have.attr',
        'aria-checked',
        'true',
    );
    cy.get('[data-cy="submit-button"]').click();

    cy.assertToast('success', 'Contato criado');
    cy.get('[data-cy="contact-dialog"]').should('not.exist');
};

/**
 * Qualify the lead through the Leads board drag (LEAD-03): the promotion
 * keeps a read-only qualificado record and joins the funnel.
 */
const qualifyLead = (name) => {
    cy.get('[data-cy="nav-leads"]').click();
    cy.url().should('match', /\/leads/);
    cy.get(columnSelector('nao_enriquecido')).should('contain', name);

    cy.intercept('PATCH', '**/leads/*/transition').as('transitionRequest');
    dragLeadToColumn(name, 'qualificado');
    cy.wait('@transitionRequest')
        .its('response.statusCode')
        .should('satisfy', (code) => code === 200 || code === 303);
    cy.get(columnSelector('qualificado')).should('contain', name);
};

/**
 * Full setup for the conversation specs: verified user, completed agent
 * config (CONF-03 open), a connected WhatsApp number and a qualified lead
 * created through the UI. Returns the per-test context (instance/phone/name)
 * so the webhook injection can target the conversation.
 */
const setupQualifiedLead = ({ name, phone }) => {
    const ctx = { name, phone };

    registerVerified(uniqueEmail());
    cy.completeAgentConfig();
    cy.connectWhatsappNumber().then((number) => {
        ctx.instance = number.instance;
        // The conversation's target_jid is the global override when set,
        // otherwise the contact phone: the webhook must use the same JID.
        ctx.target = number.override || phone;
    });
    createContactWithPhone(name, phone);
    qualifyLead(name);

    cy.visit('/funnel');
    cy.get('[data-cy="column-new"]').should('contain', name);

    return cy.wrap(ctx);
};

/**
 * Poll the funnel card's WhatsApp badge until it shows `expected`, reloading
 * each round — the conversation status only changes when the queue worker runs
 * the background turn. Recursive cy.then() chaining (same strategy as
 * pollMailpitForLink) keeps the retries inside Cypress's command queue.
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

/**
 * Poll until the card lands in the given funnel column (the disinterest
 * path rejects the lead, which moves it to the "Perdido" column).
 */
const pollCardInColumn = (title, stage, timeoutMs = 30000) => {
    const start = Date.now();

    const attempt = () => {
        if (Date.now() - start > timeoutMs) {
            throw new Error(
                `Card "${title}" not in column "${stage}" after ${timeoutMs}ms`,
            );
        }

        cy.reload();

        return cy.get('body').then(($body) => {
            const inColumn =
                $body
                    .find(`[data-cy="column-${stage}"]`)
                    .find('[data-cy="opportunity-card"]')
                    .filter((_, element) => element.textContent.includes(title))
                    .length > 0;

            if (inColumn) {
                return;
            }

            return cy.wait(1000).then(() => attempt());
        });
    };

    return attempt();
};

describe('WhatsApp contact — smoke (W1)', () => {
    it('renders the funnel and the qualified card exposes the "Contactar" action', () => {
        const name = `W1 Lead ${Date.now()}`;
        setupQualifiedLead({ name, phone: '5511988887777' });

        cy.get('[data-cy="funnel-board"]').should('exist');
        opportunityCardByTitle(name)
            .find('[data-cy="card-contact-button"]')
            .should('be.visible')
            .and('contain', 'Contactar');
    });
});

describe('WhatsApp contact — start (W2)', () => {
    it('clicks "Contactar", the opening turn runs in the queue and the card shows "Em conversa"', () => {
        const name = `W2 Lead ${Date.now()}`;
        setupQualifiedLead({ name, phone: '5511988887777' });

        opportunityCardByTitle(name)
            .find('[data-cy="card-contact-button"]')
            .click();

        cy.assertToast('success', 'Contato iniciado');

        // The opening turn is a background job (queue worker): poll the card
        // status by reloading until the conversation becomes active.
        pollCardStatus(name, 'Em conversa');
    });
});

describe('WhatsApp contact — interest (W3)', () => {
    it('injects an interest reply, the card becomes "Potencial" and the notification badge increments', () => {
        const name = `W3 Lead ${Date.now()}`;
        const phone = '5511988887777';

        setupQualifiedLead({ name, phone }).then((ctx) => {
            opportunityCardByTitle(name)
                .find('[data-cy="card-contact-button"]')
                .click();
            cy.assertToast('success', 'Contato iniciado');

            // Wait for the opening turn before injecting: a reply delivered
            // while the conversation is still queued would never be answered.
            pollCardStatus(name, 'Em conversa');

            cy.seedWhatsappWebhook({
                instance: ctx.instance,
                remote_jid: `${ctx.target}@s.whatsapp.net`,
                text: 'Tenho interesse!',
                message_key: `3EB0-${Date.now()}-W3`,
            });

            pollCardStatus(name, 'Potencial');

            cy.get('[data-cy="notifications-bell"]')
                .find('[data-cy="notifications-badge"]')
                .should('contain', '1');
        });
    });
});

describe('WhatsApp contact — disinterest (W4)', () => {
    it('injects a disinterest reply, the card moves to "Perdido" and the lead lands in "Reprovado"', () => {
        const name = `W4 Lead ${Date.now()}`;
        const phone = '5511988887777';

        setupQualifiedLead({ name, phone }).then((ctx) => {
            opportunityCardByTitle(name)
                .find('[data-cy="card-contact-button"]')
                .click();
            cy.assertToast('success', 'Contato iniciado');
            pollCardStatus(name, 'Em conversa');

            cy.seedWhatsappWebhook({
                instance: ctx.instance,
                remote_jid: `${ctx.target}@s.whatsapp.net`,
                text: 'Não tenho interesse, obrigado',
                message_key: `3EB0-${Date.now()}-W4`,
            });

            // WA-06 + ajuste: the lead is rejected as lost — it moves to the
            // funnel's "Perdido" column (scopeForBoard includes stage=lost)
            // and stays in the leads board as "Reprovado".
            pollCardInColumn(name, 'lost');

            cy.get('[data-cy="nav-leads"]').click();
            cy.url().should('match', /\/leads/);
            cy.get(columnSelector('reprovado')).should('contain', name);
        });
    });
});

describe('WhatsApp contact — pending config gate (W6)', () => {
    it('does not offer "Contactar" while the agent config is pending', () => {
        const name = `W6 Lead ${Date.now()}`;
        registerVerified(uniqueEmail());

        // No completeAgentConfig: the CONF-03 read-only gate stays closed.
        // The lead is seeded directly because the contact/lead UI is blocked
        // by the same gate.
        cy.seedQualifiedLead({ name, phone: '5511988887777' });

        cy.visit('/funnel');
        cy.get('[data-cy="agent-config-alert"]').should('be.visible');
        opportunityCardByTitle(name)
            .find('[data-cy="qualified-badge"]')
            .should('be.visible');
        opportunityCardByTitle(name)
            .find('[data-cy="card-contact-button"]')
            .should('not.exist');
    });
});
