<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Http\Controllers;

use Capell\PrivacyCenter\Models\PrivacyExportDelivery;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hands the person their data through a signed, expiring link and logs each download. Opening the link shows a button,
 * so a mail scanner that follows links does not use up a download.
 */
final class DownloadPrivacyExportController
{
    public function show(Request $request, string $token): Response
    {
        $delivery = PrivacyExportDelivery::query()->where('token', $token)->first();

        if (! $delivery instanceof PrivacyExportDelivery || ! $delivery->isUsable(CarbonImmutable::now())) {
            return $this->unavailable();
        }

        return $this->private(response()->view('capell-privacy-center::exports.download', ['action' => $request->fullUrl()]));
    }

    public function download(Request $request, string $token): Response
    {
        $now = CarbonImmutable::now();

        $contents = DB::transaction(static function () use ($request, $token, $now): ?string {
            $delivery = PrivacyExportDelivery::query()->where('token', $token)->lockForUpdate()->first();

            if (! $delivery instanceof PrivacyExportDelivery || ! $delivery->isUsable($now)) {
                return null;
            }

            $stored = Storage::disk($delivery->disk)->get($delivery->path);
            if (! is_string($stored)) {
                return null;
            }

            try {
                $contents = Crypt::decryptString($stored);
            } catch (DecryptException) {
                return null;
            }

            $delivery->forceFill([
                'download_count' => $delivery->download_count + 1,
                'first_downloaded_at' => $delivery->first_downloaded_at ?? $now,
                'last_downloaded_at' => $now,
                'last_download_ip_hash' => PrivacyIdentifier::hashNullable($request->ip()),
            ])->save();

            return $contents;
        });

        if ($contents === null) {
            return $this->unavailable();
        }

        return $this->private(response($contents, Response::HTTP_OK, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="privacy-export.json"',
        ]));
    }

    private function unavailable(): Response
    {
        return $this->private(response()->view('capell-privacy-center::exports.download', ['action' => null], Response::HTTP_GONE));
    }

    private function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
