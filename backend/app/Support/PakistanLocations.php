<?php

namespace App\Support;

use App\Services\SmartSearchService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Poore Pakistan ke shehar, district headquarters aur mashhoor qasbay.
 *
 * Har entry "Shehar:District" hai. Ye dataset LocationSeeder aur
 * locations wali migration dono istemal karte hain, taake purani
 * database par sirf migrate chalane se bhi tamam shehar aa jayein.
 * Jo shehar phir bhi list mein na ho, doctor khud naam likh sakta hai
 * aur backend usay bana leta hai (CatalogResolver).
 */
class PakistanLocations
{
    /** @var array<string, string> province => urdu naam */
    public const PROVINCES = [
        'Punjab' => 'پنجاب',
        'Sindh' => 'سندھ',
        'Khyber Pakhtunkhwa' => 'خیبر پختونخوا',
        'Balochistan' => 'بلوچستان',
        'Islamabad Capital Territory' => 'اسلام آباد',
        'Gilgit-Baltistan' => 'گلگت بلتستان',
        'Azad Jammu and Kashmir' => 'آزاد جموں و کشمیر',
    ];

    /** Bare shehron ke Urdu naam aur aam alias. */
    private const URDU = [
        'Peshawar' => ['پشاور', ['pishawar']],
        'Lahore' => ['لاہور', ['lahor', 'lhr']],
        'Islamabad' => ['اسلام آباد', ['islam abad', 'isb']],
        'Karachi' => ['کراچی', ['khi']],
        'Rawalpindi' => ['راولپنڈی', ['pindi', 'rwp']],
        'Faisalabad' => ['فیصل آباد', ['lyallpur']],
        'Multan' => ['ملتان', []],
        'Quetta' => ['کوئٹہ', []],
        'Hyderabad' => ['حیدرآباد', []],
        'Gujranwala' => ['گوجرانوالہ', []],
        'Sialkot' => ['سیالکوٹ', []],
        'Abbottabad' => ['ایبٹ آباد', []],
        'Mardan' => ['مردان', []],
        'Mingora' => ['مینگورہ', ['swat', 'سوات']],
        'Bahawalpur' => ['بہاولپور', []],
        'Sargodha' => ['سرگودھا', []],
        'Sukkur' => ['سکھر', []],
        'Larkana' => ['لاڑکانہ', []],
        'Mirpur' => ['میرپور', []],
        'Muzaffarabad' => ['مظفرآباد', []],
        'Gilgit' => ['گلگت', []],
        'Gujrat' => ['گجرات', []],
        'Khuzdar' => ['خضدار', []],
        'Turbat' => ['تربت', []],
        'Swat' => ['سوات', []],
    ];

