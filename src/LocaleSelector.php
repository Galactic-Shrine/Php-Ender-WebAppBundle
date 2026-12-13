<?php
declare(strict_types=1);

namespace GalacticShrine\Ender\WebAppBundle;

use Closure;
use GalacticShrine\Ender\HttpFoundation\{Cookie, Request, Response};
use GalacticShrine\Ender\Session\SessionManager;
use GalacticShrine\Ender\Session\Storage\FileSessionStorage;
use GalacticShrine\Ender\TextManager\TextManager;
use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Loader\FilesystemLoader;
use GalacticShrine\Odyssey\Runtime\Markup;

/**
 * [EN] Reads the browser's session preference before the application's locale resolver runs.
 * [FR] Lit la préférence de session du navigateur avant que l'application ne résolve la locale.
 */
final readonly class LocaleSelector {

    public const ATTRIBUTE = 'ender.locale_preference';
    public const ENDPOINT = '/_locale';
    private const FLAGS = ['en' => 'us', 'es' => 'es', 'fr' => 'fr', 'it' => 'it', 'ja' => 'jp', 'pt' => 'pt'];
    private const CATALOG = 'LocaleName';
    private const DIRECTORY = __DIR__ . '/../resources/language-selector';

    private array $Languages;

    /**
     * @param list<array{code: string, label: string, direction: string}> $Languages [EN] Enabled languages and their native labels.
     *                                                                               [FR] Langues activées et leurs libellés natifs.
     * @param Closure(): SessionManager $Sessions [EN] Creates storage for the language preference when needed.
     *                                            [FR] Crée le stockage de la préférence linguistique à la demande.
     */
    public function __construct(
        array $Languages,
        private Closure $Sessions,
        private string $CookieName,
        private bool $Secure,
    ) {

        $this->Languages = array_column($Languages, null, 'code');
        new Cookie($CookieName, '', Secure: $Secure);
    }

    public static function Local(array $Languages, string $Directory, string $CookieName, bool $Secure): self {

        return new self($Languages, static fn () => new SessionManager(new FileSessionStorage($Directory)), $CookieName, $Secure);
    }

    /**
     * @param Closure(Request): Response $Next [EN] HTTP handler receiving the request with its session locale when available.
     *                                         [FR] Gestionnaire HTTP recevant la requête avec la locale de session si disponible.
     */
    public function Handle(Request $Request, Environment $Odyssey, Closure $Next): Response {

        if ($Request->Path === self::ENDPOINT) {

            return $this->Select($Request);
        }
        if (str_starts_with($Request->Path, self::ENDPOINT . '/')) {

            return $this->Asset($Request);
        }

        $Accept = strtolower($Request->Header('accept', ''));
        $Browser = $Accept === '' || str_contains($Accept, 'text/html') || str_contains($Accept, '*/*');
        $Id = $Browser ? $Request->Cookie($this->CookieName) : null;
        if ($Id !== null) {

            $Locale = ($this->Sessions)()->Start($Id)->Get('locale');
            if (is_string($Locale) && isset($this->Languages[$Locale])) {

                $Request = $Request->WithAttribute(self::ATTRIBUTE, $Locale);
            }
        }

        $Odyssey->RegisterFilter('language_selector', fn (mixed $Locale): Markup =>
            new Markup($this->Render((string) $Locale, $Request->Path)));
        $Response = $Next($Request);
        if (str_starts_with(strtolower($Response->Header('content-type', '')), 'text/html')) {

            return $Response->WithHeader('cache-control', 'private, no-store');
        }

        return $Response;
    }

    private function Select(Request $Request): Response {

        $Headers = ['cache-control' => 'private, no-store', 'content-type' => 'text/plain; charset=UTF-8'];
        if ($Request->Method !== 'POST') {

            return new Response('', 405, $Headers + ['allow' => 'POST']);
        }
        if (!$this->SameOrigin($Request)) {

            return new Response('Forbidden', 403, $Headers);
        }

        $Locale = $Request->FormParameter('locale');
        $Target = self::LocalPath($Request->FormParameter('return_to', '/'));
        if ($Locale === null || !isset($this->Languages[$Locale]) || $Target === null) {

            return new Response('Invalid language selection', 400, $Headers);
        }

        $Sessions = ($this->Sessions)();
        $Session = $Sessions->Start($Request->Cookie($this->CookieName));
        $Session->Set('locale', $Locale);
        $Sessions->Save($Session);

        return (new Response('', 303, $Headers + ['location' => $Target]))
            ->WithCookie(new Cookie($this->CookieName, $Session->Id(), Secure: $this->Secure));
    }

    private function SameOrigin(Request $Request): bool {

        $FetchSite = $Request->Header('sec-fetch-site');
        if ($FetchSite !== null) {

            return $FetchSite === 'same-origin';
        }

        $Host = strtolower($Request->Header('host', ''));
        if (!preg_match('/\A(?:[a-z0-9.-]+|\[[0-9a-f:]+\])(?::[0-9]{1,5})?\z/D', $Host)) {

            return false;
        }

        $Suffix = $this->Secure ? ':443' : ':80';
        if (str_ends_with($Host, $Suffix)) {

            $Host = substr($Host, 0, -strlen($Suffix));
        }

        return $Request->Header('origin') === ($this->Secure ? 'https://' : 'http://') . $Host;
    }

    private static function LocalPath(?string $Path): ?string {

        if ($Path === null || strlen($Path) > 2048 || !preg_match('~\A/(?!/)[^?#\x00-\x20\x7f]*\z~D', $Path)
            || str_contains(rawurldecode($Path), '\\') || str_starts_with(rawurldecode($Path), '//')
            || preg_match('/[\x00-\x20\x7f]/', rawurldecode($Path)) || str_starts_with($Path, self::ENDPOINT)) {

            return null;
        }

        return $Path;
    }

    private function Asset(Request $Request): Response {

        if (!in_array($Request->Method, ['GET', 'HEAD'], true)) {

            return new Response('', 405, ['allow' => 'GET, HEAD']);
        }

        $Name = substr($Request->Path, strlen(self::ENDPOINT) + 1);
        $Type = match ($Name) {

            'selector.js' => 'text/javascript; charset=UTF-8',
            'selector.css' => 'text/css; charset=UTF-8',
            default => in_array($Name, array_map(static fn ($Flag) => "flags/$Flag.svg", self::FLAGS), true) ? 'image/svg+xml' : null,
        };
        if ($Type === null) {

            return new Response('', 404);
        }

        return new Response(
            $Request->Method === 'HEAD' ? '' : file_get_contents(self::DIRECTORY . '/' . $Name),
            200,
            ['content-type' => $Type, 'cache-control' => 'public, max-age=3600', 'x-content-type-options' => 'nosniff'],
        );
    }

    private function Render(string $Locale, string $Path): string {

        $Names = new TextManager();
        $Catalog = __DIR__ . '/../Translate/' . self::CATALOG;
        $Language = TextManager::normalizeLanguage($Locale) ?? 'en';
        $Names->loadFile($Catalog . '.en.json');
        if ($Language !== 'en' && is_file("$Catalog.$Language.json")) {

            $Names->loadFile("$Catalog.$Language.json");
        }

        $Title = $Names->getText('locale.selector.title', $Language, self::CATALOG);
        $Close = $Names->getText('locale.selector.close', $Language, self::CATALOG);
        $Current = $Names->getText('locale.selector.current', $Language, self::CATALOG);
        $Languages = [];
        foreach ($this->Languages as $Code => $Choice) {

            $Name = $Choice['name'] ?? $Choice['label'];
            $Key = 'language.name.' . $Code;
            if (isset(self::FLAGS[$Code]) && $Names->hasText($Key, $Language, self::CATALOG)) {

                $LocalizedName = $Names->getText($Key, $Language, self::CATALOG);
            } else {

                $LocalizedName = class_exists(\Locale::class) ? \Locale::getDisplayLanguage($Code, $Locale) : null;
            }

            $Languages[] = array_replace($Choice, [
                'name' => $Name,
                'localized_name' => $LocalizedName ?: $Name,
                'flag' => self::FLAGS[$Code] ?? '',
                'active' => $Code === $Locale,
            ]);
        }

        return (new Environment(new FilesystemLoader(__DIR__ . '/../Templates/LanguageSelector')))->Render(
            'selector.odyssey',
            [
                'endpoint' => self::ENDPOINT,
                'return_to' => self::LocalPath($Path) ?? '/',
                'languages' => $Languages,
                'title' => $Title,
                'close' => $Close,
                'current' => $Current,
                'active_name' => $this->Languages[$Locale]['label'] ?? $Locale,
            ],
        );
    }
}
