<?php

namespace App\Http\Requests\Api\V1;

use App\Models\City;
use App\Services\VideoDurationChecker;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\UploadedFile;

class RegisterDoctorRequest extends ApiFormRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $merge = [];

        // Pakistani phone: spaces, dashes aur brackets hata kar saaf number rakho.
        if (is_string($this->input('phone'))) {
            $merge['phone'] = preg_replace('/[\s\-()]+/', '', trim($this->input('phone')));
        }

        // Multipart form mein availability JSON string ban kar aati hai.
        if (is_string($this->input('availability'))) {
            $decoded = json_decode($this->input('availability'), true);
            $merge['availability'] = is_array($decoded) ? $decoded : $this->input('availability');
        }

        // Multipart mein boolean "1"/"0"/"true"/"false" aata hai.
        foreach (['consultation_in_clinic', 'consultation_online'] as $field) {
            if ($this->has($field)) {
                $merge[$field] = filter_var($this->input($field), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                    ?? $this->input($field);
            }
        }

        // Khali optional fields null kar do taake validation saaf rahe.
        foreach (['name_ur', 'pmdc_number', 'clinic_name', 'fee', 'about_ur', 'payment_method'] as $field) {
            if ($this->input($field) === '') {
                $merge[$field] = null;
            }
        }

        if ($merge) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        $image = ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'name_ur' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            // Pakistani mobile: 03xxxxxxxxx ya +923xxxxxxxxx
            'phone' => ['required', 'string', 'regex:/^(\+92|0)3\d{9}$/'],
            'password' => $this->passwordRules(),
            'password_confirmation' => ['required', 'string'],
            'preferred_locale' => ['nullable', 'in:en,ur'],
            'specialization_id' => ['required', 'integer', 'exists:specializations,id'],
            'qualifications' => ['required', 'string', 'max:255'],
            'pmdc_number' => ['nullable', 'string', 'max:50'],
            'experience_years' => ['required', 'integer', 'min:0', 'max:70'],
            'clinic_name' => ['nullable', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:1000'],
            'city_id' => ['required', 'integer', 'exists:cities,id'],
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'fee' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'about' => ['required', 'string', 'max:1000'],
            'about_ur' => ['nullable', 'string', 'max:1000'],
            'consultation_in_clinic' => ['nullable', 'boolean'],
            'consultation_online' => ['nullable', 'boolean'],

            'availability' => ['nullable', 'array', 'max:100'],
            'availability.*.day_of_week' => ['required', 'integer', 'min:0', 'max:6'],
            'availability.*.start_time' => ['required', 'date_format:H:i'],
            'availability.*.end_time' => ['required', 'date_format:H:i'],
            'availability.*.is_active' => ['nullable', 'boolean'],

            'profile_picture' => [...$image, 'max:2048'],
            'clinic_image' => [...$image, 'max:5120'],
            'clinic_video' => ['nullable', 'file', 'mimetypes:video/mp4', 'max:10240'],
            'payment_method' => ['nullable', 'in:easypaisa,jazzcash', 'required_with:payment_screenshot'],
            'payment_screenshot' => [...$image, 'max:5120'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // City usi province ka hona chahiye.
            if (! $validator->errors()->hasAny(['city_id', 'province_id'])) {
                $city = City::find($this->integer('city_id'));
                if ($city && $city->province_id !== $this->integer('province_id')) {
                    $validator->errors()->add('city_id', 'The selected city does not belong to the selected province.');
                }
            }

            // Kam az kam ek consultation option lazmi hai. Dono fields
            // bilkul na bheje jayein to purana default in-clinic rehta hai.
            if ($this->hasAny(['consultation_in_clinic', 'consultation_online'])
                && ! $this->boolean('consultation_in_clinic')
                && ! $this->boolean('consultation_online')) {
                $validator->errors()->add('consultation_in_clinic', 'Select at least one consultation option.');
            }

            $this->validateAvailability($validator);
            $this->validateVideoDuration($validator);
        });
    }

    private function validateAvailability(Validator $validator): void
    {
        $slots = $this->input('availability');
        if (! is_array($slots)) {
            return;
        }

        $byDay = [];
        foreach ($slots as $index => $slot) {
            if (! is_array($slot) || ! isset($slot['day_of_week'], $slot['start_time'], $slot['end_time'])) {
                continue;
            }
            if ($validator->errors()->hasAny([
                "availability.{$index}.day_of_week",
                "availability.{$index}.start_time",
                "availability.{$index}.end_time",
            ])) {
                continue;
            }
            if ($slot['end_time'] <= $slot['start_time']) {
                $validator->errors()->add(
                    "availability.{$index}.end_time",
                    'End time must be after start time.'
                );
                continue;
            }
            $byDay[(int) $slot['day_of_week']][] = [$slot['start_time'], $slot['end_time'], $index];
        }

        foreach ($byDay as $daySlots) {
            usort($daySlots, fn ($a, $b) => $a[0] <=> $b[0]);
            for ($i = 1; $i < count($daySlots); $i++) {
                if ($daySlots[$i][0] < $daySlots[$i - 1][1]) {
                    $validator->errors()->add(
                        "availability.{$daySlots[$i][2]}.start_time",
                        'Availability slots on the same day must not overlap.'
                    );
                }
            }
        }
    }

    private function validateVideoDuration(Validator $validator): void
    {
        $video = $this->file('clinic_video');
        if (! $video instanceof UploadedFile || $validator->errors()->has('clinic_video')) {
            return;
        }

        $duration = app(VideoDurationChecker::class)->durationSeconds($video);
        $max = (float) config('media.clinic_video_max_seconds', 15);

        if ($duration === null) {
            $validator->errors()->add('clinic_video', 'The clinic video could not be read. Please upload a valid MP4 video.');
        } elseif ($duration > $max + 0.1) {
            $validator->errors()->add('clinic_video', 'The clinic video must not be longer than 15 seconds.');
        }
    }
}
