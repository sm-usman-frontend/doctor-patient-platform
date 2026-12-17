<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Doctor;
use App\Models\Specialization;
use Illuminate\Http\Response;

/**
 * Search engines ke liye sitemap.xml aur robots.txt.
 *
 * URL hamesha FRONTEND_URL (.env) se bante hain, domain code mein
 * hardcode nahi hota. Sitemap mein sirf public doctor aate hain;
 * pending/rejected/suspended/expired doctor kabhi shamil nahi hotay.
 */
class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $base = $this->frontendUrl();
        $urls = [];

        $latestDoctorUpdate = Doctor::query()->publiclyVisible()->max('updated_at');
        $urls[] = [$base.'/', $latestDoctorUpdate, 'daily', '1.0'];
        $urls[] = [$base.'/doctors', $latestDoctorUpdate, 'daily', '0.9'];
        $urls[] = [$base.'/privacy-policy', null, 'monthly', '0.3'];
        $urls[] = [$base.'/terms', null, 'monthly', '0.3'];
        $urls[] = [$base.'/medical-disclaimer', null, 'monthly', '0.3'];
        $urls[] = [$base.'/refund-policy', null, 'monthly', '0.3'];

        Doctor::query()
            ->publiclyVisible()
            ->whereNotNull('slug')
            ->orderBy('slug')
            ->chunk(500, function ($doctors) use (&$urls, $base) {
                foreach ($doctors as $doctor) {
                    $urls[] = [
                        $base.'/doctors/'.$doctor->slug,
                        $doctor->updated_at,
                        'weekly',
                        '0.8',
                    ];
                }
            });

        foreach (City::query()->orderBy('slug')->get(['slug', 'updated_at']) as $city) {
            $urls[] = [$base.'/doctors/city/'.$city->slug, $city->updated_at, 'weekly', '0.7'];
        }

        foreach (Specialization::query()->orderBy('slug')->get(['slug', 'updated_at']) as $specialization) {
            $urls[] = [
                $base.'/doctors/specialization/'.$specialization->slug,
                $specialization->updated_at,
                'weekly',
                '0.7',
            ];
        }

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>'];
        $xml[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as [$loc, $lastmod, $changefreq, $priority]) {
            $xml[] = '  <url>';
            $xml[] = '    <loc>'.e($loc).'</loc>';
            if ($lastmod) {
                $xml[] = '    <lastmod>'.e(date('c', strtotime((string) $lastmod))).'</lastmod>';
            }
            $xml[] = '    <changefreq>'.$changefreq.'</changefreq>';
            $xml[] = '    <priority>'.$priority.'</priority>';
            $xml[] = '  </url>';
        }
        $xml[] = '</urlset>';

        return response(implode("\n", $xml), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin',
            'Disallow: /patient/dashboard',
            'Disallow: /doctor/dashboard',
            'Disallow: /doctor/profile',
            'Disallow: /doctor/availability',
            'Disallow: /doctor/media',
            'Disallow: /doctor/reviews',
            'Disallow: /doctor/messages',
            'Disallow: /doctor/resubscription',
            'Disallow: /doctor/password',
            'Disallow: /dashboard',
            'Disallow: /patient/login',
            'Disallow: /doctor/login',
            'Disallow: /admin/login',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /api/',
            '',
            'Sitemap: '.$this->frontendUrl().'/sitemap.xml',
            '',
        ];

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    private function frontendUrl(): string
    {
        return rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/');
    }
}
