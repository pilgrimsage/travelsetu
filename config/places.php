<?php

/*
|--------------------------------------------------------------------------
| Places by name
|--------------------------------------------------------------------------
| In small letters. They tell where a trip goes, and that decides which papers
| the travellers need and whether TCS is collected. App\Services\Trips\Destinations
| reads the lists from top to bottom. A place in none of them counts as abroad,
| so a person has a look at it. Add what your agencies sell and is missing here.
*/

return [
    // Everyone needs a passport there, and mostly a visa.
    'abroad' => [
        'afghanistan', 'albania', 'algeria', 'andorra', 'angola', 'antarctica', 'argentina', 'armenia', 'aruba', 'australia', 'austria', 'azerbaijan', 'bahamas', 'bahrain', 'bangladesh', 'barbados', 'belarus', 'belgium', 'belize', 'benin',
        'bolivia', 'bosnia', 'botswana', 'brazil', 'brunei', 'bulgaria', 'burkina faso', 'burma', 'burundi', 'cambodia', 'cameroon', 'canada', 'cape verde', 'chad', 'chile', 'china', 'colombia', 'comoros', 'congo', 'costa rica', 'croatia', 'cuba',
        'curacao', 'cyprus', 'czech republic', 'czechia', 'denmark', 'djibouti', 'dominica', 'dominican republic', 'ecuador', 'egypt', 'el salvador', 'eritrea', 'estonia', 'eswatini', 'ethiopia', 'fiji', 'finland', 'france', 'french polynesia',
        'gabon', 'gambia', 'georgia', 'germany', 'ghana', 'gibraltar', 'greece', 'greenland', 'grenada', 'guadeloupe', 'guatemala', 'guinea', 'guyana', 'haiti', 'holland', 'honduras', 'hong kong', 'hungary', 'iceland', 'indonesia', 'iran', 'iraq',
        'ireland', 'israel', 'italy', 'ivory coast', 'jamaica', 'japan', 'jordan', 'kazakhstan', 'kenya', 'kiribati', 'korea', 'kosovo', 'kuwait', 'kyrgyzstan', 'laos', 'latvia', 'lebanon', 'lesotho', 'liberia', 'libya', 'liechtenstein', 'lithuania',
        'luxembourg', 'macao', 'macau', 'macedonia', 'madagascar', 'malawi', 'malaysia', 'maldives', 'mali', 'malta', 'mauritania', 'mauritius', 'mexico', 'micronesia', 'moldova', 'monaco', 'mongolia', 'montenegro', 'morocco', 'mozambique', 'myanmar',
        'namibia', 'netherlands', 'new caledonia', 'new zealand', 'nicaragua', 'niger', 'nigeria', 'norway', 'oman', 'pakistan', 'palau', 'palestine', 'panama', 'paraguay', 'peru', 'philippines', 'poland', 'portugal', 'puerto rico', 'qatar',
        'reunion island', 'romania', 'russia', 'rwanda', 'saint lucia', 'samoa', 'san marino', 'saudi', 'saudi arabia', 'senegal', 'serbia', 'seychelles', 'sierra leone', 'singapore', 'slovakia', 'slovenia', 'solomon islands', 'somalia', 'south africa',
        'spain', 'sri lanka', 'sudan', 'suriname', 'sweden', 'swiss alps', 'switzerland', 'syria', 'tahiti', 'taiwan', 'tajikistan', 'tanzania', 'thailand', 'tibet', 'timor', 'togo', 'tonga', 'trinidad', 'tunisia', 'turkey', 'turkiye', 'türkiye', 'turkmenistan',
        'uae', 'uganda', 'uk', 'ukraine', 'united arab emirates', 'britain', 'england', 'scotland', 'united kingdom', 'usa', 'america', 'united states', 'uruguay', 'uzbekistan', 'vanuatu', 'vatican', 'venezuela', 'vietnam', 'yemen', 'zambia', 'zimbabwe',
        // Regions
        'africa', 'arctic', 'balkans', 'baltics', 'caribbean', 'central asia', 'europe', 'middle east', 'scandinavia', 'south east asia', 'southeast asia',
        // Asia
        'almaty', 'angkor wat', 'baku', 'bali', 'bangkok', 'batam', 'batumi', 'beijing', 'bentota', 'bintan', 'bishkek', 'boracay', 'bukhara', 'cebu', 'chiang mai', 'chiang rai', 'colombo', 'da nang', 'dhaka', 'gabala', 'galle', 'genting', 'gili islands',
        'ha long', 'halong', 'hanoi', 'ho chi minh', 'hoi an', 'hua hin', 'jakarta', 'jeju', 'kailash manasarovar', 'kailash mansarovar', 'kandy', 'karachi', 'koh samui', 'kota kinabalu', 'krabi', 'kuala lumpur', 'kyoto', 'lahore', 'langkawi',
        'lombok', 'luang prabang', 'maafushi', 'mandalay', 'manila', 'nha trang', 'nusa penida', 'nuwara eliya', 'osaka', 'palawan', 'pattaya', 'penang', 'phi phi', 'phu quoc', 'phuket', 'samarkand', 'sapa', 'sentosa', 'seoul', 'shanghai', 'siem reap',
        'taipei', 'tashkent', 'tbilisi', 'tokyo', 'ubud', 'yangon', 'yerevan',
        // The Gulf, the Middle East and Africa
        'abu dhabi', 'antalya', 'aswan', 'beirut', 'bodrum', 'cairo', 'cape town', 'cappadocia', 'casablanca', 'doha', 'dubai', 'fujairah', 'hajj', 'hurghada', 'istanbul', 'jeddah', 'jerusalem', 'johannesburg', 'kilimanjaro', 'kruger', 'luxor', 'maasai mara',
        'madinah', 'makkah', 'marrakech', 'marrakesh', 'masai mara', 'mecca', 'medina', 'mombasa', 'muscat', 'nairobi', 'pamukkale', 'petra', 'ras al khaimah', 'riyadh', 'salalah', 'serengeti', 'sharjah', 'sharm el sheikh', 'tel aviv', 'umrah', 'victoria falls', 'zanzibar',
        // Europe
        'amalfi', 'amsterdam', 'athens', 'barcelona', 'berlin', 'bruges', 'brussels', 'budapest', 'copenhagen', 'crete', 'disneyland', 'dublin', 'dubrovnik', 'edinburgh', 'florence', 'frankfurt', 'geneva', 'hallstatt', 'helsinki', 'ibiza', 'innsbruck',
        'interlaken', 'jungfrau', 'krakow', 'lapland', 'lisbon', 'london', 'lucerne', 'madrid', 'milan', 'moscow', 'munich', 'murmansk', 'mykonos', 'oslo', 'paris', 'porto', 'prague', 'reykjavik', 'petersburg', 'rome', 'rovaniemi', 'salzburg',
        'santorini', 'sicily', 'stockholm', 'tromso', 'tuscany', 'venice', 'vienna', 'warsaw', 'zermatt', 'zurich',
        // America, Australia and the Pacific
        'alaska', 'auckland', 'banff', 'bora bora', 'brisbane', 'buenos aires', 'cairns', 'cancun', 'chicago', 'galapagos', 'gold coast', 'havana', 'hawaii', 'las vegas', 'los angeles', 'machu picchu', 'melbourne', 'miami', 'montreal', 'new york', 'niagara',
        'orlando', 'patagonia', 'perth', 'queenstown', 'rio de janeiro', 'rotorua', 'san francisco', 'sydney', 'tasmania', 'toronto', 'vancouver',
    ],

    // An Indian traveller shows an ID card and gets a permit. It is abroad all the same.
    'permit' => [
        'bhutan', 'bumthang', 'gangtey', 'haa valley', 'paro', 'phobjikha', 'phuentsholing', 'punakha', 'thimphu',
        'annapurna', 'chitwan', 'everest', 'janakpur', 'kathmandu', 'lumbini', 'muktinath', 'mustang', 'nagarkot', 'nepal', 'pokhara',
    ],

    'india' => [
        'bharat', 'india', 'north east', 'northeast',
        // States and union territories
        'andaman', 'andhra', 'arunachal', 'assam', 'bihar', 'chandigarh', 'chhattisgarh', 'daman', 'delhi', 'diu', 'goa', 'gujarat', 'haryana', 'himachal', 'jammu', 'jharkhand', 'karnataka', 'kashmir', 'kerala', 'ladakh', 'lakshadweep',
        'madhya pradesh', 'maharashtra', 'manipur', 'meghalaya', 'mizoram', 'nagaland', 'nicobar', 'odisha', 'orissa', 'puducherry', 'punjab', 'rajasthan', 'sikkim', 'tamil nadu', 'tamilnadu', 'telangana', 'tripura', 'uttar pradesh', 'uttarakhand', 'west bengal',
        // The mountains
        'adi kailash', 'almora', 'amarnath', 'auli', 'badrinath', 'bir billing', 'char dham', 'chardham', 'chopta', 'dalhousie', 'dehradun', 'dharamsala', 'dharamshala', 'do dham', 'gangotri', 'gulmarg', 'haridwar', 'hemkund', 'jibhi', 'kargil', 'kasauli', 'kasol',
        'katra', 'kaza', 'kedarnath', 'khajjiar', 'kinnaur', 'kufri', 'kullu', 'lansdowne', 'leh', 'manali', 'mcleodganj', 'mukteshwar', 'mussoorie', 'nainital', 'nubra', 'pahalgam', 'pangong', 'ranikhet', 'rishikesh', 'shimla', 'sonamarg', 'spiti', 'srinagar',
        'tirthan', 'vaishno devi', 'valley of flowers', 'yamunotri', 'zanskar',
        // The north and the west
        'agra', 'ahmedabad', 'ajanta', 'ajmer', 'alibaug', 'allahabad', 'amritsar', 'ayodhya', 'bhuj', 'bikaner', 'bombay', 'corbett', 'dwarka', 'ellora', 'gir', 'golden triangle', 'jaipur', 'jaisalmer', 'jodhpur', 'khandala', 'kutch', 'lonavala', 'lucknow',
        'mahabaleshwar', 'matheran', 'mathura', 'mount abu', 'mumbai', 'nashik', 'panchgani', 'prayagraj', 'pune', 'pushkar', 'rann', 'ranthambore', 'sariska', 'shirdi', 'somnath', 'statue of unity', 'udaipur', 'varanasi', 'vrindavan',
        // The middle and the east
        'bandhavgarh', 'bhopal', 'bhubaneswar', 'bodh gaya', 'bodhgaya', 'calcutta', 'cherrapunji', 'darjeeling', 'digha', 'gangtok', 'gwalior', 'havelock', 'indore', 'kalimpong', 'kanha', 'kaziranga', 'khajuraho', 'kolkata', 'konark', 'kurseong', 'lachen',
        'lachung', 'majuli', 'nathula', 'neil island', 'orchha', 'pachmarhi', 'pelling', 'pench', 'port blair', 'puri', 'shantiniketan', 'shillong', 'sundarban', 'sundarbans', 'tadoba', 'tawang', 'ujjain', 'ziro',
        // The south
        'alappuzha', 'alleppey', 'araku', 'auroville', 'bangalore', 'bengaluru', 'chennai', 'chikmagalur', 'chikkamagaluru', 'cochin', 'coimbatore', 'coonoor', 'coorg', 'gokarna', 'hampi', 'hyderabad', 'kabini', 'kanchipuram', 'kanyakumari', 'kochi', 'kodaikanal',
        'kovalam', 'kumarakom', 'madurai', 'mahabalipuram', 'munnar', 'mysore', 'mysuru', 'ooty', 'pondicherry', 'rameshwaram', 'srisailam', 'thanjavur', 'thekkady', 'thiruvananthapuram', 'tirupati', 'trivandrum', 'varkala', 'vizag', 'wayanad', 'yercaud',
    ],
];
