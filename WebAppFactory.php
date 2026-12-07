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
use GalacticShrine\Odyssey\Cache\FilesystemCompilationCache;
use GalacticShrine\Ender\EventDispatcher\EventDispatcher;
use GalacticShrine\Ender\HttpKernel\Event\ResponseCreatedEvent;
use GalacticShrine\Ender\Bridge\HttpSecurity\SecurityHeadersListener;
use GalacticShrine\Ender\Bridge\HttpSecurity\SecurityHeadersMiddleware;
use GalacticShrine\Ender\HttpKernel\HttpKernel;
use GalacticShrine\Ender\OdysseyBridge\OdysseyTemplateEngine;
use GalacticShrine\Ender\Routing\Router;
use GalacticShrine\Ender\Template\TemplateEngineInterface;
use GalacticShrine\Ender\Template\TemplateRenderer;
use GalacticShrine\Ender\TextManager\TextManager;
use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Loader\FilesystemLoader;

/** 
 * Standard Ender web app: Odyssey TE is installed/registered by default.
 * 
 * Application web standard d'Ender : Odyssey TE est installé/enregistré par défaut.
 */
final class WebAppFactory {

    public static function Create(string $ProjectDirectory, string $TemplatesDirectory, bool $LoadDotEnv = true, string $Locale = 'en',
     ?string $CacheDirectory = null, string $AssetsPrefix = '/assets', ?\Closure $LocaleResolver = null,): WebApplication {

        $Runtime = FrameworkFactory::Create($ProjectDirectory, $LoadDotEnv);
        $Services = $Runtime->Services();
        $Odyssey = new Environment(
            new FilesystemLoader($TemplatesDirectory),
            CompilationCache: $CacheDirectory === null ? null : new FilesystemCompilationCache($CacheDirectory),
        );
        $Assets = new AssetManager($AssetsPrefix);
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
        $Kernel = new HttpKernel($Router, Events: $Events, Translator: $Services->Get(TranslatorInterface::class),
            Locale: $Locale, LocaleResolver: $LocaleResolver);
        // The active request supplies the locale and Odyssey still autoescapes the result.
        $Odyssey->RegisterFilter('trans', static fn (mixed $Key, string $Domain = 'messages', array $Parameters = []): string =>
            $Services->Get(TranslatorInterface::class)->Translate((string)$Key, $Parameters, $Kernel->Locale(), $Domain));
        $Headers = new SecurityHeadersMiddleware();
        $Kernel->AddMiddleware($Headers);
        $Events->AddListener(ResponseCreatedEvent::class, new SecurityHeadersListener($Headers));
        $Services->Set(Router::class, $Router);
        $Services->Set(HttpKernel::class, $Kernel);
        
        return new WebApplication($Runtime, $Router, $Kernel, $Renderer);
    }
}
