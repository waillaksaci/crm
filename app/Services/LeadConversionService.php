<?php

namespace App\Services;

use App\Enums\CustomerStatus;
use App\Enums\DealStage;
use App\Enums\LeadStatus;
use App\Models\Customer;
use App\Models\Lead;
use DomainException;
use Illuminate\Support\Facades\DB;

class LeadConversionService
{
    /**
     * Convert a lead into a customer (with a primary contact and, optionally,
     * an initial deal), and mark the lead as converted.
     */
    public function convert(Lead $lead, ?array $dealData = null): Customer
    {
        // Three attempts: deleting or removing the lead's owner can deadlock this.
        return DB::transaction(function () use ($lead, $dealData) {
            $lead = Lead::query()->lockForUpdate()->findOrFail($lead->id);

            if ($lead->status === LeadStatus::Converted) {
                throw new DomainException('This lead has already been converted.');
            }

            $customer = $lead->user->customers()->create([
                'company_name' => $lead->company ?: $lead->name,
                'email' => $lead->email,
                'phone' => $lead->phone,
                'status' => CustomerStatus::Active,
            ]);

            [$firstName, $lastName] = $this->splitName($lead->name);

            $customer->contacts()->create([
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $lead->email,
                'phone' => $lead->phone,
                'is_primary' => true,
            ]);

            if (! empty($dealData['title'])) {
                $lead->user->deals()->create([
                    'customer_id' => $customer->id,
                    'title' => $dealData['title'],
                    'value' => $dealData['value'] ?? 0,
                    'stage' => DealStage::Prospecting,
                ]);
            }

            $lead->status = LeadStatus::Converted;
            $lead->converted_at = now();
            $lead->customer_id = $customer->id;
            $lead->save();

            return $customer;
        }, attempts: 3);
    }

    /**
     * Split a full name into first and last name parts.
     *
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        [$first, $last] = array_pad(explode(' ', trim($name), 2), 2, '');

        return [$first, $last];
    }
}
