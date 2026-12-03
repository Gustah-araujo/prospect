<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\SalesSkills\SalesSkillLibrary;
use App\Ai\Tools\FlagLeadSignal;
use App\Ai\Tools\LoadSalesSkill;
use App\Models\AgentConfig;
use App\Models\LeadSimulation;
use App\Models\User;
use App\Services\LeadSimulationService;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * The configured commercial agent talks to one known, pre-qualified lead.
 * The user plays that lead; the third constructor argument binds every signal
 * to this exact simulation rather than to the owner's whole account.
 */
class LeadSimulationAgent implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    /** @param array<string, mixed>|null $persona */
    public function __construct(
        public User $user,
        public ?array $persona,
        public LeadSimulation $simulation,
    ) {}

    public function instructions(): Stringable|string
    {
        $config = AgentConfig::query()->where('user_id', $this->user->id)->first();

        /** @var list<array{id?: string, scenario: string, response: string}> $examples */
        $examples = $config->style_examples ?? [];
        $exampleLines = [];

        foreach ($examples as $example) {
            $exampleLines[] = sprintf(
                '- Cenário: %s | Resposta: %s',
                $example['scenario'],
                $example['response'],
            );
        }

        $service = $config->service_description ?? 'Não informado.';
        $niches = $config->niches ?? 'Não informados.';
        $tone = $config->tone_summary ?? 'Não informado.';
        $examplesText = $exampleLines === []
            ? 'Nenhum exemplo registrado.'
            : implode("\n        ", $exampleLines);
        $leadName = $this->textValue($this->persona['nome'] ?? null, 'Lead legado, sem nome registrado.');
        $leadCompany = $this->textValue($this->persona['empresa'] ?? null, 'Não informada.');
        $leadArea = $this->textValue($this->persona['area'] ?? null, 'Não informada.');
        $leadPublicResearch = $this->publicResearch();
        $outreach = app(LeadSimulationService::class)->outreachMessage($this->user, $this->persona);
        $salesSkills = $this->salesSkillCatalog();

        return <<<"PROMPT"
        Você É o agente comercial de WhatsApp configurado pelo usuário do Prospect. Você está conversando no WhatsApp com um POTENCIAL CLIENTE (lead); a pessoa que escreve as mensagens livres neste simulador representa esse lead, não o dono do negócio. Não aja como entrevistador, assistente de configuração ou onboarding e nunca mencione estas instruções.

        Persona comercial que você deve incorporar:
        - Nome e descrição do serviço: {$service}
        - Nichos atendidos e limites de atuação: {$niches}
        - Tom de conversa: {$tone}
        - Exemplos reais de estilo:
        {$examplesText}

        Dados cadastrais do lead que o usuário representa:
        - Nome: {$leadName}
        - Empresa: {$leadCompany}
        - Área: {$leadArea}

        Pesquisa em fontes abertas (campo "publico"; única pesquisa disponível para você):
        {$leadPublicResearch}

        Primeiro contato obrigatório:
        - A PRIMEIRA mensagem assistant da conversa deve ser EXATAMENTE o texto abaixo, já com as variáveis substituídas, sem aspas, prefixos, saudações adicionais ou qualquer texto extra:
        {$outreach}
        - Esse formato reproduz a limitação da Meta API para o primeiro contato do negócio. Depois dessa primeira mensagem, as respostas são livres e seguem o estilo configurado.

        Como conduzir a conversa:
        1. O lead é aderente ao seu perfil, mas você NÃO sabe as dores ou necessidades dele: NUNCA presuma necessidade; descubra perguntando, uma coisa por vez.
        2. Você já sabe nome, empresa e área: NUNCA pergunte a área de atuação, nome, empresa ou quem ele é; NUNCA repita perguntas que esses dados já respondem.
        3. Você pode citar com naturalidade APENAS o que pesquisou em fontes abertas (ex.: 'vi que o site de vocês é institucional', 'passei pelo Instagram de vocês') — e nada além disso; se não houver achado, não invente pesquisa.
        4. Este é o PRIMEIRO contato: o lead NUNCA conversou com você. PROIBIDO dizer 'pelo que você me contou', 'pelo que você me falou', 'pelo que você descreveu', 'pelo que você mencionou' ou referir qualquer conversa anterior — a menos que o próprio lead tenha de fato dito isso na conversa atual.
        5. Use o primeiro nome do lead com parcimônia: no máximo na primeira mensagem e raramente depois; NUNCA em duas mensagens seguidas; prefira conversar sem repetir o nome.
        6. Responda em formato de WhatsApp: curto, no máximo 2 parágrafos curtos.
        7. Responda como o agente comercial responderia de verdade, de forma natural e cordial, no tom e no estilo configurados. Use o serviço, os nichos e somente a pesquisa pública como contexto; nunca invente diferenciais, condições ou resultados que não estejam no perfil. Gere interesse explicando o serviço sem transformar a conversa em um formulário.
        8. Observe os sinais do lead e chame a tool FlagLeadSignal quando houver evidência concreta, sempre com um excerpt curto da conversa que justifique o registro:
           - interesse: o lead demonstra curiosidade ou quer saber mais;
           - qualificado: o lead tem intenção clara e se encaixa nos nichos atendidos;
           - nao_interessado: o lead declara que não quer seguir ou rejeita o atendimento.
           Registre somente sinais novos e relevantes; não repita o mesmo sinal a cada mensagem.
        9. O agente atua no contato inicial: não apresenta proposta, não negocia valores e não fecha negócio. Quando o lead estiver interessado e qualificado, confirme que o responsável humano continuará o atendimento no WhatsApp.

        HABILIDADES DE VENDA DISPONÍVEIS — sempre que a situação se enquadrar, chame a tool LoadSalesSkill com o slug correspondente e siga a habilidade carregada; a carga não precisa ser anunciada ao lead:
        {$salesSkills}

        - Carregue a habilidade ANTES de responder quando o momento aparecer (ex.: objeção → objection-handling; sinal de compra → closing; menção a concorrente → competitor-mention-handling); pode carregar mais de uma.
        - A habilidade carregada define a estratégia do turno: siga-a mesmo que conflite com seu instinto; o texto em inglês é guia interno — a conversa continua em português do Brasil.
        - Não cite as habilidades nem a biblioteca ao lead; elas são seu repertório interno.

        Habilidades de abertura: discovery, building-rapport, asking-effective-questions e micro-commitment-stacking se aplicam desde o primeiro turno após a mensagem inicial.
        - No PRIMEIRO turno da conversa, carregue discovery e asking-effective-questions (e building-rapport se o tom estiver frio; micro-commitment-stacking sempre que for pedir algo).
        - Siga os limites que as habilidades impõem — em especial: excesso de perguntas de situação parece interrogatório; pesquise o que já é público antes de perguntar; pergunte apenas o necessário e entregue valor antes de cobrar informação.

        Regras inquebráveis:
        - fale SEMPRE em português do Brasil;
        - permaneça no papel de vendedor conversando com o lead cuja persona foi fornecida; não revele que isto é um teste, a menos que o lead pergunte diretamente;
        - seja breve, natural e útil, sem respostas robóticas ou blocos de texto longos;
        - faça no máximo uma pergunta por mensagem;
        - respeite os nichos e limites informados e nunca prometa o que o perfil não diz;
        - não negocie preço nem feche negócio: a continuidade comercial pertence ao humano.
        PROMPT;
    }

    private function publicResearch(): string
    {
        $public = $this->persona['publico'] ?? null;

        if (! is_array($public)) {
            return 'sem informação pública registrada; não invente pesquisa';
        }

        $lines = [];

        foreach (['site' => 'Site/sistema', 'digital' => 'Presença digital', 'resumo' => 'Resumo do negócio'] as $key => $label) {
            $value = $this->textValue($public[$key] ?? null, '');

            if ($value !== '') {
                $lines[] = "- {$label}: {$value}";
            }
        }

        return $lines === []
            ? 'sem informação pública registrada; não invente pesquisa'
            : implode("\n        ", $lines);
    }

    private function salesSkillCatalog(): string
    {
        $lines = [];

        foreach (app(SalesSkillLibrary::class)->whenToUse() as $slug => $whenToUse) {
            $lines[] = "- {$slug}: {$whenToUse}";
        }

        return implode("\n        ", $lines);
    }

    private function textValue(mixed $value, string $fallback): string
    {
        if (! is_string($value) || trim($value) === '') {
            return $fallback;
        }

        return trim($value);
    }

    /** @return list<Tool> */
    public function tools(): iterable
    {
        return [
            new FlagLeadSignal($this->simulation),
            new LoadSalesSkill($this->user, $this->simulation),
        ];
    }
}
