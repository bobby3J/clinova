<?php

namespace App\Domain\StudyLibrary\Http\Requests;

use App\Domain\Shared\Enums\AcademicYear;
use App\Domain\Shared\Enums\Semester;
use App\Domain\Shared\Enums\Track;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->canManageStudyContent();
    }

    /**
     * Every field `sometimes`, same reasoning as
     * UpdateStudyMaterialRequest — a rename shouldn't have to resend the
     * track too. The slug intentionally does NOT regenerate on rename
     * (see Subject::booted() — it only fires on creating), so renaming a
     * subject never changes its slug.
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'track' => [
                'sometimes',
                Rule::enum(Track::class),
                function ($attribute, $value, $fail) {
                    $track = Track::tryFrom((string) $value);
                    $year = (int) $this->input('year', $this->route('subject')?->year?->value);

                    if ($track && ! in_array($year, $track->allowedYears(), true)) {
                        $fail("{$track->label()} only supports ".implode('/', $track->allowedYears())." year subjects.");
                    }
                },
            ],
            'year' => [
                'sometimes',
                Rule::enum(AcademicYear::class),
                function ($attribute, $value, $fail) {
                    $trackValue = $this->input('track', $this->route('subject')?->track?->value);
                    $track = Track::tryFrom((string) $trackValue);

                    if ($track && ! in_array((int) $value, $track->allowedYears(), true)) {
                        $fail("{$track->label()} only supports ".implode('/', $track->allowedYears())." year subjects.");
                    }
                },
            ],
            'semester' => ['sometimes', Rule::enum(Semester::class)],
        ];
    }
}
