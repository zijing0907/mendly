<?php
// The states of Malaysia, and the cities and areas in each. Sign-up and My
// Account offer these lists, and the server accepts nothing else.
//
// They have the towns that postal addresses use (but no army camps, airports and
// the like), so everybody finds one that is theirs, and the larger suburbs. Kuala
// Lumpur, Labuan and Putrajaya are one postal town each: there it's their areas.

const STATES = [
    'Johor' => [
        'Ayer Baloi', 'Ayer Hitam', 'Ayer Tawar 2', 'Bakri', 'Bandar Penawar', 'Bandar Tenggara', 'Batu Anam',
        'Batu Pahat', 'Bekok', 'Benut', 'Bukit Gambir', 'Bukit Indah', 'Bukit Pasir', 'Buloh Kasap', 'Chaah', 'Endau',
        'Gelang Patah', 'Gerisek', 'Gugusan Taib Andak', 'Iskandar Puteri', 'Jementah', 'Johor Bahru', 'Johor Jaya',
        'Kahang', 'Kangkar Pulai', 'Kempas', 'Kluang', 'Kota Tinggi', 'Kukup', 'Kulai', 'Labis', 'Larkin',
        'Layang-Layang', 'Masai', 'Mersing', 'Mount Austin', 'Muar', 'Pagoh', 'Paloh', 'Panchor', 'Parit Jawa',
        'Parit Raja', 'Parit Sulong', 'Pasir Gudang', 'Pekan Nanas', 'Pengerang', 'Permas Jaya', 'Plentong', 'Pontian',
        'Renggam', 'Rengit', 'Segamat', 'Semerah', 'Senai', 'Senggarang', 'Seri Gading', 'Seri Medan',
        'Simpang Renggam', 'Skudai', 'Sungai Mati', 'Tampoi', 'Tangkak', 'Tebrau', 'Ulu Tiram', 'Yong Peng',
    ],
    'Kedah' => [
        'Alor Setar', 'Anak Bukit', 'Ayer Hitam', 'Baling', 'Bandar Baharu', 'Bedong', 'Bukit Kayu Hitam', 'Changlun',
        'Guar Chempedak', 'Gurun', 'Jeniang', 'Jitra', 'Karangan', 'Kepala Batas', 'Kodiang', 'Kota Kuala Muda',
        'Kota Sarang Semut', 'Kuah', 'Kuala Kedah', 'Kuala Ketil', 'Kuala Nerang', 'Kuala Pegang', 'Kulim', 'Kupang',
        'Langgar', 'Langkawi', 'Lunas', 'Merbok', 'Padang Serai', 'Pendang', 'Pokok Sena', 'Serdang', 'Sik',
        'Simpang Empat', 'Sintok', 'Sungai Petani', 'Tikam Batu', 'Yan',
    ],
    'Kelantan' => [
        'Ayer Lanas', 'Bachok', 'Cherang Ruku', 'Dabong', 'Gua Musang', 'Jeli', 'Ketereh', 'Kok Lanas', 'Kota Bharu',
        'Kuala Balah', 'Kuala Krai', 'Kubang Kerian', 'Machang', 'Melor', 'Pasir Mas', 'Pasir Puteh', 'Pengkalan Chepa',
        'Peringat', 'Pulai Chondong', 'Rantau Panjang', 'Selising', 'Tanah Merah', 'Temangan', 'Tumpat', 'Wakaf Bharu',
    ],
    'Melaka' => [
        'Alor Gajah', 'Asahan', 'Ayer Keroh', 'Ayer Molek', 'Batu Berendam', 'Bemban', 'Bukit Baru', 'Bukit Beruang',
        'Bukit Rambai', 'Cheng', 'Durian Tunggal', 'Jasin', 'Klebang', 'Krubong', 'Kuala Sungai Baru', 'Lubok China',
        'Masjid Tanah', 'Melaka City', 'Merlimau', 'Pulau Sebang', 'Rembia', 'Selandar', 'Sungai Rambai',
        'Sungai Udang', 'Tanjung Kling', 'Telok Mas', 'Ujong Pasir', 'Umbai',
    ],
    'Negeri Sembilan' => [
        'Bahau', 'Bandar Enstek', 'Bandar Seri Jempol', 'Bandar Sri Sendayan', 'Batu Kikir', 'Gemas', 'Gemencheh',
        'Johol', 'Kota', 'Kuala Klawang', 'Kuala Pilah', 'Labu', 'Lenggeng', 'Linggi', 'Lukut', 'Mantin', 'Nilai',
        'Paroi', 'Port Dickson', 'Pusat Bandar Palong', 'Rantau', 'Rasah', 'Rembau', 'Rompin', 'Senawang', 'Seremban',
        'Seremban 2', 'Si Rusa', 'Simpang Durian', 'Simpang Pertang', 'Tampin', 'Tanjong Ipoh', 'Titi',
    ],
    'Pahang' => [
        'Balok', 'Bandar Bera', 'Bandar Pusat Jengka', 'Bandar Tun Abdul Razak', 'Benta', 'Bentong', 'Beserah',
        'Brinchang', 'Bukit Fraser', 'Bukit Goh', 'Bukit Tinggi', 'Cameron Highlands', 'Chenor', 'Cherating', 'Chini',
        'Damak', 'Dong', 'Gambang', 'Gebeng', 'Genting Highlands', 'Indera Mahkota', 'Janda Baik', 'Jaya Gading',
        'Jerantut', 'Karak', 'Kemayan', 'Kuala Krau', 'Kuala Lipis', 'Kuala Rompin', 'Kuantan', 'Lanchang',
        'Lurah Bilut', 'Maran', 'Mentakab', 'Muadzam Shah', 'Padang Tengku', 'Pekan', 'Pulau Tioman', 'Raub', 'Ringlet',
        'Sega', 'Sungai Koyan', 'Sungai Lembing', 'Sungai Ruan', 'Tanah Rata', 'Temerloh', 'Triang',
    ],
    'Penang' => [
        'Ayer Itam', 'Balik Pulau', 'Batu Ferringhi', 'Batu Kawan', 'Batu Maung', 'Bayan Baru', 'Bayan Lepas',
        'Bukit Jambul', 'Bukit Mertajam', 'Bukit Tambun', 'Bukit Tengah', 'Butterworth', 'Gelugor', 'George Town',
        'Jelutong', 'Juru', 'Kepala Batas', 'Kubang Semang', 'Nibong Tebal', 'Paya Terubong', 'Penaga', 'Penang Hill',
        'Perai', 'Permatang Pauh', 'Pulau Tikus', 'Relau', 'Seberang Jaya', 'Simpang Ampat', 'Sungai Ara',
        'Sungai Bakap', 'Sungai Dua', 'Sungai Jawi', 'Tanjung Bungah', 'Tanjung Tokong', 'Tasek Gelugor',
        'Teluk Bahang', 'Teluk Kumbar',
    ],
    'Perak' => [
        'Ayer Tawar', 'Bagan Datuk', 'Bagan Serai', 'Batu Gajah', 'Batu Kurau', 'Behrang', 'Bercham', 'Beruas', 'Bidor',
        'Bota', 'Changkat Jering', 'Changkat Keruing', 'Chemor', 'Chenderiang', 'Chenderong Balai', 'Chikus', 'Enggor',
        'Gerik', 'Gopeng', 'Gunung Rapat', 'Hutan Melintang', 'Ipoh', 'Jelapang', 'Jeram', 'Kampar', 'Kampung Gajah',
        'Kampung Kepayang', 'Kamunting', 'Klian Intan', 'Kuala Kangsar', 'Kuala Kurau', 'Kuala Sepetang', 'Lahat',
        'Lambor Kanan', 'Langkap', 'Lenggong', 'Lumut', 'Malim Nawar', 'Mambang Di Awan', 'Manjoi', 'Manong', 'Matang',
        'Menglembu', 'Padang Rengas', 'Pangkor', 'Pantai Remis', 'Parit', 'Parit Buntar', 'Pengkalan Hulu', 'Pusing',
        'Rantau Panjang', 'Sauk', 'Selama', 'Selekoh', 'Seri Iskandar', 'Seri Manjung', 'Simpang',
        'Simpang Ampat Semanggol', 'Simpang Pulai', 'Sitiawan', 'Slim River', 'Sungai Siput', 'Sungai Sumun', 'Sungkai',
        'Taiping', 'Tanjong Malim', 'Tanjong Piandang', 'Tanjong Rambutan', 'Tanjong Tualang', 'Tapah', 'Tapah Road',
        'Teluk Intan', 'Temoh', 'Trolak', 'Trong', 'Tronoh', 'Ulu Bernam', 'Ulu Kinta',
    ],
    'Perlis' => [
        'Arau', 'Beseri', 'Chuping', 'Kaki Bukit', 'Kangar', 'Kuala Perlis', 'Mata Ayer', 'Padang Besar', 'Pauh',
        'Simpang Empat', 'Titi Tinggi', 'Wang Kelian',
    ],
    'Sabah' => [
        'Beaufort', 'Beluran', 'Bongawan', 'Donggongon', 'Inanam', 'Keningau', 'Kepayan', 'Kinarut', 'Kota Belud',
        'Kota Kinabalu', 'Kota Kinabatangan', 'Kota Marudu', 'Kuala Penyu', 'Kudat', 'Kunak', 'Kundasang', 'Lahad Datu',
        'Likas', 'Luyang', 'Membakut', 'Menggatal', 'Menumbok', 'Nabawan', 'Papar', 'Penampang', 'Pitas', 'Putatan',
        'Ranau', 'Sandakan', 'Semporna', 'Sepanggar', 'Sipitang', 'Tambunan', 'Tamparuli', 'Tanjung Aru', 'Tawau',
        'Telupid', 'Tenghilan', 'Tenom', 'Tongod', 'Tuaran',
    ],
    'Sarawak' => [
        'Asajaya', 'Balingian', 'Baram', 'Bario', 'Batu Kawa', 'Bau', 'Bekenu', 'Belaga', 'Belawai', 'Beluru', 'Betong',
        'Bintangor', 'Bintulu', 'Dalat', 'Daro', 'Debak', 'Engkilili', 'Igan', 'Julau', 'Kabong', 'Kanowit', 'Kapit',
        'Kota Samarahan', 'Kuching', 'Lawas', 'Limbang', 'Lingga', 'Long Lama', 'Lubok Antu', 'Lundu', 'Lutong',
        'Marudi', 'Matu', 'Miri', 'Mukah', 'Nanga Medamit', 'Niah', 'Oya', 'Padawan', 'Pakan', 'Petra Jaya', 'Pusa',
        'Roban', 'Santubong', 'Saratok', 'Sarikei', 'Sebauh', 'Sebuyau', 'Selangau', 'Sematan', 'Serian', 'Sibu',
        'Sibu Jaya', 'Siburan', 'Simunjan', 'Song', 'Spaoh', 'Sri Aman', 'Sundar', 'Tanjung Manis', 'Tatau', 'Tebedu',
    ],
    'Selangor' => [
        'Ampang', 'Ara Damansara', 'Balakong', 'Bandar Baru Bangi', 'Bandar Kinrara', 'Bandar Sunway', 'Bandar Utama',
        'Bangi', 'Banting', 'Batang Kali', 'Batu Arang', 'Batu Caves', 'Beranang', 'Bestari Jaya', 'Bukit Beruntung',
        'Bukit Jelutong', 'Bukit Rotan', 'Cheras', 'Cyberjaya', 'Dengkil', 'Gombak', 'Hulu Langat', 'Ijok', 'Jenjarom',
        'Jeram', 'Kajang', 'Kapar', 'Kelana Jaya', 'Kerling', 'Klang', 'Kota Damansara', 'Kota Kemuning',
        'Kuala Kubu Bharu', 'Kuala Selangor', 'Kuang', 'Meru', 'Morib', 'Mutiara Damansara', 'Pandamaran',
        'Petaling Jaya', 'Port Klang', 'Puchong', 'Pulau Carey', 'Pulau Indah', 'Pulau Ketam', 'Puncak Alam',
        'Putra Heights', 'Rasa', 'Rawang', 'Sabak Bernam', 'Salak Tinggi', 'Sekinchan', 'Selayang', 'Semenyih',
        'Sepang', 'Serdang', 'Serendah', 'Seri Kembangan', 'Setia Alam', 'Shah Alam', 'Subang Jaya',
        'Sungai Ayer Tawar', 'Sungai Besar', 'Sungai Buloh', 'Sungai Long', 'Sungai Pelek', 'Taman Melawati',
        'Tanjong Karang', 'Tanjong Sepat', 'Telok Panglima Garang', 'Ulu Klang', 'Ulu Yam',
    ],
    'Terengganu' => [
        'Ajil', 'Al-Muktafi Billah Shah', 'Ayer Puteh', 'Bandar Permaisuri', 'Batu Rakit', 'Bukit Besi', 'Bukit Payong',
        'Ceneh', 'Chalok', 'Chukai', 'Dungun', 'Gong Badak', 'Jerteh', 'Kampung Raja', 'Kemaman', 'Kemasek', 'Kerteh',
        'Ketengah Jaya', 'Kijal', 'Kuala Berang', 'Kuala Besut', 'Kuala Nerus', 'Kuala Terengganu', 'Marang', 'Paka',
        'Pulau Redang', 'Seberang Takir', 'Setiu', 'Sungai Tong', 'Wakaf Tapai',
    ],
];

