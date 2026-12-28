<?php

namespace Tests\Feature\User;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use TestCase;

/** IBANs are stored without spaces and in capitals, and checked at sign-up as well. */
class IbanFormatTest extends TestCase
{
    use RefreshDatabase;

    private function signupData(string $iban): array
    {
        return [
            'email' => 'new@esac.nl', 'firstname' => 'New', 'lastname' => 'Member', 'street' => 'Street',
            'houseNumber' => '1', 'city' => 'Eindhoven', 'zipcode' => '1111AA', 'country' => 'NL',
            'phonenumber' => '123456789', 'emergencyNumber' => '123456789', 'emergencyHouseNumber' => '1',
            'emergencystreet' => 'Street', 'emergencycity' => 'Eindhoven', 'emergencyzipcode' => '1111AA',
            'emergencycountry' => 'NL', 'emergencyname' => 'Initial', 'emergencyrelation' => 'Father',
            'birthDay' => '1990-01-01', 'IBAN' => $iban,
            'g-recaptcha-response' => 'True', 'incasso' => 'True', 'privacy_policy' => 'True', 'termsconditions' => 'True',
        ];
    }

    public function test_the_model_stores_the_iban_without_spaces_in_capitals()
    {
        Event::fake();
        $user = User::factory()->create(['IBAN' => ' nl02 abna 0123 4567 89 ']);

        $this->assertSame('NL02ABNA0123456789', $user->fresh()->IBAN);
    }

    public static function pastedSpaces(): array
    {
        return [
            'no-break space' => ["NL02\u{00A0}ABNA\u{00A0}0123\u{00A0}4567\u{00A0}89"],
            'narrow no-break space' => ["NL02\u{202F}ABNA\u{202F}0123\u{202F}4567\u{202F}89"],
            'tab and newline' => ["NL02\tABNA 0123\n4567 89"],
        ];
    }

    /** @dataProvider pastedSpaces */
    public function test_an_iban_pasted_with_other_spaces_is_normalized(string $iban)
    {
        $this->assertSame('NL02ABNA0123456789', User::normalizeIban($iban));
    }

    public function test_an_iban_with_invalid_utf8_is_refused()
    {
        $this->assertSame('', User::normalizeIban("nl02 abna\xFF 0123 4567 89"));

        Event::fake();
        $this->post(route('user.signup'), $this->signupData("nl02 abna\xFF 0123 4567 89"))->assertSessionHasErrors('IBAN');
        $this->assertNull(User::firstWhere('email', 'new@esac.nl'));
    }

    public function test_signup_accepts_an_iban_pasted_with_no_break_spaces()
    {
        Event::fake();

        $this->post(route('user.signup'), $this->signupData("NL02\u{00A0}ABNA\u{00A0}0123\u{00A0}4567\u{00A0}89"))
            ->assertSessionHasNoErrors();

        $this->assertSame('NL02ABNA0123456789', User::firstWhere('email', 'new@esac.nl')->IBAN);
    }

    public function test_the_iban_can_be_emptied()
    {
        Event::fake();
        $user = User::factory()->create();
        $user->IBAN = null;
        $user->save();

        $this->assertNull($user->fresh()->IBAN);
    }

    public function test_signup_accepts_an_iban_with_spaces_and_lowercase()
    {
        Event::fake();

        $this->post(route('user.signup'), $this->signupData('nl02 abna 0123 4567 89'))->assertSessionHasNoErrors();

        $this->assertSame('NL02ABNA0123456789', User::firstWhere('email', 'new@esac.nl')->IBAN);
    }

    public function test_signup_refuses_an_invalid_iban()
    {
        Event::fake();

        $this->post(route('user.signup'), $this->signupData('123456789'))->assertSessionHasErrors('IBAN');

        $this->assertNull(User::firstWhere('email', 'new@esac.nl'));
    }
}
