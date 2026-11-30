<?php

namespace Tests\Feature\User;

use App\Models\User;
use App\Validation\MemberDetailsRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use TestCase;

class MemberDetailsValidationTest extends TestCase
{
    use RefreshDatabase;

    private function details(array $overrides = []): array
    {
        return array_merge([
            'firstname' => 'New', 'preposition' => '', 'lastname' => 'Member', 'street' => 'Street', 'houseNumber' => '1',
            'city' => 'Eindhoven', 'zipcode' => '1111AA', 'country' => 'NL', 'phonenumber' => '0612345678',
            'IBAN' => 'NL02ABNA0123456789',
        ], $overrides);
    }

    private function errors(array $overrides): array
    {
        return Validator::make($this->details($overrides), MemberDetailsRules::rules())->errors()->keys();
    }

    public function test_the_full_name_may_be_at_most_100_characters()
    {
        // 45 + 18 + 45 + 2 spaces = 110, which the old sign-up limits allowed
        $this->assertSame(['lastname'], $this->errors([
            'firstname' => str_repeat('a', 45), 'preposition' => str_repeat('b', 18), 'lastname' => str_repeat('c', 45),
        ]));
        // 40 + 18 + 40 + 2 spaces = 100
        $this->assertSame([], $this->errors([
            'firstname' => str_repeat('a', 40), 'preposition' => str_repeat('b', 18), 'lastname' => str_repeat('c', 40),
        ]));
        // a long first name is fine when the rest is short
        $this->assertSame([], $this->errors(['firstname' => str_repeat('a', 90), 'lastname' => 'Short']));
    }

    public function test_lengths_count_characters_not_bytes()
    {
        // 50 + 1 + 49 = 100 characters, but 198 bytes
        $this->assertSame([], $this->errors(['firstname' => str_repeat('é', 50), 'lastname' => str_repeat('ë', 49)]));
        $this->assertSame(['lastname'], $this->errors(['firstname' => str_repeat('é', 50), 'lastname' => str_repeat('ë', 50)]));
    }

    public function test_the_address_may_be_at_most_150_characters()
    {
        $this->assertSame(['houseNumber'], $this->errors(['street' => str_repeat('s', 140), 'houseNumber' => '1234567890']));
        $this->assertSame([], $this->errors(['street' => str_repeat('s', 139), 'houseNumber' => '1234567890']));
    }

    public function test_signup_uses_the_shared_rules()
    {
        Event::fake();
        $data = array_merge($this->details([
            'firstname' => str_repeat('a', 45), 'preposition' => str_repeat('b', 18), 'lastname' => str_repeat('c', 45),
        ]), [
            'email' => 'new@esac.nl', 'emergencyNumber' => '123', 'emergencyHouseNumber' => '1', 'emergencystreet' => 'Street',
            'emergencycity' => 'Eindhoven', 'emergencyzipcode' => '1111AA', 'emergencycountry' => 'NL', 'birthDay' => '1990-01-01',
            'g-recaptcha-response' => 'True', 'incasso' => 'True', 'privacy_policy' => 'True', 'termsconditions' => 'True',
        ]);

        $this->post(route('user.signup'), $data)->assertSessionHasErrors('lastname');
        $this->assertNull(User::firstWhere('email', 'new@esac.nl'));
    }

    private function signupData(array $overrides): array
    {
        return array_merge($this->details(), [
            'email' => 'new@esac.nl', 'emergencyNumber' => '123', 'emergencyHouseNumber' => '1', 'emergencystreet' => 'Street',
            'emergencycity' => 'Eindhoven', 'emergencyzipcode' => '1111AA', 'emergencycountry' => 'NL', 'birthDay' => '1990-01-01',
            'g-recaptcha-response' => 'True', 'incasso' => 'True', 'privacy_policy' => 'True', 'termsconditions' => 'True',
        ], $overrides);
    }

    public static function arrayInputs(): array
    {
        return [
            'IBAN' => ['IBAN'],
            'first name' => ['firstname'],
            'preposition' => ['preposition'],
            'street' => ['street'],
            'house number' => ['houseNumber'],
        ];
    }

    /** @dataProvider arrayInputs */
    public function test_an_array_instead_of_text_is_a_validation_error_not_a_server_error(string $field)
    {
        Event::fake();

        $this->post(route('user.signup'), $this->signupData([$field => ['NL02ABNA0123456789']]))
            ->assertRedirect()
            ->assertSessionHasErrors($field);
        $this->assertNull(User::firstWhere('email', 'new@esac.nl'));
    }

    public function test_editing_with_an_array_as_iban_is_a_validation_error()
    {
        Event::fake();
        $admin = User::factory()->member()->create();
        $admin->roles()->attach(\Illuminate\Support\Facades\Config::get('constants.Administrator'));
        $user = User::factory()->member()->create(['IBAN' => 'NL02ABNA0123456789']);

        $this->actingAs($admin)->patch("/users/{$user->id}", $this->signupData([
            'email' => $user->email, 'kind_of_member' => 'member', 'password' => '', 'IBAN' => ['NL91ABNA0417164300'],
        ]))->assertRedirect()->assertSessionHasErrors('IBAN');
        $this->assertSame('NL02ABNA0123456789', $user->fresh()->IBAN);
    }
}
