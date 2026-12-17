<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Services\AppointmentNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Appointment requests (Phase A).
 *
 * Patient sirf publicly visible doctor ko request bhej sakta hai,
 * doctor accept/reject/complete/cancel karta hai. Har event par
 * dono parties ko dashboard notification + email jati hai
 * (AppointmentNotifier). Patient ka phone sirf doctor/admin ko
 * dikhta hai, doctor ki email kahin nahi jati.
 */
class AppointmentController extends Controller
{
    use ApiResponses;

    public function __construct(private AppointmentNotifier $notifier) {}

    /** POST /doctors/{slug}/appointments — sirf role user (route middleware). */
    public function store(Request $request, string $slug): JsonResponse
    {
        if ($request->user()->status !== 'active') {
            return $this->error('Your account is not active. Please contact the admin.', 403);
        }

        $doctor = Doctor::query()->publiclyVisible()->where('slug', $slug)->first();
        if (! $doctor) {
            return $this->error('Doctor not found.', 404);
        }

        // Phone ke spaces saaf kar do, phir Pakistani regex lagega.
        if (is_string($request->input('patient_phone'))) {
            $request->merge([
                'patient_phone' => preg_replace('/\s+/', '', trim($request->input('patient_phone'))),
            ]);
        }
        if ($request->input('note') === '') {
            $request->merge(['note' => null]);
        }

        $data = $request->validate([
            'appointment_date' => [
                'required', 'date_format:Y-m-d',
                'after_or_equal:'.now('Asia/Karachi')->toDateString(),
            ],
            'preferred_time' => ['required', 'date_format:H:i'],
            'consultation_type' => ['required', 'in:in_clinic,online'],
            'patient_phone' => ['required', 'string', 'regex:/^(\+92|0)3\d{9}$/'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'appointment_date.after_or_equal' => 'Appointment date cannot be in the past. Please choose today or a future date.',
            'patient_phone.regex' => 'Please enter a valid Pakistani mobile number, for example 03001234567.',
        ]);

        // Doctor jo consultation deta hai, sirf wohi mangi ja sakti hai.
        $offered = $data['consultation_type'] === 'online'
            ? $doctor->consultation_online
            : $doctor->consultation_in_clinic;
        if (! $offered) {
            return $this->error(
                $data['consultation_type'] === 'online'
                    ? 'This doctor does not offer online consultation.'
                    : 'This doctor does not offer in-clinic consultation.',
                422,
                ['consultation_type' => ['This consultation type is not offered by this doctor.']],
            );
        }

        $appointment = DB::transaction(function () use ($request, $doctor, $data) {
            // Doctor row lock taake ek hi waqt mein do duplicate
            // pending requests na ban jayein.
            Doctor::query()->whereKey($doctor->id)->lockForUpdate()->first();

            $duplicate = Appointment::query()
                ->where('patient_id', $request->user()->id)
                ->where('doctor_id', $doctor->id)
                ->whereDate('appointment_date', $data['appointment_date'])
                ->where('status', 'pending')
                ->exists();
            if ($duplicate) {
                return null;
            }

            return Appointment::create([
                'doctor_id' => $doctor->id,
                'patient_id' => $request->user()->id,
                'appointment_date' => $data['appointment_date'],
                'preferred_time' => $data['preferred_time'],
                'consultation_type' => $data['consultation_type'],
                'patient_phone' => $data['patient_phone'],
                'note' => $data['note'] ?? null,
                'status' => 'pending',
            ]);
        });

        if (! $appointment) {
            return $this->error(
                'You already have a pending appointment request with this doctor for this date. Please wait for the doctor to respond.',
                422,
                ['appointment_date' => ['A pending request for this doctor and date already exists.']],
            );
        }

        $this->notifier->notify($appointment, AppointmentNotifier::EVENT_REQUESTED);

        return $this->success(
            $this->appointmentData($this->fresh($appointment)),
            'Appointment request sent. The doctor will respond soon.',
            201,
        );
    }

    /** GET /patient/appointments — sirf apni. */
    public function patientIndex(Request $request): JsonResponse
    {
        $data = $this->listFilters($request);

        $query = Appointment::query()
            ->where('patient_id', $request->user()->id)
            ->with($this->relations())
            ->latest()->orderByDesc('id');
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        $page = $query->paginate($data['per_page'] ?? 15);
        $page->getCollection()->transform(fn (Appointment $a) => $this->appointmentData($a));

        return $this->success($page, 'Your appointments.');
    }

    /** POST /patient/appointments/{id}/cancel — sirf apni, pending/accepted se. */
    public function patientCancel(Request $request, Appointment $appointment): JsonResponse
    {
        if ($appointment->patient_id !== $request->user()->id) {
            return $this->error('Appointment not found.', 404);
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->transition(
            $appointment,
            ['pending', 'accepted'],
            'cancelled',
            $data['reason'] ?? null,
            'patient',
            AppointmentNotifier::EVENT_CANCELLED_BY_PATIENT,
            'Appointment cancelled.',
        );
    }

    /** GET /doctor/appointments — sirf apni (role doctor route). */
    public function doctorIndex(Request $request): JsonResponse
    {
        $doctor = $request->user()->doctor()->firstOrFail();
        $data = $this->listFilters($request);

        $query = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->with($this->relations())
            ->latest()->orderByDesc('id');
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        $page = $query->paginate($data['per_page'] ?? 15);
        $page->getCollection()->transform(fn (Appointment $a) => $this->appointmentData($a));

        return $this->success($page, 'Your appointments.');
    }

    public function doctorAccept(Request $request, Appointment $appointment): JsonResponse
    {
        if ($error = $this->ownDoctorAppointment($request, $appointment)) {
            return $error;
        }

        return $this->transition(
            $appointment, ['pending'], 'accepted', null, null,
            AppointmentNotifier::EVENT_ACCEPTED, 'Appointment accepted.',
        );
    }

    public function doctorReject(Request $request, Appointment $appointment): JsonResponse
    {
        if ($error = $this->ownDoctorAppointment($request, $appointment)) {
            return $error;
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->transition(
            $appointment, ['pending'], 'rejected', $data['reason'], null,
            AppointmentNotifier::EVENT_REJECTED, 'Appointment request declined.',
        );
    }

    public function doctorComplete(Request $request, Appointment $appointment): JsonResponse
    {
        if ($error = $this->ownDoctorAppointment($request, $appointment)) {
            return $error;
        }

        return $this->transition(
            $appointment, ['accepted'], 'completed', null, null,
            AppointmentNotifier::EVENT_COMPLETED, 'Appointment completed.',
        );
    }

    public function doctorCancel(Request $request, Appointment $appointment): JsonResponse
    {
        if ($error = $this->ownDoctorAppointment($request, $appointment)) {
            return $error;
        }
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return $this->transition(
            $appointment, ['pending', 'accepted'], 'cancelled', $data['reason'], 'doctor',
            AppointmentNotifier::EVENT_CANCELLED_BY_DOCTOR, 'Appointment cancelled.',
        );
    }

    /** GET /admin/appointments — tamam, status filter optional. */
    public function adminIndex(Request $request): JsonResponse
    {
        $data = $this->listFilters($request);

        $query = Appointment::query()->with($this->relations())->latest()->orderByDesc('id');
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        $page = $query->paginate($data['per_page'] ?? 20);
        $page->getCollection()->transform(fn (Appointment $a) => $this->appointmentData($a));

        return $this->success($page, 'Appointments.');
    }

    /**
     * Status badlo sirf allowed purani halat se, warna 422.
     * Har kamyab transition par dono parties ko notification + email.
     *
     * @param  string[]  $from
     */
    private function transition(
        Appointment $appointment,
        array $from,
        string $to,
        ?string $reason,
        ?string $cancelledBy,
        string $event,
        string $message,
    ): JsonResponse {
        if (! in_array($appointment->status, $from, true)) {
            return $this->error(
                'This appointment is already '.$appointment->status.' and cannot be changed to '.$to.'.',
                422,
                ['status' => ['Invalid status change from '.$appointment->status.' to '.$to.'.']],
            );
        }

        $appointment->update([
            'status' => $to,
            'status_reason' => $reason,
            'cancelled_by' => $cancelledBy,
        ]);

        $this->notifier->notify($appointment, $event);

        return $this->success($this->appointmentData($this->fresh($appointment)), $message);
    }

    /** Doosray doctor ki appointment 404, maujoodgi bhi zahir nahi hoti. */
    private function ownDoctorAppointment(Request $request, Appointment $appointment): ?JsonResponse
    {
        $doctor = $request->user()->doctor()->first();
        if (! $doctor || $appointment->doctor_id !== $doctor->id) {
            return $this->error('Appointment not found.', 404);
        }

        return null;
    }

    private function listFilters(Request $request): array
    {
        return $request->validate([
            'status' => ['nullable', 'in:'.implode(',', Appointment::STATUSES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    }

    private function relations(): array
    {
        return [
            'doctor:id,name,name_ur,slug,specialization_id,city_id,fee,clinic_name,address,profile_image',
            'doctor.specialization:id,name_en,name_ur',
            'doctor.city:id,name_en,name_ur',
            'patient:id,name',
        ];
    }

    private function fresh(Appointment $appointment): Appointment
    {
        return $appointment->fresh()->load($this->relations());
    }

    private function appointmentData(Appointment $appointment): array
    {
        $doctor = $appointment->doctor;

        return [
            'id' => $appointment->id,
            'doctor_id' => $appointment->doctor_id,
            'patient_id' => $appointment->patient_id,
            'appointment_date' => $appointment->appointment_date->toDateString(),
            'preferred_time' => substr((string) $appointment->preferred_time, 0, 5),
            'consultation_type' => $appointment->consultation_type,
            // Apna phone patient ko, doctor/admin ko bhi dikhta hai.
            // Public jawab mein ye data kabhi nahi jata.
            'patient_phone' => $appointment->patient_phone,
            'note' => $appointment->note,
            'status' => $appointment->status,
            'status_reason' => $appointment->status_reason,
            'cancelled_by' => $appointment->cancelled_by,
            'doctor_name' => $doctor?->name,
            'patient_name' => $appointment->patient?->name,
            'doctor' => $doctor ? [
                'id' => $doctor->id,
                'name' => $doctor->name,
                'name_ur' => $doctor->name_ur,
                'slug' => $doctor->slug,
                'specialization' => $doctor->specialization?->name_en,
                'specialization_ur' => $doctor->specialization?->name_ur,
                'city' => $doctor->city?->name_en,
                'city_ur' => $doctor->city?->name_ur,
                'fee' => $doctor->fee,
                'clinic_name' => $doctor->clinic_name,
                'address' => $doctor->address,
                'profile_image_url' => $doctor->profile_image
                    ? Storage::disk('public')->url($doctor->profile_image) : null,
            ] : null,
            'patient' => $appointment->patient ? [
                'id' => $appointment->patient->id,
                'name' => $appointment->patient->name,
            ] : null,
            'created_at' => $appointment->created_at?->toISOString(),
            'updated_at' => $appointment->updated_at?->toISOString(),
        ];
    }
}
