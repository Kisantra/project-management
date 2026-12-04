<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkingPaperRequestLetter extends Model
{
    protected $table = 'wp_request_letters';

    protected $fillable = ['kind', 'letter_number', 'letter_date', 'external_url'];

    protected $casts = ['letter_date' => 'date'];
}
