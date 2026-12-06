<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'flat_id',
        'name',
        'email',
        'password',
        'role',
        'room_no',
        'seat_rent',
        'phone',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'seat_rent' => 'decimal:2',
        ];
    }

    public function flat()
    {
        return $this->belongsTo(Flat::class);
    }

    public function joinRequests()
    {
        return $this->hasMany(FlatJoinRequest::class);
    }
}