const FEDERAL_TERRITORIES = [
    'Kuala Lumpur' => [
        'Ampang Hilir', 'Bandar Menjalara', 'Bandar Tasik Selatan', 'Bandar Tun Razak', 'Bangsar', 'Bangsar South',
        'Brickfields', 'Bukit Bintang', 'Bukit Damansara', 'Bukit Jalil', 'Bukit Tunku', 'Cheras', 'Chow Kit',
        'City Centre', 'Datuk Keramat', 'Desa ParkCity', 'Desa Petaling', 'Jalan Ipoh', 'Jalan Klang Lama', 'Jinjang',
        'Kampung Baru', 'Kepong', 'KL Sentral', 'KLCC', 'Kuchai Lama', 'Lembah Pantai', 'Mid Valley City',
        'Mont Kiara', 'Pantai Dalam', 'Pudu', 'Salak Selatan', 'Segambut', 'Sentul', 'Seputeh', 'Setapak',
        'Setiawangsa', 'Sri Hartamas', 'Sri Petaling', 'Sungai Besi', 'Sungai Penchala', 'Taman Connaught',
        'Taman Desa', 'Taman Maluri', 'Taman Melati', 'Taman OUG', 'Taman Tun Dr Ismail', 'Titiwangsa', 'Wangsa Maju',
    ],
    'Labuan' => [
        'Bandar Labuan', 'Batu Arang', 'Bebuloh', 'Belukut', 'Bukit Kalam', 'Bukit Kuda', 'Durian Tunjong', 'Ganggarak',
        'Gersik', 'Kerupang', 'Kilan', 'Lajau', 'Layang-Layangan', 'Membedai', 'Merinding', 'Nagalang', 'Pantai',
        'Patau-Patau', 'Pohon Batu', 'Rancha-Rancha', 'Sagoking', 'Sungai Bedaun', 'Sungai Keling', 'Sungai Labu',
        'Sungai Lada', 'Tanjung Aru', 'Tanjung Kubong',
    ],
    'Putrajaya' => [
        'Precinct 1', 'Precinct 2', 'Precinct 3', 'Precinct 4', 'Precinct 5', 'Precinct 6', 'Precinct 7', 'Precinct 8',
        'Precinct 9', 'Precinct 10', 'Precinct 11', 'Precinct 12', 'Precinct 13', 'Precinct 14', 'Precinct 15',
        'Precinct 16', 'Precinct 17', 'Precinct 18', 'Precinct 19', 'Precinct 20',
    ],
];

