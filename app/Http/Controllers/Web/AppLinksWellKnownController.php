<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Serves the machine-readable files that let Android and iOS treat
 * https://hr.kytech.info/p/{id} links as belonging to the mobile app.
 */
class AppLinksWellKnownController extends Controller
{
    /**
     * Fingerprints of the certificates that sign release APKs. The Gradle
     * release gate refuses to build without at least one of these, so listing
     * them here keeps assetlinks.json in step with the actual signer.
     */
    private const FALLBACK_FINGERPRINTS = [
        '6A275F4C91E2ACCF7654BA89C26514D9678FCDD1BAC30A4AD37D533CC2192AC9',
    ];

    public function assetLinks(): JsonResponse
    {
        $fingerprints = array_values(array_filter(array_map(
            fn ($value) => strtoupper(trim($value)),
            explode(',', (string) config('app_security.trusted_signing_sha256', ''))
        ), fn ($value) => (bool) preg_match('/^[0-9A-F]{64}$/', $value)));

        return response()->json([
            [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => config('app_security.package_name'),
                    'sha256_cert_fingerprints' => $fingerprints ?: self::FALLBACK_FINGERPRINTS,
                ],
            ],
        ], 200, ['Content-Type' => 'application/json'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function appleAppSiteAssociation(): JsonResponse
    {
        return response()->json([
            'applinks' => [
                'apps' => [],
                'details' => [
                    [
                        'appID' => config('app_links.apple_app_id', '229899R96H.com.kneayerng.kycheck'),
                        'paths' => ['/p/*'],
                    ],
                ],
            ],
        ], 200, ['Content-Type' => 'application/json'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}
