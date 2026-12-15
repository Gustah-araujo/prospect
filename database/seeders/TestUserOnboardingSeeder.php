<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AgentConfig;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Test data: guarantees the owner account (gustavoc.araujo2001@gmail.com)
 * exists with the agreed password and its onboarding identity (service,
 * niches, tone and recorded style examples), so the enrichment agent and
 * simulator can be exercised locally. It is safe to run repeatedly.
 *
 * Usage: php artisan db:seed --class=TestUserOnboardingSeeder
 */
class TestUserOnboardingSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Target account: the owner's own e-mail, with the agreed test password.
     * The seeder is idempotent and keeps the password in sync on every run.
     */
    public const USER_EMAIL = 'gustavoc.araujo2001@gmail.com';

    public const PASSWORD = '123456789';

    private const SERVICE_DESCRIPTION = 'Desenvolvedor web que cria desde landing pages simples até sistemas complexos com integrações externas, ingestão de dados, relatórios, dashboards e integração com IA, com expertise em integrações de IA. Diferenciais: bom atendimento, acompanhamento pós-entrega, possibilidade de contrato de recorrência para manutenção do sistema (horas mensais) e o cuidado de alinhar com o cliente se o pedido realmente resolve o problema dele antes de implementar.';

    private const NICHES = 'Nichos atendidos: SSMA (segurança, saúde e meio ambiente), vistoria veicular, financeiro, lojas, entre outros. Nichos não atendidos: o usuário não informou nenhum segmento ou tipo de projeto que não atende.';

    private const TONE_SUMMARY = 'Tom profissional, cordial e acessível, com proximidade sem informalidade excessiva. Usa saudações simples ("Oi, tudo bem?", "Bom dia") e frases curtas e diretas. Não usa emojis nas respostas da simulação. Costuma acolher a frustração do lead antes de avançar, em vez de rebater. Em dúvidas, explica o escopo do serviço e relaciona o valor ao tamanho e à complexidade do projeto, sem citar números. Faz perguntas abertas para entender a operação do lead antes de sugerir qualquer solução. Nas situações de interesse, após um ajuste de direção, passou a escalar a conversa ao responsável sem propor valores, prazos ou agenda, o que mostra domínio da fronteira do agente. Ritmo objetivo e sem pressão de venda.';

    public function run(): void
    {
        $user = User::updateOrCreate(
            ['email' => self::USER_EMAIL],
            [
                'name' => 'Gustavo',
                'password' => Hash::make(self::PASSWORD),
                'email_verified_at' => now(),
            ],
        );

        $config = AgentConfig::query()->where('user_id', $user->id)->first();

        if (! $config instanceof AgentConfig) {
            $config = new AgentConfig;
            $config->user_id = $user->id;
        }

        $config->forceFill([
            'service_description' => self::SERVICE_DESCRIPTION,
            'niches' => self::NICHES,
            'tone_summary' => self::TONE_SUMMARY,
            'style_examples' => $this->styleExamples(),
            'config_completed_at' => now(),
        ])->save();
    }

    /**
     * Recorded style examples copied from the owner onboarding, preserving the
     * scenario/response pairs the simulator uses to teach the agent the tone.
     *
     * @return list<array{id: string, scenario: string, response: string}>
     */
    private function styleExamples(): array
    {
        return [
            [
                'id' => '4efe9fa9-9fee-42a3-b7a6-cd765293081f',
                'scenario' => 'Carla, dona de uma loja de roupas, respondeu ao template perguntando como funciona o serviço de desenvolvimento de sites e sistemas. Lead curiosa, sem interesse claro.',
                'response' => <<<'TEXT'
                Bom dia, Carla, tudo bem?

                Eu trabalho criando sites e sistemas personalizados para empresas. Isso vai desde uma página simples para divulgar a loja até ferramentas internas para organizar o estoque, as vendas ou o atendimento.

                Antes de fechar qualquer coisa ou falar de preço, eu gosto de conversar para entender como a loja funciona hoje. Assim a gente vê o que realmente resolve o seu problema sem você gastar com coisa que não precisa, podemos marcar uma call para isso se achar melhor.

                Como você controla os pedidos e o estoque da loja hoje? Ainda faz tudo na mão ou já usa algum sistema?
                TEXT,
            ],
            [
                'id' => '1bcf679d-e242-430d-b145-ef44b0762f1f',
                'scenario' => 'Roberto, dono de uma empresa de transporte, respondeu ao template com dúvidas: se a empresa faz sistema de controle de frota, quanto custa mais ou menos e se integra com o sistema de contabilidade. Lead com dúvidas, sem interesse declarado.',
                'response' => <<<'TEXT'
                Oi, Roberto, tudo bem?

                Fazemos sim. Eu já desenvolvi sistemas para a área de vistoria veicular e gestão operacional, então controle de frota, manutenção e rotas é bem dentro do que eu entrego.

                Sobre a integração com a contabilidade, dá para fazer tranquilamente se o sistema que você usa hoje tiver uma API ou permitir troca de arquivos.

                Como é um desenvolvimento sob medida, o valor depende mais das funcionalidades que você precisa na operação (como controle de abastecimento, manutenção ou app para motorista) e da complexidade dessa integração. Qual sistema de contabilidade você usa hoje, e o que você mais precisa controlar nessa frota?
                TEXT,
            ],
            [
                'id' => '2039ae38-57f3-48d7-82e9-1a9bf68556d3',
                'scenario' => 'Marcos, dono de uma clínica de estética, respondeu ao template cético, dizendo que já tentou contratar um site com uma agência sem resultado e que acha que isso não funciona para ele. Lead que não demonstra interesse.',
                'response' => <<<'TEXT'
                Oi, Marcos, tudo bem? Entendo perfeitamente a sua frustração.

                Infelizmente, é bem comum ver agência entregando um site genérico, só para cumprir tabela, sem pensar em como o cliente realmente chega até ali ou como o agendamento acontece na prática. Quando é feito assim, o site vira só um custo mesmo.

                Eu trabalho de um jeito diferente: antes de pensar em construir qualquer tela, eu gosto de entender como a clínica funciona hoje e onde o processo trava. Às vezes o que você precisa nem é de um site institucional, mas de uma página focada em agendamento direto ou de alguma automação no atendimento para não perder paciente no WhatsApp.

                O que exatamente você esperava que esse site anterior fizesse pela clínica que acabou não acontecendo?
                TEXT,
            ],
            [
                'id' => '50324799-0802-43fa-a4f7-bce022176526',
                'scenario' => 'Juliana, proprietária de uma distribuidora, respondeu ao template demonstrando interesse ("me interessei, como a gente segue?") e quer um sistema para controlar estoque e pedidos. Lead que demonstrou interesse: mensagem de escalação para o humano.',
                'response' => <<<'TEXT'
                Oi, Juliana, tudo bem? Que ótimo que você se interessou!

                Já anotei aqui que você busca um sistema para controlar o estoque e os pedidos da distribuidora. Vou sinalizar o Gustavo agora mesmo, ele que é o responsável pelos projetos aqui, ele já assume a conversa aqui para entender melhor como a sua operação funciona hoje e dar sequência no atendimento, tudo bem?

                Teria mais alguma dúvida?
                TEXT,
            ],
        ];
    }
}
