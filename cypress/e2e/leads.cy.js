// Leads E2E (spec L1–L7): smoke, lead creation from the contact checkbox
// (LEAD-01), drag persistence (LEAD-03), promotion to the funnel via the
// "Qualificado" drop, terminal "Reprovado" anchoring, optimistic rollback
// and the pending-config alert over the boards (CONF-02).
//
// Each test registers its own user and creates its own data — no shared
// state between tests (unique e-mails via `e2e-${Date.now()}@example.com`).
//
// Drag strategy (dragula): same recipe as funnel.cy.js — real DOM mouse
// events. dragula evaluates `moves` on the mousedown (grab → canStart) and
// starts the drag on the first mousemove at NEW coordinates; the drop
// target resolves through document.elementFromPoint at the mousemove/
// mouseup coordinates, so both events are triggered on the destination
// column's card list (`[data-cycle="<status>"]`). The destination is
// scrolled into view first and `force: true` skips actionability checks
// without auto-scrolling between mousedown and mousemove; `buttons: 1`
// keeps dragula's `whichMouseButton` happy. When the card is terminal (or
// the config is pending) dragula refuses the grab on the mousedown and the
// whole sequence becomes a harmless no-op — exactly what spec L5 asserts.

const uniqueEmail = () => `e2e-${Date.now()}@example.com`;

const CYCLE_STATUSES = [
    'nao_enriquecido',
    'enriquecido',
    'qualificado',
    'reprovado',
];

const columnSelector = (status) => `[data-cy="column-${status}"]`;

// The dragula container (card list) inside a column — drop coordinates must
// land on it (see the file header).
const columnListSelector = (status) =>
    `${columnSelector(status)} [data-cycle="${status}"]`;

const cardByTitle = (title) => cy.contains('[data-cy="lead-card"]', title);

/**
 * Register a user and consume the verification e-mail from Mailpit. T8:
 * the signed link verifies, logs the user in and lands a pending-config
 * user on /onboarding — each spec navigates from there through the
 * sidebar; specs that mutate call `cy.completeAgentConfig()` themselves.
 */
const registerVerified = (email) => {
    cy.register(email);
    return cy.waitForVerificationLink(email).then((link) => {
        cy.visit(link, { failOnStatusCode: false });
        cy.url().should('match', /\/onboarding/);
    });
};

/**
 * Create a contact with `send_to_agents` ON through the backend while the
 * session is active (LEAD-01): ContactService hands it to the agents,
 * creating the pre-qualification lead synchronously. Reload afterwards so
 * the Inertia props pick the new lead up.
 */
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

/**
 * Full setup for board-interaction tests: verified user, one lead born in
 * "Não enriquecido" (titled after its contact). The agent-config gate
 * (CONF-03) blocks the contact seed and the transition PATCH — open it
 * through the testing route first.
 */
const setupLeadInNotEnriched = (contactName) => {
    registerVerified(uniqueEmail());
    cy.completeAgentConfig();
    // Sidebar clicks are full page loads, so the freshly opened config
    // gate is visible to /leads without an extra reload.
    cy.get('[data-cy="nav-leads"]').click();
    cy.url().should('match', /\/leads/);

    seedContactWithLead({
        name: contactName,
        email: `lead-${Date.now()}@example.com`,
    });
    cy.reload(); // board props now include the lead
    cy.get(columnSelector('nao_enriquecido')).should('contain', contactName);
};

