<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TaskTest extends TestCase
{
    use RefreshDatabase;

    private $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');
        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user);
    }

    private function task(array $attributes = []): Task
    {
        return Task::factory()->create($attributes + ['user_id' => $this->user->id, 'status' => 'OPEN']);
    }

    public function test_empty_list_is_successful()
    {
        $this->getJson('/api/v1/task')->assertStatus(200)->assertExactJson([
            'success' => true,
            'message' => 'Tasks retrived successfully',
            'data' => [],
            'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 15, 'total' => 0],
        ]);
    }

    public function test_list_is_paginated()
    {
        for ($i = 0; $i < 16; $i++) {
            $this->task();
        }

        $this->getJson('/api/v1/task')->assertStatus(200)->assertJsonCount(15, 'data')
            ->assertJsonPath('meta', ['current_page' => 1, 'last_page' => 2, 'per_page' => 15, 'total' => 16]);
        $this->getJson('/api/v1/task?page=2')->assertStatus(200)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', Task::max('id'));
    }

    public function test_list_loads_attachments_in_one_query()
    {
        $this->task();
        $this->task();
        DB::enableQueryLog();

        $this->getJson('/api/v1/task')->assertStatus(200);

        $mediaQueries = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '`media`'));
        $this->assertCount(1, $mediaQueries);
    }

    public function test_list_only_shows_own_tasks()
    {
        $task = $this->task();
        $this->task(['user_id' => User::factory()->create()->id]);

        $response = $this->getJson('/api/v1/task')->assertStatus(200);

        $this->assertSame([$task->id], array_column($response->json('data'), 'id'));
        $this->assertEqualsCanonicalizing(
            ['id', 'user_id', 'title', 'description', 'status', 'created_at', 'updated_at', 'file_url'],
            array_keys($response->json('data.0'))
        );
    }

    public function test_create_defaults_to_open()
    {
        $this->postJson('/api/v1/task', ['title' => 'first', 'description' => 'demo'])
            ->assertStatus(201)
            ->assertJson(['message' => 'Task created successfully', 'data' => ['status' => 'OPEN', 'user_id' => $this->user->id]]);
    }

    public function test_lowercase_status_is_stored_uppercase()
    {
        $id = $this->postJson('/api/v1/task', ['title' => 'first', 'description' => 'demo', 'status' => 'in_progress'])
            ->assertStatus(201)->json('data.id');

        $this->assertSame('IN_PROGRESS', Task::find($id)->status);
    }

    public function test_create_validation()
    {
        $this->postJson('/api/v1/task', ['title' => 'has space', 'status' => 'OPEN'])
            ->assertStatus(422)->assertJsonValidationErrors(['title', 'description', 'status']);
    }

    public function test_create_with_files()
    {
        $this->freezeTime();

        $response = $this->post('/api/v1/task', [
            'title' => 'first', 'description' => 'demo',
            'files' => [UploadedFile::fake()->create('notes.txt', 1, 'text/plain')],
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $media = Media::sole();
        Storage::disk('local')->assertExists($media->path);
        $this->assertStringStartsWith('task-'.$response->json('data.id').'/', $media->path);
        $this->assertSame('notes.txt', $media->original_file_name);
        $url = $response->json('data.file_url.0');
        $this->assertStringContainsString($media->path.'?expiration='.now()->addMinutes(30)->timestamp, $url);
    }

    public function test_file_over_2_mb_is_rejected()
    {
        $this->post('/api/v1/task', [
            'title' => 'first', 'description' => 'demo',
            'files' => [UploadedFile::fake()->create('big.txt', 2049, 'text/plain')],
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['files.0']);

        $this->assertSame(0, Task::count());
    }

    public function test_migration_moves_existing_attachments_to_the_private_disk()
    {
        Storage::disk('public')->put('task-1/a.txt', 'a');
        Storage::disk('public')->put('avatar.txt', 'keep');
        $migration = require database_path('migrations/2026_12_19_112814_move_task_attachments_to_private_disk.php');

        $migration->up();

        $this->assertSame('a', Storage::disk('local')->get('task-1/a.txt'));
        Storage::disk('public')->assertMissing('task-1/a.txt');
        Storage::disk('public')->assertExists('avatar.txt');
    }

    public function test_null_file_entry_is_rejected_before_the_task_is_saved()
    {
        $this->postJson('/api/v1/task', ['title' => 'first', 'description' => 'demo', 'files' => [null]])
            ->assertStatus(422)->assertJsonValidationErrors(['files.0']);

        $this->assertSame(0, Task::count());
    }

    public function test_disallowed_file_type_is_rejected()
    {
        $this->post('/api/v1/task', [
            'title' => 'first', 'description' => 'demo',
            'files' => [UploadedFile::fake()->create('script.php', 1, 'application/x-php')],
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors(['files.0']);
    }

    public function test_more_than_5_files_are_rejected()
    {
        $files = array_map(
            fn (int $number) => UploadedFile::fake()->create("{$number}.txt", 1, 'text/plain'),
            range(1, 6),
        );

        $this->post('/api/v1/task', ['title' => 'first', 'description' => 'demo', 'files' => $files], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors(['files']);
    }

    public function test_show()
    {
        $task = $this->task();

        $this->getJson("/api/v1/task/{$task->id}")->assertStatus(200)->assertJson(['data' => ['id' => $task->id]]);
    }

    public function test_other_users_task_is_hidden()
    {
        $task = $this->task(['user_id' => User::factory()->create()->id]);

        $this->getJson("/api/v1/task/{$task->id}")->assertStatus(404);
        $this->putJson("/api/v1/task/{$task->id}", ['status' => 'close'])->assertStatus(404);
        $this->deleteJson("/api/v1/task/{$task->id}")->assertStatus(404);
        $this->assertSame('OPEN', $task->fresh()->status);
    }

    public function test_update()
    {
        $task = $this->task();

        $this->putJson("/api/v1/task/{$task->id}", ['title' => 'changed', 'status' => 'close'])
            ->assertStatus(200)->assertExactJson(['success' => true, 'message' => 'Task details updated successfully']);

        $this->assertSame('changed', $task->fresh()->title);
        $this->assertSame('CLOSE', $task->fresh()->status);
    }

    public function test_update_rejects_null_title_and_description()
    {
        $task = $this->task();

        $this->putJson("/api/v1/task/{$task->id}", ['title' => null, 'description' => null, 'status' => 'open'])
            ->assertStatus(422)->assertJsonValidationErrors(['title', 'description']);
    }

    public function test_update_requires_status()
    {
        $task = $this->task();

        $this->patchJson("/api/v1/task/{$task->id}", ['title' => 'changed'])
            ->assertStatus(422)->assertJsonValidationErrors(['status']);
    }

    public function test_delete_removes_media_rows_and_files()
    {
        $task = $this->task();
        $media = Media::factory()->for($task, 'model')->create();
        Storage::disk('local')->put($media->path, 'a');

        $this->deleteJson("/api/v1/task/{$task->id}")
            ->assertStatus(200)->assertExactJson(['success' => true, 'message' => 'Task deleted successfully']);

        $this->assertNull(Task::find($task->id));
        $this->assertSame(0, Media::count());
        Storage::disk('local')->assertMissing($media->path);
    }
}
