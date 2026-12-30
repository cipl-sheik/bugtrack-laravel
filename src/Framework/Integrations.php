<?php

declare(strict_types=1);

namespace Ciplnew\BugTracking\Framework;

use Ciplnew\BugTracking\BugTrack;
use Ciplnew\BugTracking\Client;
use Throwable;

final class Integrations
{
    public static function boot(Client $client): void
    {
        $framework = Detector::detect();
        $client->setFramework($framework);

        match ($framework) {
            'laravel' => self::bootLaravel($client),
            'symfony' => self::bootSymfony($client),
            'codeigniter4' => self::bootCodeIgniter4($client),
            'codeigniter3' => self::bootCodeIgniter3($client),
            default => null,
        };
    }

    public static function bindSymfony(object $kernel): void
    {
        $client = BugTrack::client();
        if ($client === null) {
            BugTrack::init(['framework' => 'symfony']);
            $client = BugTrack::client();
        }
        if ($client === null) {
            return;
        }

        $client->setFramework('symfony');
        if (! method_exists($kernel, 'getEventDispatcher') && ! method_exists($kernel, 'getContainer')) {
            return;
        }

        try {
            if (method_exists($kernel, 'boot')) {
                try {
                    $kernel->boot();
                } catch (Throwable $ignored) {
                }
            }

            $dispatcher = self::symfonyDispatcher($kernel);
            if (is_object($dispatcher) && method_exists($dispatcher, 'addListener') && class_exists(\Symfony\Component\HttpKernel\KernelEvents::class)) {
                $dispatcher->addListener(\Symfony\Component\HttpKernel\KernelEvents::EXCEPTION, static function (object $event): void {
                    $throwable = null;
                    if (method_exists($event, 'getThrowable')) {
                        $throwable = $event->getThrowable();
                    } elseif (method_exists($event, 'getException')) {
                        $throwable = $event->getException();
                    }
                    if ($throwable instanceof Throwable) {
                        BugTrack::captureException($throwable);
                    }
                });
                $dispatcher->addListener(\Symfony\Component\HttpKernel\KernelEvents::RESPONSE, static function (object $event): void {
                    $response = method_exists($event, 'getResponse') ? $event->getResponse() : null;
                    $status = (is_object($response) && method_exists($response, 'getStatusCode'))
                        ? (int) $response->getStatusCode()
                        : null;
                    BugTrack::captureHttpStatus($status);
                }, -128);
                $dispatcher->addListener(\Symfony\Component\HttpKernel\KernelEvents::TERMINATE, static function (object $event): void {
                    $response = method_exists($event, 'getResponse') ? $event->getResponse() : null;
                    $status = (is_object($response) && method_exists($response, 'getStatusCode'))
                        ? (int) $response->getStatusCode()
                        : null;
                    BugTrack::captureHttpStatus($status);

                    // kernel.terminate runs after the response was sent.
                    $name = null;
                    $request = method_exists($event, 'getRequest') ? $event->getRequest() : null;
                    if (is_object($request) && isset($request->attributes) && method_exists($request, 'getMethod')) {
                        $route = $request->attributes->get('_route');
                        if (is_string($route) && $route !== '') {
                            $name = strtoupper((string) $request->getMethod()).' '.$route;
                        }
                    }
                    BugTrack::client()?->finishTransaction($status, null, $name);
                });
            }
        } catch (Throwable $ignored) {
        }
    }

    private static function bootLaravel(Client $client): void
    {
        $client->setFramework('laravel');
        if (function_exists('base_path')) {
            try {
                $client->scope()->setTransaction(null);
            } catch (Throwable $ignored) {
            }
        }
    }

    private static function bootSymfony(Client $client): void
    {
        $client->setFramework('symfony');
    }

    private static function bootCodeIgniter4(Client $client): void
    {
        $client->setFramework('codeigniter4');
        if (! class_exists(\CodeIgniter\Events\Events::class)) {
            return;
        }

        try {
            \CodeIgniter\Events\Events::on('pre_system', static function (): void {
                $current = BugTrack::client();
                if ($current === null) {
                    return;
                }
                $current->setFramework('codeigniter4');
            });
            \CodeIgniter\Events\Events::on('post_system', static function (): void {
                BugTrack::captureHttpStatus(\Ciplnew\BugTracking\HttpStatus::fromFrameworkResponse());
            });
        } catch (Throwable $ignored) {
        }
    }

    private static function bootCodeIgniter3(Client $client): void
    {
        $client->setFramework('codeigniter3');
        if (function_exists('get_instance')) {
            try {
                $ci = get_instance();
                if (is_object($ci) && isset($ci->router)) {
                    $class = (string) ($ci->router->class ?? '');
                    $method = (string) ($ci->router->method ?? '');
                    if ($class !== '') {
                        BugTrack::setTransaction(strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')).' /'.$class.($method !== '' ? '/'.$method : ''));
                    }
                }
            } catch (Throwable $ignored) {
            }
        }
    }

    private static function symfonyDispatcher(object $kernel): ?object
    {
        if (method_exists($kernel, 'getContainer')) {
            $container = $kernel->getContainer();
            if (is_object($container) && method_exists($container, 'has') && $container->has('event_dispatcher')) {
                $dispatcher = $container->get('event_dispatcher');

                return is_object($dispatcher) ? $dispatcher : null;
            }
        }

        if (method_exists($kernel, 'getEventDispatcher')) {
            try {
                $dispatcher = $kernel->getEventDispatcher();

                return is_object($dispatcher) ? $dispatcher : null;
            } catch (Throwable $ignored) {
            }
        }

        return null;
    }
}
