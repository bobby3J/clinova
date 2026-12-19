<?php

namespace App\Domain\Admin\Http\Requests;

use App\Domain\Shared\Enums\Track;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserTrackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasRole('admin');
    }

    /**
     * Both nullable — a student can be left/reset to "no track assigned"
     * (the same state every account starts in today). level only gets
     * cross-checked against the track's allowed levels when a track is
     * actually present, same reasoning as StoreSubjectRequest/
     * UpdateSubjectRequest's year check: Emergency Nursing only supports
     * Level 300/400 students, unlike Nursing/Midwifery which allow 100-400.
     */
    public function rules(): array
    {
        return [
            'track' => ['nullable', Rule::enum(Track::class)],
            'level' => [
                'nullable',
                'string',
                'max:100',
                function ($attribute, $value, $fail) {
                    if ($value === null) {
                        return;
                    }

                    $track = Track::tryFrom((string) $this->input('track'));

                    if ($track && ! in_array($value, $track->allowedLevels(), true)) {
                        $fail("{$track->label()} only supports Level ".implode('/', $track->allowedLevels())." students.");
                    }
                },
            ],
        ];
    }
}
