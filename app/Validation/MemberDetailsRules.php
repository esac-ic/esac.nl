<?php

namespace App\Validation;

use App\Models\User;
use App\Rules\MaxCombinedLength;
use Closure;
use Illuminate\Http\Request;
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

    /**
     * Prevent manual tempering with data
     */
    private static function text(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (!is_scalar($value)) {
                $fail("The {$attribute} field must be text.");
            }
        };
    }

    /** Call before validating with rules(): the IBAN is validated as it will be stored, without spaces and in capitals. */
    public static function prepare(Request $request): void
    {
        if ($request->filled('IBAN') && is_string($request->input('IBAN'))) {
            $request->merge(['IBAN' => User::normalizeIban($request->input('IBAN'))]);
        }
    }

    /** @return array<string, array> */
    public static function rules(): array
    {
        return [
            'firstname' => [self::text(), 'required', 'max:' . self::NAME_MAX],
            'preposition' => [self::text(), 'nullable', 'max:' . self::NAME_MAX],
            'lastname' => [
                self::text(), 'required', 'max:' . self::NAME_MAX,
                new MaxCombinedLength(['firstname', 'preposition', 'lastname'], self::NAME_MAX, 'name'),
            ],
            'street' => [self::text(), 'required', 'max:' . self::ADDRESS_MAX],
            'houseNumber' => [
                self::text(), 'required', 'max:' . self::ADDRESS_MAX,
                new MaxCombinedLength(['street', 'houseNumber'], self::ADDRESS_MAX, 'address'),
            ],
            'city' => [self::text(), 'required', 'max:50'],
            'zipcode' => [self::text(), 'required', 'max:50'],
            'country' => [self::text(), 'required', 'max:50'],
            'phonenumber' => [self::text(), 'required', 'max:50'],
            'IBAN' => ['bail', self::text(), 'required', 'max:50', new Iban()],
        ];
    }
}
