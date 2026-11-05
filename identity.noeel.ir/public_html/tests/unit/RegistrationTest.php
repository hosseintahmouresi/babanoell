<?php
declare(strict_types=1);

use Babanoell\Auth\Tests\Assertions;
use Babanoell\Auth\Tests\TestCase;

return new class extends TestCase {
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testPublicRegistrationRouteIsWiredToTheRegistrationController(): void
    {
        $routes = (string) file_get_contents($this->root().'/src/App/Routes.php');
        Assertions::true(str_contains($routes, "'/api/v1/auth/register'"));
        Assertions::true(str_contains($routes, 'registrationController()'));
        Assertions::true(str_contains($routes, '->register($request)'));

        $container = (string) file_get_contents($this->root().'/src/App/Container.php');
        Assertions::true(str_contains($container, 'function registrationController'));
        Assertions::true(str_contains($container, '.registration-rate-limit.json'));
    }

    public function testSelfRegistrationCanOnlyReceiveTheFixedApplicantRole(): void
    {
        $controller = (string) file_get_contents($this->root().'/src/Http/Controllers/RegistrationController.php');
        Assertions::true(str_contains($controller, "'display_name', 'mobile', 'email', 'password'"));
        Assertions::true(str_contains($controller, '$this->users->register($payload)'));

        $directory = (string) file_get_contents($this->root().'/src/Administration/UserDirectory.php');
        $start = strpos($directory, 'public function register(');
        $end = strpos($directory, 'public function replaceRoles(', $start === false ? 0 : $start);
        Assertions::true($start !== false && $end !== false && $end > $start);
        $method = substr($directory, (int) $start, (int) $end - (int) $start);
        Assertions::true(str_contains($method, "['applicant']"));
        Assertions::true(!str_contains($method, "input['roles']"));
        Assertions::true(str_contains($method, "status,password_hash"));
    }

    public function testRegistrationRateLimitUsesTheClientSourceNotTheBody(): void
    {
        $controller = (string) file_get_contents($this->root().'/src/Http/Controllers/RegistrationController.php');
        Assertions::true(str_contains($controller, "X-Forwarded-For"));
        Assertions::true(str_contains($controller, "'register'"));
        Assertions::true(str_contains($controller, 'rate_limited'));
        Assertions::true(str_contains($controller, 'FILTER_VALIDATE_IP'));
    }
};
