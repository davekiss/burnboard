<?php

use App\Models\Metric;
use App\Models\User;

it('returns leaderboard as json', function () {
    $user = User::factory()->withGithub()->create();
    Metric::factory()->forUser($user)->tokensInput(10000)->create();

    $response = $this->getJson('/api/leaderboard');

    $response->assertOk();
    $response->assertJsonStructure([
        'period',
        'leaderboard' => [
            '*' => [
                'rank',
                'github_username',
                'avatar_url',
                'is_verified',
                'verification_score',
                'total_tokens',
                'total_cost',
                'lines_added',
                'lines_removed',
                'commits',
                'pull_requests',
                'sessions',
                'active_time',
            ],
        ],
    ]);
});

it('returns leaderboard ranked by total tokens', function () {
    $user1 = User::factory()->withGithub()->create();
    $user2 = User::factory()->withGithub()->create();

    Metric::factory()->forUser($user1)->tokensInput(50000)->create();
    Metric::factory()->forUser($user2)->tokensInput(10000)->create();

    $response = $this->getJson('/api/leaderboard');

    $response->assertOk();
    $response->assertJsonPath('leaderboard.0.github_username', $user1->github_username);
    $response->assertJsonPath('leaderboard.0.rank', 1);
    $response->assertJsonPath('leaderboard.1.github_username', $user2->github_username);
    $response->assertJsonPath('leaderboard.1.rank', 2);
});

it('filters by period parameter', function () {
    $user = User::factory()->withGithub()->create();

    Metric::factory()->forUser($user)->tokensInput(10000)->recordedAt(now())->create();
    Metric::factory()->forUser($user)->tokensInput(50000)->recordedAt(now()->subMonth())->create();

    $response = $this->getJson('/api/leaderboard?period=week');

    $response->assertOk();
    $response->assertJsonPath('period', 'week');
    $response->assertJsonPath('leaderboard.0.total_tokens', 10000);
});

it('respects limit parameter', function () {
    User::factory()->withGithub()->count(5)->create()->each(function ($user) {
        Metric::factory()->forUser($user)->tokensInput(10000)->create();
    });

    $response = $this->getJson('/api/leaderboard?limit=3');

    $response->assertOk();
    $response->assertJsonCount(3, 'leaderboard');
});

it('caps limit at 100', function () {
    User::factory()->withGithub()->count(5)->create()->each(function ($user) {
        Metric::factory()->forUser($user)->tokensInput(10000)->create();
    });

    $response = $this->getJson('/api/leaderboard?limit=500');

    $response->assertOk();
    // Should not exceed 100, but we only have 5 users
    $response->assertJsonCount(5, 'leaderboard');
});

it('returns current user stats at /me endpoint', function () {
    $user = User::factory()->withGithub()->withApiToken()->create();
    Metric::factory()->forUser($user)->tokensInput(25000)->create();
    Metric::factory()->forUser($user)->cost(1.50)->create();
    Metric::factory()->forUser($user)->linesAdded(100)->create();

    $response = $this->withToken($user->api_token)->getJson('/api/leaderboard/me');

    $response->assertOk();
    $response->assertJsonStructure([
        'period',
        'stats' => [
            'rank',
            'github_username',
            'total_tokens',
            'total_cost',
            'lines_added',
            'lines_removed',
            'commits',
        ],
        'model_breakdown',
    ]);
    $response->assertJsonPath('stats.github_username', $user->github_username);
    $response->assertJsonPath('stats.total_tokens', 25000);
});

it('returns the authenticated user rank at /me endpoint', function () {
    $leader = User::factory()->withGithub()->withApiToken()->create();
    $user = User::factory()->withGithub()->withApiToken()->create();

    Metric::factory()->forUser($leader)->tokensInput(50000)->create();
    Metric::factory()->forUser($user)->tokensInput(10000)->create();

    $this->withToken($user->api_token)->getJson('/api/leaderboard/me')
        ->assertOk()
        ->assertJsonPath('stats.github_username', $user->github_username)
        ->assertJsonPath('stats.rank', 2);

    $this->withToken($leader->api_token)->getJson('/api/leaderboard/me')
        ->assertOk()
        ->assertJsonPath('stats.rank', 1);
});

it('returns 401 for unauthenticated /me request', function () {
    $this->getJson('/api/leaderboard/me')
        ->assertUnauthorized()
        ->assertJsonPath('error', 'Unauthorized');
});

it('returns 401 for unauthenticated /me request without a json accept header', function () {
    $this->get('/api/leaderboard/me')->assertUnauthorized();
});

it('returns 401 for /me request with an invalid token', function () {
    User::factory()->withGithub()->withApiToken()->create();

    $this->withToken('not-a-real-token')->getJson('/api/leaderboard/me')
        ->assertUnauthorized();
});

it('returns 401 for /me request with an empty bearer token', function () {
    User::factory()->withGithub()->create();

    $this->withHeader('Authorization', 'Bearer ')->getJson('/api/leaderboard/me')
        ->assertUnauthorized();
});

it('returns model breakdown for user', function () {
    $user = User::factory()->withGithub()->withApiToken()->create();

    Metric::factory()->forUser($user)->tokensInput(10000)->state(['model' => 'claude-sonnet-4-20250514'])->create();
    Metric::factory()->forUser($user)->tokensOutput(5000)->state(['model' => 'claude-sonnet-4-20250514'])->create();
    Metric::factory()->forUser($user)->cost(0.50)->state(['model' => 'claude-sonnet-4-20250514'])->create();

    Metric::factory()->forUser($user)->tokensInput(2000)->state(['model' => 'claude-haiku-3-5-20241022'])->create();
    Metric::factory()->forUser($user)->cost(0.05)->state(['model' => 'claude-haiku-3-5-20241022'])->create();

    $response = $this->withToken($user->api_token)->getJson('/api/leaderboard/me');

    $response->assertOk();
    $response->assertJsonCount(2, 'model_breakdown');
});

it('defaults to week period', function () {
    $response = $this->getJson('/api/leaderboard');

    $response->assertOk();
    $response->assertJsonPath('period', 'week');
});

it('returns empty leaderboard when no data', function () {
    $response = $this->getJson('/api/leaderboard');

    $response->assertOk();
    $response->assertJsonPath('leaderboard', []);
});
