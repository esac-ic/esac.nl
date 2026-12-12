<?php

namespace Tests\Unit\Eboekhouden;

use App\CustomClasses\Eboekhouden\AmbiguousRelationException;
use App\CustomClasses\Eboekhouden\EboekhoudenFacade;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use TestCase;

class UniqueRelationTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_members_cannot_be_linked_to_the_same_relation()
    {
        User::withoutEvents(fn () => User::factory()->member()->create(['eboekhouden_id' => 74977946]));
        $other = User::withoutEvents(fn () => User::factory()->member()->create());

        $this->expectException(UniqueConstraintViolationException::class);
        $other->forceFill(['eboekhouden_id' => 74977946])->saveQuietly();
    }

    public function test_many_members_can_be_unlinked()
    {
        User::withoutEvents(fn () => User::factory()->member()->count(3)->create(['eboekhouden_id' => null]));

        $this->assertSame(3, User::whereNull('eboekhouden_id')->count());
    }

    public function test_linking_a_relation_another_sync_just_linked_fails_with_a_clear_error()
    {
        $first = User::withoutEvents(fn () => User::factory()->member()->create(['eboekhouden_id' => 74977946]));
        $second = User::withoutEvents(fn () => User::factory()->member()->create());
        $link = new \ReflectionMethod(EboekhoudenFacade::class, 'link');

        try {
            $link->invoke($this->app->make(EboekhoudenFacade::class), $second, 74977946);
            $this->fail('linking a relation twice should fail');
        } catch (AmbiguousRelationException $e) {
            $this->assertStringContainsString("linked to {$first->getName()} (user {$first->id}) at the same moment", $e->getMessage());
        }
        $this->assertNull($second->eboekhouden_id);
        $this->assertNull($second->fresh()->eboekhouden_id);
    }
}
