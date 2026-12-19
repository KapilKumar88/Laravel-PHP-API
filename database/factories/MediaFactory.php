<?php

namespace Database\Factories;

use App\Models\Media;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $fileName = fake()->unique()->uuid().'.txt';

        return [
            'model_type' => Task::class,
            'model_id' => Task::factory(),
            'file_name' => $fileName,
            'original_file_name' => fake()->word().'.txt',
            'mime_type' => 'text/plain',
            'size' => 1,
            'extension' => 'txt',
            'path' => fn (array $attributes): string => "task-{$attributes['model_id']}/{$fileName}",
        ];
    }
}
