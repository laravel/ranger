<?php

use App\Events\BookBorrowed;
use App\Events\BookLost;
use App\Events\LibraryEvent;
use App\Events\OrderScanned;
use App\Events\OrderShipped;
use App\Events\PostCreated;
use App\Events\PostUpdated;
use App\Events\UserCreated;
use App\Events\UserUpdated;
use Laravel\Ranger\Collectors\BroadcastEvents;
use Laravel\Ranger\Components\BroadcastEvent;
use Laravel\Surveyor\Types\ArrayType;
use Laravel\Surveyor\Types\MixedType;

beforeEach(function () {
    $this->collector = app(BroadcastEvents::class);
});

describe('broadcast event collection', function () {
    it('collects broadcast events from the application', function () {
        $events = $this->collector->collect();

        expect($events)->not->toBeEmpty();
        expect($events)->toHaveCount(9);
    });

    it('finds UserCreated event', function () {
        $events = $this->collector->collect();
        $userCreated = $events->first(fn (BroadcastEvent $e) => $e->className === UserCreated::class);

        expect($userCreated)->not->toBeNull();
        expect($userCreated)->toBeInstanceOf(BroadcastEvent::class);
    });

    it('finds PostUpdated event (implementing ShouldBroadcastNow)', function () {
        $events = $this->collector->collect();
        $postUpdated = $events->first(fn (BroadcastEvent $e) => $e->className === PostUpdated::class);

        expect($postUpdated)->not->toBeNull();
        expect($postUpdated)->toBeInstanceOf(BroadcastEvent::class);
    });

    it('finds UserUpdated event', function () {
        $events = $this->collector->collect();
        $userUpdated = $events->first(fn (BroadcastEvent $e) => $e->className === UserUpdated::class);

        expect($userUpdated)->not->toBeNull();
    });

    it('finds PostCreated event', function () {
        $events = $this->collector->collect();
        $postCreated = $events->first(fn (BroadcastEvent $e) => $e->className === PostCreated::class);

        expect($postCreated)->not->toBeNull();
    });

    it('caches collection results', function () {
        $firstCall = $this->collector->getCollection();
        $secondCall = $this->collector->getCollection();

        expect($firstCall)->toBe($secondCall);
    });
});

describe('broadcast event names', function () {
    it('uses class name as default event name', function () {
        $events = $this->collector->collect();
        $userCreated = $events->first(fn (BroadcastEvent $e) => $e->className === UserCreated::class);

        expect($userCreated->name)->toBe(UserCreated::class);
    });

    it('falls back to the class name when broadcastAs has no literal to read', function () {
        $events = $this->collector->collect();
        $orderShipped = $events->first(fn (BroadcastEvent $e) => $e->className === OrderShipped::class);

        expect($orderShipped)->not->toBeNull();
        expect($orderShipped->name)->toBe(OrderShipped::class);
    });
});

describe('broadcast event data', function () {
    it('captures broadcastWith data', function () {
        $events = $this->collector->collect();
        $userCreated = $events->first(fn (BroadcastEvent $e) => $e->className === UserCreated::class);

        expect($userCreated->data)->not->toBeNull();
    });

    it('captures PostCreated broadcastWith data structure', function () {
        $events = $this->collector->collect();
        $postCreated = $events->first(fn (BroadcastEvent $e) => $e->className === PostCreated::class);

        expect($postCreated->data)->not->toBeNull();
    });
});

describe('inherited broadcast methods', function () {
    it('leaves out an abstract event, which is never dispatched', function () {
        expect($this->collector->collect()->pluck('className'))->not->toContain(LibraryEvent::class);
    });

    it('collects an event that is only created through a named constructor', function () {
        $event = $this->collector->collect()->firstWhere('className', OrderScanned::class);

        expect($event)->not->toBeNull()
            ->and($event->data->value)->toHaveKey('tag');
    });

    it('takes the name and payload from the parent that declares them', function () {
        $event = $this->collector->collect()->firstWhere('className', BookBorrowed::class);

        expect($event->name)->toBe('library.changed')
            ->and($event->data)->toBeInstanceOf(ArrayType::class)
            ->and($event->data->value)->toHaveKey('details');
    });

    it('promises no payload when the event overrides a method of the parent that builds it', function () {
        $event = $this->collector->collect()->firstWhere('className', BookLost::class);

        expect($event->name)->toBe('book.lost')
            ->and($event->data)->toBeInstanceOf(MixedType::class);
    });
});

describe('broadcast event file path', function () {
    it('sets file path on broadcast events', function () {
        $events = $this->collector->collect();
        $userCreated = $events->first(fn (BroadcastEvent $e) => $e->className === UserCreated::class);

        expect($userCreated->filePath())->toContain('UserCreated.php');
    });
});
