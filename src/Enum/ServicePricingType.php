<?php

namespace App\Enum;

enum ServicePricingType: string
{
    case PerPersonPerNight = 'per_person_per_night';
    case PerPerson = 'per_person';
    case PerAccommodationPerNight = 'per_accommodation_per_night';
    case PerAccommodation = 'per_accommodation';

    public function label(): string
    {
        return match ($this) {
            self::PerPersonPerNight => 'pro Person / Nacht',
            self::PerPerson => 'pro Person',
            self::PerAccommodationPerNight => 'pro Unterkunft / Nacht',
            self::PerAccommodation => 'pro Unterkunft',
        };
    }

    public function isPerNight(): bool
    {
        return $this === self::PerPersonPerNight || $this === self::PerAccommodationPerNight;
    }

    public function isPerPerson(): bool
    {
        return $this === self::PerPersonPerNight || $this === self::PerPerson;
    }
}
