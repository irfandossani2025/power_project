<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\SalesLead;

class SalesPipeline
{
    public function stages(int $companyId): array
    {
        $groups = ['leads' => [], 'draft' => [], 'sent' => [], 'delivery' => [], 'invoice' => []];
        $quotes = Quotation::where('company_id', $companyId)->get();
        $delivered = DeliveryNote::where('company_id', $companyId)->pluck('quotation_id')->flip();
        $invoiced = Invoice::where('company_id', $companyId)->whereNotNull('quotation_id')->pluck('quotation_id')->flip();
        $stage = function ($quote) use ($delivered, $invoiced) {
            if (isset($invoiced[$quote->id]) || $quote->status === 'converted') {
                return 'closed';
            }

            return match ($quote->status) {
                'draft' => 'draft', 'sent' => 'sent', 'accepted' => isset($delivered[$quote->id]) ? 'invoice' : 'delivery', default => null
            };
        };
        $rank = ['draft' => 1, 'sent' => 2, 'delivery' => 3, 'invoice' => 4, 'closed' => 5];
        foreach (SalesLead::where('company_id', $companyId)->get() as $lead) {
            $linked = $quotes->where('sales_lead_id', $lead->id);
            $best = null;
            foreach ($linked as $quote) {
                $current = $stage($quote);
                if ($current && (! $best || $rank[$current] > $rank[$best['stage']])) {
                    $best = ['stage' => $current, 'id' => $quote->id];
                }
            }
            if (! $best) {
                $groups['leads'][] = $lead->id;
            } elseif ($best['stage'] !== 'closed') {
                $groups[$best['stage']][] = $best['id'];
            }
        }
        foreach ($quotes->whereNull('sales_lead_id') as $quote) {
            $current = $stage($quote);
            if ($current && $current !== 'closed') {
                $groups[$current][] = $quote->id;
            }
        }

        return $groups;
    }
}
