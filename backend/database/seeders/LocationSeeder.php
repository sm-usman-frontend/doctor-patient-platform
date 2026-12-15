<?php

namespace Database\Seeders;

use App\Services\SmartSearchService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $provinces = [
            ['Punjab', 'پنجاب'],
            ['Sindh', 'سندھ'],
            ['Khyber Pakhtunkhwa', 'خیبر پختونخوا'],
            ['Balochistan', 'بلوچستان'],
            ['Islamabad Capital Territory', 'اسلام آباد'],
            ['Gilgit-Baltistan', 'گلگت بلتستان'],
            ['Azad Jammu and Kashmir', 'آزاد جموں و کشمیر'],
        ];

        $provinceIds = [];
        foreach ($provinces as [$nameEn, $nameUr]) {
            DB::table('provinces')->updateOrInsert(
                ['slug' => Str::slug($nameEn)],
                ['name_en' => $nameEn, 'name_ur' => $nameUr, 'created_at' => now(), 'updated_at' => now()]
            );
            $provinceIds[$nameEn] = DB::table('provinces')->where('slug', Str::slug($nameEn))->value('id');
        }

        // [city, province, urdu, aliases]
        $cities = [
            ['Peshawar', 'Khyber Pakhtunkhwa', 'پشاور', ['pishawar', 'پشاور']],
            ['Lahore', 'Punjab', 'لاہور', ['lahor', 'لاہور', 'lhr']],
            ['Islamabad', 'Islamabad Capital Territory', 'اسلام آباد', ['islam abad', 'اسلام آباد', 'isb']],
            ['Karachi', 'Sindh', 'کراچی', ['کراچی', 'khi']],
            ['Rawalpindi', 'Punjab', 'راولپنڈی', ['pindi', 'راولپنڈی', 'rwp']],
            ['Faisalabad', 'Punjab', 'فیصل آباد', ['lyallpur', 'فیصل آباد']],
            ['Multan', 'Punjab', 'ملتان', ['ملتان']],
            ['Quetta', 'Balochistan', 'کوئٹہ', ['کوئٹہ', 'quetta']],
            ['Hyderabad', 'Sindh', 'حیدرآباد', ['حیدرآباد']],
            ['Gujranwala', 'Punjab', 'گوجرانوالہ', ['گوجرانوالہ']],
            ['Sialkot', 'Punjab', 'سیالکوٹ', ['سیالکوٹ']],
            ['Abbottabad', 'Khyber Pakhtunkhwa', 'ایبٹ آباد', ['ایبٹ آباد']],
            ['Mardan', 'Khyber Pakhtunkhwa', 'مردان', ['مردان']],
            ['Mingora', 'Khyber Pakhtunkhwa', 'مینگورہ', ['swat', 'سوات', 'مینگورہ']],
            ['Bahawalpur', 'Punjab', 'بہاولپور', ['بہاولپور']],
            ['Sargodha', 'Punjab', 'سرگودھا', ['سرگودھا']],
            ['Sukkur', 'Sindh', 'سکھر', ['سکھر']],
            ['Larkana', 'Sindh', 'لاڑکانہ', ['لاڑکانہ']],
            ['Mirpur', 'Azad Jammu and Kashmir', 'میرپور', ['میرپور']],
            ['Muzaffarabad', 'Azad Jammu and Kashmir', 'مظفرآباد', ['مظفرآباد']],
            ['Gilgit', 'Gilgit-Baltistan', 'گلگت', ['گلگت']],
        ];

        foreach ($cities as [$nameEn, $province, $nameUr, $aliases]) {
            DB::table('cities')->updateOrInsert(
                ['slug' => Str::slug($nameEn)],
                [
                    'province_id' => $provinceIds[$province],
                    'name_en' => $nameEn,
                    'name_ur' => $nameUr,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
            $cityId = DB::table('cities')->where('slug', Str::slug($nameEn))->value('id');
            foreach (array_unique(array_merge([strtolower($nameEn), $nameUr], $aliases)) as $alias) {
                DB::table('city_aliases')->updateOrInsert(
                    ['city_id' => $cityId, 'normalized_alias' => SmartSearchService::normalize($alias)],
                    ['alias' => $alias, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
    }
}
