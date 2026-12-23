<?php

namespace App\DataTransferObjects;

use App\Support\ContactValues;

class NormalisedBusiness
{
    public function __construct(
        public string $title,
        public string $source,
        public ?string $sourceId = null,
        public ?string $category = null,
        public ?string $address = null,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?string $phone = null,
        public ?string $website = null,
        public ?string $email = null,
        public ?float $reviewRating = null,
        public ?int $reviewCount = null,
        public ?array $rawData = null,
        public array $phoneNumbers = [],
        public array $emailAddresses = [],
    ) {}

    /**
     * Convert to an array suitable for creating a ProspectingResult.
     *
     * @return array<string, mixed>
     */
    public function toResultArray(): array
    {
        $phoneNumbers = ContactValues::merge($this->phone, $this->phoneNumbers);
        $emailAddresses = ContactValues::merge($this->email, $this->emailAddresses);

        return [
            'source' => $this->source,
            'source_id' => $this->sourceId,
            'title' => $this->title,
            'category' => $this->category,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'phone' => $phoneNumbers[0] ?? null,
            'phone_numbers' => $phoneNumbers ?: null,
            'website' => $this->website,
            'email' => $emailAddresses[0] ?? null,
            'email_addresses' => $emailAddresses ?: null,
            'review_rating' => $this->reviewRating,
            'review_count' => $this->reviewCount,
            'raw_data' => $this->rawData,
        ];
    }
}
