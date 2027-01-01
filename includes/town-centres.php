<?php
// How far it is from one place to another, for "Nearest first" on Find experts. The places are
// those of locations.php.
require_once __DIR__ . '/locations.php';

// The middle of each city and area as [latitude, longitude], to about a kilometre. That is
// enough to say who is nearer, but not how far it is, so no page shows a distance.
//
// From GeoNames (https://www.geonames.org, CC BY 4.0). A place that it doesn't have is where the
// next town is, or where the map has it. '' is a city that is a territory of its own, and where
// its areas are if they aren't here.
const TOWN_CENTRES = [
    'Johor' => [
        'Ayer Baloi' => [1.59, 103.33], 'Ayer Hitam' => [1.92, 103.18], 'Ayer Tawar 2' => [1.74, 103.9],
        'Bakri' => [2.04, 102.65], 'Bandar Penawar' => [1.55, 104.23], 'Bandar Tenggara' => [1.87, 103.62],
        'Batu Anam' => [2.58, 102.71], 'Batu Pahat' => [1.85, 102.93], 'Bekok' => [2.3, 103.13],
        'Benut' => [1.68, 103.15], 'Bukit Gambir' => [2.21, 102.65], 'Bukit Indah' => [1.48, 103.66],
        'Bukit Pasir' => [2.04, 102.57], 'Buloh Kasap' => [2.55, 102.76], 'Chaah' => [2.25, 103.05],
        'Endau' => [2.66, 103.62], 'Gelang Patah' => [1.45, 103.59], 'Gerisek' => [2.21, 102.71],
        'Gugusan Taib Andak' => [1.66, 103.6], 'Iskandar Puteri' => [1.39, 103.62], 'Jementah' => [2.51, 102.82],
        'Johor Bahru' => [1.47, 103.76], 'Johor Jaya' => [1.54, 103.81], 'Kahang' => [2.03, 103.32],
        'Kangkar Pulai' => [1.56, 103.59], 'Kempas' => [1.55, 103.7], 'Kluang' => [2.03, 103.32],
        'Kota Tinggi' => [1.74, 103.9], 'Kukup' => [1.32, 103.44], 'Kulai' => [1.66, 103.6],
        'Labis' => [2.38, 103.02], 'Larkin' => [1.5, 103.74], 'Layang-Layang' => [1.82, 103.48],
        'Masai' => [1.49, 103.88], 'Mersing' => [2.43, 103.84], 'Mount Austin' => [1.56, 103.78],
        'Muar' => [2.04, 102.57], 'Pagoh' => [2.15, 102.77], 'Paloh' => [2.19, 103.2], 'Panchor' => [2.15, 102.77],
        'Parit Jawa' => [1.96, 102.64], 'Parit Raja' => [1.87, 103.11], 'Parit Sulong' => [1.98, 102.88],
        'Pasir Gudang' => [1.46, 103.91], 'Pekan Nanas' => [1.51, 103.51], 'Pengerang' => [1.37, 104.11],
        'Permas Jaya' => [1.51, 103.82], 'Plentong' => [1.52, 103.82], 'Pontian' => [1.51, 103.38],
        'Renggam' => [1.82, 103.31], 'Rengit' => [1.68, 103.15], 'Segamat' => [2.51, 102.82],
        'Semerah' => [1.88, 102.78], 'Senai' => [1.6, 103.64], 'Senggarang' => [1.75, 103.05],
        'Seri Gading' => [1.85, 102.93], 'Seri Medan' => [1.98, 102.88], 'Simpang Renggam' => [1.82, 103.31],
        'Skudai' => [1.54, 103.66], 'Sungai Mati' => [2.15, 102.57], 'Tampoi' => [1.5, 103.7],
        'Tangkak' => [2.27, 102.55], 'Tebrau' => [1.53, 103.75], 'Ulu Tiram' => [1.6, 103.82],
        'Yong Peng' => [2.01, 103.07],
    ],
    'Kedah' => [
        'Alor Setar' => [6.12, 100.36], 'Anak Bukit' => [6.18, 100.38], 'Ayer Hitam' => [6.27, 100.42],
        'Baling' => [5.64, 100.85], 'Bandar Baharu' => [5.13, 100.5], 'Bedong' => [5.73, 100.51],
        'Bukit Kayu Hitam' => [6.52, 100.42], 'Changlun' => [6.43, 100.43], 'Guar Chempedak' => [5.86, 100.46],
        'Gurun' => [5.82, 100.47], 'Jeniang' => [5.83, 100.75], 'Jitra' => [6.27, 100.42],
        'Karangan' => [5.36, 100.56], 'Kepala Batas' => [6.2, 100.41], 'Kodiang' => [6.4, 100.31],
        'Kota Kuala Muda' => [5.59, 100.37], 'Kota Sarang Semut' => [5.98, 100.4], 'Kuah' => [6.33, 99.84],
        'Kuala Kedah' => [6.1, 100.3], 'Kuala Ketil' => [5.6, 100.65], 'Kuala Nerang' => [6.26, 100.61],
        'Kuala Pegang' => [5.64, 100.81], 'Kulim' => [5.36, 100.56], 'Kupang' => [5.64, 100.85],
        'Langgar' => [6.15, 100.43], 'Langkawi' => [6.33, 99.84], 'Lunas' => [5.43, 100.53],
        'Merbok' => [5.72, 100.42], 'Padang Serai' => [5.51, 100.55], 'Pendang' => [6.0, 100.48],
        'Pokok Sena' => [6.17, 100.52], 'Serdang' => [5.13, 100.5], 'Sik' => [5.83, 100.75],
        'Simpang Empat' => [6.03, 100.4], 'Sintok' => [6.44, 100.52], 'Sungai Petani' => [5.65, 100.49],
        'Tikam Batu' => [5.59, 100.44], 'Yan' => [5.8, 100.37],
    ],
    'Kelantan' => [
        'Ayer Lanas' => [5.78, 101.89], 'Bachok' => [6.03, 102.28], 'Cherang Ruku' => [5.87, 102.49],
        'Dabong' => [5.38, 102.01], 'Gua Musang' => [4.88, 101.97], 'Jeli' => [5.7, 101.83],
        'Ketereh' => [5.96, 102.25], 'Kok Lanas' => [5.96, 102.25], 'Kota Bharu' => [6.12, 102.24],
        'Kuala Balah' => [5.42, 101.92], 'Kuala Krai' => [5.53, 102.2], 'Kubang Kerian' => [6.12, 102.24],
        'Machang' => [5.87, 102.23], 'Melor' => [5.97, 102.29], 'Pasir Mas' => [6.05, 102.14],
        'Pasir Puteh' => [5.83, 102.4], 'Pengkalan Chepa' => [6.17, 102.29], 'Peringat' => [6.03, 102.28],
        'Pulai Chondong' => [5.87, 102.23], 'Rantau Panjang' => [6.02, 101.98], 'Selising' => [5.83, 102.4],
        'Tanah Merah' => [5.8, 102.15], 'Temangan' => [5.87, 102.23], 'Tumpat' => [6.2, 102.17],
        'Wakaf Bharu' => [6.12, 102.2],
    ],
    'Melaka' => [
        'Alor Gajah' => [2.38, 102.21], 'Asahan' => [2.39, 102.55], 'Ayer Keroh' => [2.27, 102.28],
        'Ayer Molek' => [2.2, 102.32], 'Batu Berendam' => [2.25, 102.25], 'Bemban' => [2.27, 102.37],
        'Bukit Baru' => [2.22, 102.29], 'Bukit Beruang' => [2.24, 102.28], 'Bukit Rambai' => [2.26, 102.18],
        'Cheng' => [2.26, 102.22], 'Durian Tunggal' => [2.31, 102.28], 'Jasin' => [2.31, 102.43],
        'Klebang' => [2.22, 102.2], 'Krubong' => [2.3, 102.25], 'Kuala Sungai Baru' => [2.36, 102.04],
        'Lubok China' => [2.45, 102.07], 'Masjid Tanah' => [2.35, 102.12], 'Melaka City' => [2.2, 102.24],
        'Merlimau' => [2.14, 102.43], 'Pulau Sebang' => [2.46, 102.23], 'Rembia' => [2.33, 102.21],
        'Selandar' => [2.38, 102.38], 'Sungai Rambai' => [2.14, 102.43], 'Sungai Udang' => [2.27, 102.14],
        'Tanjung Kling' => [2.23, 102.17], 'Telok Mas' => [2.17, 102.32], 'Ujong Pasir' => [2.19, 102.27],
        'Umbai' => [2.16, 102.35],
    ],
    'Negeri Sembilan' => [
        'Bahau' => [2.81, 102.4], 'Bandar Enstek' => [2.75, 101.77], 'Bandar Seri Jempol' => [2.81, 102.4],
        'Bandar Sri Sendayan' => [2.67, 101.87], 'Batu Kikir' => [2.81, 102.4], 'Gemas' => [2.58, 102.61],
        'Gemencheh' => [2.53, 102.4], 'Johol' => [2.74, 102.25], 'Kota' => [2.59, 102.09],
        'Kuala Klawang' => [2.94, 102.07], 'Kuala Pilah' => [2.74, 102.25], 'Labu' => [2.8, 101.8],
        'Lenggeng' => [2.86, 101.94], 'Linggi' => [2.49, 102.01], 'Lukut' => [2.57, 101.83],
        'Mantin' => [2.82, 101.89], 'Nilai' => [2.8, 101.8], 'Paroi' => [2.72, 102.0],
        'Port Dickson' => [2.52, 101.8], 'Pusat Bandar Palong' => [2.81, 102.4], 'Rantau' => [2.59, 101.96],
        'Rasah' => [2.73, 101.94], 'Rembau' => [2.59, 102.09], 'Rompin' => [2.71, 102.5],
        'Senawang' => [2.69, 101.99], 'Seremban' => [2.73, 101.94], 'Seremban 2' => [2.69, 101.91],
        'Si Rusa' => [2.5, 101.84], 'Simpang Durian' => [3.1, 102.22], 'Simpang Pertang' => [2.94, 102.26],
        'Tampin' => [2.47, 102.23], 'Tanjong Ipoh' => [2.74, 102.25], 'Titi' => [3.0, 102.08],
    ],
    'Pahang' => [
        'Balok' => [3.81, 103.33], 'Bandar Bera' => [3.25, 102.41], 'Bandar Pusat Jengka' => [3.78, 102.54],
        'Bandar Tun Abdul Razak' => [2.9, 102.89], 'Benta' => [3.9, 101.89], 'Bentong' => [3.53, 101.9],
        'Beserah' => [3.81, 103.33], 'Brinchang' => [4.49, 101.39], 'Bukit Fraser' => [3.71, 101.74],
        'Bukit Goh' => [3.91, 103.26], 'Bukit Tinggi' => [3.35, 101.83], 'Cameron Highlands' => [4.46, 101.38],
        'Chenor' => [3.45, 102.42], 'Cherating' => [4.13, 103.39], 'Chini' => [3.37, 102.94],
        'Damak' => [3.94, 102.36], 'Dong' => [3.9, 101.89], 'Gambang' => [3.71, 103.1], 'Gebeng' => [3.81, 103.33],
        'Genting Highlands' => [3.42, 101.79], 'Indera Mahkota' => [3.81, 103.33], 'Janda Baik' => [3.35, 101.83],
        'Jaya Gading' => [3.81, 103.33], 'Jerantut' => [3.94, 102.36], 'Karak' => [3.4, 102.03],
        'Kemayan' => [3.14, 102.36], 'Kuala Krau' => [3.71, 102.37], 'Kuala Lipis' => [4.18, 102.05],
        'Kuala Rompin' => [2.82, 103.48], 'Kuantan' => [3.81, 103.33], 'Lanchang' => [3.49, 102.35],
        'Lurah Bilut' => [3.66, 101.89], 'Maran' => [3.59, 102.77], 'Mentakab' => [3.49, 102.35],
        'Muadzam Shah' => [3.06, 103.09], 'Padang Tengku' => [4.23, 101.99], 'Pekan' => [3.48, 103.4],
        'Pulau Tioman' => [2.82, 104.16], 'Raub' => [3.79, 101.86], 'Ringlet' => [4.42, 101.38],
        'Sega' => [3.79, 101.86], 'Sungai Koyan' => [4.22, 101.8], 'Sungai Lembing' => [3.92, 103.04],
        'Sungai Ruan' => [3.79, 101.86], 'Tanah Rata' => [4.46, 101.38], 'Temerloh' => [3.45, 102.42],
        'Triang' => [3.25, 102.41],
    ],
    'Penang' => [
        'Ayer Itam' => [5.4, 100.28], 'Balik Pulau' => [5.35, 100.24], 'Batu Ferringhi' => [5.47, 100.25],
        'Batu Kawan' => [5.26, 100.43], 'Batu Maung' => [5.3, 100.26], 'Bayan Baru' => [5.3, 100.26],
        'Bayan Lepas' => [5.3, 100.26], 'Bukit Jambul' => [5.33, 100.29], 'Bukit Mertajam' => [5.36, 100.47],
        'Bukit Tambun' => [5.27, 100.46], 'Bukit Tengah' => [5.35, 100.44], 'Butterworth' => [5.4, 100.36],
        'Gelugor' => [5.37, 100.31], 'George Town' => [5.41, 100.34], 'Jelutong' => [5.39, 100.32],
        'Juru' => [5.31, 100.44], 'Kepala Batas' => [5.52, 100.43], 'Kubang Semang' => [5.4, 100.46],
        'Nibong Tebal' => [5.17, 100.48], 'Paya Terubong' => [5.37, 100.28], 'Penaga' => [5.53, 100.38],
        'Penang Hill' => [5.4, 100.28], 'Perai' => [5.38, 100.38], 'Permatang Pauh' => [5.38, 100.38],
        'Pulau Tikus' => [5.41, 100.34], 'Relau' => [5.33, 100.28], 'Seberang Jaya' => [5.38, 100.38],
        'Simpang Ampat' => [5.28, 100.48], 'Sungai Ara' => [5.33, 100.27], 'Sungai Bakap' => [5.22, 100.5],
        'Sungai Dua' => [5.44, 100.43], 'Sungai Jawi' => [5.2, 100.49], 'Tanjung Bungah' => [5.46, 100.28],
        'Tanjung Tokong' => [5.46, 100.31], 'Tasek Gelugor' => [5.48, 100.5], 'Teluk Bahang' => [5.46, 100.22],
        'Teluk Kumbar' => [5.29, 100.25],
    ],
    'Perak' => [
        'Ayer Tawar' => [4.31, 100.76], 'Bagan Datuk' => [3.99, 100.78], 'Bagan Serai' => [5.01, 100.54],
        'Batu Gajah' => [4.47, 101.04], 'Batu Kurau' => [4.97, 100.8], 'Behrang' => [3.74, 101.45],
        'Bercham' => [4.64, 101.14], 'Beruas' => [4.5, 100.78], 'Bidor' => [4.12, 101.28], 'Bota' => [4.48, 100.92],
        'Changkat Jering' => [4.78, 100.72], 'Changkat Keruing' => [4.38, 100.69], 'Chemor' => [4.72, 101.12],
        'Chenderiang' => [4.27, 101.23], 'Chenderong Balai' => [4.13, 101.08], 'Chikus' => [4.17, 101.2],
        'Enggor' => [4.83, 100.97], 'Gerik' => [5.42, 101.13], 'Gopeng' => [4.47, 101.17],
        'Gunung Rapat' => [4.58, 101.08], 'Hutan Melintang' => [3.88, 100.93], 'Ipoh' => [4.58, 101.08],
        'Jelapang' => [4.58, 101.08], 'Jeram' => [4.3, 101.15], 'Kampar' => [4.3, 101.15],
        'Kampung Gajah' => [4.27, 100.9], 'Kampung Kepayang' => [4.56, 101.12], 'Kamunting' => [4.88, 100.73],
        'Klian Intan' => [5.72, 101.0], 'Kuala Kangsar' => [4.77, 100.93], 'Kuala Kurau' => [5.02, 100.43],
        'Kuala Sepetang' => [4.84, 100.63], 'Lahat' => [4.54, 101.04], 'Lambor Kanan' => [4.27, 100.9],
        'Langkap' => [4.13, 101.08], 'Lenggong' => [5.11, 100.97], 'Lumut' => [4.23, 100.63],
        'Malim Nawar' => [4.35, 101.12], 'Mambang Di Awan' => [4.27, 101.15], 'Manjoi' => [4.62, 101.07],
        'Manong' => [4.77, 100.93], 'Matang' => [4.85, 100.73], 'Menglembu' => [4.56, 101.05],
        'Padang Rengas' => [4.77, 100.85], 'Pangkor' => [4.21, 100.57], 'Pantai Remis' => [4.46, 100.63],
        'Parit' => [4.48, 100.92], 'Parit Buntar' => [5.13, 100.49], 'Pengkalan Hulu' => [5.72, 101.0],
        'Pusing' => [4.49, 101.01], 'Rantau Panjang' => [5.22, 100.69], 'Sauk' => [4.77, 100.93],
        'Selama' => [5.22, 100.69], 'Selekoh' => [3.99, 100.78], 'Seri Iskandar' => [4.36, 100.98],
        'Seri Manjung' => [4.2, 100.67], 'Simpang' => [4.82, 100.7], 'Simpang Ampat Semanggol' => [5.01, 100.54],
        'Simpang Pulai' => [4.56, 101.12], 'Sitiawan' => [4.22, 100.7], 'Slim River' => [3.83, 101.4],
        'Sungai Siput' => [4.82, 101.08], 'Sungai Sumun' => [3.89, 100.85], 'Sungkai' => [4.0, 101.32],
        'Taiping' => [4.85, 100.73], 'Tanjong Malim' => [3.68, 101.52], 'Tanjong Piandang' => [5.07, 100.38],
        'Tanjong Rambutan' => [4.67, 101.15], 'Tanjong Tualang' => [4.35, 101.12], 'Tapah' => [4.2, 101.26],
        'Tapah Road' => [4.17, 101.2], 'Teluk Intan' => [4.02, 101.02], 'Temoh' => [4.27, 101.23],
        'Trolak' => [3.83, 101.4], 'Trong' => [4.72, 100.73], 'Tronoh' => [4.47, 101.04],
        'Ulu Bernam' => [3.68, 101.52], 'Ulu Kinta' => [4.67, 101.22],
    ],
    'Perlis' => [
        'Arau' => [6.43, 100.28], 'Beseri' => [6.5, 100.26], 'Chuping' => [6.5, 100.26],
        'Kaki Bukit' => [6.64, 100.21], 'Kangar' => [6.44, 100.2], 'Kuala Perlis' => [6.4, 100.13],
        'Mata Ayer' => [6.5, 100.26], 'Padang Besar' => [6.66, 100.32], 'Pauh' => [6.43, 100.28],
        'Simpang Empat' => [6.44, 100.2], 'Titi Tinggi' => [6.64, 100.26], 'Wang Kelian' => [6.68, 100.19],
    ],
    'Sabah' => [
        'Beaufort' => [5.35, 115.75], 'Beluran' => [5.9, 117.56], 'Bongawan' => [5.53, 115.85],
        'Donggongon' => [5.91, 116.1], 'Inanam' => [5.99, 116.13], 'Keningau' => [5.34, 116.16],
        'Kepayan' => [5.97, 116.07], 'Kinarut' => [5.82, 116.05], 'Kota Belud' => [6.35, 116.43],
        'Kota Kinabalu' => [5.97, 116.07], 'Kota Kinabatangan' => [5.59, 117.85], 'Kota Marudu' => [6.52, 116.75],
        'Kuala Penyu' => [5.57, 115.6], 'Kudat' => [6.89, 116.82], 'Kunak' => [4.69, 118.25],
        'Kundasang' => [5.98, 116.57], 'Lahad Datu' => [5.02, 118.33], 'Likas' => [5.97, 116.07],
        'Luyang' => [5.97, 116.07], 'Membakut' => [5.53, 115.85], 'Menggatal' => [5.99, 116.13],
        'Menumbok' => [5.3, 115.37], 'Nabawan' => [5.04, 116.43], 'Papar' => [5.73, 115.93],
        'Penampang' => [5.91, 116.1], 'Pitas' => [6.71, 117.03], 'Putatan' => [5.93, 116.06],
        'Ranau' => [5.95, 116.66], 'Sandakan' => [5.84, 118.12], 'Semporna' => [4.48, 118.61],
        'Sepanggar' => [5.99, 116.13], 'Sipitang' => [5.08, 115.55], 'Tambunan' => [5.72, 116.4],
        'Tamparuli' => [6.13, 116.27], 'Tanjung Aru' => [5.97, 116.07], 'Tawau' => [4.24, 117.89],
        'Telupid' => [5.63, 117.13], 'Tenghilan' => [6.35, 116.43], 'Tenom' => [5.12, 115.94],
        'Tongod' => [5.27, 116.97], 'Tuaran' => [6.18, 116.23],
    ],
    'Sarawak' => [
        'Asajaya' => [1.46, 110.49], 'Balingian' => [2.93, 112.54], 'Baram' => [4.18, 114.32],
        'Bario' => [3.74, 115.48], 'Batu Kawa' => [1.55, 110.33], 'Bau' => [1.42, 110.15], 'Bekenu' => [4.05, 113.84],
        'Belaga' => [2.7, 113.78], 'Belawai' => [2.23, 111.22], 'Beluru' => [3.98, 114.1], 'Betong' => [1.4, 111.52],
        'Bintangor' => [2.17, 111.63], 'Bintulu' => [3.17, 113.03], 'Dalat' => [2.67, 112.08],
        'Daro' => [2.52, 111.43], 'Debak' => [1.57, 111.42], 'Engkilili' => [1.14, 111.67], 'Igan' => [2.82, 111.71],
        'Julau' => [2.02, 111.92], 'Kabong' => [1.8, 111.12], 'Kanowit' => [2.1, 112.15], 'Kapit' => [2.0, 112.93],
        'Kota Samarahan' => [1.46, 110.49], 'Kuching' => [1.55, 110.33], 'Lawas' => [4.86, 115.41],
        'Limbang' => [4.75, 115.01], 'Lingga' => [1.35, 111.17], 'Long Lama' => [3.77, 114.4],
        'Lubok Antu' => [1.04, 111.83], 'Lundu' => [1.67, 109.85], 'Lutong' => [4.4, 113.99],
        'Marudi' => [4.18, 114.32], 'Matu' => [2.68, 111.53], 'Miri' => [4.4, 113.99], 'Mukah' => [2.89, 112.09],
        'Nanga Medamit' => [4.47, 114.92], 'Niah' => [3.86, 113.72], 'Oya' => [2.87, 111.88],
        'Padawan' => [1.37, 110.4], 'Pakan' => [1.88, 111.68], 'Petra Jaya' => [1.55, 110.33],
        'Pusa' => [1.58, 111.25], 'Roban' => [1.92, 111.33], 'Santubong' => [1.72, 110.32],
        'Saratok' => [1.73, 111.33], 'Sarikei' => [2.12, 111.52], 'Sebauh' => [3.12, 113.27],
        'Sebuyau' => [1.52, 110.93], 'Selangau' => [2.52, 112.33], 'Sematan' => [1.8, 109.77],
        'Serian' => [1.17, 110.57], 'Sibu' => [2.3, 111.82], 'Sibu Jaya' => [2.24, 111.97],
        'Siburan' => [1.37, 110.4], 'Simunjan' => [1.38, 110.75], 'Song' => [2.02, 112.55], 'Spaoh' => [1.5, 111.5],
        'Sri Aman' => [1.25, 111.45], 'Sundar' => [4.89, 115.21], 'Tanjung Manis' => [2.23, 111.22],
        'Tatau' => [2.88, 112.85], 'Tebedu' => [1.03, 110.36],
    ],
    'Selangor' => [
        'Ampang' => [3.15, 101.77], 'Ara Damansara' => [3.12, 101.59], 'Balakong' => [3.03, 101.75],
        'Bandar Baru Bangi' => [2.9, 101.78], 'Bandar Kinrara' => [3.05, 101.64], 'Bandar Sunway' => [3.07, 101.61],
        'Bandar Utama' => [3.11, 101.61], 'Bangi' => [2.9, 101.78], 'Banting' => [2.81, 101.5],
        'Batang Kali' => [3.47, 101.64], 'Batu Arang' => [3.32, 101.47], 'Batu Caves' => [3.24, 101.68],
        'Beranang' => [2.95, 101.84], 'Bestari Jaya' => [3.38, 101.42], 'Bukit Beruntung' => [3.42, 101.56],
        'Bukit Jelutong' => [3.09, 101.53], 'Bukit Rotan' => [3.35, 101.25], 'Cheras' => [3.05, 101.77],
        'Cyberjaya' => [2.92, 101.66], 'Dengkil' => [2.86, 101.68], 'Gombak' => [3.25, 101.67],
        'Hulu Langat' => [3.11, 101.81], 'Ijok' => [3.32, 101.4], 'Jenjarom' => [2.87, 101.49],
        'Jeram' => [3.23, 101.31], 'Kajang' => [2.99, 101.79], 'Kapar' => [3.13, 101.38],
        'Kelana Jaya' => [3.11, 101.61], 'Kerling' => [3.59, 101.6], 'Klang' => [3.04, 101.44],
        'Kota Damansara' => [3.15, 101.58], 'Kota Kemuning' => [3.09, 101.53], 'Kuala Kubu Bharu' => [3.56, 101.66],
        'Kuala Selangor' => [3.35, 101.25], 'Kuang' => [3.26, 101.55], 'Meru' => [3.14, 101.44],
        'Morib' => [2.75, 101.44], 'Mutiara Damansara' => [3.15, 101.58], 'Pandamaran' => [3.01, 101.42],
        'Petaling Jaya' => [3.11, 101.61], 'Port Klang' => [3.04, 101.44], 'Puchong' => [3.0, 101.62],
        'Pulau Carey' => [2.91, 101.47], 'Pulau Indah' => [3.04, 101.44], 'Pulau Ketam' => [3.02, 101.27],
        'Puncak Alam' => [3.24, 101.43], 'Putra Heights' => [2.99, 101.57], 'Rasa' => [3.5, 101.63],
        'Rawang' => [3.32, 101.58], 'Sabak Bernam' => [3.77, 100.99], 'Salak Tinggi' => [2.81, 101.74],
        'Sekinchan' => [3.51, 101.1], 'Selayang' => [3.25, 101.67], 'Semenyih' => [2.95, 101.84],
        'Sepang' => [2.69, 101.75], 'Serdang' => [3.03, 101.72], 'Serendah' => [3.36, 101.6],
        'Seri Kembangan' => [3.03, 101.72], 'Setia Alam' => [3.1, 101.46], 'Shah Alam' => [3.09, 101.53],
        'Subang Jaya' => [3.04, 101.58], 'Sungai Ayer Tawar' => [3.77, 100.99], 'Sungai Besar' => [3.67, 100.99],
        'Sungai Buloh' => [3.21, 101.56], 'Sungai Long' => [3.05, 101.77], 'Sungai Pelek' => [2.65, 101.7],
        'Taman Melawati' => [3.21, 101.75], 'Tanjong Karang' => [3.42, 101.18], 'Tanjong Sepat' => [2.66, 101.56],
        'Telok Panglima Garang' => [2.91, 101.47], 'Ulu Klang' => [3.18, 101.77], 'Ulu Yam' => [3.45, 101.64],
    ],
    'Terengganu' => [
        'Ajil' => [5.08, 103.09], 'Al-Muktafi Billah Shah' => [4.61, 103.21], 'Ayer Puteh' => [4.25, 103.42],
        'Bandar Permaisuri' => [5.52, 102.75], 'Batu Rakit' => [5.37, 103.02], 'Bukit Besi' => [4.61, 103.21],
        'Bukit Payong' => [5.33, 103.14], 'Ceneh' => [4.25, 103.42], 'Chalok' => [5.52, 102.75],
        'Chukai' => [4.25, 103.42], 'Dungun' => [4.78, 103.42], 'Gong Badak' => [5.37, 103.02],
        'Jerteh' => [5.73, 102.49], 'Kampung Raja' => [5.83, 102.56], 'Kemaman' => [4.25, 103.42],
        'Kemasek' => [4.43, 103.45], 'Kerteh' => [4.51, 103.45], 'Ketengah Jaya' => [4.57, 103.32],
        'Kijal' => [4.43, 103.45], 'Kuala Berang' => [5.08, 103.09], 'Kuala Besut' => [5.83, 102.56],
        'Kuala Nerus' => [5.37, 103.02], 'Kuala Terengganu' => [5.33, 103.14], 'Marang' => [5.21, 103.21],
        'Paka' => [4.64, 103.44], 'Pulau Redang' => [5.78, 103.02], 'Seberang Takir' => [5.33, 103.14],
        'Setiu' => [5.52, 102.75], 'Sungai Tong' => [5.52, 102.75], 'Wakaf Tapai' => [5.33, 103.14],
    ],
    'Kuala Lumpur' => [
        '' => [3.14, 101.69], 'Ampang Hilir' => [3.15, 101.75], 'Bandar Menjalara' => [3.2, 101.63],
        'Bandar Tasik Selatan' => [3.08, 101.71], 'Bandar Tun Razak' => [3.09, 101.72], 'Bangsar' => [3.13, 101.67],
        'Bangsar South' => [3.11, 101.67], 'Brickfields' => [3.13, 101.68], 'Bukit Bintang' => [3.15, 101.71],
        'Bukit Damansara' => [3.15, 101.65], 'Bukit Jalil' => [3.05, 101.68], 'Bukit Tunku' => [3.17, 101.68],
        'Cheras' => [3.1, 101.73], 'Chow Kit' => [3.17, 101.7], 'City Centre' => [3.15, 101.7],
        'Datuk Keramat' => [3.17, 101.73], 'Desa ParkCity' => [3.19, 101.63], 'Desa Petaling' => [3.08, 101.71],
        'Jalan Ipoh' => [3.18, 101.69], 'Jalan Klang Lama' => [3.1, 101.67], 'Jinjang' => [3.21, 101.66],
        'Kampung Baru' => [3.17, 101.7], 'Kepong' => [3.21, 101.64], 'KL Sentral' => [3.13, 101.69],
        'KLCC' => [3.16, 101.71], 'Kuchai Lama' => [3.08, 101.69], 'Lembah Pantai' => [3.11, 101.67],
        'Mid Valley City' => [3.12, 101.68], 'Mont Kiara' => [3.17, 101.65], 'Pantai Dalam' => [3.1, 101.67],
        'Pudu' => [3.13, 101.72], 'Salak Selatan' => [3.1, 101.7], 'Segambut' => [3.18, 101.67],
        'Sentul' => [3.18, 101.68], 'Seputeh' => [3.12, 101.68], 'Setapak' => [3.19, 101.71],
        'Setiawangsa' => [3.18, 101.74], 'Sri Hartamas' => [3.16, 101.65], 'Sri Petaling' => [3.07, 101.69],
        'Sungai Besi' => [3.06, 101.71], 'Sungai Penchala' => [3.16, 101.63], 'Taman Connaught' => [3.08, 101.74],
        'Taman Desa' => [3.11, 101.69], 'Taman Maluri' => [3.13, 101.73], 'Taman Melati' => [3.22, 101.72],
        'Taman OUG' => [3.07, 101.68], 'Taman Tun Dr Ismail' => [3.15, 101.63], 'Titiwangsa' => [3.18, 101.7],
        'Wangsa Maju' => [3.2, 101.74],
    ],
    'Labuan' => ['' => [5.28, 115.24]],
    'Putrajaya' => ['' => [2.94, 101.69]],
];

