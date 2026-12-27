<?php

namespace App\Services\Kyc;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * DigiLocker sign-in through MeriPehchaan (Requester – Meri Pehchaan API
 * Specification v2.3, OAuth 2.0 with PKCE + OpenID), our own API Setu
 * credentials and no middleman:
 *
 *  1. send the user to {@see authorizationUrl()}; DigiLocker brings them back
 *     to the registered callback with `code` + `state` (or `error`)
 *  2. {@see token()} swaps the code for an access token and an `id_token`
 *     carrying the masked Aadhaar and, when DigiLocker has it, the PAN
 *  3. {@see eAadhaar()} reads the e-Aadhaar XML with that token
 *
 * Failures throw {@see DigilockerException}; the caller turns them into a
 * message for the user.
 */
class DigilockerClient
{
    /** GSTN and its "GSTN Details" document, as DigiLocker's issuer list names them. */
    private const GSTN_ORG = '005376';

    private const GSTN_DOCTYPE = 'GSTND';

    /** What the user must agree to before we pull it (wording set by DigiLocker). */
    public const GST_CONSENT = 'I provide my consent to share my Aadhaar Number, Date of Birth and Name from my Aadhaar eKYC information with the Goods and Services Tax Network for the purpose of fetching my GSTN Details into DigiLocker.';

    public static function configured(): bool
    {
        return filled(config('services.digilocker.client_id')) && filled(config('services.digilocker.client_secret'));
    }

    /**
     * Where DigiLocker sends the user back; must equal the Call Back URL
     * registered on API Setu.
     */
    public static function redirectUri(): string
    {
        return config('services.digilocker.redirect_uri') ?: route('kyc.digilocker.callback');
    }

