<?php

/*
 * Search-engine copy for the storefront. Server-rendered into the page head,
 * the HTML snapshot and the JSON-LD (App\Services\Seo).
 *
 * `topics` ties the feed's category ids to the words people search for, in
 * Georgian, English and Georgian written in Latin letters. They feed:
 * - category titles, meta descriptions and the intro paragraph;
 * - storefront search: a query matching a term also finds the topic's
 *   categories (e.g. "shlagbaumi" finds the barriers).
 * Category ids come from the Neotech feed; a topic applies to the listed
 * categories and everything below them.
 */

return [
    'site_name' => 'SENTRA',

    'home_title' => 'SENTRA — ვიდეოკამერები, ჭკვიანი საკეტები, შლაგბაუმები საქართველოში | Security cameras, smart locks, barriers in Georgia',

    'home_description' => 'უსაფრთხოების სისტემები თბილისსა და მთელ საქართველოში: ვიდეო მეთვალყურეობა, IP კამერები, ჭკვიანი საკეტები, შლაგბაუმები, დომოფონები, სიგნალიზაცია და დაშვების სისტემები. CCTV cameras, smart locks, parking barriers and access control in Georgia.',

    'catalog_title' => 'პროდუქციის კატალოგი — კამერები, საკეტები, შლაგბაუმები | Security equipment catalog',

    'catalog_description' => 'უსაფრთხოების მოწყობილობების სრული კატალოგი ფასებით: ვიდეოკამერები, ჩამწერები, ჭკვიანი საკეტები, შლაგბაუმები, სიგნალიზაცია. Security cameras, recorders, smart locks and barriers with prices in GEL.',

    'pages' => [
        'about' => [
            'title' => 'ჩვენ შესახებ — უსაფრთხოების სისტემების მომწოდებელი | About SENTRA',
            'description' => 'SENTRA ქართულ ბაზარს აწვდის სანდო უსაფრთხოების სისტემებს და ტექნიკურ მხარდაჭერას: კამერები, საკეტები, შლაგბაუმები. Security systems supplier in Georgia.',
        ],
        'contact' => [
            'title' => 'კონტაქტი — SENTRA, თბილისი | Contact',
            'description' => 'დაგვიკავშირდით უსაფრთხოების სისტემის შერჩევისა და მონტაჟისთვის თბილისში და საქართველოში. Contact SENTRA in Tbilisi, Georgia.',
        ],
    ],

    'topics' => [
        'cameras' => [
            'categories' => [32, 33],
            'label' => 'ვიდეოკამერები / Security cameras',
            'terms' => [
                'კამერა', 'კამერები', 'ვიდეოკამერა', 'ვიდეოთვალი', 'სათვალთვალო კამერა', 'ვიდეო მეთვალყურეობა',
                'camera', 'cameras', 'security camera', 'cctv', 'ip camera', 'surveillance',
                'kamera', 'kamerebi', 'videokamera', 'videotvali', 'satvaltvalo kamera',
            ],
            'intro' => 'ვიდეოკამერები და ვიდეო მეთვალყურეობის სისტემები სახლისა და ბიზნესისთვის: IP და ანალოგური კამერები, ღამის ხედვით. CCTV and IP security cameras in Georgia.',
        ],
        'recorders' => [
            'categories' => [35],
            'label' => 'ჩამწერები NVR / DVR',
            'terms' => ['ჩამწერი', 'ვიდეო ჩამწერი', 'nvr', 'dvr', 'recorder', 'video recorder', 'chamtseri'],
            'intro' => 'NVR და DVR ვიდეო ჩამწერები კამერების სისტემისთვის. Network and digital video recorders.',
        ],
        'smart_locks' => [
            'categories' => [170, 59],
            'label' => 'ჭკვიანი საკეტები / Smart locks',
            'terms' => [
                'ჭკვიანი საკეტი', 'ჭკვიანი საკეტები', 'ელექტრონული საკეტი', 'საკეტი', 'კოდიანი საკეტი',
                'smart lock', 'smart locks', 'electronic lock', 'door lock', 'fingerprint lock',
                'chkviani saketi', 'saketi', 'elektronuli saketi',
            ],
            'intro' => 'ჭკვიანი და ელექტრონული საკეტები: თითის ანაბეჭდით, კოდით, ბარათით და ტელეფონით გაღება. Smart door locks in Georgia.',
        ],
        'barriers' => [
            'categories' => [69],
            'label' => 'შლაგბაუმები / Parking barriers',
            'terms' => [
                'შლაგბაუმი', 'შლაგბაუმები', 'ავტომატური შლაგბაუმი', 'პარკინგის შლაგბაუმი',
                'barrier', 'barriers', 'parking barrier', 'boom barrier', 'barrier gate',
                'shlagbaumi', 'shlagbaumebi', 'shlakbaumi',
            ],
            'intro' => 'ავტომატური შლაგბაუმები და მაკომპლექტებლები ეზოს, პარკინგისა და ბიზნეს ცენტრისთვის. Automatic parking and boom barriers in Georgia.',
        ],
        'intercoms' => [
            'categories' => [65, 215, 217],
            'label' => 'დომოფონები / Intercoms',
            'terms' => ['დომოფონი', 'დომოფონები', 'ვიდეო დომოფონი', 'intercom', 'video intercom', 'domofoni', 'videodomofoni'],
            'intro' => 'აუდიო და ვიდეო დომოფონები ბინისა და კორპუსისთვის. Video intercoms and door phones.',
        ],
        'access_control' => [
            'categories' => [66],
            'label' => 'დაშვების სისტემები / Access control',
            'terms' => ['დაშვების სისტემა', 'წვდომის კონტროლი', 'ტურნიკეტი', 'access control', 'turnstile', 'face recognition', 'turniketi'],
            'intro' => 'დაშვების კონტროლის სისტემები: ბარათის წამკითხველები, სახის ამომცნობი ტერმინალები, ტურნიკეტები. Access control systems.',
        ],
        'alarms' => [
            'categories' => [61, 155],
            'label' => 'სიგნალიზაცია / Alarm systems',
            'terms' => ['სიგნალიზაცია', 'დაცვითი სიგნალიზაცია', 'alarm', 'alarm system', 'burglar alarm', 'ajax', 'signalizatsia', 'signalizacia'],
            'intro' => 'დაცვითი სიგნალიზაცია სახლისა და ოფისისთვის: დეტექტორები, პანელები, სირენები, AJAX. Burglar alarm systems.',
        ],
        'fire' => [
            'categories' => [77],
            'label' => 'სახანძრო სისტემები / Fire alarm',
            'terms' => ['სახანძრო სიგნალიზაცია', 'სახანძრო', 'fire alarm', 'smoke detector', 'sakhandzro'],
            'intro' => 'სახანძრო სიგნალიზაცია და ხანძარქრობის სისტემები. Fire alarm and fire safety systems.',
        ],
        'smart_home' => [
            'categories' => [103],
            'label' => 'ჭკვიანი სახლი / Smart home',
            'terms' => ['ჭკვიანი სახლი', 'smart home', 'ezviz', 'chkviani sakhli'],
            'intro' => 'EZVIZ ჭკვიანი სახლის მოწყობილობები: Wi-Fi კამერები, ზარები, საკეტები. EZVIZ smart home devices.',
        ],
    ],
];
