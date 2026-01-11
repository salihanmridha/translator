<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AIModel extends Model
{
    protected $table = 'ai_models';
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'provider_id',
        'model_name',
        'display_name',
        'description',
        'model_type',
        'max_tokens',
        'cost_per_input_token',
        'cost_per_output_token',
        'is_active',
        'requires_special_access',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'max_tokens' => 'integer',
        'cost_per_input_token' => 'decimal:8',
        'cost_per_output_token' => 'decimal:8',
        'is_active' => 'boolean',
        'requires_special_access' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the provider that owns the model.
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(AIProvider::class);
    }

    /**
     * Get the user model access records for the model.
     */
    public function userModelAccess(): HasMany
    {
        return $this->hasMany(UserModelAccess::class);
    }
}