    /** @var array<string, string> province => "Shehar:District, ..." */
    private const DATA = [
        'Punjab' => 'Lahore:Lahore, Kasur:Kasur, Pattoki:Kasur, Chunian:Kasur, Kot Radha Kishan:Kasur, Sheikhupura:Sheikhupura, Muridke:Sheikhupura, Sharaqpur:Sheikhupura, Ferozewala:Sheikhupura, Nankana Sahib:Nankana Sahib, Sangla Hill:Nankana Sahib, Shahkot:Nankana Sahib, Gujranwala:Gujranwala, Kamoke:Gujranwala, Wazirabad:Wazirabad, Ali Pur Chatha:Wazirabad, Hafizabad:Hafizabad, Pindi Bhattian:Hafizabad, Gujrat:Gujrat, Kharian:Gujrat, Sarai Alamgir:Gujrat, Mandi Bahauddin:Mandi Bahauddin, Phalia:Mandi Bahauddin, Malakwal:Mandi Bahauddin, Sialkot:Sialkot, Daska:Sialkot, Sambrial:Sialkot, Pasrur:Sialkot, Narowal:Narowal, Shakargarh:Narowal, Zafarwal:Narowal, Rawalpindi:Rawalpindi, Taxila:Rawalpindi, Gujar Khan:Rawalpindi, Kahuta:Rawalpindi, Kallar Syedan:Rawalpindi, Murree:Murree, Kotli Sattian:Murree, Attock:Attock, Hazro:Attock, Hasan Abdal:Attock, Fateh Jang:Attock, Jand:Attock, Pindigheb:Attock, Chakwal:Chakwal, Talagang:Talagang, Choa Saidan Shah:Chakwal, Jhelum:Jhelum, Dina:Jhelum, Sohawa:Jhelum, Pind Dadan Khan:Jhelum, Sargodha:Sargodha, Bhalwal:Sargodha, Shahpur:Sargodha, Sillanwali:Sargodha, Sahiwal:Sargodha, Kot Momin:Sargodha, Khushab:Khushab, Jauharabad:Khushab, Noorpur Thal:Khushab, Quaidabad:Khushab, Mianwali:Mianwali, Isakhel:Mianwali, Piplan:Mianwali, Bhakkar:Bhakkar, Darya Khan:Bhakkar, Kalur Kot:Bhakkar, Mankera:Bhakkar, Faisalabad:Faisalabad, Jaranwala:Faisalabad, Samundri:Faisalabad, Tandlianwala:Faisalabad, Chak Jhumra:Faisalabad, Jhang:Jhang, Shorkot:Jhang, Ahmadpur Sial:Jhang, Athara Hazari:Jhang, Chiniot:Chiniot, Lalian:Chiniot, Bhowana:Chiniot, Toba Tek Singh:Toba Tek Singh, Gojra:Toba Tek Singh, Kamalia:Toba Tek Singh, Pirmahal:Toba Tek Singh, Sahiwal:Sahiwal, Chichawatni:Sahiwal, Okara:Okara, Depalpur:Okara, Renala Khurd:Okara, Pakpattan:Pakpattan, Arifwala:Pakpattan, Vehari:Vehari, Burewala:Vehari, Mailsi:Vehari, Multan:Multan, Shujabad:Multan, Jalalpur Pirwala:Multan, Lodhran:Lodhran, Kehror Pakka:Lodhran, Dunyapur:Lodhran, Khanewal:Khanewal, Kabirwala:Khanewal, Mian Channu:Khanewal, Jahanian:Khanewal, Bahawalpur:Bahawalpur, Ahmadpur East:Bahawalpur, Hasilpur:Bahawalpur, Khairpur Tamewali:Bahawalpur, Yazman:Bahawalpur, Bahawalnagar:Bahawalnagar, Chishtian:Bahawalnagar, Haroonabad:Bahawalnagar, Fort Abbas:Bahawalnagar, Minchinabad:Bahawalnagar, Rahim Yar Khan:Rahim Yar Khan, Sadiqabad:Rahim Yar Khan, Khanpur:Rahim Yar Khan, Liaquatpur:Rahim Yar Khan, Dera Ghazi Khan:Dera Ghazi Khan, Taunsa:Dera Ghazi Khan, Kot Chutta:Dera Ghazi Khan, Rajanpur:Rajanpur, Jampur:Rajanpur, Rojhan:Rajanpur, Muzaffargarh:Muzaffargarh, Kot Addu:Kot Addu, Alipur:Muzaffargarh, Jatoi:Muzaffargarh, Layyah:Layyah, Karor Lal Esan:Layyah, Choubara:Layyah',
        'Sindh' => 'Karachi:Karachi, Hyderabad:Hyderabad, Tando Jam:Hyderabad, Qasimabad:Hyderabad, Kotri:Jamshoro, Jamshoro:Jamshoro, Sehwan:Jamshoro, Manjhand:Jamshoro, Thatta:Thatta, Makli:Thatta, Mirpur Sakro:Thatta, Gharo:Thatta, Sujawal:Sujawal, Jati:Sujawal, Mirpur Bathoro:Sujawal, Badin:Badin, Matli:Badin, Talhar:Badin, Tando Bago:Badin, Golarchi:Badin, Tando Allahyar:Tando Allahyar, Chamber:Tando Allahyar, Tando Muhammad Khan:Tando Muhammad Khan, Bulri Shah Karim:Tando Muhammad Khan, Matiari:Matiari, Hala:Matiari, Saeedabad:Matiari, Nawabshah:Shaheed Benazirabad, Sakrand:Shaheed Benazirabad, Daur:Shaheed Benazirabad, Qazi Ahmed:Shaheed Benazirabad, Sanghar:Sanghar, Shahdadpur:Sanghar, Tando Adam:Sanghar, Khipro:Sanghar, Sinjhoro:Sanghar, Mirpurkhas:Mirpurkhas, Digri:Mirpurkhas, Kot Ghulam Muhammad:Mirpurkhas, Jhuddo:Mirpurkhas, Umerkot:Umerkot, Kunri:Umerkot, Samaro:Umerkot, Pithoro:Umerkot, Mithi:Tharparkar, Islamkot:Tharparkar, Diplo:Tharparkar, Chachro:Tharparkar, Nagarparkar:Tharparkar, Dadu:Dadu, Mehar:Dadu, Khairpur Nathan Shah:Dadu, Johi:Dadu, Sukkur:Sukkur, Rohri:Sukkur, Pano Aqil:Sukkur, Saleh Pat:Sukkur, Khairpur:Khairpur, Gambat:Khairpur, Ranipur:Khairpur, Kingri:Khairpur, Kot Diji:Khairpur, Faiz Ganj:Khairpur, Ghotki:Ghotki, Mirpur Mathelo:Ghotki, Daharki:Ghotki, Ubauro:Ghotki, Shikarpur:Shikarpur, Lakhi Ghulam Shah:Shikarpur, Khanpur:Shikarpur, Garhi Yasin:Shikarpur, Jacobabad:Jacobabad, Thul:Jacobabad, Garhi Khairo:Jacobabad, Kashmore:Kashmore, Kandhkot:Kashmore, Tangwani:Kashmore, Larkana:Larkana, Ratodero:Larkana, Dokri:Larkana, Bakrani:Larkana, Qambar:Qambar Shahdadkot, Shahdadkot:Qambar Shahdadkot, Warah:Qambar Shahdadkot, Miro Khan:Qambar Shahdadkot, Naushahro Feroze:Naushahro Feroze, Moro:Naushahro Feroze, Kandiaro:Naushahro Feroze, Bhiria:Naushahro Feroze, Mehrabpur:Naushahro Feroze',
        'Khyber Pakhtunkhwa' => 'Peshawar:Peshawar, Charsadda:Charsadda, Tangi:Charsadda, Shabqadar:Charsadda, Nowshera:Nowshera, Pabbi:Nowshera, Jehangira:Nowshera, Akora Khattak:Nowshera, Mardan:Mardan, Takht Bhai:Mardan, Katlang:Mardan, Rustam:Mardan, Swabi:Swabi, Topi:Swabi, Razzar:Swabi, Lahor:Swabi, Kohat:Kohat, Lachi:Kohat, Hangu:Hangu, Thall:Hangu, Karak:Karak, Takht-e-Nasrati:Karak, Banda Daud Shah:Karak, Bannu:Bannu, Domel:Bannu, Lakki Marwat:Lakki Marwat, Naurang:Lakki Marwat, Tank:Tank, Dera Ismail Khan:Dera Ismail Khan, Paharpur:Dera Ismail Khan, Kulachi:Dera Ismail Khan, Daraban:Dera Ismail Khan, Abbottabad:Abbottabad, Havelian:Abbottabad, Haripur:Haripur, Khanpur:Haripur, Ghazi:Haripur, Mansehra:Mansehra, Balakot:Mansehra, Oghi:Mansehra, Baffa:Mansehra, Battagram:Battagram, Allai:Battagram, Torghar:Torghar, Kohistan Upper:Kohistan Upper, Dassu:Kohistan Upper, Kohistan Lower:Kohistan Lower, Pattan:Kohistan Lower, Kolai Palas:Kolai Palas, Mingora:Swat, Saidu Sharif:Swat, Kabal:Swat, Matta:Swat, Khwazakhela:Swat, Bahrain:Swat, Kalam:Swat, Barikot:Swat, Charbagh:Swat, Buner:Buner, Daggar:Buner, Shangla:Shangla, Alpuri:Shangla, Besham:Shangla, Dir Upper:Dir Upper, Dir:Dir Upper, Wari:Dir Upper, Timergara:Dir Lower, Adenzai:Dir Lower, Samarbagh:Dir Lower, Lal Qila:Dir Lower, Chitral:Chitral Lower, Drosh:Chitral Lower, Booni:Chitral Upper, Mastuj:Chitral Upper, Malakand:Malakand, Batkhela:Malakand, Dargai:Malakand, Thana:Malakand, Bajaur:Khar, Khar:Khar, Nawagai:Khar, Mohmand:Ghalanai, Ghalanai:Ghalanai, Ekka Ghund:Ghalanai, Khyber:Landi Kotal, Landi Kotal:Landi Kotal, Jamrud:Landi Kotal, Bara:Landi Kotal, Orakzai:Kalaya, Kalaya:Kalaya, Kurram:Parachinar, Parachinar:Parachinar, Sadda:Parachinar, North Waziristan:Miranshah, Miranshah:Miranshah, Mir Ali:Miranshah, South Waziristan Upper:Ladha, Ladha:Ladha, South Waziristan Lower:Wana, Wana:Wana, Waziristan:Wana',
        'Balochistan' => 'Quetta:Quetta, Pishin:Pishin, Barshore:Pishin, Karezat:Pishin, Killa Abdullah:Killa Abdullah, Chaman:Killa Abdullah, Gulistan:Killa Abdullah, Killa Saifullah:Killa Saifullah, Muslim Bagh:Killa Saifullah, Loralai:Loralai, Duki:Duki, Barkhan:Barkhan, Kohlu:Kohlu, Dera Bugti:Dera Bugti, Sui:Dera Bugti, Zhob:Zhob, Sherani:Zhob, Musa Khel:Musa Khel, Ziarat:Ziarat, Harnai:Harnai, Sibi:Sibi, Lehri:Sibi, Bolan:Kachhi, Dhadar:Kachhi, Bhag:Kachhi, Mach:Kachhi, Nasirabad:Dera Murad Jamali, Dera Murad Jamali:Dera Murad Jamali, Jaffarabad:Dera Allah Yar, Dera Allah Yar:Dera Allah Yar, Usta Muhammad:Jaffarabad, Sohbatpur:Sohbatpur, Jhal Magsi:Jhal Magsi, Gandava:Jhal Magsi, Khuzdar:Khuzdar, Nal:Khuzdar, Wadh:Khuzdar, Zehri:Khuzdar, Kalat:Kalat, Mastung:Mastung, Surab:Surab, Kharan:Kharan, Washuk:Washuk, Basima:Washuk, Nushki:Nushki, Chagai:Dalbandin, Dalbandin:Dalbandin, Taftan:Dalbandin, Nok Kundi:Dalbandin, Awaran:Awaran, Jhal Jhao:Awaran, Lasbela:Uthal, Uthal:Uthal, Hub:Hub, Bela:Uthal, Dureji:Hub, Gwadar:Gwadar, Pasni:Gwadar, Jiwani:Gwadar, Ormara:Gwadar, Kech:Turbat, Turbat:Turbat, Tump:Turbat, Mand:Turbat, Buleda:Turbat, Panjgur:Panjgur, Gichk:Panjgur, Parom:Panjgur',
        'Islamabad Capital Territory' => 'Islamabad:Islamabad, Rawat:Islamabad, Tarnol:Islamabad, Sihala:Islamabad, Bhara Kahu:Islamabad, Tarlai:Islamabad, Golra:Islamabad, Shah Allah Ditta:Islamabad, Kirpa:Islamabad, Phulgran:Islamabad',
        'Gilgit-Baltistan' => 'Gilgit:Gilgit, Danyore:Gilgit, Juglot:Gilgit, Skardu:Skardu, Shigar:Shigar, Khaplu:Ghanche, Ghanche:Ghanche, Rondu:Skardu, Kharmang:Kharmang, Astore:Astore, Chilas:Diamer, Diamer:Diamer, Tangir:Diamer, Darel:Diamer, Hunza:Hunza, Karimabad:Hunza, Aliabad:Hunza, Nagar:Nagar, Ghizer:Ghizer, Gupis:Ghizer, Yasin:Ghizer, Ishkoman:Ghizer, Gahkuch:Ghizer',
        'Azad Jammu and Kashmir' => 'Muzaffarabad:Muzaffarabad, Patika:Muzaffarabad, Hattian Bala:Jhelum Valley, Jhelum Valley:Jhelum Valley, Athmuqam:Neelum, Neelum:Neelum, Sharda:Neelum, Kel:Neelum, Bagh:Bagh, Dhirkot:Bagh, Rawalakot:Poonch, Poonch:Poonch, Hajira:Poonch, Abbaspur:Poonch, Palandri:Sudhanoti, Sudhanoti:Sudhanoti, Kotli:Kotli, Sehnsa:Kotli, Fatehpur Thakiala:Kotli, Mirpur:Mirpur, Islamgarh:Mirpur, Chakswari:Mirpur, Dadyal:Mirpur, Bhimber:Bhimber, Samahni:Bhimber, Barnala:Bhimber',
    ];

