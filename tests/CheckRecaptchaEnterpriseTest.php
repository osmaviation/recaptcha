<?php

namespace OSMAviation\Recaptcha\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use OSMAviation\Recaptcha\RecaptchaServiceProvider;
use OSMAviation\Recaptcha\Service\CheckRecaptchaEnterprise;
use PHPUnit\Framework\Attributes\Test;

class CheckRecaptchaEnterpriseTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [RecaptchaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('recaptcha.version', 'enterprise');
        $app['config']->set('recaptcha.public_key', 'site-key');
        $app['config']->set('recaptcha.enterprise.project_id', 'my-project');
        $app['config']->set('recaptcha.enterprise.api_key', 'api-key');
    }

    #[Test]
    public function it_resolves_the_enterprise_service(): void
    {
        $this->assertInstanceOf(CheckRecaptchaEnterprise::class, app('recaptcha.service'));
    }

    #[Test]
    public function it_passes_a_valid_token_with_a_matching_action_and_high_score(): void
    {
        Http::fake(['recaptchaenterprise.googleapis.com/*' => Http::response($this->assessment())]);

        $this->assertTrue(app('recaptcha.service')->check(null, 'token'));

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && $request->url() === 'https://recaptchaenterprise.googleapis.com/v1/projects/my-project/assessments?key=api-key'
                && $request['event']['token'] === 'token'
                && $request['event']['siteKey'] === 'site-key'
                && $request['event']['expectedAction'] === 'register';
        });
    }

    #[Test]
    public function it_fails_an_invalid_token(): void
    {
        Http::fake(['*' => Http::response($this->assessment(valid: false))]);

        $this->assertFalse(app('recaptcha.service')->check(null, 'token'));
    }

    #[Test]
    public function it_fails_a_mismatching_action(): void
    {
        Http::fake(['*' => Http::response($this->assessment(action: 'LOGIN'))]);

        $this->assertFalse(app('recaptcha.service')->check(null, 'token'));
    }

    #[Test]
    public function it_fails_a_score_at_or_below_the_threshold(): void
    {
        Http::fake(['*' => Http::response($this->assessment(score: 0.5))]);

        $this->assertFalse(app('recaptcha.service')->check(null, 'token'));
    }

    #[Test]
    public function it_fails_when_the_api_errors(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 403]], 403)]);

        $this->assertFalse(app('recaptcha.service')->check(null, 'token'));
    }

    #[Test]
    public function it_backs_the_recaptcha_validation_rule(): void
    {
        Http::fake(['*' => Http::response($this->assessment())]);

        $validator = validator(['g-recaptcha-response' => 'token'], ['g-recaptcha-response' => 'required|recaptcha']);

        $this->assertTrue($validator->passes());
    }

    private function assessment(bool $valid = true, string $action = 'register', float $score = 0.9): array
    {
        return [
            'tokenProperties' => ['valid' => $valid, 'action' => $action],
            'riskAnalysis' => ['score' => $score],
        ];
    }
}
