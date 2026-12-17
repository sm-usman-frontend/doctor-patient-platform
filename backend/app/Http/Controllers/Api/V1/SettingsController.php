<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;

class SettingsController extends Controller
{
    use ApiResponses;

    /** Doctor registration ke payment step ke liye, sab settings table se. */
    public function paymentMethods(): JsonResponse
    {
        $values = Setting::valuesFor([
            'subscription_fee',
            'easypaisa_account_number', 'easypaisa_account_title',
            'jazzcash_account_number', 'jazzcash_account_title',
        ]);

        return $this->success([
            'fee' => (int) ($values['subscription_fee'] ?: 1000),
            'currency' => 'PKR',
            'period' => 'month',
            'methods' => [
                [
                    'key' => 'easypaisa',
                    'name' => 'EasyPaisa',
                    'account_number' => $values['easypaisa_account_number'] ?? '',
                    'account_title' => $values['easypaisa_account_title'] ?? '',
                ],
                [
                    'key' => 'jazzcash',
                    'name' => 'JazzCash',
                    'account_number' => $values['jazzcash_account_number'] ?? '',
                    'account_title' => $values['jazzcash_account_title'] ?? '',
                ],
            ],
        ], 'Payment methods.');
    }

    /** Public support maloomat: WhatsApp number aur support hours. */
    public function support(): JsonResponse
    {
        $values = Setting::valuesFor(['admin_contact_phone', 'support_hours']);

        return $this->success([
            'whatsapp_number' => $values['admin_contact_phone'] ?: '03205584403',
            'support_hours' => $values['support_hours'] ?: '9 AM - 9 PM',
        ], 'Support details.');
    }
}
