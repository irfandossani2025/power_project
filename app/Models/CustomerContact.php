<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerContact extends Model
{
    protected $fillable = ['company_id', 'customer_id', 'name', 'email', 'phone'];
}
