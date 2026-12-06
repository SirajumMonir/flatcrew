<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Meal extends Model
{
    use HasFactory;

    protected $attributes = [
        'morning_meal' => false,
        'noon_meal' => false,
        'night_meal' => false,
        'is_locked' => false,
    ];

    protected $fillable = [
        'flat_id',
        'user_id',
        'date',
        'morning_meal',
        'noon_meal',
        'night_meal',
        'is_locked',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'morning_meal' => 'boolean',
            'noon_meal' => 'boolean',
            'night_meal' => 'boolean',
            'is_locked' => 'boolean',
        ];
    }

    public function flat()
    {
        return $this->belongsTo(Flat::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}