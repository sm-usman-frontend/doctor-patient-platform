<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSettingsController extends Controller
{
    use ApiResponses;

    private const KEYS = [
        'subscription_fee', 'subscription_days', 'grace_days', 'admin_contact_phone', 'support_hours',
        'easypaisa_account_number', 'easypaisa_account_title',
        'jazzcash_account_number', 'jazzcash_account_title',
    ];

    public function index(): JsonResponse
    {
        $values = Setting::valuesFor(self::KEYS);
        return $this->success([
            'subscription_fee' => (int) ($values['subscription_fee'] ?: 1000),
            'subscription_days' => (int) ($values['subscription_days'] ?: 30),
            'grace_days' => (int) ($values['grace_days'] ?? 3),
            'admin_contact_phone' => $values['admin_contact_phone'] ?? '',
            'support_hours' => $values['support_hours'] ?: '9 AM - 9 PM',
            'easypaisa_account_number' => $values['easypaisa_account_number'] ?? '',
            'easypaisa_account_title' => $values['easypaisa_account_title'] ?? '',
            'jazzcash_account_number' => $values['jazzcash_account_number'] ?? '',
            'jazzcash_account_title' => $values['jazzcash_account_title'] ?? '',
        ], 'Admin settings.');
    }

    public function update(Request $request): JsonResponse
    {
        $phone = ['nullable', 'string', 'max:20', 'regex:/^(\+92|0)3\d{2}-?\d{7}$/'];
        $data = $request->validate([
            'subscription_fee' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'subscription_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'grace_days' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'admin_contact_phone' => $phone,
            'support_hours' => ['nullable', 'string', 'max:100'],
            'easypaisa_account_number' => $phone,
            'easypaisa_account_title' => ['nullable', 'string', 'max:100'],
            'jazzcash_account_number' => $phone,
            'jazzcash_account_title' => ['nullable', 'string', 'max:100'],
        ]);

        foreach ($data as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => $value === null ? '' : (string) $value]);
        }
        AdminAuditLog::record($request->user(), 'settings.updated', 'settings', null, [
            'keys' => array_keys($data),
        ]);

        return $this->index();
    }
}
