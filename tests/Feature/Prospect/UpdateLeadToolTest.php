<?php

declare(strict_types=1);

namespace Tests\Feature\Prospect;

use App\Ai\Tools\UpdateLead;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class UpdateLeadToolTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_updates_only_the_provided_fields_by_contact_uuid(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->forUser($user)->create([
            'name' => 'Oficina Central',
            'email' => 'antigo@oficina.com',
            'phone' => '(47) 99999-0001',
            'company' => 'Oficina Central Ltda',
            'notes' => 'Notas antigas',
        ]);

        $result = (string) (new UpdateLead($user))->handle(new Request([
            'contact' => $contact->id,
            'phone' => '(47) 98888-0000',
            'notes' => "Site: https://oficinacentral.com.br\nAvaliação: 4.9 estrelas",
        ]));

        $this->assertStringContainsString('Oficina Central', $result);

        $contact->refresh();
        $this->assertSame('(47) 98888-0000', $contact->phone);
        $this->assertSame("Site: https://oficinacentral.com.br\nAvaliação: 4.9 estrelas", $contact->notes);
        // Untouched fields stay as they were.
        $this->assertSame('Oficina Central', $contact->name);
        $this->assertSame('antigo@oficina.com', $contact->email);
        $this->assertSame('Oficina Central Ltda', $contact->company);
        // Updating never creates a new lead/opportunity.
        $this->assertDatabaseCount('opportunities', 0);
    }

    public function test_it_finds_the_contact_by_email_phone_or_name(): void
    {
        $user = User::factory()->create();
        $byEmail = Contact::factory()->forUser($user)->create(['email' => 'contato@bella.com', 'phone' => '(47) 90000-0001', 'name' => 'Studio Bella']);
        $byPhone = Contact::factory()->forUser($user)->create(['email' => 'outro@bella.com', 'phone' => '(47) 90000-0002', 'name' => 'Oficina Alfa']);
        $byName = Contact::factory()->forUser($user)->create(['email' => 'mais@bella.com', 'phone' => '(47) 90000-0003', 'name' => 'Mecânica Beta']);

        $tool = new UpdateLead($user);

        $tool->handle(new Request(['contact' => 'CONTATO@BELLA.COM', 'notes' => 'via email']));
        $tool->handle(new Request(['contact' => '(47) 90000-0002', 'notes' => 'via telefone']));
        $tool->handle(new Request(['contact' => 'mecânica beta', 'notes' => 'via nome']));

        $this->assertSame('via email', $byEmail->refresh()->notes);
        $this->assertSame('via telefone', $byPhone->refresh()->notes);
        $this->assertSame('via nome', $byName->refresh()->notes);
    }

    public function test_it_requires_at_least_one_field_to_update(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->forUser($user)->create();

        $this->expectException(ValidationException::class);

        (new UpdateLead($user))->handle(new Request(['contact' => $contact->id]));
    }

    public function test_it_rejects_contacts_from_another_user_and_unknown_identifiers(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $contact = Contact::factory()->forUser($other)->create(['notes' => 'original']);

        $tool = new UpdateLead($owner);

        try {
            $tool->handle(new Request(['contact' => $contact->id, 'notes' => 'hackeado']));
            $this->fail('Expected ValidationException for foreign contact.');
        } catch (ValidationException) {
            $this->assertSame('original', $contact->refresh()->notes);
        }

        try {
            $tool->handle(new Request(['contact' => 'ninguem@exemplo.com', 'notes' => 'x']));
            $this->fail('Expected ValidationException for unknown contact.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Nenhum lead/contato encontrado', (string) $exception->getMessage());
        }
    }

    public function test_it_rejects_an_invalid_email_update(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->forUser($user)->create();

        $this->expectException(ValidationException::class);

        (new UpdateLead($user))->handle(new Request([
            'contact' => $contact->id,
            'email' => 'não-é-email',
        ]));
    }
}