    /**
     * A fresh PKCE code verifier: 64 characters, well inside the 43–128 allowed.
     */
    public static function newCodeVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    }

    /**
     * The DigiLocker sign-in page. `$state` comes back on the callback and is
     * how we find the attempt again.
     */
    public function authorizationUrl(string $state, string $codeVerifier): string
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

        return config('services.digilocker.base_url').'/public/oauth2/1/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('services.digilocker.client_id'),
            'redirect_uri' => self::redirectUri(),
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            // OpenID: the token answer carries an id_token with the masked Aadhaar and PAN.
            'scope' => 'openid',
            'purpose' => 'kyc',
        ]);
    }

    /**
     * Swap the callback's code for tokens.
     *
     * @return array<string, mixed> access_token, id_token, …
     */
    public function token(string $code, string $codeVerifier): array
    {
        $response = $this->send(fn () => $this->http()->acceptJson()->asForm()->post('/public/oauth2/2/token', [
            'code' => $code,
            'grant_type' => 'authorization_code',
            'client_id' => config('services.digilocker.client_id'),
            'client_secret' => config('services.digilocker.client_secret'),
            'redirect_uri' => self::redirectUri(),
            'code_verifier' => $codeVerifier,
        ]), 'token');

        $json = $response->json() ?? [];

        if (! is_string($json['access_token'] ?? null)) {
            throw new DigilockerException(__('DigiLocker did not finish signing you in. Try again.'), 'no_access_token');
        }

        return $json;
    }

    /**
     * The e-Aadhaar XML of the signed-in account, checked against the HMAC
     * DigiLocker signs it with.
     */
    public function eAadhaar(string $accessToken): string
    {
        $response = $this->send(fn () => $this->http()->withToken($accessToken)->get('/public/oauth2/3/xml/eaadhaar'), 'eaadhaar');

        return $this->trusted($response, __('DigiLocker sent an Aadhaar we could not trust. Try again.'));
    }

    /**
     * The body of a document answer, checked against the HMAC DigiLocker signs it with.
     */
    private function trusted(Response $response, string $message): string
    {
        $xml = $response->body();
        $hmac = $response->header('hmac');

        if ($hmac !== '' && ! hash_equals(base64_encode(hash_hmac('sha256', $xml, (string) config('services.digilocker.client_secret'), true)), $hmac)) {
            Log::warning('DigiLocker HMAC mismatch');

            throw new DigilockerException($message, 'hmac_mismatch');
        }

        return $xml;
    }

    /**
     * The GST record of one GSTIN, as GSTN issues it: pulled into the signed-in
     * user's DigiLocker, then read from there as XML. The user has agreed to
     * the pull on our page (DigiLocker's rules ask for that).
     */
    public function gstRecord(string $accessToken, string $gstin): string
    {
        try {
            $uri = $this->send(fn () => $this->http()->withToken($accessToken)->acceptJson()->asForm()->post('/public/oauth2/1/pull/pulldocument', [
                'orgid' => self::GSTN_ORG,
                'doctype' => self::GSTN_DOCTYPE,
                'consent' => 'Y',
                'GSTIN' => $gstin,
            ]), 'pull_gst')->json('uri');
        } catch (DigilockerException $e) {
            // Pulled on an earlier try: it is in their issued documents.
            if ($e->error !== 'uri_exists') {
                throw $e;
            }

            $uri = $this->issuedGstUri($accessToken, $gstin);
        }

        if (! is_string($uri) || $uri === '') {
            throw new DigilockerException('', 'no_uri');
        }

        $response = $this->send(fn () => $this->http()->withToken($accessToken)->get('/public/oauth2/1/xml/'.rawurlencode($uri)), 'gst_xml');

        return $this->trusted($response, __('DigiLocker sent a GST record we could not trust. Try again.'));
    }

    private function issuedGstUri(string $accessToken, string $gstin): ?string
    {
        $items = $this->send(fn () => $this->http()->withToken($accessToken)->acceptJson()->get('/public/oauth2/2/files/issued'), 'issued')->json('items') ?? [];

        foreach ($items as $item) {
            if (($item['doctype'] ?? null) === self::GSTN_DOCTYPE && str_contains(strtoupper((string) ($item['uri'] ?? '')), $gstin)) {
                return $item['uri'];
            }
        }

        return null;
    }

    /**
     * What the GST record says. DigiLocker does not publish this certificate's
     * layout, so values are found by name, wherever they sit; anything not
     * found stays null and `fields` lists the names seen (never the values).
     *
     * @return array{gstin_found: bool, legal_name: ?string, trade_name: ?string, status: ?string, constitution: ?string, address: ?string, registered_on: ?string, fields: list<string>}
     */
    public static function readGstRecord(string $xml, string $gstin): array
    {
        $doc = new DOMDocument;

        if (! @$doc->loadXML($xml, LIBXML_NONET)) {
            throw new DigilockerException('', 'unreadable_xml');
        }

        $values = [];
        $add = function (string $name, string $value) use (&$values): void {
            $key = strtolower((string) preg_replace('/[^A-Za-z]/', '', $name));
            $value = trim($value);

            if ($key !== '' && $value !== '') {
                $values[$key] ??= $value;
            }
        };

        foreach ((new DOMXPath($doc))->query('//*') as $element) {
            foreach ($element->attributes as $attribute) {
                // The certificate's own status says nothing about the GST registration.
                $add($attribute->nodeName === 'status' && $element === $doc->documentElement ? 'certificateStatus' : $attribute->nodeName, $attribute->value);
            }

            if ($element->childElementCount === 0) {
                $add($element->nodeName, $element->textContent);
            }
        }

        $pick = function (string ...$names) use ($values): ?string {
            foreach ($names as $name) {
                if (isset($values[$name])) {
                    return $values[$name];
                }
            }

            return null;
        };

        $status = $pick('gstnstatus', 'gstinstatus', 'gststatus', 'registrationstatus', 'taxpayerstatus', 'sts', 'status');

        return [
            'gstin_found' => in_array($gstin, array_map(strtoupper(...), $values), true),
            'legal_name' => $pick('legalname', 'legalnameofbusiness', 'lgnm', 'legalbusinessname'),
            'trade_name' => $pick('tradename', 'tradenam', 'tradenameofbusiness'),
            'status' => $status !== null && in_array(strtoupper($status), ['A', 'ACT'], true) ? 'Active' : $status,
            'constitution' => $pick('constitutionofbusiness', 'ctb', 'constitution'),
            'address' => $pick('principalplaceofbusiness', 'addressofprincipalplaceofbusiness', 'principaladdress', 'address'),
            'registered_on' => $pick('dateofregistration', 'registrationdate', 'rgdt'),
            'fields' => array_slice(array_keys($values), 0, 60),
        ];
    }

    /**
     * The claims of an id_token. It came to us straight from DigiLocker's
     * token endpoint over TLS, so the payload is read as is.
     *
     * @return array<string, mixed>
     */
    public static function claims(?string $idToken): array
    {
        $payload = explode('.', (string) $idToken)[1] ?? '';
        $json = json_decode((string) base64_decode(strtr($payload, '-_', '+/'), true), true);

        return is_array($json) ? $json : [];
    }

    /**
     * What we keep from the e-Aadhaar: the name, the last four digits and the
     * district/state/PIN, never the full number, photo or street address.
     *
     * @return array{name: ?string, last4: ?string, dob: ?string, gender: ?string, district: ?string, state: ?string, pincode: ?string}
     */
    public static function readEAadhaar(string $xml): array
    {
        $doc = new DOMDocument;

        if (trim($xml) === '' || ! @$doc->loadXML($xml, LIBXML_NONET)) {
            throw new DigilockerException(__('DigiLocker did not share an Aadhaar.'), 'unreadable_eaadhaar');
        }

        $xpath = new DOMXPath($doc);
        $first = function (string $name) use ($xpath): ?DOMElement {
            $node = $xpath->query("//*[local-name()='{$name}']")->item(0);

            return $node instanceof DOMElement ? $node : null;
        };
        $attr = fn (?DOMElement $el, string $name): ?string => $el?->hasAttribute($name) && trim($el->getAttribute($name)) !== ''
            ? trim($el->getAttribute($name))
            : null;

        $uid = preg_replace('/\D+/', '', (string) $attr($first('UidData'), 'uid'));
        $poi = $first('Poi');
        $poa = $first('Poa');

        return [
            'name' => $attr($poi, 'name'),
            'last4' => strlen($uid) >= 4 ? substr($uid, -4) : null,
            'dob' => $attr($poi, 'dob'),
            'gender' => $attr($poi, 'gender'),
            'district' => $attr($poa, 'dist'),
            'state' => $attr($poa, 'state'),
            'pincode' => $attr($poa, 'pc'),
        ];
    }

    /**
     * @param  callable(): Response  $call
     */
    private function send(callable $call, string $step): Response
    {
        try {
            $response = $call();
        } catch (ConnectionException $e) {
            Log::warning('DigiLocker unreachable', ['step' => $step, 'error' => $e->getMessage()]);

            throw new DigilockerException(__('DigiLocker did not answer. Try again in a minute.'), 'unreachable');
        }

        if ($response->failed()) {
            $error = (string) ($response->json('error') ?? 'http_'.$response->status());
            $description = (string) ($response->json('error_description') ?? '');

            Log::warning('DigiLocker call failed', [
                'step' => $step,
                'http' => $response->status(),
                'error' => $error,
                'description' => $description,
            ]);

            throw new DigilockerException($description ?: __('DigiLocker could not share your details.'), $error);
        }

        return $response;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.digilocker.base_url'))
            ->timeout(config('services.digilocker.timeout', 20));
    }
}
