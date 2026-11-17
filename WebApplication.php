<?php declare(strict_types=1);
/*
 * This file is part of Ender\WebAppBundle.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 */
namespace GalacticShrine\Ender\WebAppBundle;

use GalacticShrine\Ender\HttpFoundation\Request;
use GalacticShrine\Ender\HttpFoundation\Response;
use GalacticShrine\Ender\HttpKernel\HttpKernel;
use GalacticShrine\Ender\Routing\Router;
use GalacticShrine\Ender\Runtime\Runtime;
use GalacticShrine\Ender\Template\TemplateRenderer;

/** 
 * Web-only facade. Does not affect API, CLI or worker runtimes.
 * 
 * Facade uniquement pour le web. N'affecte pas les API, CLI ou runtimes de worker.
 */
final readonly class WebApplication {

    public function __construct(private Runtime $Runtime, private Router $Router, private HttpKernel $Kernel, private TemplateRenderer $Templates,) {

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

    /** @param array<string,mixed> $Variables */
    public function View(string $Name, array $Variables = [], int $StatusCode = 200): Response {

        return new Response($this->Templates->Render($Name, $Variables), $StatusCode,
            ['content-type' => 'text/html; charset=UTF-8']);
    }

    public function Handle(Request $Request): Response {
        
        return $this->Kernel->Handle($Request);
    }

    public function Terminate(): void {
        
        $this->Runtime->Terminate();
    }
}
