import dotenv from 'dotenv';
import { defineConfig } from 'cypress';

dotenv.config();

export default defineConfig({
    e2e: {
        baseUrl: process.env.CYPRESS_BASE_URL || 'http://localhost:8000',
        supportFile: 'cypress/support/e2e.js',
        specPattern: 'cypress/e2e/**/*.cy.{ts,js}',
        experimentalRunAllSpecs: true,
        viewportWidth: 1280,
        viewportHeight: 800,
    },
    env: {
        MAILPIT_PORT: process.env.CYPRESS_MAILPIT_PORT || '8025',
        MAILPIT_HOST:
            process.env.CYPRESS_MAILPIT_HOST || 'localhost',
    },
});
