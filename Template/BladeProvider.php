<?php

namespace Roots\Sage\Template;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Container\Container as ContainerContract;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\DynamicComponent;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\ViewServiceProvider;

/**
 * Class BladeProvider
 *
 * Sage runs Blade on a bare Illuminate container, not a Laravel application. Since Laravel 12 the
 * ViewServiceProvider calls $app->terminating(), which only exists on Foundation\Application, so the
 * methods that do so are overridden here without those hooks. They only flush caches at the end of
 * a long-running process (Octane, queue workers); a WordPress request under PHP-FPM ends anyway.
 */
class BladeProvider extends ViewServiceProvider
{
    /**
     * @param ContainerContract|null $container
     * @param array|Repository       $config
     * @SuppressWarnings(PHPMD.StaticAccess)
     */
    public function __construct(?ContainerContract $container = null, $config = [])
    {
        /** @noinspection PhpParamsInspection */
        parent::__construct($container ?: Container::getInstance());

        $this->app->bindIf('config', function () use ($config) {
            return $config instanceof Repository ? $config : new Repository($config);
        }, true);
    }

    /**
     * Bind required instances for the service provider.
     */
    public function register()
    {
        $this->registerFilesystem();
        $this->registerEvents();
        $this->registerFactory();
        $this->registerViewFinder();
        $this->registerBladeCompiler();
        $this->registerEngineResolver();
    }

    /**
     * Register Filesystem
     */
    public function registerFilesystem()
    {
        $this->app->bindIf('files', Filesystem::class, true);
    }

    /**
     * Register the events dispatcher
     */
    public function registerEvents()
    {
        $this->app->bindIf('events', Dispatcher::class, true);
    }

    /**
     * Register the view environment.
     */
    public function registerFactory()
    {
        $this->app->singleton('view', function ($app) {
            $factory = $this->createFactory($app['view.engine.resolver'], $app['view.finder'], $app['events']);
            $factory->setContainer($app);
            $factory->share('app', $app);

            return $factory;
        });
    }

    /**
     * Register the view finder implementation.
     */
    public function registerViewFinder()
    {
        $this->app->bindIf('view.finder', function ($app) {
            $config = $this->app['config'];
            $paths = $config['view.paths'];
            $namespaces = $config['view.namespaces'] ?? [];
            $finder = new FileViewFinder($app['files'], $paths);
            array_map([$finder, 'addNamespace'], array_keys($namespaces), $namespaces);
            return $finder;
        }, true);
    }

    /**
     * Register the Blade compiler implementation.
     */
    public function registerBladeCompiler()
    {
        $this->app->singleton('blade.compiler', function ($app) {
            $config = $app['config'];

            $compiler = new BladeCompiler(
                $app['files'],
                $config['view.compiled'],
                '',
                $config['view.cache'] ?? true,
                $config['view.compiled_extension'] ?? 'php',
                $config['view.check_cache_timestamps'] ?? true
            );
            $compiler->component('dynamic-component', DynamicComponent::class);

            return $compiler;
        });
    }

    /**
     * Register the Blade engine implementation.
     *
     * @param \Illuminate\View\Engines\EngineResolver $resolver
     */
    public function registerBladeEngine($resolver)
    {
        $resolver->register('blade', function () {
            return new CompilerEngine($this->app->make('blade.compiler'), $this->app->make('files'));
        });
    }
}
