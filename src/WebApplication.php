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

use GalacticShrine\Ender\EventDispatcher\EventDispatcher;
use GalacticShrine\Ender\HttpFoundation\Request;
use GalacticShrine\Ender\HttpFoundation\Response;
use GalacticShrine\Ender\HttpKernel\Event\ResponseCreatedEvent;
use GalacticShrine\Ender\HttpKernel\HttpKernel;
use GalacticShrine\Ender\Routing\Router;
use GalacticShrine\Ender\Runtime\Runtime;
use GalacticShrine\Ender\Template\TemplateRenderer;
use GalacticShrine\Translation\Contracts\TranslatorInterface;

/**
 * [EN] Access to the HTTP kernel, router and renderer of a web application.
 * [FR] Accès au noyau HTTP, au routeur et au rendu d'une application Web.
 */
final readonly class WebApplication {

    public function __construct(
        private Runtime $Runtime,
        private Router $Router,
        private HttpKernel $Kernel,
        private TemplateRenderer $Templates,
        private ?string $TemplatesDirectory = null,
    ) {
    }

    public function Runtime(): Runtime {

        return $this->Runtime;
    }

    public function Router(): Router {

        return $this->Router;
    }

    public function Kernel(): HttpKernel {

        return $this->Kernel;
    }

    public function Templates(): TemplateRenderer {

        return $this->Templates;
    }

    /**
     * [EN] Enable at boot for a production web application.
     * [FR] À activer au démarrage d'une application Web en production.
     */
    public function EnablePublicErrorPages(): void {

        $Services = $this->Runtime->Services();
        $Services->Get(EventDispatcher::class)->AddListener(
            ResponseCreatedEvent::class,
            new PublicErrorPages(
                $this->Templates,
                $Services->Get(TranslatorInterface::class),
                $this->Kernel,
                $this->TemplatesDirectory,
            ),
            100,
        );
    }

    /**
     * @param array<string, mixed> $Variables [EN] Context passed to the template renderer.
     *                                        [FR] Contexte transmis au moteur de rendu.
     */
    public function View(string $Name, array $Variables = [], int $StatusCode = 200): Response {

        return new Response(
            $this->Templates->Render($Name, $Variables),
            $StatusCode,
            ['content-type' => 'text/html; charset=UTF-8'],
        );
    }

    public function Handle(Request $Request): Response {

        return $this->Kernel->Handle($Request);
    }

    public function Terminate(): void {

        $this->Runtime->Terminate();
    }
}
