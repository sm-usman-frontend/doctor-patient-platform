<?php

namespace App\Services;

use App\Mail\DoctorRegistrationSubmittedMail;
use App\Models\AdminNotification;
use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\RegistrationPayment;
use App\Models\Setting;
use App\Models\Specialization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DoctorRegistrationService
{
    public function __construct(private ImageSanitizer $images, private CatalogResolver $catalog) {}

    /**
     * Doctor register karo. Files pehle store hoti hain, phir DB transaction
     * chalta hai. Beech mein koi error aye to upload hui files saaf kar di
     * jati hain taake orphan files aur aadha record na bache.
     *
     * @param  array<string, mixed>  $data  validated data
     * @param  array<string, UploadedFile|null>  $files
     */
    public function register(array $data, array $files): User
    {
        $stored = []; // [disk, path] safai ke liye

        try {
            $paths = [
                'profile_image' => $this->storePublicImage($files['profile_picture'] ?? null, 'doctors/profile', $stored),
                'clinic_image' => $this->storePublicImage($files['clinic_image'] ?? null, 'doctors/clinic', $stored),
                'clinic_video' => $this->storePublic($files['clinic_video'] ?? null, 'doctors/clinic-video', $stored),
            ];
            // Payment screenshot private disk par, is ka public URL kabhi nahi banta.
            $screenshotPath = $this->storePrivate($files['payment_screenshot'] ?? null, 'payment-screenshots', $stored);

            $user = DB::transaction(function () use ($data, $paths, $screenshotPath) {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'],
                    'password' => $data['password'],
                    'role' => 'doctor',
                    'preferred_locale' => $data['preferred_locale'] ?? 'en',
                    'status' => 'active',
                ]);

                // List se select ya apni marzi ka custom naam, dono chalte hain.
                $specialization = $this->catalog->resolveSpecialization(
                    empty($data['specialization_name']) && isset($data['specialization_id'])
                        ? (int) $data['specialization_id'] : null,
                    $data['specialization_name'] ?? $data['custom_specialization'] ?? null,
                );
                $city = $this->catalog->resolveCity(
                    isset($data['city_id']) ? (int) $data['city_id'] : null,
                    $data['city_name'] ?? null,
                    (int) $data['province_id'],
                );
                $province = Province::find($data['province_id']);

                // search_text naam, specialization aur city ke tamam
                // English/Urdu/Roman alias ke sath normalized banta hai.
                $searchText = SmartSearchService::buildDoctorSearchText(
                    $data['name'],
                    $data['name_ur'] ?? null,
                    $data['qualifications'],
                    $data['clinic_name'] ?? null,
                    $specialization,
                    $city,
                    $province,
                );

                $doctor = Doctor::create([
                    'user_id' => $user->id,
                    'name' => $data['name'],
                    'name_ur' => $data['name_ur'] ?? null,
                    'specialization_id' => $specialization->id,
                    'qualifications' => $data['qualifications'],
                    'pmdc_number' => $data['pmdc_number'] ?? null,
                    'experience_years' => $data['experience_years'],
                    'clinic_name' => $data['clinic_name'] ?? null,
                    'address' => $data['address'],
                    'city_id' => $city->id,
                    'province_id' => $data['province_id'],
                    'fee' => $data['fee'] ?? null,
                    'about' => $data['about'],
                    'about_ur' => $data['about_ur'] ?? null,
                    'consultation_in_clinic' => $data['consultation_in_clinic'] ?? true,
                    'consultation_online' => $data['consultation_online'] ?? false,
                    'latitude' => isset($data['latitude']) ? (float) $data['latitude'] : null,
                    'longitude' => isset($data['longitude']) ? (float) $data['longitude'] : null,
                    'profile_image' => $paths['profile_image'],
                    'clinic_image' => $paths['clinic_image'],
                    'clinic_video' => $paths['clinic_video'],
                    'status' => 'pending',
                    'subscription_status' => 'pending',
                    'search_text' => $searchText,
                ]);

                $slugBase = Str::slug($data['name']) ?: 'doctor';
                $doctor->update(['slug' => $slugBase.'-'.$doctor->id]);

                foreach ($data['availability'] ?? [] as $slot) {
                    $doctor->availabilities()->create([
                        'day_of_week' => $slot['day_of_week'],
                        'start_time' => $slot['start_time'],
                        'end_time' => $slot['end_time'],
                        'is_active' => $slot['is_active'] ?? true,
                    ]);
                }

                // Payment record tabhi banta hai jab method ya screenshot diya
                // gaya ho. Bina screenshot registration ho sakti hai lekin
                // Phase 4 mein admin tab tak approve nahi karega jab tak
                // screenshot wala pending payment record na ho.
                if (! empty($data['payment_method']) || $screenshotPath) {
                    RegistrationPayment::create([
                        'doctor_id' => $doctor->id,
                        'type' => 'first_registration',
                        'method' => $data['payment_method'],
                        'amount' => (int) (Setting::valueFor('subscription_fee', '1000') ?: 1000),
                        'screenshot_path' => $screenshotPath,
                        'status' => 'pending',
                    ]);
                }

                // Super Admin ko naye doctor ki notification mile.
                AdminNotification::create([
                    'doctor_id' => $doctor->id,
                    'type' => 'doctor_registered',
                    'title' => 'New doctor registration',
                    'message' => $doctor->name.' ('.($specialization?->name_en ?? 'Doctor').', '
                        .($city?->name_en ?? '').') has submitted a registration request.',
                ]);

                return $user;
            });

            // Submission confirmation email, password kabhi email nahi hota.
            $doctor = $user->doctor()->first();
            if ($doctor) {
                Mail::to($user->email)->queue(new DoctorRegistrationSubmittedMail($doctor));
            }

            return $user;
        } catch (Throwable $e) {
            foreach ($stored as [$disk, $path]) {
                Storage::disk($disk)->delete($path);
            }
            throw $e;
        }
    }

    /** @param  array<int, array{0: string, 1: string}>  $stored */
    private function storePublic(?UploadedFile $file, string $folder, array &$stored): ?string
    {
        if (! $file) {
            return null;
        }
        // Random naam, extension asal MIME type se (mp4/mov/webm/...).
        $extension = \App\Support\MediaTypes::videoExtension(
            $file->getMimeType(), $file->getClientOriginalExtension()
        );
        $path = trim($folder, '/').'/'.Str::random(48).'.'.$extension;
        $saved = Storage::disk('public')->putFileAs(dirname($path), $file, basename($path));
        if ($saved === false || ! Storage::disk('public')->exists($path)
            || Storage::disk('public')->size($path) === 0) {
            Storage::disk('public')->delete($path);
            throw new \RuntimeException('Video could not be saved. Please try again.');
        }
        $stored[] = ['public', $path];

        return $path;
    }

    /** Tasveer dobara encode hoti hai taake EXIF/GPS metadata hat jaye. */
    private function storePublicImage(?UploadedFile $file, string $folder, array &$stored): ?string
    {
        if (! $file) {
            return null;
        }
        $path = $this->images->store($file, 'public', $folder);
        $stored[] = ['public', $path];

        return $path;
    }

    /** @param  array<int, array{0: string, 1: string}>  $stored */
    private function storePrivate(?UploadedFile $file, string $folder, array &$stored): ?string
    {
        if (! $file) {
            return null;
        }
        // Screenshot bhi sanitized hota hai, lekin hamesha private disk par.
        $path = $this->images->store($file, 'private', $folder);
        $stored[] = ['private', $path];

        return $path;
    }
}