const INVALID_LOCATION_MESSAGE = 'Please select your state, and a city or area in it.';

// Is this one of the cities and areas of that state?
function isCityInState(string $city, string $state): bool
{
    return in_array($city, (STATES + FEDERAL_TERRITORIES)[$state] ?? [], true);
}

// The two lists of a form, with the saved place chosen in My Account. The second
// one has the cities of all states here, so the form works without JavaScript.
// With it, only those of the chosen state are left (section 3 in forms.js), and
// each list is a field to type in (pick-list.js, which comes before forms.js).
// data-none is what it says when nothing fits.
function locationFields(string $state = '', string $city = '', string $cityLabel = 'City / Area'): void
{
    ?>
    <div class="form-row">
        <div class="form-field">
            <label class="field-label" for="state">State</label>
            <span class="select-wrap">
                <select id="state" name="state" class="field" autocomplete="address-level1" required aria-describedby="stateError" data-pick data-none="No state like that. Check the spelling.">
                    <option value="">Select state</option>
                    <optgroup label="States"><?php echo optionList(array_keys(STATES), $state); ?></optgroup>
                    <optgroup label="Federal Territories"><?php echo optionList(array_keys(FEDERAL_TERRITORIES), $state); ?></optgroup>
                </select>
            </span>
            <span id="stateError" class="field-error"></span>
        </div>

        <div class="form-field">
            <label class="field-label" for="city"><?php echo $cityLabel; ?></label>
            <span class="select-wrap">
                <select id="city" name="city" class="field" autocomplete="address-level2" required aria-describedby="cityError" data-pick data-none="Not in our list. Try the nearest town.">
                    <option value="">Select city or area</option>
                    <?php foreach (STATES + FEDERAL_TERRITORIES as $name => $cities): ?>
                        <optgroup label="<?php echo e($name); ?>"><?php echo optionList($cities, $name === $state ? $city : ''); ?></optgroup>
                    <?php endforeach; ?>
                </select>
            </span>
            <span id="cityError" class="field-error"></span>
        </div>
    </div>
    <?php
}

function optionList(array $names, string $chosen): string
{
    $options = array_map(
        fn($name) => '<option' . ($name === $chosen ? ' selected' : '') . '>' . e($name) . '</option>',
        $names
    );
    return implode('', $options);
}
