<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\LeadCycleStatus;
use App\Enums\WhatsappConversationStatus;
use App\Enums\WhatsappNumberStatus;
use App\Jobs\StartWhatsappContactJob;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappNumber;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starts the WhatsApp contact for a qualified funnel lead: validates the
 * cycle/phone/number/conversation preconditions (pt-BR messages), creates the
 * conversation as `queued` and dispatches the background job that runs the
 * opening agent turn.
 *
 * The dispatch happens AFTER the transaction commits: with
 * `QUEUE_CONNECTION=sync` (phpunit) a dispatch inside the transaction would
 * run the job before the conversation row exists.
 */
class WhatsappContactService
{
    public function start(Opportunity $opportunity): WhatsappConversation
    {
        $this->validate($opportunity);

        /** @var string $destination */
        $destination = $this->destination($opportunity);

        /** @var User $user */
        $user = $opportunity->user;

        /** @var WhatsappNumber $number */
        $number = $this->connectedNumber($user);

        $conversation = DB::transaction(fn (): WhatsappConversation => WhatsappConversation::query()->create([
            'user_id' => $opportunity->user_id,
            'opportunity_id' => $opportunity->id,
            'contact_id' => $opportunity->contact_id,
            'whatsapp_number_id' => $number->id,
            'status' => WhatsappConversationStatus::Queued,
            'target_jid' => $destination,
        ]));

        StartWhatsappContactJob::dispatch($conversation);

        return $conversation;
    }

    /**
     * The user's first connected WhatsApp number, or null when there is none.
     */
    public function connectedNumber(User $user): ?WhatsappNumber
    {
        return $user->whatsappNumbers()
            ->where('status', WhatsappNumberStatus::Connected->value)
            ->first();
    }

    /**
     * The destination for this contact: the configured override when present,
     * otherwise the contact's phone, normalized to plain digits.
     */
    private function destination(Opportunity $opportunity): ?string
    {
        $override = config('whatsapp.phone_override');
        $raw = is_string($override) && $override !== '' ? $override : $opportunity->contact?->phone;

        return PhoneNumber::normalize($raw);
    }

    /**
     * The preconditions for contacting a lead, in the order the user should
     * hear about them. The first failure is the one reported.
     */
    private function validate(Opportunity $opportunity): void
    {
        if ($opportunity->lead_status !== LeadCycleStatus::Qualified) {
            throw ValidationException::withMessages([
                'lead_status' => 'Somente leads qualificados podem ser contactados.',
            ]);
        }

        if ($opportunity->stage->isTerminal()) {
            throw ValidationException::withMessages([
                'stage' => 'Leads com oportunidade fechada não podem ser contactados.',
            ]);
        }

        $destination = $this->destination($opportunity);

        if ($destination === null) {
            throw ValidationException::withMessages([
                'phone' => 'O contato não tem telefone para WhatsApp.',
            ]);
        }

        /** @var User $user */
        $user = $opportunity->user;

        if ($this->connectedNumber($user) === null) {
            throw ValidationException::withMessages([
                'whatsapp_number' => 'Conecte um número no WhatsApp nas Configurações.',
            ]);
        }

        $conversation = WhatsappConversation::query()
            ->where('opportunity_id', $opportunity->id)
            ->where('contact_id', $opportunity->contact_id)
            ->first();

        if ($conversation !== null) {
            // One conversation per lead contact, ever: a decided/failed
            // conversation is never re-opened. Other contacts the agent added
            // (referrals) have their own conversations.
            throw ValidationException::withMessages([
                'opportunity' => $conversation->status->isActive()
                    ? 'Este lead já está em conversa.'
                    : 'Este lead já foi contactado.',
            ]);
        }
    }
}
