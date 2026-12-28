<?php

namespace App\Exports;

use App\Repositories\UserRepository;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class UsersExport implements FromCollection, WithTitle, WithHeadings, ShouldAutoSize
{
    private const COLUMNS = [
        'id', 'email', 'firstname', 'preposition', 'lastname', 'street', 'houseNumber', 'city', 'zipcode', 'country',
        'phonenumber', 'phonenumber_alt', 'emergencyNumber', 'emergencyHouseNumber', 'emergencystreet', 'emergencycity',
        'emergencyzipcode', 'emergencycountry', 'emergencyname', 'emergencyrelation', 'birthDay', 'kind_of_member', 'IBAN', 'incasso', 'remark', 'created_at',
    ];

    private $userRepository;

    public function __construct(UserRepository $userRepository)
    {
        $this->userRepository = $userRepository;
    }

    /**
     * @return \Illuminate\Support\Collection
     */
    public function collection()
    {
        $activeUsers = $this->userRepository->getCurrentUsers(['*'], ['certificates']);
        $exportData = [];
        foreach ($activeUsers as $user) {
            $data = $user->toArray();
            $row = [];
            foreach (self::COLUMNS as $column) {
                $row[$column] = $data[$column] ?? null;
            }
            $row['certificates'] = $user->getCertificationsAbbreviations();
            $exportData[] = $row;
        }

        return new Collection($exportData);
    }

    /**
     * @return string
     */
    public function title(): string
    {
        return 'Active members';
    }

    /**
     * @return array
     */
    public function headings(): array
    {
        return [
            "#",
            'Email address',
            'First name',
            'Preposition',
            'Last name',
            'Street',
            'House number',
            'City',
            'Postal code',
            'Country',
            'Phone number',
            'Alternative phone number',
            'Emergency phone number',
            'Emergency house number',
            'Emergency street',
            'Emergency city',
            'Emergency postal code',
            'Emergency country',
            'Emergency contact name',
            'Emergency contact relationship',
            'Birthdate',
            'Kind of member',
            'IBAN',
            'Accept Automatic Collection',
            'Remarks',
            'User created at',
            'Certificates',
        ];
    }
}
