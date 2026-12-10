<?php

/*
|--------------------------------------------------------------------------
| Feature 10 – Complaint triage
|--------------------------------------------------------------------------
| A transparent keyword model: every keyword found in a complaint adds its weight
| to a category; the best category, an urgency and a sensitivity flag are
| suggested for a person to confirm. Keywords are given in English, in Bangla
| script and in the romanised Bangla people type into SMS. Add to the lists freely –
| nothing else has to change. An ML service (config/ml.php) can replace this model
| through its /triage endpoint; the lists stay as the fallback.
*/

return [
    // Minimum share of the total keyword score the best category must reach to be shown as "confident".
    'confident_share' => 0.6,

    // Days back in which a similar complaint counts as a repeat, and the token overlap (Jaccard) needed.
    'repeat_window_days' => 14,
    'repeat_similarity' => 0.5,

    // Categories mirror Feature 11 (GrievanceCategory) so a reviewed complaint converts 1:1.
    'categories' => [
        'assistance' => [
            'label' => 'Assistance quality / quantity',
            'default_urgency' => 'normal',
            'keywords' => [
                'rice', 'lentil', 'oil', 'ration', 'food', 'less', 'short', 'rotten', 'expired', 'spoiled', 'quality', 'quantity', 'kg', 'weight', 'bag', 'portion',
                'চাল', 'ডাল', 'তেল', 'রেশন', 'খাবার', 'কম', 'পচা', 'নষ্ট', 'ওজন', 'পরিমাণ', 'বস্তা', 'মেয়াদ',
                'chal', 'dal', 'tel', 'ration', 'khabar', 'kom', 'pocha', 'nosto', 'ojon', 'bosta',
            ],
        ],
        'exclusion' => [
            'label' => 'Exclusion from assistance',
            'default_urgency' => 'high',
            'keywords' => [
                'excluded', 'not on the list', 'left out', 'did not receive', 'didn\'t receive', 'not registered', 'no card', 'card', 'token', 'missed', 'skipped', 'no name', 'list',
                'বাদ', 'তালিকা', 'নাম নেই', 'পাইনি', 'কার্ড', 'টোকেন', 'নিবন্ধন', 'রেজিস্ট্রেশন',
                'bad', 'talika', 'nam nai', 'paini', 'card', 'token', 'pai nai',
            ],
        ],
        'shelter' => [
            'label' => 'Shelter',
            'default_urgency' => 'normal',
            'keywords' => [
                'shelter', 'roof', 'leak', 'leaking', 'tarpaulin', 'tarp', 'bamboo', 'repair', 'collapsed', 'wall', 'flooded house', 'house',
                'ঘর', 'আশ্রয়', 'ত্রিপল', 'বাঁশ', 'ছাদ', 'ভাঙা', 'ফুটো', 'মেরামত', 'দেয়াল',
                'ghor', 'tripol', 'bash', 'chad', 'bhanga', 'futo', 'meramot',
            ],
        ],
        'services' => [
            'label' => 'WASH, health and other services',
            'default_urgency' => 'normal',
            'keywords' => [
                'water', 'latrine', 'toilet', 'tap', 'tube well', 'tubewell', 'doctor', 'medicine', 'clinic', 'hospital', 'health', 'school', 'garbage', 'drain', 'light', 'solar',
                'পানি', 'কল', 'টয়লেট', 'ল্যাট্রিন', 'নলকূপ', 'ডাক্তার', 'ওষুধ', 'ক্লিনিক', 'হাসপাতাল', 'স্কুল', 'ময়লা', 'নালা', 'বাতি', 'সোলার',
                'pani', 'toilet', 'latrine', 'nolkup', 'daktar', 'oshudh', 'clinic', 'hospital', 'school', 'moyla', 'nala', 'bati',
            ],
        ],
        'staff_conduct' => [
            'label' => 'Staff conduct',
            'default_urgency' => 'high',
            'keywords' => [
                'staff', 'volunteer', 'officer', 'money', 'bribe', 'asked for', 'demanded', 'rude', 'insult', 'favour', 'favor', 'relative', 'shouted',
                'কর্মী', 'ভলান্টিয়ার', 'স্বেচ্ছাসেবক', 'অফিসার', 'টাকা', 'ঘুষ', 'দুর্ব্যবহার', 'অপমান', 'আত্মীয়', 'চিৎকার',
                'kormi', 'volunteer', 'officer', 'taka', 'ghush', 'durbyabohar', 'opoman', 'attio',
            ],
        ],
        'safety' => [
            'label' => 'Safety and protection',
            'default_urgency' => 'critical',
            'keywords' => [
                'safety', 'unsafe', 'attack', 'attacked', 'beaten', 'beat', 'threat', 'threatened', 'harass', 'harassment', 'night', 'dark', 'no light', 'theft', 'stolen', 'fire', 'violence', 'afraid', 'fear', 'child missing', 'missing', 'abuse',
                'নিরাপত্তা', 'মারধর', 'মেরেছে', 'হুমকি', 'ভয়', 'রাত', 'অন্ধকার', 'আলো নেই', 'চুরি', 'হয়রানি', 'আগুন', 'সহিংসতা', 'হারিয়ে', 'নির্যাতন',
                'nirapotta', 'mardhor', 'mereche', 'humki', 'bhoy', 'rat', 'ondhokar', 'alo nai', 'churi', 'hoyrani', 'agun', 'hariye',
            ],
        ],
        'feedback' => [
            'label' => 'Suggestion / other feedback',
            'default_urgency' => 'low',
            'keywords' => [
                'suggest', 'suggestion', 'thank', 'thanks', 'request', 'queue', 'line', 'elderly', 'separate', 'would be better', 'please consider', 'idea',
                'পরামর্শ', 'ধন্যবাদ', 'অনুরোধ', 'লাইন', 'আলাদা', 'বয়স্ক', 'ভালো হয়',
                'poramorsho', 'dhonnobad', 'onurodh', 'line', 'alada', 'boyosko', 'bhalo hoy',
            ],
        ],
    ],

    // Words that raise the urgency regardless of category.
    'urgency_keywords' => [
        'critical' => [
            'attack', 'attacked', 'beaten', 'violence', 'fire', 'missing child', 'child missing', 'injured', 'blood', 'dead', 'died', 'emergency', 'collapsed', 'drowning', 'urgent',
            'মারধর', 'মেরেছে', 'আগুন', 'হারিয়ে', 'আহত', 'রক্ত', 'মৃত', 'জরুরি', 'ধসে', 'ভেঙে পড়েছে',
            'mardhor', 'agun', 'hariye', 'ahoto', 'rokto', 'mrito', 'joruri', 'dhose',
        ],
        'high' => [
            'no food', 'nothing to eat', 'three days', 'sick', 'ill', 'pregnant', 'baby', 'disabled', 'excluded', 'no water', 'threat',
            'খাবার নেই', 'খেতে পাচ্ছি না', 'তিন দিন', 'অসুস্থ', 'গর্ভবতী', 'শিশু', 'প্রতিবন্ধী', 'পানি নেই', 'হুমকি',
            'khabar nai', 'tin din', 'osustho', 'gorbhoboti', 'shishu', 'protibondhi', 'pani nai', 'humki',
        ],
    ],

    // Categories whose complaints are restricted to management, the receiver and the assigned officer (as in Feature 11).
    'sensitive' => ['staff_conduct', 'safety'],
];
