<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    use HasFactory;
    
    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = [];

    /**
     * get the parent media model
     */
    public function model(){
        return $this->morphTo();
    }

    protected static function booted(): void
    {
        static::deleted(function (Media $media): void {
            Storage::disk(UPLOAD_DISK)->delete($media->path);
        });
    }
}
