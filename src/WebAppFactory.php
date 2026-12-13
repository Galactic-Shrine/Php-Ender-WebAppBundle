<?php declare(strict_types=1);
/*
 * This file is part of Ender\WebAppBundle.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace GalacticShrine\Ender\WebAppBundle;

use GalacticShrine\Translation\Contracts\TranslatorInterface;
use GalacticShrine\Ender\FrameworkBundle\FrameworkFactory;
use GalacticShrine\Ender\Asset\AssetManager;
use GalacticShrine\Ender\Asset\AssetPublisher;
use GalacticShrine\Odyssey\Cache\FilesystemCompilationCache;
use GalacticShrine\Ender\EventDispatcher\EventDispatcher;
use GalacticShrine\Ender\HttpKernel\Event\ResponseCreatedEvent;
use GalacticShrine\Ender\Bridge\HttpSecurity\SecurityHeadersListener;
use GalacticShrine\Ender\Bridge\HttpSecurity\SecurityHeadersMiddleware;
use GalacticShrine\Ender\HttpKernel\HttpKernel;
use GalacticShrine\Ender\OdysseyBridge\OdysseyTemplateEngine;
use GalacticShrine\Ender\OdysseyBridge\ThemeContext;
use GalacticShrine\Ender\OdysseyBridge\ThemeLoader;
use GalacticShrine\Ender\Routing\Router;
use GalacticShrine\Ender\Template\TemplateEngineInterface;
use GalacticShrine\Ender\Template\TemplateRenderer;
use GalacticShrine\Ender\TextManager\TextManager;
use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Loader\ArrayLoader;
use GalacticShrine\Odyssey\Loader\FilesystemLoader;

/**
 * [EN] Assembles the standard Ender web runtime with Odyssey.
 * [FR] Assemble le runtime Web standard d'Ender avec Odyssey.
 */
final class WebAppFactory {

    /**
     * @param \Closure|null $LocaleResolver [EN] Resolves the locale of the active HTTP request.
     *                                       [FR] Résout la locale de la requête HTTP en cours.
     */
    public static function Create(
        string $ProjectDirectory,
        string $TemplatesDirectory,
        bool $LoadDotEnv = true,
        string $Locale = 'en',
        ?string $CacheDirectory = null,
        string $AssetsPrefix = '/assets',
        ?\Closure $LocaleResolver = null,
        ?ThemeContext $ThemeContext = null,
    ): WebApplication {

        $Runtime = FrameworkFactory::Create($ProjectDirectory, $LoadDotEnv);
        $Services = $Runtime->Services();
        $TemplatesRoot = realpath($TemplatesDirectory);

        $Loader = $ThemeContext === null
            ? ($TemplatesRoot === false ? new ArrayLoader() : new FilesystemLoader($TemplatesRoot))
            : new ThemeLoader($TemplatesDirectory, $ThemeContext);
        $Odyssey = new Environment(
            $Loader,
            CompilationCache: $CacheDirectory === null ? null : new FilesystemCompilationCache($CacheDirectory),
        );
        $Assets = class_exists(AssetPublisher::class)
            ? new AssetManager($AssetsPrefix, Published: (new AssetPublisher($ProjectDirectory))->Urls(), PublicLayout: true)
            : new AssetManager($AssetsPrefix);

        $Odyssey->RegisterFilter('asset', static fn (mixed $Path): string => $Assets->Url((string)$Path));
        $Services->Set(AssetManager::class, $Assets);
        $Adapter = new OdysseyTemplateEngine($Odyssey);
        $Renderer = new TemplateRenderer($Adapter);
        $Services->Set(Environment::class, $Odyssey);
        $Services->Set(TemplateEngineInterface::class, $Adapter);
        $Services->Set(TemplateRenderer::class, $Renderer);

        $Router = new Router();
        $Events = $Services->Get(EventDispatcher::class);
        $Services->Set(TranslatorInterface::class, $Services->Get(TextManager::class));
        $Kernel = new HttpKernel(
            $Router,
            Events: $Events,
            Translator: $Services->Get(TranslatorInterface::class),
            Locale: $Locale,
            LocaleResolver: $LocaleResolver,
        );

        // [EN] Use the request locale and let Odyssey escape the translated text.
        // [FR] Utilise la locale de la requête et laisse Odyssey échapper le texte traduit.
        $Odyssey->RegisterFilter('trans', static fn (mixed $Key, string $Domain = 'messages', array $Parameters = []): string =>
            $Services->Get(TranslatorInterface::class)->Translate((string) $Key, $Parameters, $Kernel->Locale(), $Domain));

        $Headers = new SecurityHeadersMiddleware();
        $Kernel->AddMiddleware($Headers);
        $Events->AddListener(ResponseCreatedEvent::class, new SecurityHeadersListener($Headers));
        $Services->Set(Router::class, $Router);
        $Services->Set(HttpKernel::class, $Kernel);

        return new WebApplication($Runtime, $Router, $Kernel, $Renderer, $TemplatesRoot === false ? $TemplatesDirectory : $TemplatesRoot);
    }
}
