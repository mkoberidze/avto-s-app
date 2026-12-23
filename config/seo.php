<?php

/*
 * Search-engine copy for the storefront. Server-rendered into the page head,
 * the HTML snapshot and the JSON-LD (App\Services\Seo).
 *
 * The site is Georgian-only. English words that people in Georgia actually
 * say and type (CCTV, IP კამერა, NVR, smart lock) are written into the
 * Georgian copy, not added as a separate English translation.
 *
 * `topics` ties the feed's category ids to the words people search for, in
 * Georgian, English and Georgian written in Latin letters. They feed:
 * - category titles (`label`), meta descriptions and the intro paragraph of
 *   the topic's own categories (not their subcategories, so intros are not
 *   duplicated down the tree);
 * - storefront search: a query matching a term also finds the topic's
 *   categories (e.g. "shlagbaumi" finds the barriers).
 * Category ids come from the Neotech feed; a topic applies to the listed
 * categories and everything below them.
 */

return [
    'site_name' => 'SENTRA',

    'home_title' => 'SENTRA — ვიდეოკამერები, CCTV, ჭკვიანი საკეტები და შლაგბაუმები საქართველოში',

    'home_description' => 'უსაფრთხოების სისტემები თბილისსა და მთელ საქართველოში: IP კამერები და CCTV, NVR ჩამწერები, ჭკვიანი საკეტები (smart lock), შლაგბაუმები, დომოფონები, სიგნალიზაცია და დაშვების სისტემები.',

    'catalog_title' => 'პროდუქციის კატალოგი — კამერები, საკეტები, შლაგბაუმები',

    'catalog_description' => 'უსაფრთხოების მოწყობილობების კატალოგი ფასებით ლარში: IP კამერები, NVR/DVR ჩამწერები, ჭკვიანი საკეტები, შლაგბაუმები, სიგნალიზაცია და ქსელური მოწყობილობები.',

    'brands_title' => 'ბრენდები — Hikvision, AJAX, EZVIZ და სხვა',

    'brands_description' => 'უსაფრთხოების მოწყობილობების ბრენდები SENTRA-ზე: Hikvision, Hiwatch, AJAX, EZVIZ, ZKTeco, FAAC და სხვა. იხილეთ თითოეული ბრენდის პროდუქცია და ფასები.',

    /*
     * Brand values in the feed that are not a brand: no brand page, no
     * Brand in JSON-LD, not added to titles.
     */
    'ignored_brands' => ['NO_Name', 'No Name', 'NoName'],

    'pages' => [
        'about' => [
            'title' => 'ჩვენ შესახებ — უსაფრთხოების სისტემების მომწოდებელი',
            'description' => 'SENTRA ქართულ ბაზარს აწვდის სანდო უსაფრთხოების სისტემებს და ტექნიკურ მხარდაჭერას: CCTV კამერები, ჭკვიანი საკეტები, შლაგბაუმები და დაშვების სისტემები.',
        ],
        'contact' => [
            'title' => 'კონტაქტი — SENTRA, თბილისი',
            'description' => 'დაგვიკავშირდით უსაფრთხოების სისტემის შერჩევისა და შეკვეთისთვის: ვიდეოკამერები, სიგნალიზაცია, შლაგბაუმები. თბილისი, საქართველო.',
        ],
    ],

    'topics' => [
        'cameras' => [
            'categories' => [32, 33],
            'label' => 'ვიდეოკამერები და CCTV',
            'terms' => [
                'კამერა', 'კამერები', 'ვიდეოკამერა', 'ვიდეოთვალი', 'სათვალთვალო კამერა', 'ვიდეო მეთვალყურეობა',
                'camera', 'cameras', 'security camera', 'cctv', 'ip camera', 'surveillance',
                'kamera', 'kamerebi', 'videokamera', 'videotvali', 'satvaltvalo kamera',
            ],
            'intro' => 'ვიდეოკამერები და ვიდეო მეთვალყურეობის (CCTV) სისტემები სახლისა და ბიზნესისთვის: IP და ანალოგური კამერები, ღამის ხედვით, Hikvision, Hiwatch და სხვა ბრენდები.',
        ],
        'recorders' => [
            'categories' => [35],
            'label' => 'NVR და DVR ჩამწერები',
            'terms' => ['ჩამწერი', 'ვიდეო ჩამწერი', 'nvr', 'dvr', 'recorder', 'video recorder', 'chamtseri'],
            'intro' => 'NVR და DVR ვიდეო ჩამწერები IP და ანალოგური კამერების სისტემისთვის.',
        ],
        'smart_locks' => [
            'categories' => [170, 59],
            'label' => 'ჭკვიანი საკეტები (smart lock)',
            'terms' => [
                'ჭკვიანი საკეტი', 'ჭკვიანი საკეტები', 'ელექტრონული საკეტი', 'საკეტი', 'კოდიანი საკეტი',
                'smart lock', 'smart locks', 'electronic lock', 'door lock', 'fingerprint lock',
                'chkviani saketi', 'saketi', 'elektronuli saketi',
            ],
            'intro' => 'ჭკვიანი და ელექტრონული საკეტები (smart lock): გაღება თითის ანაბეჭდით, კოდით, ბარათით და ტელეფონით.',
        ],
        'barriers' => [
            'categories' => [69],
            'label' => 'ავტომატური შლაგბაუმები',
            'terms' => [
                'შლაგბაუმი', 'შლაგბაუმები', 'ავტომატური შლაგბაუმი', 'პარკინგის შლაგბაუმი',
                'barrier', 'barriers', 'parking barrier', 'boom barrier', 'barrier gate',
                'shlagbaumi', 'shlagbaumebi', 'shlakbaumi',
            ],
            'intro' => 'ავტომატური შლაგბაუმები და მაკომპლექტებლები ეზოს, პარკინგისა და ბიზნეს ცენტრისთვის.',
        ],
        'intercoms' => [
            'categories' => [65, 215, 217],
            'label' => 'დომოფონები',
            'terms' => ['დომოფონი', 'დომოფონები', 'ვიდეო დომოფონი', 'intercom', 'video intercom', 'domofoni', 'videodomofoni'],
            'intro' => 'აუდიო და ვიდეო დომოფონები ბინისა და კორპუსისთვის.',
        ],
        'access_control' => [
            'categories' => [66],
            'label' => 'დაშვების კონტროლის სისტემები',
            'terms' => ['დაშვების სისტემა', 'წვდომის კონტროლი', 'ტურნიკეტი', 'access control', 'turnstile', 'face recognition', 'turniketi'],
            'intro' => 'დაშვების კონტროლის (access control) სისტემები: ბარათის წამკითხველები, სახის ამომცნობი ტერმინალები, ტურნიკეტები.',
        ],
        'alarms' => [
            'categories' => [61, 155],
            'label' => 'დაცვითი სიგნალიზაცია',
            'terms' => ['სიგნალიზაცია', 'დაცვითი სიგნალიზაცია', 'alarm', 'alarm system', 'burglar alarm', 'ajax', 'signalizatsia', 'signalizacia'],
            'intro' => 'დაცვითი სიგნალიზაცია სახლისა და ოფისისთვის: დეტექტორები, პანელები, სირენები, AJAX.',
        ],
        'fire' => [
            'categories' => [77],
            'label' => 'სახანძრო სიგნალიზაცია',
            'terms' => ['სახანძრო სიგნალიზაცია', 'სახანძრო', 'fire alarm', 'smoke detector', 'sakhandzro'],
            'intro' => 'სახანძრო სიგნალიზაცია, კვამლის დეტექტორები და ხანძარქრობის სისტემები.',
        ],
        'smart_home' => [
            'categories' => [103],
            'label' => 'ჭკვიანი სახლი (smart home)',
            'terms' => ['ჭკვიანი სახლი', 'smart home', 'ezviz', 'chkviani sakhli'],
            'intro' => 'EZVIZ ჭკვიანი სახლის მოწყობილობები: Wi-Fi კამერები, კარის ზარები, საკეტები.',
        ],
    ],
];
