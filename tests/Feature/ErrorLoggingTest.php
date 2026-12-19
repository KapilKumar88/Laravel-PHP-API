<?php

namespace Tests\Feature;

use App\Models\ErrorLog;
use App\Models\User;
use App\Repositories\Task\TaskRepositoryInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class ErrorLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_error_goes_to_the_error_log_file_when_the_database_write_fails()
    {
        $logFile = storage_path('framework/testing/error_log.log');
        File::delete($logFile);
        config(['logging.channels.customerrorlog.path' => $logFile]);
        Sanctum::actingAs(User::factory()->create());
        $this->mock(TaskRepositoryInterface::class)
            ->shouldReceive('get')->andThrow(new RuntimeException('task lookup failed'));
        ErrorLog::creating(fn () => throw new RuntimeException('error_logs unavailable'));

        $this->getJson('/api/v1/task')
            ->assertStatus(500)
            ->assertExactJson(['success' => false, 'message' => 'Internal server error.']);

        $this->assertFileExists($logFile);
        $this->assertStringContainsString('task lookup failed', File::get($logFile));
    }
}
