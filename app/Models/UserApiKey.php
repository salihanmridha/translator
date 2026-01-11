<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserApiKey extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'provider_id',
        'key_name',
        'encrypted_api_key',
        'key_identifier',
        'is_valid',
        'last_validated_at',
        'validation_error',
        'is_active',
        'usage_count',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_valid' => 'boolean',
        'is_active' => 'boolean',
        'last_validated_at' => 'datetime',
        'usage_count' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the user that owns the API key.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the provider for the API key.
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(AIProvider::class);
    }

    /**
     * Get the model access records for the API key.
     */
    public function modelAccess(): HasMany
    {
        return $this->hasMany(UserModelAccess::class);
    }
}
