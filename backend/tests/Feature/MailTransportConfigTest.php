<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailTransportConfigTest extends TestCase
{
    /**
     * setup-email.bat pehle MAIL_URL="" (khaali) likhta tha. Laravel ka
     * URL parser khaali URL par transport ko khaali kar deta tha aur
     * "Unsupported mail transport []" error aata tha. Config ko khaali
     * MAIL_URL par bhi sahi smtp transport dena chahiye.
     */
    public function test_smtp_config_with_empty_mail_url_keeps_smtp_transport(): void
    {
        $vars = [
            'MAIL_MAILER' => 'smtp',
            'MAIL_URL' => '',
            'MAIL_SCHEME' => '',
            'MAIL_ENCRYPTION' => 'tls',
            'MAIL_HOST' => 'smtp.gmail.com',
            'MAIL_PORT' => '587',
            'MAIL_USERNAME' => 'sender@example.com',
            'MAIL_PASSWORD' => 'dummy-app-password',
            'MAIL_FROM_ADDRESS' => 'sender@example.com',
            'MAIL_FROM_NAME' => 'Doctor-Patient Platform',
        ];

        $previous = [];
        foreach ($vars as $key => $value) {
            $previous[$key] = $_ENV[$key] ?? null;
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv("{$key}={$value}");
        }

        try {
            $config = require config_path('mail.php');

            $this->assertSame('smtp', $config['default']);
            $this->assertSame('smtp', $config['mailers']['smtp']['transport']);
            $this->assertSame('smtp', $config['mailers']['smtp']['scheme']);
            $this->assertNull($config['mailers']['smtp']['url']);

            // Asal mailer bana kar dekho: transport error nahi aana chahiye.
            // Transport bannay se connection nahi khulta, email nahi jati.
            config(['mail.default' => $config['default']]);
            config(['mail.mailers.smtp' => $config['mailers']['smtp']]);
            config(['mail.from' => $config['from']]);
            Mail::purge('smtp');

            $mailer = Mail::mailer('smtp');
            $this->assertNotNull($mailer);
        } finally {
            foreach ($previous as $key => $value) {
                if ($value === null) {
                    unset($_ENV[$key], $_SERVER[$key]);
                    putenv($key);
                } else {
                    $_ENV[$key] = $value;
                    $_SERVER[$key] = $value;
                    putenv("{$key}={$value}");
                }
            }
            Mail::purge('smtp');
        }
    }

    public function test_empty_mail_mailer_falls_back_to_log_not_empty(): void
    {
        $previous = $_ENV['MAIL_MAILER'] ?? null;
        $_ENV['MAIL_MAILER'] = '';
        $_SERVER['MAIL_MAILER'] = '';
        putenv('MAIL_MAILER=');

        try {
            $config = require config_path('mail.php');
            $this->assertSame('log', $config['default']);
            $this->assertSame('log', $config['mailers']['log']['transport']);
        } finally {
            if ($previous === null) {
                unset($_ENV['MAIL_MAILER'], $_SERVER['MAIL_MAILER']);
                putenv('MAIL_MAILER');
            } else {
                $_ENV['MAIL_MAILER'] = $previous;
                $_SERVER['MAIL_MAILER'] = $previous;
                putenv("MAIL_MAILER={$previous}");
            }
        }
    }
}
