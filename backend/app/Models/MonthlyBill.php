<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MonthlyBill extends Model
{
    use HasFactory;

    protected $fillable = [
        'flat_id',
        'month_year',
        'start_date',
        'end_date',
        'electricity_bill',
        'gas_bill',
        'wifi_bill',
        'maid_bill',
        'other_fixed',
        'other_note',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'electricity_bill' => 'decimal:2',
            'gas_bill' => 'decimal:2',
            'wifi_bill' => 'decimal:2',
            'maid_bill' => 'decimal:2',
            'other_fixed' => 'decimal:2',
        ];
    }

    public function flat()
    {
        return $this->belongsTo(Flat::class);
    }
}