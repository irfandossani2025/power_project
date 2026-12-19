<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesLead extends Model
{
    protected $fillable = ['company_id', 'customer_id', 'company_name', 'enquiry', 'contact_name', 'phone', 'email', 'follow_up_date'];

    protected function casts(): array
    {
        return ['follow_up_date' => 'date'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
