<?php

declare(strict_types=1);

namespace TerrariZ\Event;

use ReflectionMethod;
use ReflectionNamedType;
use ReflectionObject;
use RuntimeException;
use Throwable;
use TerrariZ\Plugin\Plugin;

final class EventManager
{
    private array $handlers = [];
    private int $nextId = 0;

    /** Register public methods accepting exactly one Event-derived argument. */
    public function registerEvents(Listener $listener, Plugin $plugin): void
    {
        if (!$plugin->isEnabled()) {
            throw new RuntimeException('Cannot register listeners for a disabled plugin.');
        }
        $pending = [];
        foreach ((new ReflectionObject($listener))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || $method->isConstructor() || $method->getNumberOfParameters() !== 1) {
                continue;
            }
            $parameter = $method->getParameters()[0];
            $type = $parameter->getType();
            if (!$type instanceof ReflectionNamedType || $type->isBuiltin()
                || $parameter->isPassedByReference() || $parameter->isVariadic()
                || !is_a($type->getName(), Event::class, true)) {
                continue;
            }
            // Avoid duplicate registrations of the same listener method.
            $key = spl_object_id($listener) . ':' . $method->getName();
            foreach ($this->handlers as $registered) {
                if ($registered['plugin'] === $plugin && $registered['key'] === $key) {
                    continue 2;
                }
            }

            $attribute = $method->getAttributes(EventHandler::class)[0] ?? null;
            $options = $attribute?->newInstance() ?? new EventHandler();
            $pending[] = [
                'plugin' => $plugin,
                'key' => $key,
                'event' => $type->getName(),
                'callback' => $method->getClosure($listener),
                'priority' => $options->priority->value,
                'ignoreCancelled' => $options->ignoreCancelled,
                'order' => $this->nextId++,
            ];
        }
        foreach ($pending as $handler) {
            $this->handlers[$handler['order']] = $handler;
        }
        uasort($this->handlers, static fn (array $a, array $b): int =>
            [$a['priority'], $a['order']] <=> [$b['priority'], $b['order']]
        );
    }

    public function unregisterPlugin(Plugin $plugin): void
    {
        foreach ($this->handlers as $id => $handler) {
            if ($handler['plugin'] === $plugin) {
                unset($this->handlers[$id]);
            }
        }
    }

    public function dispatch(Event $event): void
    {
        foreach ($this->handlers as $id => $handler) {
            if (!isset($this->handlers[$id]) || !$handler['plugin']->isEnabled()
                || !is_a($event, $handler['event'])) {
                continue;
            }
            if ($handler['ignoreCancelled'] && $event instanceof Cancellable && $event->isCancelled()) {
                continue;
            }
            try {
                ($handler['callback'])($event);
            } catch (Throwable $error) {
                $handler['plugin']->getLogger()->error('Event listener failed: ' . $error->getMessage());
            }
        }
    }
}
