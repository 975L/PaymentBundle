<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\PaymentBundle\Store;

// The calls to the App Store Connect API, for a class holding $configService and $httpClient
trait AppStoreConnectTrait
{
    use StoreConfigTrait;

    // A call to the App Store Connect API under the team token, its JSON answer decoded
    /**
     * @param array<string, mixed>|null $body
     * @param array<string, mixed>      $query
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null, array $query = []): array
    {
        $options = ['headers' => ['Authorization' => 'Bearer ' . $this->token()], 'query' => $query];
        if (null !== $body) {
            $options['json'] = $body;
        }
        $response = $this->httpClient->request($method, 'https://api.appstoreconnect.apple.com' . $path, $options);

        return 204 === $response->getStatusCode() ? [] : $response->toArray();
    }

    // The App Store Connect token, team key, twenty minutes at most
    private function token(): string
    {
        return Jwt::sign(
            ['kid' => $this->config('apple-key-id')],
            ['iss' => $this->config('apple-issuer-id'), 'iat' => time(), 'exp' => time() + 1200, 'aud' => 'appstoreconnect-v1'],
            $this->config('apple-private-key'),
        );
    }
}
