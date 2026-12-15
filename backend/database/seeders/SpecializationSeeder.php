<?php

namespace Database\Seeders;

use App\Services\SmartSearchService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SpecializationSeeder extends Seeder
{
    public function run(): void
    {
        // [english, urdu, roman, aliases]
        $specializations = [
            ['Cardiologist', 'دل کے ماہر', 'Dil ke Mahir', ['heart', 'dil', 'دل', 'دل کا ڈاکٹر', 'cardiology', 'heart specialist', 'dil ka', 'dil ke', 'heart doctor', 'امراض قلب', 'قلب']],
            ['Dermatologist', 'جلد کے ماہر', 'Jild ke Mahir', ['skin', 'jild', 'جلد', 'چمڑی', 'skin specialist', 'jild ka', 'skin ka', 'chamri', 'جلد کا']],
            ['Pediatrician', 'بچوں کے ماہر', 'Bachon ke Mahir', ['child', 'children', 'bachon', 'بچوں', 'بچے', 'bachon ka doctor', 'bacha', 'bachay', 'kids', 'بچوں کا', 'اطفال']],
            ['Gynecologist', 'خواتین کے ماہر', 'Khawateen ke Mahir', ['zanana', 'khawateen', 'خواتین', 'زنانہ', 'gynae', 'zanana doctor', 'auraton', 'عورتوں', 'امراض نسواں', 'lady doctor']],
            ['ENT Specialist', 'ناک کان گلا کے ماہر', 'Naak Kaan Gala ke Mahir', ['ent', 'naak kaan gala', 'ناک کان گلا', 'kaan', 'naak', 'gala', 'kaan naak gala', 'naak kaan', 'کان', 'ناک']],
            ['Dentist', 'دانتوں کے ماہر', 'Danton ke Mahir', ['dant', 'daant', 'دانت', 'dental', 'dant wala', 'danton', 'دانتوں', 'teeth', 'tooth']],
            ['Ophthalmologist', 'آنکھوں کے ماہر', 'Aankhon ke Mahir', ['eye', 'aankh', 'آنکھ', 'eye specialist', 'aankhon', 'آنکھوں', 'eyes', 'nazar']],
            ['Orthopedic Surgeon', 'ہڈیوں کے ماہر', 'Haddiyon ke Mahir', ['haddi', 'bone', 'joint', 'jod', 'ہڈی', 'orthopedic', 'haddiyon', 'ہڈیوں', 'jodon', 'جوڑوں']],
            ['Neurologist', 'دماغ و اعصاب کے ماہر', 'Dimagh ke Mahir', ['brain', 'dimagh', 'دماغ', 'neuro', 'dimagh ka', 'اعصاب']],
            ['General Physician', 'عام معالج', 'Aam Mualij', ['general doctor', 'mbbs', 'general physician', 'aam doctor', 'family doctor']],
            ['Urologist', 'گردہ و مثانہ کے ماہر', 'Gurda Masana ke Mahir', ['pathri', 'masana', 'مثانہ', 'urology', 'gurday', 'گردے']],
            ['Psychiatrist', 'نفسیاتی ماہر', 'Nafsiyati Mahir', ['mental', 'zehni', 'ذہنی', 'nafsiyati']],
            ['Gastroenterologist', 'معدہ و جگر کے ماہر', 'Maida Jigar ke Mahir', ['maida', 'jigar', 'pait', 'stomach', 'liver', 'معدہ', 'جگر', 'پیٹ', 'pait ka', 'معدے']],
            ['Pulmonologist', 'پھیپھڑوں کے ماہر', 'Phephron ke Mahir', ['chest', 'seenah', 'lungs', 'saans', 'سینہ', 'سانس', 'phephray', 'پھیپھڑے', 'damah', 'دمہ', 'asthma']],
            ['Endocrinologist', 'ذیابیطس و ہارمون کے ماہر', 'Sugar ke Mahir', ['sugar', 'diabetes', 'hormone', 'ذیابیطس', 'sugar ka', 'شوگر']],
            ['Nephrologist', 'گردوں کے ماہر', 'Gurdon ke Mahir', ['kidney', 'gurda', 'گردہ', 'گردوں', 'gurdon ka']],
            ['Oncologist', 'کینسر کے ماہر', 'Cancer ke Mahir', ['cancer', 'کینسر']],
            ['Radiologist', 'ریڈیالوجسٹ', 'Radiologist', ['ultrasound', 'xray', 'x-ray', 'scan', 'x ray']],
            ['Physiotherapist', 'فزیوتھراپسٹ', 'Physiotherapist', ['physio', 'physiotherapy']],
            ['General Surgeon', 'جنرل سرجن', 'General Surgeon', ['surgeon', 'operation', 'surgery', 'سرجن', 'operation wala', 'جراح']],
        ];

        foreach ($specializations as [$nameEn, $nameUr, $nameRoman, $aliases]) {
            DB::table('specializations')->updateOrInsert(
                ['slug' => Str::slug($nameEn)],
                [
                    'name_en' => $nameEn,
                    'name_ur' => $nameUr,
                    'name_roman' => $nameRoman,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
            $id = DB::table('specializations')->where('slug', Str::slug($nameEn))->value('id');
            $all = array_unique(array_merge([strtolower($nameEn), $nameUr, strtolower($nameRoman)], $aliases));
            foreach ($all as $alias) {
                DB::table('specialization_aliases')->updateOrInsert(
                    ['specialization_id' => $id, 'normalized_alias' => SmartSearchService::normalize($alias)],
                    ['alias' => $alias, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
    }
}
