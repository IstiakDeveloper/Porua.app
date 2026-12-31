<?php

namespace App\Support;

use Carbon\CarbonPeriod;

/**
 * Published holiday lists. Each entry: first day, last day, name, type, depends on the moon.
 * A new year is added here once its lists are published.
 */
final class BangladeshHolidays
{
    public const LISTS = [
        // Ministry of Public Administration, 5 November 2026, no. 05.00.0000.175.08.0008.25-105.
        // Chaitra Sankranti (13 April) is left out: it applies to the three hill districts only.
        'government-2027' => [
            'label' => 'Government holidays 2027',
            'days' => [
                ['2027-01-24', '2027-01-24', 'Shab-e-Barat', 'public', true],
                ['2027-02-21', '2027-02-21', 'Shaheed Day and International Mother Language Day', 'public', false],
                ['2027-03-05', '2027-03-05', 'Jumatul Bida', 'public', true],
                ['2027-03-07', '2027-03-07', 'Shab-e-Qadr', 'public', true],
                ['2027-03-08', '2027-03-12', 'Eid-ul-Fitr', 'public', true],
                ['2027-03-26', '2027-03-26', 'Independence Day', 'public', false],
                ['2027-04-14', '2027-04-14', 'Bangla New Year', 'public', false],
                ['2027-05-01', '2027-05-01', 'May Day', 'public', false],
                ['2027-05-15', '2027-05-20', 'Eid-ul-Azha and Buddha Purnima', 'public', true],
                ['2027-06-16', '2027-06-16', 'Ashura', 'public', true],
                ['2027-08-05', '2027-08-05', 'July Mass Uprising Day', 'public', false],
                ['2027-08-15', '2027-08-15', 'Eid-e-Miladunnabi', 'public', true],
                ['2027-08-25', '2027-08-25', 'Janmashtami', 'public', false],
                ['2027-10-09', '2027-10-10', 'Durga Puja', 'public', false],
                ['2027-11-07', '2027-11-07', 'National Revolution and Solidarity Day', 'public', false],
                ['2027-12-16', '2027-12-16', 'Victory Day', 'public', false],
                ['2027-12-25', '2027-12-25', 'Christmas Day', 'public', false],
            ],
        ],
        // Secondary and Higher Education Division, 21 December 2026, as revised on 23 December (72 days, 54 without weekends).
        'school-2027' => [
            'label' => 'Secondary school holidays 2027 (Education Ministry)',
            'days' => [
                ['2027-01-06', '2027-01-06', 'Shab-e-Meraj', 'school', true],
                ['2027-01-24', '2027-01-24', 'Shab-e-Barat', 'public', true],
                ['2027-02-11', '2027-02-11', 'Saraswati Puja', 'school', false],
                ['2027-02-20', '2027-02-20', 'Maghi Purnima', 'school', true],
                ['2027-02-21', '2027-02-21', 'Shaheed Day and International Mother Language Day', 'public', false],
                ['2027-02-24', '2027-03-07', 'Ramadan vacation', 'school', true],
                ['2027-03-08', '2027-03-12', 'Eid-ul-Fitr', 'public', true],
                ['2027-03-13', '2027-03-13', 'Eid-ul-Fitr vacation', 'school', true],
                ['2027-03-22', '2027-03-22', 'Dol Jatra', 'school', false],
                ['2027-03-26', '2027-03-26', 'Independence Day', 'public', false],
                ['2027-03-28', '2027-03-28', 'Easter Sunday', 'school', false],
                ['2027-04-12', '2027-04-12', 'Boisabi', 'school', false],
                ['2027-04-13', '2027-04-13', 'Chaitra Sankranti', 'school', false],
                ['2027-04-14', '2027-04-14', 'Bangla New Year', 'public', false],
                ['2027-05-01', '2027-05-01', 'May Day', 'public', false],
                ['2027-05-15', '2027-05-20', 'Eid-ul-Azha and Buddha Purnima', 'public', true],
                ['2027-05-21', '2027-05-27', 'Summer vacation', 'school', false],
                ['2027-06-16', '2027-06-16', 'Ashura', 'public', true],
                ['2027-07-28', '2027-07-28', 'Akheri Chahar Somba', 'school', true],
                ['2027-08-05', '2027-08-05', 'July Mass Uprising Day', 'public', false],
                ['2027-08-15', '2027-08-15', 'Eid-e-Miladunnabi', 'public', true],
                ['2027-08-25', '2027-08-25', 'Janmashtami', 'public', false],
                ['2027-09-13', '2027-09-13', 'Fateha-i-Yazdaham', 'school', true],
                ['2027-10-07', '2027-10-11', 'Durga Puja', 'school', false],
                ['2027-10-14', '2027-10-14', 'Lakshmi Puja and Prabarana Purnima', 'school', false],
                ['2027-10-28', '2027-10-28', 'Shyama Puja', 'school', false],
                ['2027-11-07', '2027-11-07', 'National Revolution and Solidarity Day', 'public', false],
                ['2027-12-14', '2027-12-15', 'Winter vacation', 'school', false],
                ['2027-12-16', '2027-12-16', 'Victory Day', 'public', false],
                ['2027-12-17', '2027-12-24', 'Winter vacation', 'school', false],
                ['2027-12-25', '2027-12-25', 'Christmas Day', 'public', false],
                ['2027-12-26', '2027-12-28', 'Winter vacation', 'school', false],
            ],
        ],
    ];

    /** @return list<array{key: string, label: string, entries: list<array>}> */
    public static function options(): array
    {
        return collect(self::LISTS)->map(fn (array $list, string $key) => [
            'key' => $key,
            'label' => $list['label'],
            'entries' => array_map(fn (array $row) => array_combine(['from', 'to', 'name', 'type', 'moon'], $row), $list['days']),
        ])->values()->all();
    }

    /**
     * @param  list<string>  $starts  first days of the wanted entries
     * @return array<string, array{name: string, type: string}> by date
     */
    public static function days(string $key, array $starts): array
    {
        $days = [];
        foreach (self::LISTS[$key]['days'] as [$from, $to, $name, $type]) {
            if (in_array($from, $starts, true)) {
                foreach (CarbonPeriod::create($from, $to) as $day) {
                    $days[$day->toDateString()] = ['name' => $name, 'type' => $type];
                }
            }
        }

        return $days;
    }
}
