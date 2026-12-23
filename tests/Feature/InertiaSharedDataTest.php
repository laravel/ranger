<?php

use Laravel\Ranger\Collectors\InertiaSharedData;
use Laravel\Ranger\Components\InertiaSharedData as InertiaSharedDataComponent;

beforeEach(function () {
    $this->collector = app(InertiaSharedData::class);
});

it('collects all inertia middleware classes', function () {
    $sharedData = $this->collector->collect();

    expect($sharedData)->toHaveCount(3);
});

it('creates shared data components with correct structure', function () {
    $sharedData = $this->collector->collect();

    expect($sharedData->first())->toBeInstanceOf(InertiaSharedDataComponent::class);
});

it('sets withAllErrors to false when property is not overridden', function () {
    $sharedData = $this->collector->collect();

    $component = $sharedData->first(
        fn (InertiaSharedDataComponent $c) => $c->withAllErrors === false
    );

    expect($component)->toBeInstanceOf(InertiaSharedDataComponent::class);
});

it('sets withAllErrors to true when property is set to true', function () {
    $sharedData = $this->collector->collect();

    $component = $sharedData->first(
        fn (InertiaSharedDataComponent $c) => $c->withAllErrors === true
    );

    expect($component)->toBeInstanceOf(InertiaSharedDataComponent::class);
});

it('leaves the errors to Inertia, which types them itself', function () {
    $component = $this->collector->collect()->first(
        fn (InertiaSharedDataComponent $c) => array_key_exists('flash', $c->data->value)
    );

    expect(array_keys($component->data->value))->toBe(['auth', 'flash']);
});

it('adds what is shared outside the middleware, which any page may have', function () {
    $directory = sys_get_temp_dir().'/'.uniqid('shared_');
    mkdir($directory);

    file_put_contents($directory.'/ShopMiddleware.php', '<?php namespace SharedFixtures;
        class ShopMiddleware extends \Inertia\Middleware {
            public function share(\Illuminate\Http\Request $request): array { return ["shop" => ["name" => "Dune"]]; }
            public function shareOnce(\Illuminate\Http\Request $request): array { return ["countries" => fn () => ["NL"]]; }
        }');
    file_put_contents($directory.'/ShowBanner.php', '<?php namespace SharedFixtures;
        use Inertia\Inertia;
        class ShowBanner {
            public function handle($request, $next) { Inertia::share(["banner" => "Sale"]); Inertia::share("shop.open", true); return $next($request); }
        }');

    require_once $directory.'/ShopMiddleware.php';
    require_once $directory.'/ShowBanner.php';

    $this->collector->setAppPaths($directory);
    $shared = $this->collector->collect();
    $props = $shared->sole()->data->value;

    expect(array_keys($props))->toBe(['shop', 'countries', 'banner'])
        ->and($props['shop']->isOptional())->toBeFalse()
        ->and($props['countries']->isOptional())->toBeFalse()
        ->and($props['banner']->isOptional())->toBeTrue()
        ->and($props['shop']->value['name']->isOptional())->toBeFalse()
        ->and($props['shop']->value['open']->isOptional())->toBeTrue();
});
