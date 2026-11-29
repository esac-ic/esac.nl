<?php

namespace App\Validation;

use App\Rules\MaxCombinedLength;
use Intervention\Validation\Rules\Iban;

/**
 * Validation of the member details that are synced to e-Boekhouden, shared by the sign-up form
 * and the user edit form so the two can't drift apart again. The limits are e-Boekhouden's
 * (https://api.e-boekhouden.nl/openapi/v1.json, relation fields) and count characters, not bytes.
 */
class MemberDetailsRules
{
    /** e-Boekhouden's maximum length of the relation name, made from first name, preposition and last name. */
    public const NAME_MAX = 100;
    /** e-Boekhouden's maximum length of the address, made from street and house number. */
    public const ADDRESS_MAX = 150;

    /** @return array<string, array> */
    public static function rules(): array
    {
        return [
            'firstname' => ['required', 'max:' . self::NAME_MAX],
            'preposition' => ['nullable', 'max:' . self::NAME_MAX],
            'lastname' => [
                'required', 'max:' . self::NAME_MAX,
                new MaxCombinedLength(['firstname', 'preposition', 'lastname'], self::NAME_MAX, 'name'),
            ],
            'street' => ['required', 'max:' . self::ADDRESS_MAX],
            'houseNumber' => [
                'required', 'max:' . self::ADDRESS_MAX,
                new MaxCombinedLength(['street', 'houseNumber'], self::ADDRESS_MAX, 'address'),
            ],
            'city' => ['required', 'max:50'],
            'zipcode' => ['required', 'max:50'],
            'country' => ['required', 'max:50'],
            'phonenumber' => ['required', 'max:50'],
            'IBAN' => ['required', 'max:50', new Iban()],
        ];
    }
}
