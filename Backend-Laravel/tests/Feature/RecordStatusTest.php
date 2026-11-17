<?php

namespace Tests\Feature;

use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Faculty never choose a status: their records are published, and a hold cannot be changed by them. */
class RecordStatusTest extends TestCase
{
    use RefreshDatabase;

    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();
        foreach (['tymon.jwt', 'tymon.jwt.auth', 'tymon.jwt.parser'] as $id) {
            $this->app->forgetInstance($id);
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function login(array $attributes = []): array
    {
        $user = User::factory()->create($attributes);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk()->json('data.access_token');

        return [$user, ['Authorization' => "Bearer $token"]];
    }

    private function body(array $attributes, ?int $authorId = null): array
    {
        $data = ['attributes' => ['title' => 'Flood early warning', 'abstract' => 'Sensors warn barangays.'] + $attributes];

        if ($authorId) {
            $data['relationships'] = ['user' => ['data' => ['id' => $authorId]]];
        }

        return ['data' => $data];
    }

    public function test_faculty_records_are_published_whatever_status_is_sent(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);
        [$faculty, $fac] = $this->login(['role' => 'faculty']);

        $without = $this->postJson('/api/v1/records', $this->body([], $faculty->id), $fac)->assertCreated();
        $this->assertSame('A', $without->json('data.attributes.status'));

        $with = $this->postJson('/api/v1/records', $this->body(['status' => 'X'], $faculty->id), $fac)->assertCreated();
        $this->assertSame('A', $with->json('data.attributes.status'));
        $this->assertSame('A', Record::find($with->json('data.id'))->status);

        // It shows up in search right away.
        $this->getJson('/api/v1/records/search?q=flood', $fac)->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_faculty_cannot_change_status_with_patch_or_put(): void
    {
        [$faculty, $fac] = $this->login(['role' => 'faculty']);
        $record = Record::factory()->create(['user_id' => $faculty->id, 'status' => 'A']);

        $this->patchJson("/api/v1/records/{$record->id}", $this->body(['status' => 'X']), $fac)->assertOk();
        $this->assertSame('A', $record->fresh()->status);

        $this->patchJson("/api/v1/users/{$faculty->id}/records/{$record->id}", $this->body(['status' => 'C']), $fac)->assertOk();
        $this->assertSame('A', $record->fresh()->status);

        $this->putJson("/api/v1/records/{$record->id}", $this->body(['status' => 'X'], $faculty->id), $fac)->assertStatus(403);
        $this->assertSame('A', $record->fresh()->status);
    }

    public function test_librarian_and_manager_keep_their_status_control(): void
    {
        [$faculty] = $this->login(['role' => 'faculty']);
        [, $lib] = $this->login(['role' => 'librarian']);
        [, $manager] = $this->login(['is_manager' => true]);
        $record = Record::factory()->create(['user_id' => $faculty->id, 'status' => 'A']);

        $this->patchJson("/api/v1/records/{$record->id}", $this->body(['status' => 'C']), $lib)->assertOk();
        $this->assertSame('C', $record->fresh()->status);

        $this->patchJson("/api/v1/records/{$record->id}", $this->body(['status' => 'X']), $manager)->assertOk();
        $this->assertSame('X', $record->fresh()->status);

        $made = $this->postJson('/api/v1/records', $this->body(['status' => 'C'], $faculty->id), $lib)->assertCreated();
        $this->assertSame('C', $made->json('data.attributes.status'));
    }

    public function test_hold_request_approve_and_release_and_faculty_cannot_change_a_hold(): void
    {
        [$faculty, $fac] = $this->login(['role' => 'faculty']);
        [, $lib] = $this->login(['role' => 'librarian']);
        $record = Record::factory()->create(['user_id' => $faculty->id, 'status' => 'A']);
        $hold = $this->postJson("/api/v1/records/{$record->id}/holds", ['reason' => 'Journal submission', 'endsOn' => now()->addMonth()->toDateString()], $fac)
            ->assertCreated()->json('data.id');

        $this->patchJson("/api/v1/holds/{$hold}", ['status' => 'approved'], $lib)->assertOk();
        $this->assertSame('H', $record->fresh()->status);

        // Faculty cannot lift or change the hold, neither through the record nor through the hold.
        $this->patchJson("/api/v1/records/{$record->id}", $this->body(['status' => 'A']), $fac)->assertOk();
        $this->assertSame('H', $record->fresh()->status);
        $this->patchJson("/api/v1/holds/{$hold}", ['status' => 'released'], $fac)->assertStatus(403);
        $this->assertSame('H', $record->fresh()->status);

        $this->patchJson("/api/v1/holds/{$hold}", ['status' => 'released'], $lib)->assertOk();
        $this->assertSame('A', $record->fresh()->status);
    }
}
