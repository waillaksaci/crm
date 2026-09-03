<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Models\Activity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Activity>
 */
class ActivityFactory extends Factory
{
    /**
     * Bodies that read like something a rep would actually type, keyed by
     * the activity type they belong to.
     *
     * @var array<string, array<int, string>>
     */
    protected const BODIES = [
        'note' => [
            'Renewal budget is signed off for next quarter.',
            'They are consolidating vendors, so timing matters here.',
            'Procurement wants everything through the new portal.',
            'Champion is moving teams — need a second contact.',
            'Happy with onboarding so far, no blockers raised.',
        ],
        'call' => [
            'Ran through pricing tiers. They are weighing the mid tier.',
            'Quick check-in, nothing outstanding on their side.',
            'Left a voicemail, no response yet.',
            'Walked through the migration timeline and answered questions.',
            'Discussed the security review; they will send their template.',
        ],
        'email' => [
            'Sent the revised proposal with updated seat count.',
            'Followed up on last week thread, no reply yet.',
            'Shared the case study they asked for.',
            'Forwarded the contract to their legal team.',
            'Sent over implementation docs and a support contact.',
        ],
        'meeting' => [
            'Demo with the wider team; good questions on reporting.',
            'Kickoff call scheduled with their ops lead.',
            'Quarterly review — usage is up, expansion is possible.',
            'On-site visit to scope the rollout.',
            'Workshop to map their current process against ours.',
        ],
    ];

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = fake()->randomElement(ActivityType::cases());

        return [
            'type' => $type->value,
            'body' => fake()->randomElement(self::BODIES[$type->value]),
            'created_at' => $created = fake()->dateTimeBetween('-60 days', 'now'),
            'updated_at' => $created,
            'due_at' => null,
            'completed_at' => null,
        ];
    }

    /**
     * A follow-up that is still ahead of us.
     */
    public function upcoming(): static
    {
        return $this->state(fn (array $attributes) => [
            'due_at' => fake()->dateTimeBetween('now', '+3 weeks'),
            'completed_at' => null,
        ]);
    }

    /**
     * A follow-up whose due date has already passed.
     */
    public function overdue(): static
    {
        return $this->state(fn (array $attributes) => [
            'due_at' => fake()->dateTimeBetween('-3 weeks', '-1 day'),
            'completed_at' => null,
        ]);
    }
}
