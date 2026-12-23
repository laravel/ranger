<?php

use App\Enums\Status;
use App\Models\Post;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as BaseRoute;
use Illuminate\Support\Facades\Route as RouteFacade;
use Laravel\Ranger\Collectors\Enums;
use Laravel\Ranger\Collectors\Response;
use Laravel\Ranger\Components\Route;
use Laravel\Ranger\Support\RouteBindingResolver;
use Laravel\Surveyor\Types\ArrayType;
use Laravel\Surveyor\Types\NumberType;
use Laravel\Surveyor\Types\StringType;

interface AbstractRoutable extends UrlRoutable {}

function componentFor(BaseRoute $route, array $defaults = []): Route
{
    return new Route($route, collect($defaults), null, null);
}

it('accepts anything for a parameter only an explicit binding can resolve', function (Closure $action) {
    $parameter = componentFor(RouteFacade::get('/records/{record}', $action))->parameters()->first();

    expect($parameter->key)->toBeNull();
    expect(array_map(fn ($type) => $type::class, $parameter->types))->toBe([StringType::class, NumberType::class]);
})->with([
    'abstract model' => [fn (Model $record) => $record],
    'interface' => [fn (AbstractRoutable $record) => $record],
]);

it('finds the class an interface names in its Bind attribute', function () {
    app()->resolveEnvironmentUsing(app()->environment(...));

    $file = tempnam(sys_get_temp_dir(), 'bind').'.php';
    file_put_contents($file, '<?php namespace BindingFixtures;
        #[\Illuminate\Container\Attributes\Bind(Page::class)]
        interface HasSlug extends \Illuminate\Contracts\Routing\UrlRoutable {}
        class Page extends \Illuminate\Database\Eloquent\Model implements HasSlug {
            public function getRouteKeyName() { return "slug"; }
        }');
    require $file;

    expect(RouteBindingResolver::resolveTypeAndKey('BindingFixtures\HasSlug', null)[1])->toBe('slug');
});

it('still resolves a concrete model', function () {
    $parameter = componentFor(RouteFacade::get('/posts/{post}', fn (Post $post) => $post))->parameters()->first();

    expect($parameter->key)->toBe('id');
});

it('lists the values a parameter bound to an enum accepts', function () {
    $parameter = componentFor(RouteFacade::get('/statuses/{status}', fn (Status $status) => $status))->parameters()->first();

    expect($parameter->allowed)->toBe(array_column(Status::cases(), 'value'));
});

it('still describes a route when its enum cannot be collected', function () {
    app()->bind(Enums::class, fn () => throw new RuntimeException('Broken enum'));

    $parameter = componentFor(RouteFacade::get('/statuses/{status}', fn (Status $status) => $status))->parameters()->first();

    expect($parameter->name)->toBe('status')
        ->and($parameter->allowed)->toBeNull();
});

it('finds a default under the parameter name and its binding field', function () {
    $route = RouteFacade::get('/teams/{team:slug}', fn () => 'ok');

    expect(componentFor($route, ['team:slug' => 'acme'])->parameters()->first())
        ->optional->toBeTrue()
        ->default->toBe('acme')
        ->needsDefault->toBeFalse();
});

it('knows when a default has to come from the browser', function () {
    $route = RouteFacade::get('/teams/{team}', fn () => 'ok');

    expect(componentFor($route, ['team' => null])->parameters()->first())
        ->optional->toBeTrue()
        ->needsDefault->toBeTrue();
});

it('reads what a closure in a routes file answers with, unless two share a line', function () {
    $path = tempnam(sys_get_temp_dir(), 'routes_');
    file_put_contents($path, '<?php
use App\Models\Post;
return [
    fn () => ["open" => "09:00"],
    function (Post $post) {
        return response()->json(["title" => $post->title]);
    },
    [fn () => ["a" => 1], fn () => ["b" => 2]],
];');
    [$arrow, $closure, [$first]] = require $path;
    $keys = fn (Closure $action) => array_map(
        fn ($response) => array_keys($response->data instanceof ArrayType ? $response->data->value : $response->data),
        app(Response::class)->parseResponse(['uses' => $action]),
    );

    expect($keys($arrow))->toBe([['open']])
        ->and($keys($closure))->toBe([['title']])
        ->and($keys($first))->toBe([]);
});
