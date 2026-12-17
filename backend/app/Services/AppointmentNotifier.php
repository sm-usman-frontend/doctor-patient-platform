<?php

namespace App\Services;

use App\Mail\AppointmentMail;
use App\Models\AppNotification;
use App\Models\Appointment;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Har appointment event par dono parties ko dashboard notification
 * (app_notifications) aur professional email (English/Urdu,
 * preferred_locale ke hisaab se) jati hai.
 *
 * Patient ka phone sirf doctor ki notification/email mein jata hai.
 * Doctor ki email patient ko kabhi nahi jati. Koi password nahi.
 */
class AppointmentNotifier
{
    public const EVENT_REQUESTED = 'appointment_requested';
    public const EVENT_ACCEPTED = 'appointment_accepted';
    public const EVENT_REJECTED = 'appointment_rejected';
    public const EVENT_CANCELLED_BY_PATIENT = 'appointment_cancelled_by_patient';
    public const EVENT_CANCELLED_BY_DOCTOR = 'appointment_cancelled_by_doctor';
    public const EVENT_COMPLETED = 'appointment_completed';

    public function notify(Appointment $appointment, string $event): void
    {
        $appointment->loadMissing(['doctor.user', 'patient']);
        $doctor = $appointment->doctor;
        $patient = $appointment->patient;
        if (! $doctor || ! $doctor->user || ! $patient) {
            return;
        }

        foreach (['patient' => $patient, 'doctor' => $doctor->user] as $audience => $recipient) {
            $content = $this->content($appointment, $event, $audience);

            AppNotification::create([
                'user_id' => $recipient->id,
                'appointment_id' => $appointment->id,
                'type' => $event,
                'title_en' => $content['title_en'],
                'title_ur' => $content['title_ur'],
                'body_en' => $content['body_en'],
                'body_ur' => $content['body_ur'],
                'is_read' => false,
            ]);

            try {
                Mail::to($recipient->email)
                    ->queue(new AppointmentMail($appointment, $recipient, $event, $content));
            } catch (Throwable $e) {
                // Email queue fail ho jaye to appointment action nahi
                // rukna chahiye, dashboard notification phir bhi maujood hai.
                Log::warning('Appointment email queue failed', [
                    'appointment_id' => $appointment->id,
                    'event' => $event,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @return array{title_en: string, title_ur: string, body_en: string, body_ur: string, lines_en: string[], lines_ur: string[]}
     */
    private function content(Appointment $appointment, string $event, string $audience): array
    {
        $doctorName = $appointment->doctor->name;
        $patientName = $appointment->patient->name;
        $date = $appointment->appointment_date->format('d M Y');
        $time = substr((string) $appointment->preferred_time, 0, 5);
        $typeEn = $appointment->consultation_type === 'online' ? 'Online consultation' : 'In-clinic consultation';
        $typeUr = $appointment->consultation_type === 'online' ? 'آن لائن مشاورت' : 'کلینک میں مشاورت';
        $statusEn = ucfirst($appointment->status);
        $statusUr = [
            'pending' => 'زیر التوا',
            'accepted' => 'منظور شدہ',
            'rejected' => 'مسترد',
            'cancelled' => 'منسوخ',
            'completed' => 'مکمل',
        ][$appointment->status] ?? $appointment->status;

        [$titleEn, $titleUr, $bodyEn, $bodyUr] = $this->headline(
            $event, $audience, $doctorName, $patientName, $date, $time
        );

        $linesEn = [
            $bodyEn,
            'Doctor: '.$doctorName,
            'Patient: '.$patientName,
            'Date: '.$date,
            'Preferred time: '.$time,
            'Consultation: '.$typeEn,
            'Status: '.$statusEn,
        ];
        $linesUr = [
            $bodyUr,
            'ڈاکٹر: '.$doctorName,
            'مریض: '.$patientName,
            'تاریخ: '.$date,
            'پسندیدہ وقت: '.$time,
            'مشاورت: '.$typeUr,
            'حیثیت: '.$statusUr,
        ];

        if ($appointment->status_reason) {
            $linesEn[] = 'Reason: '.$appointment->status_reason;
            $linesUr[] = 'وجہ: '.$appointment->status_reason;
            $bodyEn .= ' Reason: '.$appointment->status_reason;
            $bodyUr .= ' وجہ: '.$appointment->status_reason;
        }

        // Patient ka phone aur note sirf doctor ko.
        if ($audience === 'doctor') {
            $linesEn[] = 'Patient phone: '.$appointment->patient_phone;
            $linesUr[] = 'مریض کا فون نمبر: '.$appointment->patient_phone;
            $bodyEn .= ' Patient phone: '.$appointment->patient_phone.'.';
            $bodyUr .= ' مریض کا فون نمبر: '.$appointment->patient_phone.'۔';
            if ($appointment->note) {
                $linesEn[] = 'Patient note: '.$appointment->note;
                $linesUr[] = 'مریض کا نوٹ: '.$appointment->note;
            }
        }

        return [
            'title_en' => $titleEn,
            'title_ur' => $titleUr,
            'body_en' => $bodyEn,
            'body_ur' => $bodyUr,
            'lines_en' => $linesEn,
            'lines_ur' => $linesUr,
        ];
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} */
    private function headline(
        string $event,
        string $audience,
        string $doctorName,
        string $patientName,
        string $date,
        string $time,
    ): array {
        $forDoctor = $audience === 'doctor';

        return match ($event) {
            self::EVENT_REQUESTED => $forDoctor ? [
                'New appointment request',
                'نئی اپائنٹمنٹ درخواست',
                $patientName.' has requested an appointment with you on '.$date.' at '.$time.'. Please accept or decline it from your dashboard.',
                $patientName.' نے '.$date.' کو '.$time.' بجے آپ سے اپائنٹمنٹ کی درخواست کی ہے۔ براہ کرم اپنے ڈیش بورڈ سے اسے منظور یا مسترد کریں۔',
            ] : [
                'Appointment request sent',
                'اپائنٹمنٹ کی درخواست بھیج دی گئی',
                'Your appointment request to '.$doctorName.' for '.$date.' at '.$time.' has been sent. You will be notified when the doctor responds.',
                $doctorName.' کو '.$date.'، '.$time.' بجے کے لیے آپ کی اپائنٹمنٹ درخواست بھیج دی گئی ہے۔ ڈاکٹر کے جواب پر آپ کو اطلاع ملے گی۔',
            ],
            self::EVENT_ACCEPTED => $forDoctor ? [
                'Appointment accepted',
                'اپائنٹمنٹ منظور کر لی گئی',
                'You have accepted the appointment of '.$patientName.' on '.$date.' at '.$time.'.',
                'آپ نے '.$date.' کو '.$time.' بجے '.$patientName.' کی اپائنٹمنٹ منظور کر لی ہے۔',
            ] : [
                'Appointment accepted',
                'اپائنٹمنٹ منظور ہو گئی',
                'Good news! '.$doctorName.' has accepted your appointment on '.$date.' at '.$time.'. Please reach on time.',
                'خوشخبری! '.$doctorName.' نے '.$date.' کو '.$time.' بجے آپ کی اپائنٹمنٹ منظور کر لی ہے۔ براہ کرم وقت پر پہنچیں۔',
            ],
            self::EVENT_REJECTED => $forDoctor ? [
                'Appointment request declined',
                'اپائنٹمنٹ درخواست مسترد کر دی گئی',
                'You have declined the appointment request of '.$patientName.' for '.$date.' at '.$time.'.',
                'آپ نے '.$date.'، '.$time.' بجے کے لیے '.$patientName.' کی اپائنٹمنٹ درخواست مسترد کر دی ہے۔',
            ] : [
                'Appointment request declined',
                'اپائنٹمنٹ درخواست مسترد ہو گئی',
                'Sorry, '.$doctorName.' could not accept your appointment request for '.$date.' at '.$time.'. You can request another time or choose another doctor.',
                'معذرت، '.$doctorName.' '.$date.'، '.$time.' بجے کے لیے آپ کی اپائنٹمنٹ درخواست قبول نہیں کر سکے۔ آپ دوسرا وقت یا دوسرا ڈاکٹر منتخب کر سکتے ہیں۔',
            ],
            self::EVENT_CANCELLED_BY_PATIENT => $forDoctor ? [
                'Patient cancelled the appointment',
                'مریض نے اپائنٹمنٹ منسوخ کر دی',
                $patientName.' has cancelled the appointment scheduled on '.$date.' at '.$time.'.',
                $patientName.' نے '.$date.' کو '.$time.' بجے کی اپائنٹمنٹ منسوخ کر دی ہے۔',
            ] : [
                'Appointment cancelled',
                'اپائنٹمنٹ منسوخ ہو گئی',
                'Your appointment with '.$doctorName.' on '.$date.' at '.$time.' has been cancelled as requested by you.',
                $doctorName.' کے ساتھ '.$date.' کو '.$time.' بجے کی آپ کی اپائنٹمنٹ آپ کی درخواست پر منسوخ کر دی گئی ہے۔',
            ],
            self::EVENT_CANCELLED_BY_DOCTOR => $forDoctor ? [
                'Appointment cancelled',
                'اپائنٹمنٹ منسوخ کر دی گئی',
                'You have cancelled the appointment of '.$patientName.' scheduled on '.$date.' at '.$time.'.',
                'آپ نے '.$date.' کو '.$time.' بجے '.$patientName.' کی اپائنٹمنٹ منسوخ کر دی ہے۔',
            ] : [
                'Doctor cancelled the appointment',
                'ڈاکٹر نے اپائنٹمنٹ منسوخ کر دی',
                'Sorry, '.$doctorName.' has cancelled your appointment scheduled on '.$date.' at '.$time.'. You can request a new appointment.',
                'معذرت، '.$doctorName.' نے '.$date.' کو '.$time.' بجے آپ کی اپائنٹمنٹ منسوخ کر دی ہے۔ آپ نئی اپائنٹمنٹ کی درخواست کر سکتے ہیں۔',
            ],
            default => $forDoctor ? [ // completed
                'Appointment completed',
                'اپائنٹمنٹ مکمل ہو گئی',
                'The appointment of '.$patientName.' on '.$date.' at '.$time.' has been marked as completed.',
                $date.' کو '.$time.' بجے '.$patientName.' کی اپائنٹمنٹ مکمل قرار دے دی گئی ہے۔',
            ] : [
                'Appointment completed',
                'اپائنٹمنٹ مکمل ہو گئی',
                'Your appointment with '.$doctorName.' on '.$date.' at '.$time.' has been marked as completed. Thank you, and get well soon!',
                $doctorName.' کے ساتھ '.$date.' کو '.$time.' بجے آپ کی اپائنٹمنٹ مکمل قرار دے دی گئی ہے۔ شکریہ، اللہ آپ کو صحت دے!',
            ],
        };
    }
}
