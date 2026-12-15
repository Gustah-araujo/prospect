<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/**
 * Public marketing landing page (`/lp`). Deliberately outside the
 * `auth`/`verified` groups and rendered with the standalone
 * `LandingLayout` — it shares nothing with the authenticated app
 * chrome (sidebar/header). The page is a pure marketing surface: the
 * controller only hands over the pricing model (tiers + feature
 * matrix), every interactive element is client-side.
 *
 * Prices are the agreed tier table (no credits):
 *   Starter R$ 149/mês · Pro R$ 399/mês · Enterprise custom.
 * Annual billing = 2 months free (annual = monthly × 10).
 */
class LandingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Landing/Index', [
            'tiers' => [
                [
                    'id' => 'starter',
                    'name' => 'Starter',
                    'tagline' => 'Para começar a prospectar com IA.',
                    'monthly' => 149,
                    'annual' => 1490,
                    'highlight' => false,
                    'highlights' => [
                        '1 número WhatsApp',
                        '150 leads processados/mês',
                        'Agente de qualificação e prospecção',
                        'Notificações de Potencial',
                    ],
                    'cta_label' => 'Começar com o Starter',
                    'cta_href' => route('register'),
                ],
                [
                    'id' => 'pro',
                    'name' => 'Pro',
                    'tagline' => 'Para quem vive de prospecção.',
                    'monthly' => 399,
                    'annual' => 3990,
                    'highlight' => true,
                    'highlights' => [
                        '3 números WhatsApp',
                        '400 leads processados/mês',
                        'Relatórios de funil e métricas',
                        'Suporte prioritário',
                    ],
                    'cta_label' => 'Começar com o Pro',
                    'cta_href' => route('register'),
                ],
                [
                    'id' => 'enterprise',
                    'name' => 'Enterprise',
                    'tagline' => 'Para operações com volume e SLA.',
                    'monthly' => null,
                    'annual' => null,
                    'highlight' => false,
                    'highlights' => [
                        'Números WhatsApp ilimitados',
                        'Leads processados ilimitados',
                        'SLA, contrato e SSO',
                        'Suporte dedicado',
                    ],
                    'cta_label' => 'Falar com vendas',
                    'cta_href' => 'mailto:contato@prospect.com.br',
                ],
            ],
            // The feature matrix mirrors the tier table. `values` follows
            // the tier order (Starter, Pro, Enterprise): a boolean renders
            // as a check/dash, a string renders as the literal value
            // (limits, support levels, "ilimitado", ...).
            'features' => [
                ['label' => 'Conta, contatos e funil Kanban', 'values' => [true, true, true]],
                ['label' => 'Vista de Leads (ciclo do agente)', 'values' => [true, true, true]],
                ['label' => 'Onboarding conversacional com IA', 'values' => [true, true, true]],
                ['label' => 'Configurações do Agente', 'values' => [true, true, true]],
                ['label' => 'Agente de enriquecimento e qualificação', 'values' => [true, true, true]],
                ['label' => 'Agente de prospecção e conversão', 'values' => [true, true, true]],
                ['label' => 'Notificação de Potencial (app + e-mail)', 'values' => [true, true, true]],
                ['label' => 'Números WhatsApp', 'values' => ['1', '3', 'ilimitado']],
                ['label' => 'Leads processados por mês', 'values' => ['150', '400', 'ilimitado']],
                ['label' => 'Relatórios de funil e métricas', 'values' => [false, true, 'sim + custom']],
                ['label' => 'Suporte', 'values' => ['e-mail', 'prioritário', 'dedicado']],
                ['label' => 'SLA, contrato e SSO', 'values' => [false, false, true]],
            ],
        ]);
    }
}
