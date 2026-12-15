<?php

namespace App\Services;

use App\Models\City;
use App\Models\Doctor;
use App\Models\Province;
use App\Models\Specialization;
use Illuminate\Database\Eloquent\Builder;

/**
 * Multilingual smart search: ek hi search box English, Urdu aur
 * Roman Urdu mila hua samajhta hai, user ko language select nahi
 * karni parti. Masalan:
 *   "Dil ka doctor in Peshawar"  -> Cardiologist + Peshawar
 *   "Skin Specialist in Islamabad" -> Dermatologist + Islamabad
 *   "Bachon ka doctor"           -> Pediatrician
 *   "Dr Ahmed in Lahore"         -> naam Ahmed + Lahore
 *   "دل کا ڈاکٹر پشاور"           -> Cardiologist + Peshawar
 *
 * Tareeqa: query normalize karo, specialization/city/province ke
 * alias phrases lambe pehle match karo, noise words hatao, baaki
 * bache lafz doctor ke naam samjho.
 */
class SmartSearchService
{
    /** Fazool lafz jo search ka matlab nahi badalte. */
    private const NOISE_WORDS = [
        // Roman Urdu / English
        'ka', 'ki', 'ke', 'ko', 'in', 'mein', 'main', 'near', 'nearby',
        'dr', 'doctor', 'doctors', 'specialist', 'specialists', 'wala',
        'wali', 'walay', 'wale', 'best', 'good', 'top', 'clinic',
        'hospital', 'please', 'chahiye', 'chahye', 'hai', 'hain', 'kaun',
        'kon', 'konsa', 'konsi', 'mera', 'meri', 'mujhe', 'for', 'the',
        'a', 'an', 'of', 'at', 'on', 'by', 'aur', 'and', 'ya', 'or',
        'mahir', 'expert', 'walaa', 'dhundo', 'dhundho', 'batao', 'kahan',
        // Urdu
        'کا', 'کی', 'کے', 'کو', 'میں', 'ڈاکٹر', 'ماہر', 'والا', 'والی',
        'والے', 'بہترین', 'قریب', 'چاہیے', 'ہے', 'ہیں', 'اور', 'یا',
        'معالج', 'اسپیشلسٹ', 'سپیشلسٹ', 'کہاں', 'بتاؤ', 'مجھے', 'میرا',
        'میری', 'کون', 'کونسا',
    ];

    /** Province ke extra alias, slug ke hisab se (province alias table nahi hai). */
    private const PROVINCE_ALIASES = [
        'punjab' => ['punjab', 'پنجاب'],
        'sindh' => ['sindh', 'سندھ'],
        'khyber-pakhtunkhwa' => ['kpk', 'khyber', 'khyber pakhtunkhwa', 'خیبر پختونخوا', 'پختونخوا'],
        'balochistan' => ['balochistan', 'بلوچستان'],
        'islamabad-capital-territory' => ['ict'],
        'gilgit-baltistan' => ['gilgit baltistan', 'گلگت بلتستان'],
        'azad-jammu-and-kashmir' => ['azad kashmir', 'kashmir', 'آزاد کشمیر', 'کشمیر'],
    ];

