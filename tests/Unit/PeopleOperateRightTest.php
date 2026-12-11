<?php

declare(strict_types=1);

// T-039: the people's screen offers to operate the server only when Access says so. Without an authorizer to ask
// (a composition without Access) the answer is no — it used to be yes. With one, the answer is Access's.

require_once __DIR__.'/../../vendor/autoload.php';

use Illuminate\Http\Request;
use Larena\Access\Runtime\AccessOperationAuthorizer;
use Larena\Env\Http\Controllers\PeopleController;

function people_operate_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$rights = new class implements \Illuminate\Contracts\Config\Repository {
    /** @var array<string, mixed> */
    private array $items = ['larena-access.operations' => [
        'env.server.operate' => ['target' => 'server:host', 'required_grants' => ['operate'], 'test_grants' => ['test:system' => ['host' => ['operate']]]],
    ]];
    public function has($key): bool { return array_key_exists($key, $this->items); }
    public function get($key, $default = null): mixed { return $this->items[$key] ?? $default; }
    public function all(): array { return $this->items; }
    public function set($key, $value = null): void { $this->items[$key] = $value; }
    public function prepend($key, $value): void {}
    public function push($key, $value): void {}
};

$canOperate = static function (?AccessOperationAuthorizer $authorizer, string $actor): bool {
    $people = (new ReflectionClass(PeopleController::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(PeopleController::class, 'authorizer'))->setValue($people, $authorizer);
    $request = Request::create('https://panel.localhost/admin/people');
    $request->attributes->set('larena_access_actor', $actor);

    return (bool) (new ReflectionMethod(PeopleController::class, 'canOperate'))->invoke($people, $request);
};

people_operate_assert($canOperate(null, 'test:system') === false, 'without an authorizer nobody operates the server');
$authorizer = new AccessOperationAuthorizer($rights, 'testing');
people_operate_assert($canOperate($authorizer, 'test:system') === true, 'Access lets the holder operate');
people_operate_assert($canOperate($authorizer, 'test:stranger') === false, 'Access refuses anyone else');

echo "PeopleOperateRightTest passed.\n";
