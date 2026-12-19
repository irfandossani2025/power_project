<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryNote extends Model
{
    protected $fillable = ['company_id', 'quotation_id', 'number', 'delivery_date', 'address', 'recipient', 'items'];

    protected function casts(): array
    {
        return ['delivery_date' => 'date', 'items' => 'array'];
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }
}
