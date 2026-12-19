<?php

namespace App\Domain\Shared\Enums;

enum Track: string
{
    case Nursing = 'nursing';
    case Midwifery = 'midwifery';
    case EmergencyNursing = 'emergency_nursing';

    public function label(): string
    {
        return match ($this) {
            self::Nursing => 'Nursing',
            self::Midwifery => 'Midwifery',
            self::EmergencyNursing => 'Emergency Nursing',
        };
    }

    /**
     * Emergency Nursing only runs for Year 3/4 students — unlike Nursing
     * and Midwifery, which cover all four years. Subject's StoreRequest/
     * UpdateRequest enforce this at the point a Subject's track or year is
     * set; this is just the one source of truth for which years are valid
     * for a given track, so both requests stay in sync with each other.
     */
    public function allowedYears(): array
    {
        return match ($this) {
            self::EmergencyNursing => [3, 4],
            default => [1, 2, 3, 4],
        };
    }

    /**
     * Same restriction as allowedYears(), expressed as the "Level 100/200/
     * 300/400" strings students' own track/level fields use (see User
     * model) rather than Subject's 1-4 AcademicYear — the two fields use
     * different conventions for the same underlying year, so this isn't
     * just a re-export of allowedYears().
     */
    public function allowedLevels(): array
    {
        return array_map(fn (int $year) => (string) ($year * 100), $this->allowedYears());
    }
}