    /**
     * Aam Pakistani naamon ke spelling farq. Ek group ke tamam lafz
     * ek doosre ke barabar samjhe jate hain, English aur Urdu dono.
     */
    private const NAME_VARIANT_GROUPS = [
        ['ahmed', 'ahmad', 'احمد'],
        ['muhammad', 'mohammad', 'mohammed', 'mohamed', 'محمد'],
        ['ali', 'علی'],
        ['fatima', 'فاطمہ'],
        ['ayesha', 'aisha', 'عائشہ'],
        ['usman', 'عثمان'],
        ['hassan', 'hasan', 'حسن'],
        ['hussain', 'husain', 'حسین'],
        ['bilal', 'بلال'],
        ['imran', 'عمران'],
        ['asif', 'آصف'],
        ['tariq', 'طارق'],
        ['shahid', 'شاہد'],
        ['khalid', 'خالد'],
        ['rizwan', 'رضوان'],
        ['nadia', 'نادیہ'],
        ['sana', 'ثنا'],
        ['hina', 'حنا'],
        ['maryam', 'mariam', 'مریم'],
        ['zainab', 'زینب'],
        ['hamza', 'حمزہ'],
        ['umar', 'omar', 'عمر'],
        ['yusuf', 'yousuf', 'yousaf', 'یوسف'],
        ['ibrahim', 'ابراہیم'],
        ['ismail', 'اسماعیل'],
        ['abdullah', 'عبداللہ'],
        ['noor', 'نور'],
        ['iqra', 'اقرا'],
        ['mahnoor', 'ماہنور'],
        ['saima', 'صائمہ'],
        ['shazia', 'شازیہ'],
        ['farah', 'فرح'],
        ['rabia', 'رابعہ'],
        ['amna', 'آمنہ'],
        ['kiran', 'کرن'],
        ['waseem', 'وسیم'],
        ['nadeem', 'ندیم'],
        ['saleem', 'سلیم'],
        ['javed', 'جاوید'],
        ['rashid', 'راشد'],
        ['majid', 'ماجد'],
        ['sajid', 'ساجد'],
        ['zahid', 'زاہد'],
        ['abid', 'عابد'],
        ['arif', 'عارف'],
        ['nasir', 'ناصر'],
        ['yasir', 'یاسر'],
        ['kamran', 'کامران'],
        ['adnan', 'عدنان'],
        ['faisal', 'فیصل'],
        ['waqas', 'وقاص'],
        ['arslan', 'ارسلان'],
        ['shoaib', 'شعیب'],
        ['danish', 'دانش'],
        ['haris', 'حارث'],
        ['talha', 'طلحہ'],
        ['anas', 'انس'],
        ['saad', 'سعد'],
        ['fahad', 'فہد'],
        ['awais', 'اویس'],
        ['marium', 'مریم'],
    ];

