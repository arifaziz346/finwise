<?php

namespace Tests\Feature;

use App\Models\Reminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_counts_reminders_by_due_state_for_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $anotherUser = User::factory()->create();
        $today = now()->toDateString();

        $this->reminder($user, 'Overdue', now()->subDay()->toDateString());
        $this->reminder($user, 'Today', $today);
        $this->reminder($user, 'Upcoming', now()->addDay()->toDateString());
        $this->reminder($user, 'Completed', now()->subDay()->toDateString(), true);
        $this->reminder($anotherUser, 'Private reminder', $today);

        $this->actingAs($user)
            ->getJson("/api/v1/reminders/summary?today={$today}")
            ->assertOk()
            ->assertExactJson([
                'total' => 4,
                'overdue' => 1,
                'today' => 1,
                'upcoming' => 1,
                'completed' => 1,
            ]);
    }

    public function test_reminder_search_matches_titles(): void
    {
        $user = User::factory()->create();
        $this->reminder($user, 'Electricity bill', now()->addDay()->toDateString());
        $this->reminder($user, 'School fee', now()->addDays(2)->toDateString());

        $this->actingAs($user)
            ->getJson('/api/v1/reminders?search=electricity')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Electricity bill')
            ->assertJsonPath('meta.total', 1);
    }

    private function reminder(User $user, string $title, string $dueDate, bool $isPaid = false): Reminder
    {
        return Reminder::create([
            'user_id' => $user->id,
            'title' => $title,
            'due_date' => $dueDate,
            'is_paid' => $isPaid,
        ]);
    }
}
