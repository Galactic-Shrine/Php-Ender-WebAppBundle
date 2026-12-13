<?php

declare(strict_types=1);

namespace GalacticShrine\Ender\WebAppBundle;

use GalacticShrine\Ender\HttpKernel\Event\ResponseCreatedEvent;
use GalacticShrine\Ender\HttpKernel\HttpKernel;
use GalacticShrine\Ender\Template\TemplateRenderer;
use GalacticShrine\Translation\Contracts\ExceptionMessages;
use GalacticShrine\Translation\Contracts\TranslatableMessage;
use GalacticShrine\Translation\Contracts\TranslatorInterface;
use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Loader\FilesystemLoader;

/**
 * [EN] Renders a public HTML page for an eligible default HTTP error.
 * [FR] Rend une page HTML publique pour une erreur HTTP par défaut admissible.
 */
final readonly class PublicErrorPages {

    public function __construct(
        private TemplateRenderer $Templates,
        private TranslatorInterface $Translator,
        private HttpKernel $Kernel,
        private ?string $TemplatesDirectory = null,
    ) {
    }

    public function __invoke(ResponseCreatedEvent $Event): void {

        $Response = $Event->Response;
        $Status = $Response->StatusCode;
        $Type = strtolower(trim(explode(';', $Response->Header('content-type', ''), 2)[0]));
        if (!($Event->IsDefaultError ?? false) || $Status < 400 || $Status > 599
            || !in_array($Type, ['', 'text/plain', 'text/html'], true)
            || $Response->Header('content-encoding') !== null || $Response->Header('content-disposition') !== null) {

            return;
        }

        $Vary = $Response->Header('vary', '');
        $Fields = array_map('trim', explode(',', strtolower($Vary)));
        if (!in_array('*', $Fields, true) && !in_array('accept', $Fields, true)) {

            $Response = $Response->WithHeader('vary', $Vary === '' ? 'Accept' : $Vary . ', Accept');
        }
        $Event->Response = $Response;
        if (!self::PrefersHtml($Event->Request->Header('accept', ''))) {

            return;
        }

        $Locale = $this->Kernel->Locale();
        $Message = ExceptionMessages::Render(self::Message($Status), $this->Translator, $Locale);
        $Response = $Response->WithHeader('content-type', 'text/html; charset=UTF-8')
            ->WithHeader('cache-control', 'private, no-store');
        $Response->Content = $this->Render($Status, $Message, $Locale);

        // [EN] Remove headers tied to the previous body. Keep protocol headers such as Allow and Retry-After.
        // [FR] Retire les en-têtes liés à l'ancien contenu. Conserve les en-têtes protocolaires comme Allow et Retry-After.
        foreach (array_keys($Response->Headers) as $Name) {

            if (in_array(strtolower($Name), ['content-length', 'content-md5', 'content-digest', 'repr-digest',
                'digest', 'etag', 'last-modified'], true)) {

                unset($Response->Headers[$Name]);
            }
        }

        $Event->Response = $Response;
    }

    private function Render(int $Status, string $Message, string $Locale): string {

        $View = 'Errors/' . $Status . '.odyssey';
        $Context = ['status' => $Status, 'message' => $Message, 'locale' => $Locale];
        $Page = $this->TryRender(fn (): ?string => $this->HasProjectView($Status)
            ? $this->Templates->Render($View, $Context) : null);
        if ($Page !== null) {

            return $Page;
        }

        foreach ([$View, 'Errors/Default.odyssey'] as $BundledView) {

            $Page = $this->TryRender(static function () use ($BundledView, $Context): string {

                $Odyssey = new Environment(new FilesystemLoader(__DIR__ . '/../Templates'));

                return $Odyssey->Render($BundledView, $Context);
            });
            if ($Page !== null) {

                return $Page;
            }
        }

        return self::Fallback($Status, $Message, $Locale);
    }

    private function HasProjectView(int $Status): bool {

        if ($this->TemplatesDirectory === null) {

            return true;
        }

        // [EN] Check the spelling of directory entries even on a case-insensitive filesystem.
        // [FR] Vérifie la casse des entrées même sur un système de fichiers insensible à la casse.
        $Errors = $this->TemplatesDirectory . '/Errors';
        return is_dir($this->TemplatesDirectory)
            && in_array('Errors', scandir($this->TemplatesDirectory, SCANDIR_SORT_NONE) ?: [], true)
            && is_dir($Errors)
            && in_array($Status . '.odyssey', scandir($Errors, SCANDIR_SORT_NONE) ?: [], true);
    }

    /**
     * @param \Closure(): ?string $Render [EN] Candidate view that may be absent or fail while rendering.
     *                                    [FR] Vue candidate susceptible d'être absente ou d'échouer au rendu.
     */
    private function TryRender(\Closure $Render): ?string {

        // [EN] Buffer and intercept PHP warnings during template loading and rendering.
        // [FR] Met en tampon et intercepte les avertissements PHP au chargement et au rendu.
        ob_start();
        set_error_handler(static function (int $Severity, string $Text, string $File, int $Line): bool {

            if ((error_reporting() & $Severity) === 0) {

                return false;
            }

            throw ExceptionMessages::Attach(
                new \ErrorException($Text, 0, $Severity, $File, $Line),
                'ender.http.internal_server_error',
            );
        });

        try {

            return $Render();
        } catch (\Throwable) {

            return null;
        } finally {

            restore_error_handler();
            ob_end_clean();
        }
    }

    private static function Message(int $Status): TranslatableMessage {

        $Key = match ($Status) {

            403 => 'ender.http.access_denied',
            404 => 'ender.http.not_found',
            405 => 'ender.http.method_not_allowed',
            default => $Status >= 500 ? 'ender.http.internal_server_error' : 'ender.http.request_failed',
        };

        return new TranslatableMessage($Key, [], ExceptionMessages::GENERIC_FALLBACK, 'http');
    }

    private static function Fallback(int $Status, string $Message, string $Locale): string {

        $Message = htmlspecialchars($Message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $Locale = htmlspecialchars($Locale, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!doctype html><html lang="' . $Locale . '" dir="auto"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $Status . ' · ' . $Message . '</title></head>'
            . '<body><main><h1>' . $Status . ' · ' . $Message . '</h1></main></body></html>';
    }

    private static function PrefersHtml(string $Accept): bool {

        $Qualities = [];

        // [EN] Split only at separators outside quoted media parameters.
        // [FR] Découpe uniquement aux séparateurs en dehors des paramètres entre guillemets.
        $Quoted = '"(?:[^"\\\\]++|\\\\.)*+"(*SKIP)(*F)|';
        foreach (preg_split('~' . $Quoted . ',~', strtolower($Accept)) ?: [] as $Range) {

            $Parameters = array_map('trim', preg_split('~' . $Quoted . ';~', $Range) ?: ['']);
            $Type = array_shift($Parameters);
            if ($Type === '') {

                continue;
            }

            $Quality = 1.0;
            foreach ($Parameters as $Parameter) {

                [$Name, $Value] = array_pad(array_map('trim', explode('=', $Parameter, 2)), 2, '');
                if ($Name === 'q') {

                    $Quality = preg_match('/\A(?:0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?)\z/', $Value) === 1 ? (float) $Value : 0.0;
                    break;
                }
                if (($Type === 'text/html' || $Type === 'text/plain')
                    && ($Name !== 'charset' || trim($Value, '"') !== 'utf-8')) {

                    continue 2;
                }
            }

            $Qualities[$Type] = min($Qualities[$Type] ?? 1.0, $Quality);
        }

        // [EN] Keep the current representation if Accept is absent or only a wildcard.
        // [FR] Conserve la représentation courante si Accept est absent ou se limite à un joker.
        $Html = $Qualities['text/html'] ?? 0.0;
        $Plain = $Qualities['text/plain'] ?? $Qualities['text/*'] ?? $Qualities['*/*'] ?? 0.0;
        unset($Qualities['text/html'], $Qualities['text/plain'], $Qualities['text/*'], $Qualities['*/*']);

        return $Html > 0 && $Html >= max([$Plain, ...array_values($Qualities)]);
    }
}
