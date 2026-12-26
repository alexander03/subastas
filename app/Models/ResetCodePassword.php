<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ResetCodePassword extends Model
{
    use HasFactory;

    protected $fillable = [
        'email',
        'code',
        'created_at',
    ];

    /**
     * El código vale una hora; si venció se borra.
     *
     * @return bool
     */
    public function isExpire()
    {
        if ($this->created_at->lt(now()->subHour())) {
            // La tabla no tiene id: se borra por email
            static::where('email', $this->email)->delete();
            return true;
        }

        return false;
    }
}
