<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Meal extends Model
{
    use HasFactory;

    protected $fillable = [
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
            'morning_meal' => 'boolean',
            'noon_meal' => 'boolean',
            'night_meal' => 'boolean',
            'is_locked' => 'boolean',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}