    /**
     * Query ko ek jaisi shakal mein lao taake English ke chote bare
     * haroof, Urdu/Arabic haroof ke farq aur Urdu digits masla na banein.
     */
    public static function normalize(?string $text): string
    {
        if ($text === null || trim($text) === '') {
            return '';
        }

        $text = mb_strtolower(trim($text));

        // Urdu aur Arabic-Indic digits English digits mein.
        $text = strtr($text, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);

        // Arabic aur Urdu haroof ke aam farq khatam karo, dono taraf
        // (query aur alias) yehi normalization lagti hai is liye match
        // hamesha barabar rehta hai.
        $text = strtr($text, [
            'ي' => 'ی', // Arabic yeh -> Urdu yeh
            'ى' => 'ی', // Alef maksura -> Urdu yeh
            'ئ' => 'ی', // Yeh with hamza -> Urdu yeh
            'ك' => 'ک', // Arabic kaf -> Urdu kaf (keheh)
            'ه' => 'ہ', // Arabic heh -> Urdu heh goal
            'ة' => 'ہ', // Teh marbuta -> heh goal
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', // Hamza/madda wale alef
            'ؤ' => 'و',
            '‌' => ' ', // ZWNJ lafz alag karta hai
            '‍' => '',  // ZWJ hata do
            'ـ' => '',  // Tatweel
        ]);

        // Arabic harakat (zabar, zer, pesh waghera) hata do.
        $text = preg_replace('/[\x{064B}-\x{0652}\x{0670}]/u', '', $text) ?? $text;

        // Nishan aur punctuation space ban jayein, sirf haroof aur digits rahein.
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Query parse karo: specialization, city, province aur naam alag karo.
     *
     * @return array{
     *     normalized: string,
     *     specialization: ?Specialization, specialization_matched: ?string,
     *     city: ?City, city_matched: ?string,
     *     province: ?Province, province_matched: ?string,
     *     name_tokens: array<int, string>, name: ?string
     * }
     */
    public function parse(string $query): array
    {
        $normalized = self::normalize($query);
        $tokens = $normalized === '' ? [] : explode(' ', $normalized);
        $consumed = array_fill(0, count($tokens), false);

        $found = [
            'specialization' => null, 'specialization_matched' => null,
            'city' => null, 'city_matched' => null,
            'province' => null, 'province_matched' => null,
        ];

        foreach ($this->aliasEntries() as $entry) {
            $phraseTokens = $entry['tokens'];
            $length = count($phraseTokens);
            if ($length === 0 || $length > count($tokens)) {
                continue;
            }
            for ($start = 0; $start + $length <= count($tokens); $start++) {
                $matches = true;
                for ($i = 0; $i < $length; $i++) {
                    if ($consumed[$start + $i] || $tokens[$start + $i] !== $phraseTokens[$i]) {
                        $matches = false;
                        break;
                    }
                }
                if (! $matches) {
                    continue;
                }
                for ($i = 0; $i < $length; $i++) {
                    $consumed[$start + $i] = true;
                }
                // Pehli pehchan hi rakho, doosri usi qisam ki match
                // naam mein na ghus jaye is liye consume phir bhi karo.
                if ($found[$entry['type']] === null) {
                    $found[$entry['type']] = $entry['model'];
                    $found[$entry['type'].'_matched'] = $entry['phrase'];
                }
                break;
            }
        }

        $noise = array_flip(array_map(fn ($word) => self::normalize($word), self::NOISE_WORDS));
        $nameTokens = [];
        foreach ($tokens as $index => $token) {
            if ($consumed[$index] || isset($noise[$token])) {
                continue;
            }
            $nameTokens[] = $token;
        }

        return array_merge($found, [
            'normalized' => $normalized,
            'name_tokens' => $nameTokens,
            'name' => $nameTokens ? implode(' ', $nameTokens) : null,
        ]);
    }

    /** Interpreted maloomat frontend chips aur search log ke liye. */
    public function interpreted(array $parsed): array
    {
        return [
            'specialization' => $parsed['specialization'] ? [
                'id' => $parsed['specialization']->id,
                'name_en' => $parsed['specialization']->name_en,
                'name_ur' => $parsed['specialization']->name_ur,
                'name_roman' => $parsed['specialization']->name_roman,
                'slug' => $parsed['specialization']->slug,
                'matched' => $parsed['specialization_matched'],
            ] : null,
            'city' => $parsed['city'] ? [
                'id' => $parsed['city']->id,
                'province_id' => $parsed['city']->province_id,
                'name_en' => $parsed['city']->name_en,
                'name_ur' => $parsed['city']->name_ur,
                'slug' => $parsed['city']->slug,
                'matched' => $parsed['city_matched'],
            ] : null,
            'province' => $parsed['province'] ? [
                'id' => $parsed['province']->id,
                'name_en' => $parsed['province']->name_en,
                'name_ur' => $parsed['province']->name_ur,
                'slug' => $parsed['province']->slug,
                'matched' => $parsed['province_matched'],
            ] : null,
            'name' => $parsed['name'],
        ];
    }

    /**
     * Naam ke lafz doctor par lagao. Har lafz English naam, Urdu naam
     * ya search_text mein mile, spelling variants ke sath
     * (Ahmed/Ahmad/احمد ek hi samjhe jate hain).
     *
     * @param  array<int, string>  $nameTokens
     */
    public function applyNameSearch(Builder $query, array $nameTokens): Builder
    {
        foreach ($nameTokens as $token) {
            $variants = $this->nameVariants($token);
            $query->where(function (Builder $q) use ($variants) {
                foreach ($variants as $variant) {
                    $term = '%'.addcslashes($variant, '%_\\').'%';
                    $q->orWhere('name', 'like', $term)
                        ->orWhere('name_ur', 'like', $term)
                        ->orWhere('search_text', 'like', $term);
                }
            });
        }

        return $query;
    }

    /** @return array<int, string> */
    public function nameVariants(string $token): array
    {
        $token = self::normalize($token);
        foreach (self::NAME_VARIANT_GROUPS as $group) {
            $normalizedGroup = array_map(fn ($word) => self::normalize($word), $group);
            if (in_array($token, $normalizedGroup, true)) {
                return array_values(array_unique($normalizedGroup));
            }
        }

        return [$token];
    }

    /**
     * Autocomplete suggestions: specialization, city aur public doctor
     * naam, English/Urdu/Roman teeno par. Kul had $limit hai.
     *
     * @return array<int, array<string, mixed>>
     */
    public function suggestions(string $query, int $limit = 10): array
    {
        $normalized = self::normalize($query);
        if (mb_strlen($normalized) < 2) {
            return [];
        }

        $specializations = [];
        foreach (Specialization::with('aliases')->get() as $spec) {
            $haystacks = array_merge(
                [$spec->name_en, $spec->name_ur, $spec->name_roman],
                $spec->aliases->pluck('alias')->all()
            );
            $score = $this->matchScore($normalized, $haystacks);
            if ($score !== null) {
                $specializations[] = ['score' => $score, 'item' => [
                    'type' => 'specialization',
                    'id' => $spec->id,
                    'label' => $spec->name_en,
                    'label_ur' => $spec->name_ur,
                    'subtitle' => $spec->name_roman,
                    'query' => $spec->name_en,
                    'slug' => $spec->slug,
                ]];
            }
        }

        $cities = [];
        foreach (City::with(['aliases', 'province:id,name_en,name_ur'])->get() as $city) {
            $haystacks = array_merge(
                [$city->name_en, $city->name_ur, $city->district],
                $city->aliases->pluck('alias')->all()
            );
            $score = $this->matchScore($normalized, $haystacks);
            if ($score !== null) {
                $cities[] = ['score' => $score, 'item' => [
                    'type' => 'city',
                    'id' => $city->id,
                    'label' => $city->name_en,
                    'label_ur' => $city->name_ur,
                    'subtitle' => trim(($city->district ? $city->district.', ' : '').($city->province?->name_en ?? ''), ', '),
                    'subtitle_ur' => $city->province?->name_ur,
                    'query' => $city->name_en,
                    'slug' => $city->slug,
                ]];
            }
        }

        $doctors = [];
        $terms = [$normalized];
        if (! str_contains($normalized, ' ')) {
            $terms = array_merge($terms, $this->nameVariants($normalized));
        }
        $doctorQuery = Doctor::query()->publiclyVisible()
            ->with(['specialization:id,name_en,name_ur', 'city:id,name_en,name_ur'])
            ->where(function (Builder $q) use ($terms, $query) {
                foreach (array_unique(array_merge($terms, [trim($query)])) as $term) {
                    if ($term === '') {
                        continue;
                    }
                    $like = '%'.addcslashes($term, '%_\\').'%';
                    $q->orWhere('name', 'like', $like)
                        ->orWhere('name_ur', 'like', $like)
                        ->orWhere('search_text', 'like', $like);
                }
            })
            ->orderByDesc('rating_avg')
            ->limit(25)
            ->get();
        foreach ($doctorQuery as $doctor) {
            $score = $this->matchScore($normalized, [$doctor->name, $doctor->name_ur]);
            if ($score === null && ! str_contains($normalized, ' ')) {
                // Spelling variant se mila ho to bhi suggestion dikhao.
                foreach ($this->nameVariants($normalized) as $variant) {
                    $score = $this->matchScore($variant, [$doctor->name, $doctor->name_ur]);
                    if ($score !== null) {
                        break;
                    }
                }
            }
            if ($score === null) {
                $score = 3; // search_text se mila, sab se neeche rakho
            }
            $doctors[] = ['score' => $score, 'item' => [
                'type' => 'doctor',
                'id' => $doctor->id,
                'label' => $doctor->name,
                'label_ur' => $doctor->name_ur,
                'subtitle' => trim(($doctor->specialization?->name_en ?? '').' · '.($doctor->city?->name_en ?? ''), ' ·'),
                'subtitle_ur' => trim(($doctor->specialization?->name_ur ?? '').' · '.($doctor->city?->name_ur ?? ''), ' ·'),
                'query' => $doctor->name,
                'slug' => $doctor->slug,
            ]];
        }

        $sort = function (array $items): array {
            usort($items, fn ($a, $b) => [$a['score'], $a['item']['label']] <=> [$b['score'], $b['item']['label']]);

            return array_map(fn ($entry) => $entry['item'], $items);
        };

        return array_slice(array_merge(
            array_slice($sort($specializations), 0, 4),
            array_slice($sort($cities), 0, 3),
            array_slice($sort($doctors), 0, 5),
        ), 0, max(1, min(10, $limit)));
    }

    /**
     * Doctor ka search_text banao: naam English/Urdu, qualifications,
     * clinic, specialization aur city ke naam aur tamam alias,
     * normalized shakal mein taake har zuban ki search match kare.
     */
    public static function buildDoctorSearchText(
        ?string $name,
        ?string $nameUr,
        ?string $qualifications,
        ?string $clinicName,
        ?Specialization $specialization,
        ?City $city,
        ?Province $province = null,
    ): string {
        $parts = [$name, $nameUr, $qualifications, $clinicName];

        if ($specialization) {
            $parts = array_merge($parts, [
                $specialization->name_en, $specialization->name_ur, $specialization->name_roman,
            ], $specialization->aliases()->pluck('alias')->all());
        }
        if ($city) {
            $parts = array_merge($parts, [
                $city->name_en, $city->name_ur,
            ], $city->aliases()->pluck('alias')->all());
        }
        if ($province) {
            $parts = array_merge($parts, [$province->name_en, $province->name_ur]);
        }

        $words = [];
        foreach ($parts as $part) {
            $normalized = self::normalize($part);
            if ($normalized !== '') {
                $words[] = $normalized;
            }
        }

        return implode(' ', array_values(array_unique($words)));
    }

    /**
     * Tamam alias phrases, lambe pehle, taake "naak kaan gala" jaisa
     * phrase ek lafz wale alias se pehle match ho. Barabar lambai par
     * city pehle, phir specialization, phir province
     * (Islamabad city hai, province ka Urdu naam bhi wohi hai).
     *
     * @return array<int, array{type: string, model: mixed, phrase: string, tokens: array<int, string>}>
     */
    private function aliasEntries(): array
    {
        $entries = [];
        $add = function (string $type, $model, array $phrases) use (&$entries) {
            foreach (array_unique(array_filter($phrases)) as $phrase) {
                $normalized = self::normalize($phrase);
                if ($normalized === '') {
                    continue;
                }
                $entries[] = [
                    'type' => $type,
                    'model' => $model,
                    'phrase' => $normalized,
                    'tokens' => explode(' ', $normalized),
                ];
            }
        };

        foreach (Specialization::with('aliases')->get() as $spec) {
            $add('specialization', $spec, array_merge(
                [$spec->name_en, $spec->name_ur, $spec->name_roman],
                $spec->aliases->pluck('alias')->all()
            ));
        }
        foreach (City::with('aliases')->get() as $city) {
            $add('city', $city, array_merge(
                [$city->name_en, $city->name_ur],
                $city->aliases->pluck('alias')->all()
            ));
        }
        foreach (Province::all() as $province) {
            $add('province', $province, array_merge(
                [$province->name_en, $province->name_ur],
                self::PROVINCE_ALIASES[$province->slug] ?? []
            ));
        }

        $priority = ['city' => 0, 'specialization' => 1, 'province' => 2];
        usort($entries, function ($a, $b) use ($priority) {
            return [count($b['tokens']), mb_strlen($b['phrase']), $priority[$a['type']]]
                <=> [count($a['tokens']), mb_strlen($a['phrase']), $priority[$b['type']]];
        });

        return $entries;
    }

    /**
     * Suggestion match score: 0 phrase query se shuru, 1 query phrase
     * ke andar, 2 query ke andar poora phrase (masalan "dil ka" likhne
     * par "dil" alias), warna null.
     *
     * @param  array<int, ?string>  $haystacks
     */
    private function matchScore(string $normalizedQuery, array $haystacks): ?int
    {
        $best = null;
        foreach ($haystacks as $haystack) {
            $candidate = self::normalize($haystack);
            if ($candidate === '') {
                continue;
            }
            $score = null;
            if (str_starts_with($candidate, $normalizedQuery)) {
                $score = 0;
            } elseif (str_contains($candidate, $normalizedQuery)) {
                $score = 1;
            } elseif (mb_strlen($candidate) >= 3
                && str_contains(' '.$normalizedQuery.' ', ' '.$candidate.' ')) {
                $score = 2;
            }
            if ($score !== null && ($best === null || $score < $best)) {
                $best = $score;
            }
        }

        return $best;
    }
}