/**
 * Drag a lead card into another column with dragula's real event sequence
 * (same recipe as funnel.cy.js): left mousedown on the card, then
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

describe('Leads — smoke (LEAD-02)', () => {
    it('renders the board with the four fixed columns', () => {
        registerVerified(uniqueEmail());

        // The nav item is the user path to the new view — reaching the
        // page through it also asserts the item exists.
        cy.get('[data-cy="nav-leads"]').click();
        cy.url().should('match', /\/leads/);

        cy.get('main').should('exist');
        cy.get('[data-cy="leads-board"]').should('exist');
        for (const status of CYCLE_STATUSES) {
            cy.get(columnSelector(status)).should('exist');
        }
    });
});

describe('Leads — create from contact (LEAD-01)', () => {
    it('creates a contact with send-to-agents checked and the lead is born in "Não enriquecido"', () => {
        const ts = Date.now();
        const contactName = `Ana Lead ${ts}`;

        registerVerified(uniqueEmail());
        // The agent-config gate (CONF-03) blocks the contact creation —
        // complete it through the testing route; the sidebar click below
        // is a full page load, so /contacts receives the fresh
        // `agent_config.complete` prop without an extra reload.
        cy.completeAgentConfig();
        cy.get('[data-cy="nav-contacts"]').click();
        cy.url().should('match', /\/contacts/);

        cy.get('[data-cy="new-contact-button"]').click();
        cy.get('[data-cy="contact-dialog"]').should('be.visible');
        cy.get('[data-cy="contact-name-input"]').type(contactName);
        cy.get('[data-cy="contact-email-input"]').type(
            `ana-lead-${ts}@example.com`,
        );
        // LEAD-01: the checkbox defaults to CHECKED — submitting turns
        // the contact into a pre-qualification lead.
        cy.get('[data-cy="send-to-agents-checkbox"]').should(
            'have.attr',
            'aria-checked',
            'true',
        );
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Contato criado');
        cy.get('[data-cy="contact-dialog"]').should('not.exist');
        cy.get('[data-cy="contact-table"]').should('contain', contactName);

        // The lead shows up on the leads board, born in "Não enriquecido"
        // and titled after its contact.
        cy.get('[data-cy="nav-leads"]').click();
        cy.url().should('match', /\/leads/);
        cy.get(columnSelector('nao_enriquecido'))
            .contains('[data-cy^="lead-card-"]', contactName)
            .should('exist');

        // Pre-qualification leads stay OUT of the funnel board.
        cy.visit('/funnel');
        cy.get('[data-cy="funnel-board"]').should('not.contain', contactName);
    });
});

describe('Leads — drag persists (LEAD-03)', () => {
    it('drags a lead to "Enriquecido" and the position persists after a reload', () => {
        const contactName = `Bruno Lead ${Date.now()}`;
        setupLeadInNotEnriched(contactName);

        cy.intercept('PATCH', '**/leads/*/transition').as('transitionRequest');

        dragLeadToColumn(contactName, 'enriquecido');

        // Await the persist call before reloading — the cycle status must
        // survive. The PATCH answers 303 (Laravel redirect); Inertia
        // follows it and the final GET re-delivers the board.
        cy.wait('@transitionRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);
        cy.get(columnSelector('enriquecido')).should('contain', contactName);

        cy.reload(); // persistence check — a full page reload re-fetches the board
        cy.get(columnSelector('enriquecido')).should('contain', contactName);
        cy.get(columnSelector('nao_enriquecido')).should(
            'not.contain',
            contactName,
        );
    });
});

describe('Leads — promotion (LEAD-03)', () => {
    it('promotes a lead dropped into "Qualificado" and the card joins the funnel with the badge', () => {
        const contactName = `Carla Lead ${Date.now()}`;
        setupLeadInNotEnriched(contactName);

        cy.intercept('PATCH', '**/leads/*/transition').as('transitionRequest');

        dragLeadToColumn(contactName, 'qualificado');

        cy.wait('@transitionRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);

        // The promoted lead stays on the leads board as a read-only
        // qualificado record (the PATCH redirects to leads.index and the
        // fresh props keep it there).
        cy.get(columnSelector('qualificado')).should('contain', contactName);

        // On the funnel the card lands in "Novo" carrying the badge.
        cy.visit('/funnel');
        cy.get('[data-cy="column-new"]').should('contain', contactName);
        cy.contains('[data-cy="opportunity-card"]', contactName)
            .find('[data-cy="qualified-badge"]')
            .should('be.visible');
    });
});

describe('Leads — terminal (LEAD-03)', () => {
    it('drops a lead into "Reprovado" and the terminal card can never start a new drag', () => {
        const contactName = `Diego Lead ${Date.now()}`;
        setupLeadInNotEnriched(contactName);

        cy.intercept('PATCH', '**/leads/*/transition').as('transitionRequest');

        dragLeadToColumn(contactName, 'reprovado');

        cy.wait('@transitionRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);
        cy.get(columnSelector('reprovado')).should('contain', contactName);

        cy.reload(); // terminal status survives the reload
        cy.get(columnSelector('reprovado')).should('contain', contactName);

        // Terminal cards are anchored: dragula refuses the grab on the
        // mousedown (moves filter), so the full drag sequence towards
        // "Enriquecido" is a no-op — no second PATCH, no DOM move.
        dragLeadToColumn(contactName, 'enriquecido');
        cy.get('@transitionRequest.all').should('have.length', 1);
        cy.get(columnSelector('reprovado')).should('contain', contactName);
        cy.get(columnSelector('enriquecido')).should(
            'not.contain',
            contactName,
        );
    });
});

describe('Leads — rollback (LEAD-03)', () => {
    it('rolls the optimistic move back when the persist request fails', () => {
        const contactName = `Edu Lead ${Date.now()}`;
        setupLeadInNotEnriched(contactName);

        // Force the persist failure through the REAL backend (same
        // technique as funnel.cy.js rollback): the intercept rewrites
        // `cycle_status` to an invalid value, the backend rejects with
        // 422 + the pt-BR message and Inertia surfaces the errors in the
        // board's onError — the production failure path. A stubbed raw
        // 500 would instead open Inertia 2's error dialog, which never
        // reaches the rollback.
        cy.intercept('PATCH', '**/leads/*/transition', (req) => {
            const isStringBody = typeof req.body === 'string';
            const body = isStringBody ? JSON.parse(req.body) : req.body;
            body.cycle_status = 'invalid-status';
            req.body = isStringBody ? JSON.stringify(body) : body;
        }).as('transitionRequest');

        dragLeadToColumn(contactName, 'enriquecido');

        cy.wait('@transitionRequest');
        cy.assertToast('error', 'Status do ciclo inválido');

        // The card is back in its original column.
        cy.get(columnSelector('nao_enriquecido')).should(
            'contain',
            contactName,
        );
        cy.get(columnSelector('enriquecido')).should(
            'not.contain',
            contactName,
        );
    });
});

describe('Leads — potencial + notificações (LEAD-04)', () => {
    it('marks a qualified card as Potencial, gets notified, and reads the notification', () => {
        const contactName = `Felipe Potencial ${Date.now()}`;
        setupLeadInNotEnriched(contactName);

        // Qualify first (promotion flow): the lead joins the funnel carrying
        // the qualified badge, and stays on the leads board as qualificado.
        cy.intercept('PATCH', '**/leads/*/transition').as('transitionRequest');
        dragLeadToColumn(contactName, 'qualificado');
        cy.wait('@transitionRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 303);

        // On the funnel the qualified card exposes the Potencial action.
        cy.visit('/funnel');
        cy.get('[data-cy="column-new"]').should('contain', contactName);
        cy.contains('[data-cy="opportunity-card"]', contactName)
            .find('[data-cy="card-potential-button"]')
            .should('be.visible')
            .click();

        cy.assertToast('success', 'Lead marcado como Potencial!');

        // The card is highlighted with the Potencial badge.
        cy.contains('[data-cy="opportunity-card"]', contactName)
            .find('[data-cy="potential-badge"]')
            .should('be.visible');

        // The database channel is sync — the bell badge shows up right on
        // the redirect's re-render.
        cy.get('[data-cy="notifications-bell"]')
            .find('[data-cy="notifications-badge"]')
            .should('contain', '1');

        // The success toast renders over the bell (both top-right) for
        // its whole ~4s lifetime — the click's actionability retries
        // (4050ms) can give up while the toast is still mounted. Wait
        // for sonner to unmount it first: observable state, timeout
        // generous enough to cover the toast's own lifetime.
        cy.get('[data-sonner-toast]', { timeout: 10000 }).should(
            'not.exist',
        );

        // Open the notifications page from the bell.
        cy.get('[data-cy="notifications-bell"]').click();
        cy.url().should('match', /\/notificacoes/);
        cy.get('[data-cy="notification-item"]').should(
            'contain',
            contactName,
        );

        // Mark it as read: the unread list empties and the bell badge
        // drops with the next render's shared prop.
        cy.get('[data-cy="notification-read-button"]').click();
        cy.get('[data-cy="notification-read-button"]').should('not.exist');
        cy.get('[data-cy="notifications-bell"]')
            .find('[data-cy="notifications-badge"]')
            .should('not.exist');
    });
});

describe('Leads — alerta de config pendente (CONF-02, spec L7)', () => {
    it('shows the pending-config alert over both boards and completing via Configurações removes it', () => {
        const ts = Date.now();

        // The config STAYS pending — no completeAgentConfig here: the
        // pending state IS the subject of the spec.
        registerVerified(uniqueEmail());

        // Leads board: the alert (CONF-02 AC-1) is fixed over the board
        // and exposes BOTH unlock CTAs — onboarding and Configurações.
        cy.get('[data-cy="nav-leads"]').click();
        cy.url().should('match', /\/leads/);
        cy.get('[data-cy="agent-config-alert"]')
            .should('be.visible')
            .and(
                'contain',
                'Configure o agente para liberar as ações do sistema.',
            );
        cy.get('[data-cy="alert-config-button"]').should('be.visible');
        cy.get('[data-cy="alert-onboarding-button"]').should('be.visible');

        // The same alert sits over the funnel board.
        cy.visit('/funnel');
        cy.get('[data-cy="agent-config-alert"]').should('be.visible');

        // Manual unlock through the alert CTA (same path as S3): the
        // three mandatory fields complete the config (CONF-01 AC-4) —
        // no testing route, the manual form is the subject here.
        cy.get('[data-cy="alert-config-button"]').click();
        cy.url().should('match', /\/configuracoes/);
        cy.get('[data-cy="config-service-input"]').type(
            `Design de marcas ${ts}`,
        );
        cy.get('[data-cy="config-niches-input"]').type(
            `Pet shops e cafeterias ${ts}`,
        );
        cy.get('[data-cy="config-tone-input"]').type('Amigável e objetivo');
        cy.get('[data-cy="submit-button"]').click();

        cy.assertToast('success', 'Configurações salvas');

        // CONF-02 AC-2: the completed config removes the alert from BOTH
        // boards. Sidebar clicks are full page loads — each board
        // re-receives the fresh `agent_config.complete` prop.
        cy.get('[data-cy="nav-leads"]').click();
        cy.url().should('match', /\/leads/);
        cy.get('[data-cy="agent-config-alert"]').should('not.exist');
        cy.get('[data-cy="nav-funnel"]').click();
        cy.url().should('match', /\/funnel/);
        cy.get('[data-cy="agent-config-alert"]').should('not.exist');
    });
});

// O refresh vem antes do enriquecimento: o job de enriquecimento roda de
// verdade na fila (worker único) e pode levar dezenas de segundos, atrasando
// o e-mail de verificação do registro do teste seguinte.
describe('Leads — atualizar', () => {
    it('recarrega o board ao clicar em Atualizar', () => {
        registerVerified(uniqueEmail());
        cy.get('[data-cy="nav-leads"]').click();
        cy.url().should('match', /\/leads/);

        cy.intercept('GET', '/leads').as('leadsReload');
        cy.get('[data-cy="leads-refresh-button"]').click();
        cy.wait('@leadsReload')
            .its('response.statusCode')
            .should('eq', 200);
    });
});

describe('Leads — enriquecer (fila)', () => {
    it('enfileira um lead específico pelo botão do card e reflete o estado', () => {
        const contactName = `Enriquecer Lead ${Date.now()}`;
        setupLeadInNotEnriched(contactName);

        cy.intercept('POST', '**/leads/*/enrich').as('enrichRequest');

        cy.contains('[data-cy^="lead-card-"]', contactName)
            .find('[data-cy^="lead-card-enrich-button-"]')
            .should('be.visible')
            .and('contain', 'Enriquecer')
            .click();

        // POST redirects stay 302 (EnsureGetOnRedirect only rewrites
        // PUT/PATCH/DELETE); Inertia follows it with the board GET.
        cy.wait('@enrichRequest')
            .its('response.statusCode')
            .should('satisfy', (code) => code === 200 || code === 302);
        cy.assertToast('success', 'Enriquecimento disparado!');

        // O card passa a exibir o estado enfileirado/em andamento: a run
        // mais recente fica running/pending e o botão é desabilitado.
        cy.contains('[data-cy^="lead-card-"]', contactName)
            .find('[data-cy^="lead-card-enrich-button-"]')
            .should('be.disabled')
            .and('contain', 'Enriquecendo');
    });
});
