<?php

namespace Tests\Feature;

use App\Mail\DoctorApprovedMail;
use App\Mail\TestEmailMail;
use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\Specialization;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfessionalEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_email_is_professional_with_html_and_text_versions(): void
    {
        $user = User::create([
            'name' => 'Ali Patient',
            'email' => 'ali@example.com',
            'phone' => '03001234567',
            'password' => 'secret-password',
            'role' => 'user',
            'preferred_locale' => 'en',
            'status' => 'active',
        ]);

        $mail = (new ResetPasswordNotification('test-token-123'))->toMail($user);

        $this->assertSame('Doctor-Patient Platform: reset your password', $mail->subject);
        $this->assertStringContainsString('/reset-password?', $mail->actionUrl);
        $this->assertStringContainsString('token=test-token-123', $mail->actionUrl);

        $data = $mail->viewData;
        $html = view('emails.reset-password', $data)->render();
        $text = view('emails.reset-password-text', $data)->render();

        foreach ([$html, $text] as $body) {
            $this->assertStringContainsString('Doctor-Patient Platform', $body);
            $this->assertStringContainsString('Choose a new password', $body);
            $this->assertStringContainsString('expire in 60 minutes', $body);
            $this->assertStringContainsString('only once', $body);
            $this->assertStringContainsString('ignore this email', $body);
            $this->assertStringContainsString('token=test-token-123', $body);
            // Naya password email mein kabhi nahi bhejna.
            $this->assertStringNotContainsString('secret-password', $body);
        }
        $this->assertStringContainsString('#0e9aa7', $html);
    }

    public function test_reset_email_urdu_version(): void
    {
        $user = User::create([
            'name' => 'Ali Patient',
            'email' => 'ali@example.com',
            'phone' => '03001234567',
            'password' => 'secret-password',
            'role' => 'user',
            'preferred_locale' => 'ur',
            'status' => 'active',
        ]);

        $mail = (new ResetPasswordNotification('test-token-123'))->toMail($user);
        $html = view('emails.reset-password', $mail->viewData)->render();
        $text = view('emails.reset-password-text', $mail->viewData)->render();

        $this->assertStringContainsString('اپنا پاس ورڈ', $mail->subject);
        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('نظر انداز', $text);
        $this->assertStringContainsString('60', $text);
    }

    public function test_doctor_email_has_html_and_text_versions(): void
    {
        $province = Province::create(['name_en' => 'Punjab', 'name_ur' => 'پنجاب', 'slug' => 'punjab']);
        $city = City::create(['province_id' => $province->id, 'name_en' => 'Lahore', 'name_ur' => 'لاہور', 'slug' => 'lahore']);
        $spec = Specialization::create(['name_en' => 'Cardiologist', 'name_ur' => 'دل کے ماہر', 'slug' => 'cardiologist']);
        $user = User::create([
            'name' => 'Dr Ahmed',
            'email' => 'ahmed@example.com',
            'phone' => '03001234567',
            'password' => 'secret-password',
            'role' => 'doctor',
            'preferred_locale' => 'en',
            'status' => 'active',
        ]);
        $doctor = Doctor::create([
            'user_id' => $user->id,
            'name' => 'Dr Ahmed',
            'slug' => 'dr-ahmed',
            'specialization_id' => $spec->id,
            'city_id' => $city->id,
            'province_id' => $province->id,
            'qualifications' => 'MBBS',
            'experience_years' => 5,
            'address' => 'Main Road',
            'about' => 'Heart specialist.',
            'consultation_in_clinic' => true,
            'consultation_online' => false,
            'status' => 'approved',
            'subscription_status' => 'active',
            'subscription_started_at' => now(),
            'subscription_ends_at' => now()->addDays(30),
            'grace_ends_at' => now()->addDays(33),
        ]);

        $mail = new DoctorApprovedMail($doctor);
        $html = $mail->render();
        $text = view('emails.doctor-text', [
            'locale' => 'en',
            'title' => 'Welcome, your account has been approved',
            'greeting' => 'Dear Dr Ahmed,',
            'lines' => ['Your doctor account has been approved.'],
            'loginEmail' => 'ahmed@example.com',
            'loginUrl' => 'http://localhost:5173/doctor/login',
        ])->render();

        $this->assertStringContainsString('Doctor-Patient Platform', $html);
        $this->assertStringContainsString('#0e9aa7', $html);
        $this->assertStringContainsString('approved', $html);
        $this->assertStringContainsString('Doctor-Patient Platform', $text);
        $this->assertStringContainsString('ahmed@example.com', $text);
        $this->assertStringNotContainsString('secret-password', $html.$text);
    }

    public function test_test_email_is_professional(): void
    {
        $mail = new TestEmailMail;
        $html = $mail->render();
        $text = view('emails.test-text')->render();

        $this->assertSame('Doctor-Patient Platform: email setting test', $mail->envelope()->subject);
        $this->assertStringContainsString('Email setting is working', $html);
        $this->assertStringContainsString('Email setting is working', $text);
        $this->assertStringContainsString('Doctor-Patient Platform', $html.$text);
    }
}
