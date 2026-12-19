<x-app-layout>
<div class="page-heading"><div><p>SALES LEAD</p><h1>{{ $lead->company_name }}</h1><span>Follow-up: {{ $lead->follow_up_date?->format('d M Y') ?: 'Not scheduled' }}</span></div><div><a class="secondary button-link" href="{{ route('leads.index') }}">All leads</a> <a class="primary button-link" href="{{ route('leads.quotation.prepare', $lead) }}">Create quotation</a></div></div>
<section class="panel"><div class="form-section"><h2>Enquiry</h2><p>{{ $lead->enquiry }}</p><h2>Contact</h2><p>{{ $lead->contact_name ?: 'Not provided' }} · {{ $lead->phone ?: 'No phone' }} · {{ $lead->email ?: 'No email' }}</p><p>Linked customer: {{ $lead->customer?->name ?: 'Not linked yet' }}</p></div></section>
</x-app-layout>
