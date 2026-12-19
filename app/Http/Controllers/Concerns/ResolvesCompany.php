<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Company;

trait ResolvesCompany
{
    protected function company(): Company
    {
        $companyId = auth()->user()?->company_id;

        abort_unless($companyId, 403, 'Your account is not assigned to a business.');

        return Company::findOrFail($companyId);
    }
}
