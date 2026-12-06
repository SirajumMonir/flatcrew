<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MessSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'flat_id',
        'flat_name',
        'mess_mode',
        'cooking_type',
        'has_breakfast',
        'breakfast_weight',
        'min_monthly_meals',
        'meal_cutoff_time',
    ];

    protected function casts(): array
    {
        return [
            'has_breakfast' => 'boolean',
            'breakfast_weight' => 'decimal:2',
        ];
    }

    public function flat()
    {
        return $this->belongsTo(Flat::class);
    }
}