    /** @return array<int, array{name: string, province: string, district: string}> */
    public static function all(): array
    {
        $rows = [];
        foreach (self::DATA as $province => $list) {
            foreach (explode(',', $list) as $entry) {
                [$name, $district] = array_map('trim', explode(':', trim($entry), 2));
                $rows[] = ['name' => $name, 'province' => $province, 'district' => $district];
            }
        }

        return $rows;
    }

    public static function count(): int
    {
        return count(self::all());
    }

    /**
     * Provinces aur tamam shehar database mein dalo/update karo.
     * Slug poori table mein unique hai, is liye ek naam do provinces
     * mein ho to doosre ke slug ke sath province jod diya jata hai.
     */
    public static function seed(): void
    {
        $provinceIds = [];
        foreach (self::PROVINCES as $nameEn => $nameUr) {
            DB::table('provinces')->updateOrInsert(
                ['slug' => Str::slug($nameEn)],
                ['name_en' => $nameEn, 'name_ur' => $nameUr, 'created_at' => now(), 'updated_at' => now()]
            );
            $provinceIds[$nameEn] = DB::table('provinces')->where('slug', Str::slug($nameEn))->value('id');
        }

        $hasDistrict = Schema::hasColumn('cities', 'district');

        foreach (self::all() as $row) {
            $provinceId = $provinceIds[$row['province']];
            [$nameUr, $extraAliases] = self::URDU[$row['name']] ?? [null, []];

            $existing = DB::table('cities')
                ->where('province_id', $provinceId)
                ->whereRaw('LOWER(name_en) = ?', [mb_strtolower($row['name'])])
                ->first();

            $values = [
                'province_id' => $provinceId,
                'name_en' => $row['name'],
                'updated_at' => now(),
            ];
            if ($nameUr) {
                $values['name_ur'] = $nameUr;
            }
            if ($hasDistrict) {
                $values['district'] = $row['district'];
            }

            if ($existing) {
                DB::table('cities')->where('id', $existing->id)->update($values);
                $cityId = $existing->id;
            } else {
                $slug = Str::slug($row['name']) ?: 'city';
                if (DB::table('cities')->where('slug', $slug)->exists()) {
                    $slug .= '-'.Str::slug($row['province']);
                }
                $base = $slug;
                $suffix = 2;
                while (DB::table('cities')->where('slug', $slug)->exists()) {
                    $slug = $base.'-'.$suffix++;
                }
                $cityId = DB::table('cities')->insertGetId(array_merge($values, [
                    'name_ur' => $nameUr,
                    'slug' => $slug,
                    'created_at' => now(),
                ]));
            }

            $aliases = array_unique(array_filter(array_merge(
                [mb_strtolower($row['name']), $nameUr],
                $extraAliases
            )));
            foreach ($aliases as $alias) {
                DB::table('city_aliases')->updateOrInsert(
                    ['city_id' => $cityId, 'normalized_alias' => SmartSearchService::normalize($alias)],
                    ['alias' => $alias, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        }
    }
}
