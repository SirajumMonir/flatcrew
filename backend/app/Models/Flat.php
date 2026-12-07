<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Flat extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'flat_code',
        'created_by',
        'billing_start_date',
        'billing_end_date',
    ];

    protected function casts(): array
    {
        return [
            'billing_start_date' => 'date:Y-m-d',
            'billing_end_date' => 'date:Y-m-d',
        ];
    }

    /**
     * Generate a unique human-friendly invite code (e.g., FC-8492KX).
     */
    public static function generateUniqueCode(): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

        do {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = 'FC-' . $suffix;
        } while (self::where('flat_code', $code)->exists());

        return $code;
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function settings()
    {
        return $this->hasOne(MessSetting::class);
    }

    public function meals()
    {
        return $this->hasMany(Meal::class);
    }

    public function mealRequests()
    {
        return $this->hasMany(MealRequest::class);
    }

    public function joinRequests()
    {
        return $this->hasMany(FlatJoinRequest::class);
    }

    public function deposits()
    {
        return $this->hasMany(Deposit::class);
    }

    public function expenses()
    {
        return $this->hasMany(BazarExpense::class);
    }

    public function bills()
    {
        return $this->hasMany(MonthlyBill::class);
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }
}

