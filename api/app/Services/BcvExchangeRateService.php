<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class BcvExchangeRateService
{
    /**
     * @return array{usd: string, eur: string, date: string, usd_value: ?float, eur_value: ?float}
     */
    public function fetch(): array
    {
        $ttl = (int) config('bcv.cache_ttl', 3600);

        if ($ttl > 0) {
            return Cache::remember('bcv.exchange_rates', $ttl, fn () => $this->resolve());
        }

        return $this->resolve();
    }

    /**
     * Página del BCV; si falla (el servidor no llega o la bloquean), una API pública con la tasa oficial
     * del BCV; si también falla, la última tasa buena guardada para que el pago no quede bloqueado.
     *
     * @return array{usd: string, eur: string, date: string, usd_value: ?float, eur_value: ?float}
     */
    private function resolve(): array
    {
        try {
            $rates = $this->scrape();
        } catch (Throwable $e) {
            Log::warning('BCV: no se pudo leer la página, se usa la API de respaldo.', ['error' => $e->getMessage()]);
            try {
                $rates = $this->fetchFallback();
            } catch (Throwable $fallbackError) {
                Log::error('BCV: falló también la API de respaldo.', ['error' => $fallbackError->getMessage()]);
                $last = Cache::get('bcv.exchange_rates.last');
                if (is_array($last) && ($last['eur_value'] ?? null)) {
                    return $last;
                }
                throw new RuntimeException('No se pudo obtener la tasa del BCV.');
            }
        }

        Cache::put('bcv.exchange_rates.last', $rates, now()->addDays(14));

        return $rates;
    }

    /**
     * @return array{usd: string, eur: string, date: string, usd_value: ?float, eur_value: ?float}
     */
    private function fetchFallback(): array
    {
        $base = rtrim((string) config('bcv.fallback_url', 'https://ve.dolarapi.com/v1'), '/');
        $timeout = (int) config('bcv.fallback_timeout', 10);

        $usd = Http::timeout($timeout)->acceptJson()->get($base.'/dolares/oficial')->throw()->json();
        $eur = Http::timeout($timeout)->acceptJson()->get($base.'/euros/oficial')->throw()->json();

        $usdValue = isset($usd['promedio']) ? (float) $usd['promedio'] : null;
        $eurValue = isset($eur['promedio']) ? (float) $eur['promedio'] : null;
        if (! $usdValue || ! $eurValue) {
            throw new RuntimeException('La API de respaldo no trajo las tasas.');
        }

        $updated = (string) ($eur['fechaActualizacion'] ?? $usd['fechaActualizacion'] ?? '');

        return [
            'usd' => number_format($usdValue, 8, ',', ''),
            'eur' => number_format($eurValue, 8, ',', ''),
            'date' => $updated !== '' ? substr($updated, 0, 10) : '',
            'usd_value' => $usdValue,
            'eur_value' => $eurValue,
        ];
    }

    /**
     * @return array{usd: string, eur: string, date: string, usd_value: ?float, eur_value: ?float}
     */
    private function scrape(): array
    {
        $response = $this->httpClient()->get((string) config('bcv.url', 'https://www.bcv.org.ve/'));

        if (! $response->successful()) {
            throw new RuntimeException(
                'No se pudo obtener la página del BCV (HTTP '.$response->status().').'
            );
        }

        $xpath = $this->createXPath($response->body());

        $usd = $this->extractText($xpath, '//*[@id="dolar"]//strong');
        $eur = $this->extractText($xpath, '//*[@id="euro"]//strong');
        $date = $this->extractText(
            $xpath,
            '//*[contains(@class,"pull-right") and contains(@class,"dinpro") and contains(@class,"center")]//span'
        );

        if ($usd === null && $eur === null) {
            throw new RuntimeException('No se encontraron las tasas en la página del BCV.');
        }

        // La página puede traer ya la tasa del próximo día hábil (Fecha Valor futura): esa no rige todavía.
        $valueDate = $this->extractValueDate($xpath);
        if ($valueDate !== null && $valueDate > now('America/Caracas')->toDateString()) {
            throw new RuntimeException('La página del BCV trae la tasa que rige desde el '.$valueDate.'; todavía no aplica.');
        }

        return [
            'usd' => $usd ?? '',
            'eur' => $eur ?? '',
            'date' => $valueDate ?? ($date ?? ''),
            'usd_value' => $this->parseRate($usd),
            'eur_value' => $this->parseRate($eur),
        ];
    }

    /** Fecha Valor de la página (AAAA-MM-DD), o null si no se encuentra. */
    private function extractValueDate(DOMXPath $xpath): ?string
    {
        $nodes = $xpath->query('//span[@property="dc:date"]/@content');
        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $raw = trim((string) $nodes->item(0)?->nodeValue);

        return preg_match('/^(\d{4}-\d{2}-\d{2})/', $raw, $m) === 1 ? $m[1] : null;
    }

    private function httpClient(): \Illuminate\Http\Client\PendingRequest
    {
        $request = Http::timeout((int) config('bcv.timeout', 30))
            ->withHeaders([
                'User-Agent' => (string) config('bcv.user_agent'),
            ]);

        if (! config('bcv.verify_ssl', false)) {
            $request = $request->withOptions(['verify' => false]);
        }

        return $request;
    }

    private function createXPath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }

    private function extractText(DOMXPath $xpath, string $expression): ?string
    {
        $nodes = $xpath->query($expression);
        if ($nodes === false || $nodes->length === 0) {
            return null;
        }

        $text = trim(preg_replace('/\s+/u', ' ', $nodes->item(0)?->textContent ?? '') ?? '');

        return $text !== '' ? $text : null;
    }

    private function parseRate(?string $rate): ?float
    {
        if ($rate === null || $rate === '') {
            return null;
        }

        // Formato BCV: punto de miles y coma decimal (ej. 235,67230000 o 1.012,83000642)
        $normalized = str_replace('.', '', trim($rate));
        $normalized = str_replace(',', '.', $normalized);
        $normalized = preg_replace('/[^\d.]/', '', $normalized) ?? '';

        if ($normalized === '' || ! is_numeric($normalized)) {
            return null;
        }

        return (float) $normalized;
    }
}
