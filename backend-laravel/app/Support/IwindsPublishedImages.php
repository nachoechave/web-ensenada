<?php

namespace App\Support;

use App\Auth\JwtSessions;
use App\Content\SiteContentDocument;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class IwindsPublishedImages
{
    public const PREVIEW_COOKIE = '__Secure-WEB_ENSENADA_IMAGE_PREVIEW';

    public static function previewCookieName(): string
    {
        return ProductionTransport::configured() ? '__Host-WEB_ENSENADA_IMAGE_PREVIEW' : self::PREVIEW_COOKIE;
    }

    public static function trustedPreview(Request $request): bool
    {
        if (! ProductionTransport::configured()) {
            return $request->header('Sec-Fetch-Site') === 'same-origin';
        }
        $origin = $request->header('Origin');
        $referer = parse_url($request->header('Referer', ''));
        $trusted = $origin === ProductionTransport::FRONTEND || ($origin === null
            && ($referer['scheme'] ?? '') === 'https' && ($referer['host'] ?? '') === 'www.ensenada.gov.ar'
            && ! isset($referer['user']) && ! isset($referer['pass']) && (! isset($referer['port']) || $referer['port'] === 443));

        return $trusted && $request->header('Sec-Fetch-Site') === 'same-site'
            && in_array($request->header('Sec-Fetch-Mode'), ['no-cors', 'cors'], true)
            && $request->header('Sec-Fetch-Dest') === 'image';
    }

    public static function encodePreview(string $token): string
    {
        return $token === '' ? '' : Crypt::encryptString('staging-image:'.$token);
    }

    public static function allows(Request $request, string $module, string $filename): bool
    {
        $production = app()->environment('production');
        if (! $production && (! defined('ENSENADA_IWINDS_STAGING_MODE') || ENSENADA_IWINDS_STAGING_MODE !== 'web')) {
            return true;
        }
        $path = '/uploads/'.$module.'/'.$filename;
        $published = $module === 'noticias' ? self::news($path) : self::site($path);
        if ($published) {
            return true;
        }

        // The Angular editor's image requests need a separate cookie. Never use it for API actions.
        if (! self::trustedPreview($request)
            || (! $production && IwindsPublicProbe::activeAdminPeriodExpiry(IwindsStaging::ROOT) === null)) {
            return false;
        }
        $cookie = $request->cookie(self::previewCookieName());
        if (! is_string($cookie) || strlen($cookie) > 4096) {
            return false;
        }
        try {
            $decoded = Crypt::decryptString($cookie);
        } catch (DecryptException) {
            return false;
        }
        $roles = $module === 'noticias' ? ['PRENSA', 'SUPER_ADMIN'] : ['SUPER_ADMIN'];

        return str_starts_with($decoded, 'staging-image:')
            && app(JwtSessions::class)->authenticate(substr($decoded, strlen('staging-image:')))?->hasAnyRole($roles) === true;
    }

    private static function news(string $path): bool
    {
        $absolute = (app()->environment('production') ? IwindsProduction::ORIGIN : IwindsStaging::ORIGIN).$path;
        $matches = [$path, $absolute, ProductionTransport::API.$path, 'https://ensenada.gov.ar'.$path, IwindsStaging::ORIGIN.$path];
        $gallery = DB::table('noticia_imagenes as i')->join('noticias as n', 'n.id', '=', 'i.noticia_id')
            ->where('n.estado', 'PUBLICADA')->whereIn('i.url', $matches)->get(['i.url', 'n.estado']);

        return $gallery->contains(fn (object $row): bool => $row->estado === 'PUBLICADA' && in_array($row->url, $matches, true))
            || DB::table('noticias')->where('estado', 'PUBLICADA')->whereIn('imagen', $matches)->get(['imagen', 'estado'])
                ->contains(fn (object $row): bool => $row->estado === 'PUBLICADA' && in_array($row->imagen, $matches, true));
    }

    private static function site(string $path): bool
    {
        $json = DB::table('portal_site_content')->where('id', 1)->value('contenido_json');
        if (! is_string($json) || ! SiteContentDocument::valid($json)) {
            return false;
        }
        $content = json_decode($json, true);
        if (app()->environment('production') || (class_exists(SharedDatabaseLease::class) && SharedDatabaseLease::recoveryActive())) {
            // All leaves of this singleton are already returned by the public CMS endpoint.
            // Include images used by existing access cards and future supported sections.
            $found = false;
            array_walk_recursive($content, static function (mixed $value) use ($path, &$found): void {
                $found = $found || $value === $path || $value === IwindsProduction::ORIGIN.$path || $value === IwindsStaging::ORIGIN.$path || $value === ProductionTransport::API.$path || $value === 'https://ensenada.gov.ar'.$path;
            });

            return $found;
        }
        $images = [
            $content['hero']['imagen'] ?? null, $content['intendencia']['imagen'] ?? null,
            ...($content['hero']['imagenes'] ?? []), ...($content['intendencia']['galeria'] ?? []),
        ];

        $origin = app()->environment('production') ? IwindsProduction::ORIGIN : IwindsStaging::ORIGIN;

        return in_array($path, $images, true) || in_array($origin.$path, $images, true);
    }
}