// What most people look for, so it is offered first: the capitals
const MAIN_PLACES = [
    'Kuala Lumpur', 'George Town, Penang', 'Johor Bahru, Johor', 'Ipoh, Perak', 'Shah Alam, Selangor', 'Melaka City, Melaka',
    'Seremban, Negeri Sembilan', 'Kuantan, Pahang', 'Kuching, Sarawak', 'Kota Kinabalu, Sabah', 'Kota Bharu, Kelantan',
    'Kuala Terengganu, Terengganu', 'Alor Setar, Kedah', 'Kangar, Perlis', 'Putrajaya', 'Labuan',
];

// Where an address is, or null for an old account with a city that isn't in the list
function townCentre(string $state, string $city): ?array
{
    return TOWN_CENTRES[$state][$city] ?? TOWN_CENTRES[$state][''] ?? null;
}

// Every place that somebody can choose: ["Kuala Lumpur" => [latitude, longitude], "George Town,
// Penang" => ..., ...]
function knownPlaces(): array
{
    static $places = [];
    if (!$places) {
        $places = array_flip(MAIN_PLACES);   // in this order, and their centres come now
        foreach (STATES + FEDERAL_TERRITORIES as $state => $cities) {
            if (isset(TOWN_CENTRES[$state][''])) {
                $places[$state] = TOWN_CENTRES[$state][''];
            }
            foreach ($cities as $city) {
                $places["$city, $state"] = townCentre($state, $city);
            }
        }
    }
    return $places;
}

// The place of an address as the list has it, or '' if there is none like that
function placeCalled(string $name): string
{
    foreach ($name === '' ? [] : array_keys(knownPlaces()) as $place) {
        if (strcasecmp($place, $name) === 0) {
            return $place;
        }
    }
    return '';
}

// In kilometres, as the crow flies
function kilometres(array $from, array $to): float
{
    [$north, $east] = [deg2rad($to[0] - $from[0]), deg2rad($to[1] - $from[1])];
    return 6371 * hypot($north, $east * cos(deg2rad(($from[0] + $to[0]) / 2)));
}
