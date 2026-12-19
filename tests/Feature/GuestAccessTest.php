<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestAccessTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function protectedRoutes(): array
    {
        return [
            'list tasks' => ['GET', '/api/v1/task'],
            'create task' => ['POST', '/api/v1/task'],
            'show task' => ['GET', '/api/v1/task/1'],
            'update task' => ['PUT', '/api/v1/task/1'],
            'delete task' => ['DELETE', '/api/v1/task/1'],
            'profile' => ['GET', '/api/v1/user'],
            'logout' => ['GET', '/api/v1/logout'],
        ];
    }

    #[DataProvider('protectedRoutes')]
    public function test_guest_is_rejected(string $method, string $uri)
    {
        $this->json($method, $uri)->assertStatus(401);
    }
}
