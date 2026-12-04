<?php

declare(strict_types=1);

namespace LiveUX\FileManager\Event;

use Closure;

final class SimpleEventDispatcher implements EventDispatcherInterface
{
    /** @var array<string, list<Closure(object): void>> */
    private array $listeners = [];

    /**
     * @param Closure(object): void $listener
     */
    public function addListener(string $eventClass, Closure $listener): void
    {
        $this->listeners[$eventClass][] = $listener;
    }

    public function dispatch(object $event): object
    {
        $class = $event::class;
        foreach ($this->listeners[$class] ?? [] as $listener) {
            $listener($event);
        }

        return $event;
    }
}
