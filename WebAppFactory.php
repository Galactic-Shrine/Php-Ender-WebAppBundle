<?php
declare(strict_types=1);
namespace GalacticShrine\Ender\WebAppBundle;

use GalacticShrine\Ender\FrameworkBundle\FrameworkFactory;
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

/** Standard Ender web app: Odyssey TE is installed/registered by default. */
final class WebAppFactory
{
    public static function Create(
        string $ProjectDirectory,
        string $TemplatesDirectory,
        bool $LoadDotenv = true,
        string $Locale = 'en',
    ): WebApplication {
        $Runtime = FrameworkFactory::Create($ProjectDirectory, $LoadDotenv);
        $Services = $Runtime->Services();
        $Odyssey = new Environment(new FilesystemLoader($TemplatesDirectory));
        // Translating a key still passes through normal HTML autoescaping.
        $Translator = $Services->Get(TextManager::class);
        $Odyssey->RegisterFilter('trans', static fn (mixed $Key, string $Domain = 'messages'): string =>
            $Translator->Translate((string)$Key, [], $Locale, $Domain));
        $Adapter = new OdysseyTemplateEngine($Odyssey);
        $Renderer = new TemplateRenderer($Adapter);
        $Services->Set(Environment::class, $Odyssey);
        $Services->Set(TemplateEngineInterface::class, $Adapter);
        $Services->Set(TemplateRenderer::class, $Renderer);

        $Router = new Router();
        $Events = $Services->Get(EventDispatcher::class);
        $Kernel = new HttpKernel($Router, Events: $Events, Translator: $Translator, Locale: $Locale);
        $Headers = new SecurityHeadersMiddleware();
        $Kernel->AddMiddleware($Headers);
        $Events->AddListener(ResponseCreatedEvent::class, new SecurityHeadersListener($Headers));
        $Services->Set(Router::class, $Router);
        $Services->Set(HttpKernel::class, $Kernel);
        return new WebApplication($Runtime, $Router, $Kernel, $Renderer);
    }
}
