<?php

/*
|--------------------------------------------------------------------------
| Holidays and festivals shown on the calendar
|--------------------------------------------------------------------------
| 'every_year' entries use MM-DD and never move.
| 'dated' entries use a full date. Festivals that follow the moon move each
| year, so add the next year's dates here once they are published. Set 'sure'
| to false until the date is official and the calendar marks it "tentative".
|
| 2027 dates were checked on 23 December 2026 against officeholidays.com,
| qppstudio.net, Singapore's Ministry of Manpower and the festival list of the
| Association of Bhutanese Tour Operators.
|
| kind: holiday (offices shut) or festival (hotels fill up)
*/

return [
    'BT' => [
        'name' => 'Bhutan',
        'every_year' => [
            ['on' => '02-21', 'to' => '02-23', 'name' => "King's Birthday", 'kind' => 'holiday', 'note' => 'National holiday, 3 days. Dzongs are busy.'],
            ['on' => '11-01', 'name' => "King's Coronation Day", 'kind' => 'holiday', 'note' => 'Offices and permit desks are shut.'],
            ['on' => '11-11', 'name' => 'Constitution Day', 'kind' => 'holiday', 'note' => 'Offices are shut. The Black-necked Crane Festival is held in Gangtey.'],
            ['on' => '12-17', 'name' => 'National Day', 'kind' => 'holiday', 'note' => 'Offices and banks are shut across the country.'],
        ],
        'dated' => [
            ['on' => '2026-01-02', 'name' => 'Winter Solstice (Nyilo)', 'kind' => 'holiday', 'note' => 'Offices are shut. Permit desks are slow.'],
            ['on' => '2026-03-29', 'to' => '2026-04-02', 'name' => 'Paro Tshechu', 'kind' => 'festival', 'note' => 'The biggest festival. Paro hotels sell out about 3 months ahead.'],
            ['on' => '2026-09-21', 'to' => '2026-09-23', 'name' => 'Thimphu Tshechu', 'kind' => 'festival', 'note' => 'Thimphu is full. Book rooms early.'],
            ['on' => '2026-09-24', 'to' => '2026-09-26', 'name' => 'Gangtey Tshechu', 'kind' => 'festival', 'note' => 'Phobjikha valley has very few beds.'],
            ['on' => '2026-10-18', 'to' => '2026-10-21', 'name' => 'Jakar Tshechu', 'kind' => 'festival', 'note' => 'Bumthang is a small town and books out fast.'],
            ['on' => '2027-01-02', 'name' => 'Winter Solstice (Nyilo)', 'kind' => 'holiday', 'note' => 'Offices are shut. Permit desks are slow.'],
            ['on' => '2027-02-07', 'to' => '2027-02-08', 'name' => 'Losar (New Year)', 'kind' => 'holiday', 'sure' => false, 'note' => 'Families travel home. Guides and drivers are hard to find.'],
            ['on' => '2027-02-16', 'to' => '2027-02-18', 'name' => 'Punakha Tshechu', 'kind' => 'festival', 'sure' => false, 'note' => 'Punakha hotels fill up. Reconfirm before a non-refundable booking.'],
            ['on' => '2027-03-18', 'to' => '2027-03-22', 'name' => 'Paro Tshechu', 'kind' => 'festival', 'sure' => false, 'note' => 'The biggest festival. Paro hotels sell out about 3 months ahead.'],
            ['on' => '2027-05-20', 'name' => "Lord Buddha's Parinirvana", 'kind' => 'holiday', 'sure' => false, 'note' => 'Offices are shut. No alcohol or meat is sold.'],
            ['on' => '2027-06-13', 'name' => 'Birth of Guru Rinpoche', 'kind' => 'holiday', 'sure' => false, 'note' => 'Religious holiday. Monasteries are crowded.'],
            ['on' => '2027-08-06', 'name' => 'First Sermon of Lord Buddha', 'kind' => 'holiday', 'sure' => false, 'note' => 'Offices are shut.'],
            ['on' => '2027-09-23', 'name' => 'Blessed Rainy Day', 'kind' => 'holiday', 'sure' => false, 'note' => 'Offices are shut.'],
            ['on' => '2027-10-10', 'to' => '2027-10-12', 'name' => 'Thimphu Tshechu', 'kind' => 'festival', 'sure' => false, 'note' => 'Thimphu is full. Book rooms early.'],
            ['on' => '2027-10-13', 'to' => '2027-10-15', 'name' => 'Gangtey Tshechu', 'kind' => 'festival', 'sure' => false, 'note' => 'Phobjikha valley has very few beds.'],
            ['on' => '2027-11-06', 'to' => '2027-11-09', 'name' => 'Jakar Tshechu', 'kind' => 'festival', 'sure' => false, 'note' => 'Bumthang is a small town and books out fast.'],
            ['on' => '2027-11-20', 'name' => 'Descending Day of Lord Buddha', 'kind' => 'holiday', 'sure' => false, 'note' => 'Offices are shut.'],
        ],
    ],
    'IN' => [
        'name' => 'India',
        'every_year' => [
            ['on' => '01-26', 'name' => 'Republic Day', 'kind' => 'holiday', 'note' => 'National holiday and a common travel window.'],
            ['on' => '05-01', 'name' => 'Labour Day', 'kind' => 'holiday', 'note' => 'Holiday in many states.'],
            ['on' => '08-15', 'name' => 'Independence Day', 'kind' => 'holiday', 'note' => 'Peak demand for short trips.'],
            ['on' => '10-02', 'name' => 'Gandhi Jayanti', 'kind' => 'holiday', 'note' => 'National holiday.'],
            ['on' => '12-25', 'name' => 'Christmas', 'kind' => 'holiday', 'note' => 'Peak season. Book 2 to 3 months ahead.'],
        ],
        'dated' => [
            ['on' => '2026-03-04', 'name' => 'Holi', 'kind' => 'festival', 'note' => 'Long weekend demand. Book flights early.'],
            ['on' => '2026-09-14', 'name' => 'Ganesh Chaturthi', 'kind' => 'festival', 'note' => 'Travel from West India slows.'],
            ['on' => '2026-10-20', 'name' => 'Dussehra', 'kind' => 'festival', 'note' => 'The peak booking season starts.'],
            ['on' => '2026-11-08', 'name' => 'Diwali', 'kind' => 'festival', 'note' => 'The biggest travel week of the year. Rates peak.'],
            ['on' => '2027-03-10', 'name' => 'Eid al-Fitr', 'kind' => 'festival', 'sure' => false, 'note' => 'The date depends on the moon.'],
            ['on' => '2027-03-22', 'name' => 'Holi', 'kind' => 'festival', 'note' => 'Celebrated on 23 March in some states. Long weekend demand.'],
            ['on' => '2027-09-04', 'name' => 'Ganesh Chaturthi', 'kind' => 'festival', 'note' => 'Travel from West India slows.'],
            ['on' => '2027-10-09', 'name' => 'Dussehra', 'kind' => 'festival', 'note' => 'The peak booking season starts.'],
            ['on' => '2027-10-29', 'name' => 'Diwali', 'kind' => 'festival', 'note' => 'The biggest travel week of the year. Rates peak.'],
        ],
    ],
    'NP' => [
        'name' => 'Nepal',
        'every_year' => [
            ['on' => '02-19', 'name' => 'Democracy Day', 'kind' => 'holiday', 'note' => 'Public holiday.'],
            ['on' => '09-20', 'name' => 'Constitution Day', 'kind' => 'holiday', 'note' => 'Public holiday.'],
        ],
        'dated' => [
            ['on' => '2026-10-20', 'name' => 'Dashain', 'kind' => 'festival', 'note' => 'The country slows for about 10 days. Staff are on leave.'],
            ['on' => '2026-11-08', 'name' => 'Tihar', 'kind' => 'festival', 'note' => 'Heavy travel inside the country.'],
            ['on' => '2027-04-14', 'name' => 'Nepali New Year', 'kind' => 'holiday', 'note' => 'Public holiday.'],
            ['on' => '2027-10-06', 'to' => '2027-10-12', 'name' => 'Dashain', 'kind' => 'festival', 'sure' => false, 'note' => 'The country slows for about 10 days. Staff are on leave.'],
            ['on' => '2027-10-29', 'to' => '2027-10-31', 'name' => 'Tihar', 'kind' => 'festival', 'sure' => false, 'note' => 'Heavy travel inside the country.'],
        ],
    ],
    'TH' => [
        'name' => 'Thailand',
        'every_year' => [
            ['on' => '04-13', 'to' => '04-15', 'name' => 'Songkran', 'kind' => 'festival', 'note' => 'Water festival. Hotels and flights are at their peak.'],
            ['on' => '05-04', 'name' => 'Coronation Day', 'kind' => 'holiday', 'note' => 'Public holiday.'],
            ['on' => '12-05', 'name' => 'King Bhumibol Memorial Day', 'kind' => 'holiday', 'note' => 'Public holiday.'],
            ['on' => '12-31', 'name' => "New Year's Eve", 'kind' => 'holiday', 'note' => 'Peak rates.'],
        ],
        'dated' => [
            ['on' => '2027-02-21', 'to' => '2027-02-22', 'name' => 'Makha Bucha', 'kind' => 'holiday', 'note' => 'Bars and alcohol sales are closed for the day.'],
            ['on' => '2027-05-20', 'name' => 'Visakha Bucha', 'kind' => 'holiday', 'note' => 'Bars and alcohol sales are closed for the day.'],
            ['on' => '2027-07-19', 'to' => '2027-07-20', 'name' => 'Asahna Bucha and Buddhist Lent', 'kind' => 'holiday', 'note' => 'Bars and alcohol sales are closed.'],
        ],
    ],
    'AE' => [
        'name' => 'UAE',
        'every_year' => [
            ['on' => '12-02', 'to' => '12-03', 'name' => 'National Day', 'kind' => 'holiday', 'note' => 'Public holiday, 2 days.'],
        ],
        'dated' => [
            ['on' => '2027-03-09', 'to' => '2027-03-11', 'name' => 'Eid al-Fitr', 'kind' => 'festival', 'sure' => false, 'note' => 'Long holiday. Demand jumps. The date depends on the moon.'],
            ['on' => '2027-05-15', 'to' => '2027-05-18', 'name' => 'Arafah Day and Eid al-Adha', 'kind' => 'festival', 'sure' => false, 'note' => 'Offices are shut. The date depends on the moon.'],
        ],
    ],
    'SG' => [
        'name' => 'Singapore',
        'every_year' => [
            ['on' => '08-09', 'name' => 'National Day', 'kind' => 'holiday', 'note' => 'Public holiday.'],
        ],
        'dated' => [
            ['on' => '2026-02-17', 'to' => '2026-02-18', 'name' => 'Chinese New Year', 'kind' => 'festival', 'note' => 'Travel peaks across the region.'],
            ['on' => '2026-11-08', 'name' => 'Deepavali', 'kind' => 'festival', 'note' => 'Public holiday.'],
            ['on' => '2027-02-06', 'to' => '2027-02-07', 'name' => 'Chinese New Year', 'kind' => 'festival', 'note' => 'Travel peaks across the region.'],
            ['on' => '2027-03-10', 'name' => 'Hari Raya Puasa', 'kind' => 'holiday', 'note' => 'Public holiday.'],
            ['on' => '2027-05-17', 'name' => 'Hari Raya Haji', 'kind' => 'holiday', 'note' => 'Public holiday.'],
            ['on' => '2027-05-20', 'name' => 'Vesak Day', 'kind' => 'holiday', 'note' => 'Public holiday.'],
            ['on' => '2027-10-28', 'name' => 'Deepavali', 'kind' => 'festival', 'note' => 'Public holiday.'],
        ],
    ],
];
