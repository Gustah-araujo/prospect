<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Tools\MarkInterested;
use App\Ai\Tools\MarkRejected;
use App\Ai\Tools\RecordLeadNote;
use App\Ai\Tools\ScheduleFollowUp;
use App\Ai\Tools\ScheduleMessageToContact;
use App\Ai\Tools\SendWhatsappMessage;
use App\Models\WhatsappConversation;
use App\Services\WhatsappConversationService;
use App\Services\WhatsappSender;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Decisions;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\AgentInput;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Enums\Lab;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Promptable;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * E2E/test deterministic stand-in for {@see WhatsappConversationAgent},
 * used when `whatsapp.fake` is on (`AI_WHATSAPP_FAKE=true`, set in
 * phpunit.xml and the local `.env` so Cypress answers without an LLM).
 *
 * It is an SDK Agent with the same constructor and pipeline surface as the
 * real one, but `prompt()` never calls a provider: the opening turn sends the
 * fixed pt-BR opening through WhatsappSender and every other turn sends a
 * short canned reply. The reply text is the "summary" the conversation
 * service reads; the SDK conversation store is intentionally bypassed.
 */
class ScriptedWhatsappAgent implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    /**
     * Fixed pt-BR opening, grounded on the owner's service/niches/tone by the
     * real agent — this one only rehearses the flow.
     */
    public const OPENING_MESSAGE = 'Olá! Sou o assistente do Prospect, ajudo pequenos negócios a aparecer mais. Posso conversar com você por um minutinho?';

    public const REPLY_MESSAGE = 'Entendi! Vou conversar com o responsável pelo atendimento e já te retorno por aqui.';

    public function __construct(public WhatsappConversation $conversation) {}

    public function instructions(): Stringable|string
    {
        return 'Agente roteirizado de WhatsApp para E2E: envie a mensagem de abertura no primeiro turno e respostas curtas nos seguintes, sem chamar um LLM.';
    }

    /**
     * @return list<Tool>
     */
    public function tools(): iterable
    {
        return [
            new SendWhatsappMessage($this->conversation),
            new MarkInterested($this->conversation),
            new MarkRejected($this->conversation),
            new ScheduleFollowUp($this->conversation),
            new ScheduleMessageToContact($this->conversation),
            new RecordLeadNote($this->conversation),
        ];
    }

    /**
     * Deterministic replacement for the SDK prompt: sends the canned message
     * and returns a summary response (no provider call, no conversation
     * storage).
     *
     * @param  array<int, mixed>  $attachments
     * @param  Lab|array<array-key, mixed>|string|null  $provider
     */
    public function prompt(
        AgentInput|UserMessage|Decisions|string $prompt,
        array $attachments = [],
        Lab|array|string|null $provider = null,
        ?string $model = null,
        ?int $timeout = null,
    ): AgentResponse {
        $text = is_string($prompt) ? $prompt : '';

        if ($text === WhatsappConversationService::START_MESSAGE) {
            app(WhatsappSender::class)->queue($this->conversation, self::OPENING_MESSAGE);

            $summary = 'Mensagem de abertura enviada ao lead.';
        } else {
            $summary = $this->decide($text);
        }

        return new AgentResponse((string) Str::uuid7(), $summary, new TextUsage, new Meta);
    }

    /**
     * Deterministic E2E script: disinterest rejects, a referral schedules the
     * first message to the new contact, a "later" answer schedules a follow-up,
     * interest escalates through MarkInterested, and anything else gets the
     * canned reply. Disinterest is checked first so "sem interesse" never
     * reads as interest.
     */
    private function decide(string $text): string
    {
        $normalized = mb_strtolower($text);

        if (preg_match('/\b(?:não|nao|desistir|desisto|sem interesse|obrigad[oa])\b/u', $normalized) === 1) {
            (new MarkRejected($this->conversation))->handle(new Request([
                'reason' => 'O lead demonstrou desinteresse no serviço.',
            ]));

            return 'Lead reprovado e conversa encerrada.';
        }

        // Referral: the person does not decide and passes another contact.
        if (preg_match('/\b(?:chefe|responsav[ée]l|n[ãa]o decido|quem decide|gerente|dono)\b/u', $normalized) === 1
            && preg_match('/\b(?:contato|telefone|n[uu]mero|passar|falar com|aqui[ée]?)\b/u', $normalized) === 1
        ) {
            (new ScheduleMessageToContact($this->conversation))->handle(new Request([
                'name' => 'Contato indicado',
                'phone' => '5511999999999',
                'note' => 'Indicação recebida no WhatsApp.',
            ]));

            return 'Indicação registrada e mensagem agendada para o novo contato.';
        }

        // No decision now, but no refusal: schedule a follow-up.
        if (preg_match('/\b(?:depois|daqui|ocupa|agora n[ãa]o|falo depois|mais tarde)\b/u', $normalized) === 1) {
            (new ScheduleFollowUp($this->conversation))->handle(new Request([
                'days' => 7,
                'note' => 'Follow-up combinado no WhatsApp.',
            ]));

            return 'Follow-up agendado.';
        }

        if (preg_match('/\b(?:interesse|interessad[oa]|sim|quero)\b/u', $normalized) === 1) {
            (new MarkInterested($this->conversation))->handle(new Request([
                'reason' => 'O lead demonstrou interesse no serviço.',
            ]));

            return 'Lead marcado como interessado e conversa escalada.';
        }

        app(WhatsappSender::class)->queue($this->conversation, self::REPLY_MESSAGE);

        return 'Resposta enviada ao lead.';
    }
}
